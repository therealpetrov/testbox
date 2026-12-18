<?php
/**
 * Вспомогательные функции: экранирование, CSRF, JSON, редиректы, ссылки.
 */

declare(strict_types=1);

/** Безопасный вывод в HTML. */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Префикс приложения (для случая, когда сайт лежит не в корне домена). */
function base_path(): string
{
    global $config;
    $p = (string)($config['base_path'] ?? '');
    return rtrim($p, '/');
}

/** Ссылка внутри приложения. */
function url(string $path = '/'): string
{
    return base_path() . ($path === '' ? '' : '/' . ltrim($path, '/'));
}

/** Ссылка на статический ресурс с версией по времени изменения файла (обход кэша). */
function asset_url(string $path): string
{
    $clean = '/' . ltrim($path, '/');
    $baseDir = isset($_SERVER['SCRIPT_FILENAME']) ? dirname((string)$_SERVER['SCRIPT_FILENAME']) : TB_ROOT;
    $file = $baseDir . $clean;
    if (!is_file($file)) {
        $file = TB_ROOT . $clean;
    }
    $ver = is_file($file) ? (string)filemtime($file) : '1';
    return url($clean) . '?v=' . $ver;
}

/** Полный адрес для ссылки участника. */
function absolute_url(string $path): string
{
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . url($path);
}

function redirect(string $path): never
{
    header('Location: ' . url($path), true, 303);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** CSRF-токен текущей сессии. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Проверка токена формы. Останавливает выполнение при несовпадении. */
function csrf_check(): void
{
    $sent = (string)($_POST['csrf'] ?? '');
    $known = (string)($_SESSION['csrf'] ?? '');
    if ($known === '' || !hash_equals($known, $sent)) {
        http_response_code(419);
        $errorCode = 419;
        $errorTitle = 'Сессия устарела';
        $errorText = 'Страница была открыта слишком долго или cookie отключены. Обновите страницу (Ctrl+F5) и отправьте форму снова.';
        require TB_ROOT . '/app/views/error.php';
        exit;
    }
}

/** JSON-ответ и выход. */
function json_out(array $payload, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Читает JSON-тело запроса. */
function json_in(): array
{
    $raw = file_get_contents('php://input') ?: '';
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/** Обрезает строку до нужной длины с учётом UTF-8. */
function clip(?string $s, int $len): string
{
    $s = trim((string)$s);
    $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
    return mb_substr($s, 0, $len);
}

/** Многострочный текст: сохраняет переносы, убирает мусор. */
function clip_multiline(?string $s, int $len): string
{
    $s = str_replace(["\r\n", "\r"], "\n", (string)$s);
    $s = trim($s);
    return mb_substr($s, 0, $len);
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $value;
}

/** Одноразовый черновик формы в сессии (чтобы не терять ввод после ошибки). */
function flash_draft(string $key, ?array $data = null): ?array
{
    if ($data !== null) {
        $_SESSION['flash_draft'][$key] = $data;
        return null;
    }
    $value = $_SESSION['flash_draft'][$key] ?? null;
    unset($_SESSION['flash_draft'][$key]);
    return is_array($value) ? $value : null;
}

/** Склонение числительных: plural(5, 'вопрос', 'вопроса', 'вопросов'). */
function plural(int $n, string $one, string $few, string $many): string
{
    $n = abs($n) % 100;
    $n1 = $n % 10;
    if ($n > 10 && $n < 20) {
        return $many;
    }
    if ($n1 > 1 && $n1 < 5) {
        return $few;
    }
    if ($n1 === 1) {
        return $one;
    }
    return $many;
}

/** Секунды -> «4 мин 30 с» или «45 с». */
function human_duration(int $seconds): string
{
    if ($seconds <= 0) {
        return 'без ограничения';
    }
    $m = intdiv($seconds, 60);
    $s = $seconds % 60;
    if ($m === 0) {
        return $s . ' с';
    }
    if ($s === 0) {
        return $m . ' ' . plural($m, 'минута', 'минуты', 'минут');
    }
    return $m . ' мин ' . $s . ' с';
}

/** Дата/время из MySQL -> «12 марта, 14:05». */
function human_datetime(?string $mysql): string
{
    if (!$mysql) {
        return '—';
    }
    $ts = strtotime($mysql);
    if ($ts === false) {
        return '—';
    }
    static $months = [1 => 'января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
    return (int)date('j', $ts) . ' ' . $months[(int)date('n', $ts)] . ', ' . date('H:i', $ts);
}

/** Случайная строка для ссылок. */
function random_token(int $bytes = 8): string
{
    return bin2hex(random_bytes($bytes));
}

/** Выборка одного значения или null. */
function array_get(array $a, string $key, mixed $default = null): mixed
{
    return array_key_exists($key, $a) ? $a[$key] : $default;
}