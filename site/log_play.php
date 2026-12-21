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

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

// 1. Strict Origin, Fetch-Site & Content-Type Checks
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$host   = $_SERVER['HTTP_HOST'] ?? '';
if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== $host) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Origin rejected']);
    exit;
}

$fetchSite = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
if ($fetchSite !== '' && $fetchSite !== 'same-origin') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Cross-site request blocked']);
    exit;
}

$contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
if (strpos($contentType, 'application/json') !== 0) {
    http_response_code(415);
    echo json_encode(['ok' => false, 'error' => 'Unsupported Media Type']);
    exit;
}

$raw = file_get_contents('php://input');
if ($raw === false || strlen($raw) > 8192) {
    http_response_code(413);
    echo json_encode(['ok' => false, 'error' => 'Payload too large']);
    exit;
}

$payload = json_decode($raw, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
    exit;
}

// 2. Strict Top-Level Key Allowlist
$allowedKeys = ['csrf_token', 'play_token', 'action_type', 'hours', 'minutes', 'seconds', 'selections'];
if (array_diff(array_keys($payload), $allowedKeys) !== []) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unexpected fields']);
    exit;
}

// 3. CSRF & Single-Use Play Token Verification
if (empty($payload['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', (string)$payload['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'CSRF check failed']);
    exit;
}

$playToken = (string)($payload['play_token'] ?? '');
if (!preg_match('/^[0-9a-f]{64}$/', $playToken)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Malformed play token']);
    exit;
}

$now = time();
if (!isset($_SESSION['play_tokens'][$playToken]) || $_SESSION['play_tokens'][$playToken] < $now) {
    unset($_SESSION['play_tokens'][$playToken]);
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Expired or invalid play token']);
    exit;
}
unset($_SESSION['play_tokens'][$playToken]);

// 4. Per-Session Cooldown (2 seconds)
if (isset($_SESSION['last_log_ts']) && ($now - (int)$_SESSION['last_log_ts']) < 2) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'Too many requests']);
    exit;
}
$_SESSION['last_log_ts'] = $now;

// 5. Validate Action Type
$actionType = (string)($payload['action_type'] ?? 'play');
if (!in_array($actionType, ['play', 'download'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid action type']);
    exit;
}

// 6. Server-Side Cascading Duration Enforcement (unified with db.php)
function parseStrictDigitInt($val): ?int {
    if (is_int($val)) {
        return ($val >= 0 && $val <= 86400) ? $val : null;
    }
    if (is_string($val) && preg_match('/^[0-9]{1,5}$/', $val)) {
        $n = (int)$val;
        return ($n >= 0 && $n <= 86400) ? $n : null;
    }
    return null;
}

try {
    if (function_exists('sanitize_and_validate_duration')) {
        $dur = sanitize_and_validate_duration($payload['hours'] ?? null, $payload['minutes'] ?? null, $payload['seconds'] ?? null);
        $h = $dur['hours'];
        $m = $dur['minutes'];
        $s = $dur['seconds'];
        $totalSeconds = $dur['total_seconds'];
    } else {
        $h = parseStrictDigitInt($payload['hours'] ?? null);
        $m = parseStrictDigitInt($payload['minutes'] ?? null);
        $s = parseStrictDigitInt($payload['seconds'] ?? null);
        if ($h === null || $m === null || $s === null) {
            throw new InvalidArgumentException('Invalid duration values');
        }
        if ($h >= 24) {
            $h = 24; $m = 0; $s = 0;
        } elseif ($s > 59) {
            $h = 0; $m = 0;
            if ($s > 86400) $s = 86400;
        } elseif ($m > 59) {
            $h = 0;
            if ($m > 1440) $m = 1440;
            if ($m * 60 + $s > 86400) $s = 0;
        }
        $totalSeconds = ($h * 3600) + ($m * 60) + $s;
        if ($totalSeconds < 1 || $totalSeconds > 86400) {
            throw new InvalidArgumentException('Total duration out of bounds');
        }
    }
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    exit;
}

// 7. Validate Selected Sound Mix Against Strict Allowlist & Inner Key Rules
$allowedSounds = [
    'cat_purr', 'ocean_waves', 'thunderstorm',
    'brown_noise', 'pink_noise', 'box_fan', 'hearth_fire',
    'freq_174', 'freq_285', 'freq_396', 'freq_417', 'freq_432',
    'freq_528', 'freq_639', 'freq_741', 'freq_852', 'freq_963'
];
$allowedItemKeys = ['id', 'volume', 'rainIntensity', 'thunderIntensity'];

$selections = $payload['selections'] ?? null;
if (!is_array($selections) || count($selections) < 1 || count($selections) > 17) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'At least one valid sound is required']);
    exit;
}

