<?php
/**
 * Создание новой формы (POST /forms/new).
 */

declare(strict_types=1);

$user = require_user();

$title = clip($_POST['title'] ?? '', 190);
$type = ($_POST['type'] ?? 'test') === 'poll' ? 'poll' : 'test';

if ($title === '') {
    flash('error', 'У формы должно быть название.');
    redirect('/dashboard');
}

q(
    'INSERT INTO forms (user_id, title, description, type, status, duration_seconds, token, locked, created_at, updated_at)
     VALUES (?, ?, ?, ?, "draft", ?, ?, 0, ?, ?)',
    [
        $user['id'],
        $title,
        '',
        $type,
        $type === 'poll' ? 0 : 600,
        random_token(8),
        now(),
        now(),
    ]
);

$formId = (int)db()->lastInsertId();
flash('ok', 'Форма создана. Добавьте вопросы и опубликуйте её.');
redirect('/forms/' . $formId);