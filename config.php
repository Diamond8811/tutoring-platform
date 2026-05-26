<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Europe/Moscow');

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

define('DB_HOST', 'localhost:8889');
define('DB_NAME', 'tutoring_platform');
define('DB_USER', 'root');
define('DB_PASS', 'root');

/**
 * Правильное определение BASE_PATH от папки проекта (где лежит config.php),
 * чтобы /admin/* не ломал пути.
 */
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';

$docRoot = rtrim(str_replace('\\', '/', (string)($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
$projectDir = rtrim(str_replace('\\', '/', realpath(__DIR__) ?: __DIR__), '/');

$basePath = '';
if ($docRoot !== '' && strpos($projectDir, $docRoot) === 0) {
    $basePath = substr($projectDir, strlen($docRoot));
}
$basePath = '/' . trim($basePath, '/');
if ($basePath === '/') $basePath = '';

define('BASE_PATH', $basePath);
define('BASE_URL', $scheme . '://' . $host . $basePath);

/**
 * Uploads
 */
define('UPLOADS_DIR', __DIR__ . '/uploads');
define('AVATARS_DIR', UPLOADS_DIR . '/avatars');
define('AVATAR_MAX_BYTES', 2 * 1024 * 1024);

if (!is_dir(AVATARS_DIR)) {
    @mkdir(AVATARS_DIR, 0775, true);
}

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    die("Ошибка подключения к базе данных: " . $e->getMessage());
}