$cleanMix     = [];
$seenIds      = [];
$audibleCount = 0;

foreach ($selections as $item) {
    if (!is_array($item) || empty($item['id']) || !is_string($item['id'])) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid sound item']);
        exit;
    }
    if (array_diff(array_keys($item), $allowedItemKeys) !== []) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Unexpected sound item property']);
        exit;
    }
    $id = $item['id'];
    if (!in_array($id, $allowedSounds, true) || isset($seenIds[$id])) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Unknown or duplicate sound ID']);
        exit;
    }
    $seenIds[$id] = true;

    $vol = parseStrictDigitInt($item['volume'] ?? null);
    if ($vol === null || $vol < 0 || $vol > 100) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid volume percentage']);
        exit;
    }
    if ($vol > 0) {
        $audibleCount++;
    }

    if ($id === 'thunderstorm') {
        $rain = parseStrictDigitInt($item['rainIntensity'] ?? 65);
        $thun = parseStrictDigitInt($item['thunderIntensity'] ?? 60);
        if ($rain === null || $rain > 100 || $thun === null || $thun > 100) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid thunderstorm sub-intensity']);
            exit;
        }
        $cleanMix[$id] = "{$id}:{$vol}(r{$rain},t{$thun})";
    } else {
        $cleanMix[$id] = "{$id}:{$vol}";
    }
}

if ($audibleCount < 1) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'At least one sound must have volume > 0%']);
    exit;
}

ksort($cleanMix);
$mixSignature = substr(implode('+', array_keys($cleanMix)), 0, 255);
$soundMixFull = substr(implode('+', array_values($cleanMix)), 0, 512);

// 8. Atomic Database Transaction with IP Rate-Limit Row Locking & Periodic Pruning
try {
    $pdo = function_exists('get_db_connection') ? get_db_connection() : get_pdo();
    $ipRaw  = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $ipHash = hash_hmac('sha256', $ipRaw, APP_SECRET_KEY);

    if (random_int(1, 50) === 1) {
        $pdo->prepare('DELETE FROM purr_rate_limits WHERE window_start < ?')->execute([$now - 3600]);
    }

    $pdo->beginTransaction();

    $rlStmt = $pdo->prepare('SELECT window_start, request_count FROM purr_rate_limits WHERE ip_hash = ? FOR UPDATE');
    $rlStmt->execute([$ipHash]);
    $rlRow = $rlStmt->fetch();

    if (!$rlRow) {
        $pdo->prepare('INSERT INTO purr_rate_limits (ip_hash, window_start, request_count) VALUES (?, ?, 1)')
            ->execute([$ipHash, $now]);
    } elseif (($now - (int)$rlRow['window_start']) >= 60) {
        $pdo->prepare('UPDATE purr_rate_limits SET window_start = ?, request_count = 1 WHERE ip_hash = ?')
            ->execute([$now, $ipHash]);
    } elseif ((int)$rlRow['request_count'] >= 20) {
        $pdo->rollBack();
        http_response_code(429);
        echo json_encode(['ok' => false, 'error' => 'Rate limit exceeded']);
        exit;
    } else {
        $pdo->prepare('UPDATE purr_rate_limits SET request_count = request_count + 1 WHERE ip_hash = ?')
            ->execute([$ipHash]);
    }

    $evStmt = $pdo->prepare(
        'INSERT INTO purr_play_events
         (play_token, action_type, hours_input, minutes_input, seconds_input, total_seconds, sound_mix, client_hash)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $evStmt->execute([$playToken, $actionType, $h, $m, $s, $totalSeconds, $soundMixFull, $ipHash]);

    if ($actionType === 'play') {
        $pdo->prepare(
            'INSERT INTO purr_duration_stats (duration_seconds, play_count) VALUES (?, 1)
             ON DUPLICATE KEY UPDATE play_count = play_count + 1'
        )->execute([$totalSeconds]);

        $pdo->prepare(
            'INSERT INTO purr_mix_stats (mix_signature, play_count, download_count) VALUES (?, 1, 0)
             ON DUPLICATE KEY UPDATE play_count = play_count + 1'
        )->execute([$mixSignature]);
    } else {
        $pdo->prepare(
            'INSERT INTO purr_mix_stats (mix_signature, play_count, download_count) VALUES (?, 0, 1)
             ON DUPLICATE KEY UPDATE download_count = download_count + 1'
        )->execute([$mixSignature]);
    }

    $sumStmt = $pdo->query('SELECT COALESCE(SUM(play_count), 0) AS total FROM purr_duration_stats');
    $newTotal = (int)($sumStmt->fetch()['total'] ?? 0);

    $pdo->commit();

    echo json_encode(['ok' => true, 'total_plays' => $newTotal]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database logging error']);
}

