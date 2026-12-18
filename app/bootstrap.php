<?php
/**
 * testbox — точка сборки приложения.
 * Подключает конфигурацию, БД, сессию и вспомогательные функции.
 */

declare(strict_types=1);

define('TB_ROOT', dirname(__DIR__));

if (!file_exists(TB_ROOT . '/config.php')) {
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>testbox — нужна настройка</title>';
    echo '<div style="font:16px/1.6 system-ui;max-width:44rem;margin:4rem auto;padding:0 1.5rem">';
    echo '<h1>Остался один шаг</h1>';
    echo '<p>Скопируйте <code>config.php.example</code> в <code>config.php</code> и укажите доступы к базе данных из панели хостинга.</p>';
    echo '<p>Затем импортируйте <code>schema.sql</code> через phpMyAdmin.</p></div>';
    exit;
}

$config = require TB_ROOT . '/config.php';

date_default_timezone_set($config['timezone'] ?? 'Europe/Moscow');
mb_internal_encoding('UTF-8');

require TB_ROOT . '/app/helpers.php';
require TB_ROOT . '/app/db.php';
require TB_ROOT . '/app/auth.php';
require TB_ROOT . '/app/forms.php';
require TB_ROOT . '/app/attempts.php';
require TB_ROOT . '/app/ai.php';

if (!empty($config['debug'])) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL);
    ini_set('log_errors', '1');
}

// --- Сессия --------------------------------------------------------------
$sessionDir = $config['session_dir'] ?? sys_get_temp_dir();
if (!is_dir($sessionDir)) {
    @mkdir($sessionDir, 0775, true);
}
if (is_dir($sessionDir) && is_writable($sessionDir)) {
    session_save_path($sessionDir);
}

session_name('tbsid');
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => $isHttps,
]);
session_start();

if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

// Ошибки работы с БД показываем отдельной страницей, а не белым экраном.
try {
    db();
} catch (Throwable $e) {
    http_response_code(503);
    require TB_ROOT . '/app/views/setup.php';
    exit;
}