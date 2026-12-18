<?php
/**
 * Страница настройки: показывается, если конфиг или база недоступны.
 */
declare(strict_types=1);

$reason = 'Нет соединения с базой данных.';
if (isset($e) && $e instanceof Throwable) {
    $reason = 'Нет соединения с базой данных.';
}
?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>testbox — остался один шаг</title>
<style>
    body { margin:0; background:#f4f1ea; color:#1f1c1a; font:16px/1.6 "Segoe UI", system-ui, sans-serif; }
    .box { max-width: 44rem; margin: 4rem auto; padding: 0 1.5rem; }
    h1 { font-size: 1.75rem; letter-spacing:-0.02em; margin:0 0 1rem; }
    code { background:#fffdf8; border:1px solid #ddd6c8; border-radius:6px; padding:0.1rem 0.35rem; font-size:0.9em; }
    ol { padding-left:1.2rem; }
    li { margin-bottom:0.6rem; }
    .hint { color:#7a706b; font-size:0.9rem; border-top:1px solid #ddd6c8; padding-top:1rem; margin-top:2rem; }
</style>
</head>
<body>
<div class="box">
    <h1>Остался один шаг</h1>
    <p><?= htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') ?> Похоже, приложение ещё не подключено к базе.</p>

    <ol>
        <li>Скопируйте <code>config.php.example</code> в <code>config.php</code>.</li>
        <li>Укажите хост, имя базы, логин и пароль из панели хостинга: на InfinityFree это раздел <em>MySQL Databases</em>.</li>
        <li>Откройте phpMyAdmin, выберите свою базу и импортируйте <code>schema.sql</code>.</li>
        <li>Обновите эту страницу.</li>
    </ol>

    <p class="hint">Папка <code>data/sessions</code> должна быть доступна для записи — на InfinityFree помогут права 755 или 777.</p>
</div>
</body>
</html>