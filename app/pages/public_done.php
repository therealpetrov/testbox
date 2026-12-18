<?php
/**
 * Итог для участника (GET /f/{token}/done).
 */

declare(strict_types=1);

$form = form_by_token((string)$token);
if (!$form) {
    http_response_code(404);
    $errorTitle = 'Форма не найдена';
    $errorText = 'Проверьте ссылку: возможно, в ней не хватает символа.';
    require TB_ROOT . '/app/views/error.php';
    exit;
}

$pageTitle = 'Готово — ' . $form['title'];
$pageRobots = 'noindex, nofollow';
$bodyClass = 'page-public';
$isPoll = $form['type'] === 'poll';

if ($isPoll) {
    $sent = poll_already_sent((int)$form['id']);
    require TB_ROOT . '/app/views/poll_done.php';
    exit;
}

$attempt = attempt_for_visitor((int)$form['id']);

if (!$attempt) {
    redirect('/f/' . $form['token']);
}

if ($attempt['status'] === 'expired') {
    require TB_ROOT . '/app/views/test_expired.php';
    exit;
}

if ($attempt['status'] !== 'submitted') {
    redirect('/f/' . $form['token'] . '/take');
}

$questions = load_questions((int)$form['id']);
$breakdown = q_all(
    'SELECT question_id, answer_json, points, is_correct FROM attempt_answers WHERE attempt_id = ?',
    [$attempt['id']]
);
$byQuestion = [];
foreach ($breakdown as $row) {
    $byQuestion[(int)$row['question_id']] = $row;
}

$score = (int)$attempt['score'];
$max = (int)$attempt['max_score'];
$percent = $max > 0 ? (int)round($score / $max * 100) : 0;

require TB_ROOT . '/app/views/test_done.php';