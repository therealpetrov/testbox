<?php
/**
 * Загрузка изображения для вопроса (POST /forms/{id}/upload).
 */

declare(strict_types=1);

$user = current_user();
if (!$user) {
    json_out(['ok' => false, 'error' => 'Сессия истекла. Обновите страницу и войдите снова.'], 401);
}

$form = form_for_author((int)$formId, (int)$user['id']);
if (!$form) {
    json_out(['ok' => false, 'error' => 'Форма не найдена.'], 404);
}
if ((int)$form['locked'] === 1) {
    json_out(['ok' => false, 'error' => 'Структура формы закреплена — нельзя менять фото в вопросах.'], 409);
}

$sentCsrf = (string)($_POST['csrf'] ?? '');
$knownCsrf = (string)($_SESSION['csrf'] ?? '');
if ($knownCsrf === '' || !hash_equals($knownCsrf, $sentCsrf)) {
    json_out(['ok' => false, 'error' => 'Сессия устарела. Обновите страницу (Ctrl+F5) и попробуйте снова.'], 419);
}

$file = $_FILES['image'] ?? null;
if (!is_array($file) || !isset($file['error'])) {
    json_out(['ok' => false, 'error' => 'Файл не получен.'], 400);
}
if ((int)$file['error'] !== UPLOAD_ERR_OK) {
    $msg = match ((int)$file['error']) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Файл слишком большой для сервера.',
        UPLOAD_ERR_NO_FILE => 'Файл не выбран.',
        default => 'Ошибка загрузки файла (код ' . (int)$file['error'] . ').',
    };
    json_out(['ok' => false, 'error' => $msg], 422);
}

$maxBytes = 4 * 1024 * 1024;
if ((int)($file['size'] ?? 0) <= 0 || (int)$file['size'] > $maxBytes) {
    json_out(['ok' => false, 'error' => 'Размер фото не должен превышать 4 МБ.'], 422);
}

$tmp = (string)($file['tmp_name'] ?? '');
if ($tmp === '' || !is_uploaded_file($tmp)) {
    json_out(['ok' => false, 'error' => 'Некорректная загрузка файла.'], 400);
}

$mime = '';
if (function_exists('finfo_open')) {
    $fi = finfo_open(FILEINFO_MIME_TYPE);
    if ($fi) {
        $mime = (string)finfo_file($fi, $tmp);
        finfo_close($fi);
    }
}
if ($mime === '' && function_exists('getimagesize')) {
    $info = @getimagesize($tmp);
    $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
}

$extMap = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif',
];
if (!isset($extMap[$mime])) {
    json_out(['ok' => false, 'error' => 'Поддерживаются только JPG, PNG, WebP и GIF.'], 422);
}
if (function_exists('getimagesize') && @getimagesize($tmp) === false) {
    json_out(['ok' => false, 'error' => 'Файл не является корректным изображением.'], 422);
}

$webRoot = isset($_SERVER['SCRIPT_FILENAME'])
    ? dirname((string)$_SERVER['SCRIPT_FILENAME'])
    : TB_ROOT;
$uploadDir = $webRoot . '/uploads';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}
if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
    json_out([
        'ok'    => false,
        'error' => 'Папка uploads недоступна для записи. Создайте папку htdocs/uploads на хостинге и дайте права 755 или 777.',
    ], 500);
}

$name = bin2hex(random_bytes(12)) . '.' . $extMap[$mime];
$dest = $uploadDir . '/' . $name;
if (!move_uploaded_file($tmp, $dest)) {
    json_out(['ok' => false, 'error' => 'Не удалось сохранить файл на сервере.'], 500);
}

$relPath = '/uploads/' . $name;
json_out([
    'ok'   => true,
    'path' => $relPath,
    'url'  => url($relPath),
]);
