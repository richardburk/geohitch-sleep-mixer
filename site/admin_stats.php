<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

$nonce = base64_encode(random_bytes(16));
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header("Content-Security-Policy: default-src 'self'; script-src 'none'; style-src 'self' 'nonce-{$nonce}'; base-uri 'self'; form-action 'self'; frame-ancestors 'none';");

if (empty($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['admin_csrf'];

$errorMsg = '';
$now = time();
$uaHash = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));

// Enforce 30-minute idle timeout & User-Agent binding for active admin sessions
if (!empty($_SESSION['is_admin'])) {
    $lastActive = (int)($_SESSION['admin_last_active'] ?? 0);
    $boundUa    = (string)($_SESSION['admin_ua_hash'] ?? '');
    if (($now - $lastActive) > 1800 || !hash_equals($boundUa, $uaHash)) {
        $_SESSION['is_admin'] = false;
        session_regenerate_id(true);
        $errorMsg = 'Session expired. Please sign in again.';
    } else {
        $_SESSION['admin_last_active'] = $now;
    }
}

// Verify Same-Origin on all POST requests (normalizing ports and privacy 'null' Origin)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $origin    = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
    $host      = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    $fetchSite = strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));

    $originHost = ($origin !== '' && $origin !== 'null')
        ? strtolower((string)parse_url($origin, PHP_URL_HOST))
        : '';

    if (($originHost !== '' && $originHost !== $host)
        || ($fetchSite !== '' && !in_array($fetchSite, ['same-origin', 'none'], true))) {
        http_response_code(403);
        exit('Cross-origin request blocked.');
    }
}


// Handle Logout
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logout') {
    if (hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $_SESSION['is_admin'] = false;
        unset($_SESSION['admin_last_active'], $_SESSION['admin_ua_hash']);
        session_regenerate_id(true);
    }
    header('Location: admin_stats.php');
    exit;
}

// Handle Login with both Session & MySQL IP-Level Lockout (5 attempts / 15 minutes)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $lockUntil = (int)($_SESSION['admin_lock_until'] ?? 0);
    $passInput = (string)($_POST['password'] ?? '');

    if ($lockUntil > $now) {
        $minsLeft = (int)ceil(($lockUntil - $now) / 60);
        $errorMsg = "Too many failed attempts. Try again in {$minsLeft} minute(s).";
    } elseif (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $errorMsg = 'Invalid security token. Please refresh and try again.';
    } elseif (!defined('ADMIN_PASS_HASH') || ADMIN_PASS_HASH === '' || strpos(ADMIN_PASS_HASH, 'paste_your') !== false) {
        $errorMsg = 'ADMIN_PASS_HASH is not configured in config.php.';
    } elseif (strlen($passInput) === 0 || strlen($passInput) > 128) {
        $errorMsg = 'Invalid password length.';
    } else {
        try {
            $pdo = function_exists('get_db_connection') ? get_db_connection() : get_pdo();
            $ipRaw = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
            $adminIpHash = hash_hmac('sha256', 'admin:' . $ipRaw, APP_SECRET_KEY);

            $pdo->beginTransaction();
            $rlStmt = $pdo->prepare('SELECT window_start, request_count FROM purr_rate_limits WHERE ip_hash = ? FOR UPDATE');
            $rlStmt->execute([$adminIpHash]);
            $rlRow = $rlStmt->fetch();

            $ipLocked = false;
            if ($rlRow && ($now - (int)$rlRow['window_start']) < 900 && (int)$rlRow['request_count'] >= 5) {
                $ipLocked = true;
            }

            if ($ipLocked) {
                $pdo->rollBack();
                password_verify($passInput, ADMIN_PASS_HASH); // Constant-time work
                $errorMsg = 'Too many failed attempts from this network. Try again in 15 minutes.';
            } elseif (password_verify($passInput, ADMIN_PASS_HASH)) {
                // Clear IP & session failure counters on valid login
                $pdo->prepare('DELETE FROM purr_rate_limits WHERE ip_hash = ?')->execute([$adminIpHash]);
                $pdo->commit();

                session_regenerate_id(true);
                $_SESSION['is_admin'] = true;
                $_SESSION['admin_last_active'] = $now;
                $_SESSION['admin_ua_hash'] = $uaHash;
                $_SESSION['admin_fails'] = 0;
                $_SESSION['admin_lock_until'] = 0;
                header('Location: admin_stats.php');
                exit;
            } else {
                // Record failed attempt in both DB (IP-wide) and Session
                if (!$rlRow || ($now - (int)$rlRow['window_start']) >= 900) {
                    $pdo->prepare(
                        'INSERT INTO purr_rate_limits (ip_hash, window_start, request_count) VALUES (?, ?, 1)
                         ON DUPLICATE KEY UPDATE window_start = VALUES(window_start), request_count = 1'
                    )->execute([$adminIpHash, $now]);
                } else {
                    $pdo->prepare('UPDATE purr_rate_limits SET request_count = request_count + 1 WHERE ip_hash = ?')
                        ->execute([$adminIpHash]);
                }
                $pdo->commit();

                $fails = ((int)($_SESSION['admin_fails'] ?? 0)) + 1;
                $_SESSION['admin_fails'] = $fails;
                if ($fails >= 5) {
                    $_SESSION['admin_lock_until'] = $now + 900;
                    $errorMsg = 'Too many failed attempts. Locked for 15 minutes.';
                } else {
                    $rem = 5 - $fails;
                    $errorMsg = "Incorrect password ({$rem} attempt(s) remaining).";
                }
            }
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errorMsg = 'Authentication service temporarily unavailable.';
        }
    }
}

