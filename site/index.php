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
        .wrapper { max-width: 1120px; margin: 24px auto; padding: 0 16px; }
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

        /* Sound Catalog: Master-Detail Layout */
        .catalog-layout {
            display: grid;
            grid-template-columns: minmax(300px, 380px) minmax(0, 1fr);
            gap: 20px;
            align-items: start;
        }
        .sound-list-panel {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 16px;
            max-height: 620px;
            overflow-y: auto;
            box-shadow: 0 16px 32px rgba(0,0,0,0.28);
            scrollbar-width: thin;
            scrollbar-color: rgba(148, 163, 184, 0.35) transparent;
        }
        .sound-section { margin-bottom: 0; }
        .section-title {
            position: sticky;
            top: 0;
            z-index: 2;
            background: #121b2c;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--accent);
            padding: 10px 14px;
            border-top: 1px solid var(--border);
            border-bottom: 1px solid var(--border);
        }
        .sound-section:first-child .section-title { border-top: none; }
        .sound-row {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 11px 14px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
            border-left: 3px solid transparent;
            cursor: pointer;
            transition: background 0.15s, border-color 0.15s;
        }
        .sound-row:last-child { border-bottom: none; }
        .sound-row:hover { background: rgba(255, 255, 255, 0.05); }
        .sound-row.selected { background: var(--card-selected); }
        .sound-row.active {
            border-left-color: var(--accent);
            background: rgba(56, 189, 248, 0.14);
        }
        .sound-row.selected.active {
            background: linear-gradient(90deg, rgba(56, 189, 248, 0.2), var(--card-selected));
            border-left-color: var(--accent);
        }
        .sound-row input[type="checkbox"] {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
            accent-color: var(--accent);
            cursor: pointer;
        }
        .sound-row .sound-name {
            flex: 1;
            background: none;
            border: none;
            padding: 0;
            text-align: left;
            font-size: 0.94rem;
            font-weight: 500;
            color: var(--text);
            line-height: 1.35;
            cursor: pointer;
        }
        .sound-row .sound-name:focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 3px;
            border-radius: 4px;
        }
        .sound-row.selected .sound-name { font-weight: 600; }
        .sound-row.active .sound-name { color: #fff; font-weight: 700; }

        /* Sound Detail Panel */
        .sound-detail-panel {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 16px 32px rgba(0,0,0,0.28);
            position: sticky;
            top: 20px;
        }
        .detail-cat {
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: var(--accent);
            font-weight: 700;
            margin-bottom: 4px;
        }
        .detail-title {
            font-size: 1.4rem;
            margin-bottom: 8px;
            color: var(--text);
        }
        .short-reason { color: var(--muted); font-size: 0.96rem; margin-bottom: 14px; }
        .detail-desc { color: #e2e8f0; font-size: 0.95rem; line-height: 1.6; margin-bottom: 20px; }
        .detail-controls {
            background: rgba(11, 17, 32, 0.55);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 20px;
        }
        .sound-controls-pane { display: none; }
        .sound-controls-pane.active { display: block; }
        .slider-row { margin-top: 8px; }
        .slider-row:first-child { margin-top: 0; }
        .slider-row label { display: block; font-size: 0.88rem; color: var(--text); margin-bottom: 6px; }
        .rec-tag { color: var(--muted); font-size: 0.8rem; }
        input[type="range"] { width: 100%; accent-color: var(--accent); cursor: pointer; }
        .sub-controls {
            margin-top: 14px; padding-top: 12px; border-top: 1px dashed rgba(255,255,255,0.15);
            display: none;
        }
        .sound-controls-pane.selected .sub-controls { display: block; }

        /* Study Reference Card */
        .study-card { background: #0f172a; padding: 14px; border-radius: 10px; border: 1px solid var(--border); }
        .study-card small { display: block; color: var(--muted); margin-bottom: 8px; font-size: 0.85rem; }
        .copy-url-btn {
            width: 100%; text-align: left; background: rgba(56, 189, 248, 0.12);
            border: 1px solid var(--accent); color: var(--text); padding: 10px 12px;
            border-radius: 8px; cursor: pointer; font-family: monospace; font-size: 0.85rem;
            display: flex; justify-content: space-between; align-items: center; gap: 8px;
        }
        .copy-url-btn:hover { background: rgba(56, 189, 248, 0.24); }
        #copyUrlText { overflow-wrap: anywhere; word-break: break-word; }
        .copy-badge { background: var(--accent); color: #0b1120; padding: 3px 8px; border-radius: 5px; font-family: sans-serif; font-weight: 700; font-size: 0.78rem; flex-shrink: 0; }
        .copy-toast { color: var(--success); font-size: 0.85rem; margin-top: 8px; font-weight: 600; display: none; }
        .copy-toast.visible { display: block; }

        @media (max-width: 820px) {
            .catalog-layout { grid-template-columns: 1fr; }
            .sound-list-panel { max-height: 320px; }
            .sound-detail-panel { position: static; padding: 20px; }
        }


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

    <script src="sound_engine.js"></script>
    <script src="mixer_ui.js"></script>
</body>
</html>


