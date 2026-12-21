<?php
// Initialize hardened session & security headers directly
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

$nonce = base64_encode(random_bytes(16));
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'nonce-{$nonce}'; img-src 'self' data:; connect-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none';");

$totalCommunityPlays = 0;
if (file_exists(__DIR__ . '/db.php')) {
    try {
        require_once __DIR__ . '/db.php';
        if (function_exists('get_db_connection')) {
            $pdo = get_db_connection();
        } elseif (function_exists('get_pdo')) {
            $pdo = get_pdo();
        }
        if (isset($pdo)) {
            $stmt = $pdo->query('SELECT COALESCE(SUM(play_count), 0) AS total FROM purr_duration_stats');
            $row = $stmt->fetch();
            $totalCommunityPlays = (int)($row['total'] ?? 0);
        }
    } catch (Throwable $e) {
        $totalCommunityPlays = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

    <title>GeoHitch Sleep Soundscape Mixer</title>
    <style nonce="<?= htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8') ?>">
        :root {
            --bg: #0b1120;
            --card: #162032;
            --card-selected: #1e2d47;
            --border: rgba(255, 255, 255, 0.1);
            --accent: #38bdf8;
            --accent-hover: #0284c7;
            --text: #f8fafc;
            --muted: #94a3b8;
            --danger: #ef4444;
            --success: #22c55e;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        body { background: var(--bg); color: var(--text); line-height: 1.5; padding-bottom: 60px; }
        .banner {
            background: linear-gradient(90deg, #0284c7, #1d4ed8);
            color: #fff; text-align: center; padding: 14px 20px;
            font-weight: 600; font-size: 1.05rem; box-shadow: 0 4px 12px rgba(0,0,0,0.35);
        }
        .wrapper { max-width: 820px; margin: 24px auto; padding: 0 16px; }
        .control-panel {
            background: var(--card); border: 1px solid var(--border);
            border-radius: 16px; padding: 24px; margin-bottom: 28px;
            box-shadow: 0 16px 32px rgba(0,0,0,0.35);
        }
        h1 { font-size: 1.65rem; margin-bottom: 6px; text-align: center; }
        .intro { color: var(--muted); text-align: center; font-size: 0.95rem; margin-bottom: 20px; }
        .presets { display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; margin-bottom: 16px; }
        .preset-btn {
            background: rgba(255,255,255,0.06); border: 1px solid var(--border);
            color: var(--text); padding: 8px 14px; border-radius: 8px; cursor: pointer; font-size: 0.9rem;
        }
        .preset-btn:hover { background: var(--accent); color: #0b1120; font-weight: 700; }
        .duration-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; max-width: 420px; margin: 0 auto 14px; }
        .dur-box { display: flex; flex-direction: column; align-items: center; }
        .dur-box label { font-size: 0.85rem; color: var(--muted); margin-bottom: 4px; }
        .dur-box input {
            width: 100%; padding: 10px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.2);
            background: #0b1120; color: var(--text); font-size: 1.15rem; text-align: center;
        }
        .total-readout { text-align: center; font-size: 0.95rem; color: var(--accent); margin-bottom: 18px; font-weight: 600; }
        .play-btn {
            width: 100%; max-width: 420px; display: block; margin: 0 auto;
            padding: 16px; font-size: 1.15rem; font-weight: 700; border: none;
            border-radius: 12px; background: var(--accent); color: #0b1120; cursor: pointer;
        }
        .play-btn:disabled { opacity: 0.45; cursor: not-allowed; }
        .play-btn.playing { background: var(--danger); color: #fff; }
        .status { text-align: center; margin-top: 12px; color: var(--muted); font-size: 0.95rem; }
        .community-badge { text-align: center; margin-top: 10px; font-size: 0.85rem; color: var(--muted); }

        /* Sound Catalog */
        .sound-section { margin-bottom: 28px; }
        .section-title { font-size: 1.2rem; color: var(--accent); margin-bottom: 12px; border-bottom: 1px solid var(--border); padding-bottom: 6px; }
        .sound-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); gap: 14px; }
        .sound-card {
            background: var(--card); border: 1px solid var(--border);
            border-radius: 12px; padding: 16px; transition: border-color 0.2s, background 0.2s;
        }
        .sound-card.selected { background: var(--card-selected); border-color: var(--accent); }
        .card-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; margin-bottom: 6px; }
        .checkbox-label { display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 700; font-size: 1.02rem; }
        .checkbox-label input[type="checkbox"] { width: 20px; height: 20px; accent-color: var(--accent); cursor: pointer; }
        .info-btn {
            background: rgba(56, 189, 248, 0.14); color: var(--accent); border: 1px solid rgba(56, 189, 248, 0.35);
            padding: 4px 10px; border-radius: 6px; font-size: 0.8rem; cursor: pointer; white-space: nowrap;
        }
        .info-btn:hover { background: var(--accent); color: #0b1120; }
        .short-reason { color: var(--muted); font-size: 0.9rem; margin-bottom: 12px; }
        .slider-row { margin-top: 8px; }
        .slider-row label { display: block; font-size: 0.85rem; color: var(--text); margin-bottom: 4px; }
        .rec-tag { color: var(--muted); font-size: 0.8rem; }
        input[type="range"] { width: 100%; accent-color: var(--accent); cursor: pointer; }
        .sub-controls {
            margin-top: 12px; padding-top: 10px; border-top: 1px dashed rgba(255,255,255,0.15);
            display: none;
        }
        .sound-card.selected .sub-controls { display: block; }

        /* Study Info Modal Popup */
        .popup-overlay {
            position: fixed; inset: 0; background: rgba(0,0,0,0.72);
            display: none; align-items: center; justify-content: center; padding: 16px; z-index: 1000;
        }
        .popup-overlay.open { display: flex; }
        .popup-box {
            background: #1e293b; border: 1px solid rgba(255,255,255,0.18);
            border-radius: 16px; max-width: 500px; width: 100%; padding: 24px;
            box-shadow: 0 24px 48px rgba(0,0,0,0.6);
        }
        .popup-cat { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.8px; color: var(--accent); font-weight: 700; }
        .popup-box h3 { font-size: 1.35rem; margin: 4px 0 12px; }
        .popup-box p { color: #e2e8f0; font-size: 0.95rem; margin-bottom: 16px; }
        .study-card { background: #0f172a; padding: 14px; border-radius: 10px; border: 1px solid var(--border); margin-bottom: 16px; }
        .study-card small { display: block; color: var(--muted); margin-bottom: 8px; }
        .copy-url-btn {
            width: 100%; text-align: left; background: rgba(56, 189, 248, 0.12);
            border: 1px solid var(--accent); color: var(--text); padding: 10px 12px;
            border-radius: 8px; cursor: pointer; font-family: monospace; font-size: 0.85rem;
            display: flex; justify-content: space-between; align-items: center; gap: 8px;
        }
        .copy-url-btn:hover { background: rgba(56, 189, 248, 0.24); }
        .copy-badge { background: var(--accent); color: #0b1120; padding: 3px 8px; border-radius: 5px; font-family: sans-serif; font-weight: 700; font-size: 0.78rem; }
        .copy-toast { color: var(--success); font-size: 0.85rem; margin-top: 8px; font-weight: 600; display: none; }
        .copy-toast.visible { display: block; }
        .close-popup-btn {
            width: 100%; padding: 12px; border: none; border-radius: 10px;
            background: rgba(255,255,255,0.12); color: #fff; font-weight: 700; cursor: pointer;
        }
        .close-popup-btn:hover { background: rgba(255,255,255,0.2); }


        .download-box {
            margin-top: 20px; padding-top: 18px; border-top: 1px solid var(--border);
            max-width: 420px; margin-left: auto; margin-right: auto;
        }
        .download-box label { display: block; font-size: 0.85rem; color: var(--muted); margin-bottom: 6px; }
        .filename-row { display: flex; align-items: center; gap: 6px; margin-bottom: 10px; }
        .filename-row input {
            flex: 1; padding: 10px 12px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.2);
            background: #0b1120; color: var(--text); font-size: 0.95rem;
        }
        .ext-tag { color: var(--muted); font-family: monospace; font-size: 0.95rem; }
        .download-btn {
            width: 100%; padding: 12px; font-size: 1rem; font-weight: 700;
            border: 1px solid var(--accent); border-radius: 10px;
            background: rgba(56, 189, 248, 0.14); color: var(--accent); cursor: pointer;
        }
        .download-btn:hover:not(:disabled) { background: var(--accent); color: #0b1120; }
        .download-btn:disabled { opacity: 0.4; cursor: not-allowed; }
        .download-note { font-size: 0.78rem; color: var(--muted); margin-top: 6px; text-align: center; }


    </style>
</head>
<body>
    <div class="banner">GeoHitch Sleep Mixer: Check the sounds you want, set your timer, and press Play</div>

    <div class="wrapper">
        <div class="control-panel">
            <h1>Custom Sleep Soundscape</h1>
            <p class="intro">Mix one or more calming sounds together. Longer timers loop smoothly without gaps.</p>

            <div class="presets">
                <button type="button" class="preset-btn" data-sec="60">1 Min</button>
                <button type="button" class="preset-btn" data-sec="900">15 Min</button>
                <button type="button" class="preset-btn" data-sec="1800">30 Min</button>
                <button type="button" class="preset-btn" data-sec="3600">1 Hour</button>
                <button type="button" class="preset-btn" data-sec="28800">8 Hours</button>
            </div>

            <div class="duration-grid">
                <div class="dur-box">
                    <label for="hoursInput">Hours</label>
                    <input type="number" id="hoursInput" min="0" max="24" value="0">
                </div>
                <div class="dur-box">
                    <label for="minsInput">Minutes</label>
                    <input type="number" id="minsInput" min="0" max="1440" value="0">
                </div>
                <div class="dur-box">
                    <label for="secsInput">Seconds</label>
                    <input type="number" id="secsInput" min="0" max="86400" value="0">
                </div>
            </div>

            <div class="total-readout">Total Duration: <span id="totalDurationDisplay">0s</span></div>
            <button type="button" id="togglePlayBtn" class="play-btn" disabled>Play Custom Sound Mix</button>
            <div id="statusText" class="status">Enter a duration above and press Play</div>

            <div class="download-box">
                <label for="filenameInput">Save Mix to Your Device (Optional):</label>
                <div class="filename-row">
                    <input type="text" id="filenameInput" maxlength="64" placeholder="geohitch-sleep-mix">
                    <span class="ext-tag">.wav</span>
                </div>
                <button type="button" id="downloadMixBtn" class="download-btn" disabled>Download Custom Mix File</button>
                <div class="download-note">Includes embedded mix & watermark metadata (up to 60 min per file).</div>
            </div>


            <div class="community-badge">Community Sleep Sessions: <strong id="communityCount"><?= number_format($totalCommunityPlays) ?></strong></div>

        </div>

        <div id="soundCatalog"></div>
    </div>

    <!-- Hover / Tap Information & Copyable Study Link Popup -->
    <div id="studyPopupOverlay" class="popup-overlay" aria-hidden="true">
        <div class="popup-box" role="dialog" aria-modal="true" aria-labelledby="popupTitle">
            <div id="popupCategory" class="popup-cat"></div>
            <h3 id="popupTitle"></h3>
            <p id="popupDesc"></p>
            <div class="study-card">
                <small id="popupStudyTitle"></small>
                <button type="button" id="copyUrlBtn" class="copy-url-btn" title="Click to copy link to clipboard">
                    <span id="copyUrlText"></span>
                    <span class="copy-badge">Copy URL</span>
                </button>
                <div id="copyToast" class="copy-toast"></div>
            </div>
            <button type="button" id="closePopupBtn" class="close-popup-btn">Close</button>
        </div>
    </div>

    <script src="sound_engine.js"></script>
    <script src="mixer_ui.js"></script>
</body>
</html>