$isLoggedIn = !empty($_SESSION['is_admin']);

function formatSecondsHuman(int $sec): string {
    $h = intdiv($sec, 3600);
    $m = intdiv($sec % 3600, 60);
    $s = $sec % 60;
    $parts = [];
    if ($h > 0) $parts[] = "{$h}h";
    if ($m > 0) $parts[] = "{$m}m";
    if ($s > 0 || empty($parts)) $parts[] = "{$s}s";
    return implode(' ', $parts) . " ({$sec}s)";
}

$totals = ['plays' => 0, 'downloads' => 0, 'total_hours' => 0.0];
$topMixes = [];
$topDurations = [];
$recentEvents = [];
$dbError = '';

if ($isLoggedIn) {
    try {
        $pdo = function_exists('get_db_connection') ? get_db_connection() : get_pdo();

        $sumRow = $pdo->query(
            "SELECT
                SUM(CASE WHEN action_type = 'play' THEN 1 ELSE 0 END) AS plays,
                SUM(CASE WHEN action_type = 'download' THEN 1 ELSE 0 END) AS downloads,
                COALESCE(SUM(total_seconds), 0) AS total_sec
             FROM purr_play_events"
        )->fetch();

        $totals['plays'] = (int)($sumRow['plays'] ?? 0);
        $totals['downloads'] = (int)($sumRow['downloads'] ?? 0);
        $totals['total_hours'] = round(((int)($sumRow['total_sec'] ?? 0)) / 3600, 1);

        $topMixes = $pdo->query(
            "SELECT mix_signature, play_count, download_count, (play_count + download_count) AS total_uses, last_used_at
             FROM purr_mix_stats
             ORDER BY total_uses DESC, last_used_at DESC
             LIMIT 15"
        )->fetchAll();

        $topDurations = $pdo->query(
            "SELECT duration_seconds, play_count, last_played_at
             FROM purr_duration_stats
             ORDER BY play_count DESC, last_played_at DESC
             LIMIT 15"
        )->fetchAll();

        $recentEvents = $pdo->query(
            "SELECT action_type, total_seconds, sound_mix, created_at
             FROM purr_play_events
             ORDER BY id DESC
             LIMIT 25"
        )->fetchAll();
    } catch (Throwable $e) {
        $dbError = 'Unable to load database metrics.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>GeoHitch Sleep — Admin Analytics</title>
    <style nonce="<?= htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8') ?>">
        :root { --bg: #0b1120; --card: #162032; --border: rgba(255,255,255,0.1); --accent: #38bdf8; --text: #f8fafc; --muted: #94a3b8; --danger: #ef4444; }
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        body { background: var(--bg); color: var(--text); padding: 24px 16px 60px; line-height: 1.5; }
        .wrap { max-width: 960px; margin: 0 auto; }
        .login-box { max-width: 380px; margin: 80px auto; background: var(--card); border: 1px solid var(--border); border-radius: 14px; padding: 28px; }
        .login-box h1 { font-size: 1.4rem; margin-bottom: 8px; }
        .login-box p { color: var(--muted); font-size: 0.9rem; margin-bottom: 18px; }
        input[type="password"] { width: 100%; padding: 12px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.2); background: #0b1120; color: var(--text); margin-bottom: 14px; font-size: 1rem; }
        .btn { width: 100%; padding: 12px; border: none; border-radius: 8px; background: var(--accent); color: #0b1120; font-weight: 700; cursor: pointer; font-size: 1rem; }
        .btn-sm { width: auto; padding: 8px 14px; font-size: 0.85rem; background: rgba(255,255,255,0.12); color: var(--text); }
        .err { background: rgba(239, 68, 68, 0.16); border: 1px solid var(--danger); color: #fecaca; padding: 10px 12px; border-radius: 8px; font-size: 0.88rem; margin-bottom: 14px; }
        header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 12px; }
        .kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 28px; }
        .kpi { background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 18px; }
        .kpi small { color: var(--muted); display: block; font-size: 0.82rem; text-transform: uppercase; letter-spacing: 0.6px; }
        .kpi strong { font-size: 1.9rem; color: var(--accent); }
        .panel { background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 20px; margin-bottom: 24px; overflow-x: auto; }
        .panel h2 { font-size: 1.15rem; margin-bottom: 14px; color: var(--accent); }
        table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        th, td { text-align: left; padding: 10px 8px; border-bottom: 1px solid var(--border); }
        th { color: var(--muted); font-weight: 600; font-size: 0.8rem; text-transform: uppercase; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 5px; font-size: 0.78rem; font-weight: 700; }
        .badge-play { background: rgba(56, 189, 248, 0.18); color: var(--accent); }
        .badge-dl { background: rgba(34, 197, 94, 0.18); color: #4ade80; }
        code { font-family: monospace; font-size: 0.84rem; color: #e2e8f0; }
    </style>
</head>
<body>
<div class="wrap">
<?php if (!$isLoggedIn): ?>
    <div class="login-box">
        <h1>Sleep Mixer Analytics</h1>
        <p>Sign in with your admin password to view session and mix statistics.</p>
        <?php if ($errorMsg !== ''): ?>
            <div class="err"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <form method="post" action="admin_stats.php">
            <input type="hidden" name="action" value="login">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
            <input type="password" name="password" maxlength="128" placeholder="Admin password" required autofocus>
            <button type="submit" class="btn">Sign In</button>
        </form>
    </div>
<?php else: ?>
    <header>
        <div>
            <h1>GeoHitch Sleep Analytics</h1>
            <small style="color: var(--muted);">Live usage across plays &amp; offline WAV exports (auto-locks after 30m idle)</small>
        </div>
        <form method="post" action="admin_stats.php">
            <input type="hidden" name="action" value="logout">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="btn btn-sm">Sign Out</button>
        </form>
    </header>

    <?php if ($dbError !== ''): ?>
        <div class="err"><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="kpis">
        <div class="kpi"><small>Total Live Plays</small><strong><?= number_format($totals['plays']) ?></strong></div>
        <div class="kpi"><small>Custom WAV Downloads</small><strong><?= number_format($totals['downloads']) ?></strong></div>
        <div class="kpi"><small>Total Sleep Audio Hours</small><strong><?= number_format($totals['total_hours'], 1) ?>h</strong></div>
    </div>

    <div class="panel">
        <h2>Most Popular Sound Mixes</h2>
        <table>
            <thead><tr><th>Sound Combination</th><th>Plays</th><th>Downloads</th><th>Last Used</th></tr></thead>
            <tbody>
            <?php foreach ($topMixes as $row): ?>
                <tr>
                    <td><code><?= htmlspecialchars($row['mix_signature'], ENT_QUOTES, 'UTF-8') ?></code></td>
                    <td><?= number_format((int)$row['play_count']) ?></td>
                    <td><?= number_format((int)$row['download_count']) ?></td>
                    <td><?= htmlspecialchars($row['last_used_at'], ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$topMixes): ?><tr><td colspan="4" style="color:var(--muted);">No mix data recorded yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="panel">
        <h2>Most Popular Timer Durations</h2>
        <table>
            <thead><tr><th>Duration</th><th>Live Plays</th><th>Last Played</th></tr></thead>
            <tbody>
            <?php foreach ($topDurations as $row): ?>
                <tr>
                    <td><?= htmlspecialchars(formatSecondsHuman((int)$row['duration_seconds']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= number_format((int)$row['play_count']) ?></td>
                    <td><?= htmlspecialchars($row['last_played_at'], ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="panel">
        <h2>Recent 25 Sessions</h2>
        <table>
            <thead><tr><th>Type</th><th>Duration</th><th>Mix &amp; Volume Levels</th><th>Timestamp</th></tr></thead>
            <tbody>
            <?php foreach ($recentEvents as $ev): ?>
                <tr>
                    <td>
                        <?php if ($ev['action_type'] === 'download'): ?>
                            <span class="badge badge-dl">DOWNLOAD</span>
                        <?php else: ?>
                            <span class="badge badge-play">PLAY</span>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars(formatSecondsHuman((int)$ev['total_seconds']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><code><?= htmlspecialchars($ev['sound_mix'], ENT_QUOTES, 'UTF-8') ?></code></td>
                    <td><?= htmlspecialchars($ev['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
</div>
</body>
</html>

