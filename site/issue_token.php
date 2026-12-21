<?php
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

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

// Verify Same-Origin request
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$host   = $_SERVER['HTTP_HOST'] ?? '';
if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== $host) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Origin mismatch']);
    exit;
}

// Verify CSRF token
$raw  = file_get_contents('php://input');
$data = json_decode($raw ?: '{}', true);
if (!is_array($data) || empty($data['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', (string)$data['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

// Prune expired tokens & cap active unused tokens at 10 per session
$now = time();
$_SESSION['play_tokens'] = array_filter($_SESSION['play_tokens'] ?? [], static fn($exp) => $exp > $now);
if (count($_SESSION['play_tokens']) >= 10) {
    array_shift($_SESSION['play_tokens']);
}

$token = bin2hex(random_bytes(32));
$_SESSION['play_tokens'][$token] = $now + 300; // Valid for 5 minutes

echo json_encode(['ok' => true, 'play_token' => $token]);

