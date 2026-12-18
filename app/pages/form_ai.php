<?php
/**
 * Генерация вопросов из текста через Groq AI (POST /forms/{id}/ai).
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
    json_out(['ok' => false, 'error' => 'Структура формы закреплена — нельзя добавлять новые вопросы.'], 409);
}

$payload = json_in();
$sentCsrf = (string)($payload['csrf'] ?? '');
$knownCsrf = (string)($_SESSION['csrf'] ?? '');
if ($knownCsrf === '' || !hash_equals($knownCsrf, $sentCsrf)) {
    json_out(['ok' => false, 'error' => 'Сессия устарела. Обновите страницу (Ctrl+F5) и попробуйте снова.'], 419);
}

if (!throttle('ai_gen', 12, 300)) {
    json_out(['ok' => false, 'error' => 'Слишком много запросов к ИИ подряд. Подождите пару минут.'], 429);
}

$text = (string)($payload['text'] ?? '');
$count = (int)($payload['count'] ?? 5);
$kinds = is_array($payload['kinds'] ?? null) ? $payload['kinds'] : [];
$formType = (($payload['type'] ?? $form['type']) === 'poll') ? 'poll' : 'test';

$result = ai_generate_questions($text, $formType, $count, $kinds);
if (!$result['ok']) {
    json_out(['ok' => false, 'error' => $result['error']], 422);
}

json_out(['ok' => true, 'questions' => $result['questions']]);
