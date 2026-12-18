<?php
declare(strict_types=1);

define('APP_NAME', 'NexaBank');
define('APP_VERSION', '1.0.0');
define('APP_DEBUG', filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOL));
define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('PUBLIC_PATH', BASE_PATH . '/public');
define('STORAGE_PATH', BASE_PATH . '/storage');

date_default_timezone_set('Asia/Kolkata');

if (PHP_SAPI !== 'cli') {
    $sessionPath = STORAGE_PATH . '/sessions';
    if (!is_dir($sessionPath)) @mkdir($sessionPath, 0775, true);
    if (is_dir($sessionPath) && is_writable($sessionPath)) session_save_path($sessionPath);
    if (session_status() === PHP_SESSION_NONE) {
        session_name('nexabank_session');
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'; font-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    if (!empty($_SESSION['user_id'])) header('Cache-Control: no-store, private');
}
