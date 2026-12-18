<?php
/**
 * Прохождение теста или опроса (GET /f/{token}/take).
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

$isPoll = $form['type'] === 'poll';
$questions = load_questions((int)$form['id']);

$pageTitle = $form['title'] . ' — testbox';
$pageRobots = 'noindex, nofollow';
$bodyClass = 'page-public';

// --- Опрос: одна отправка от браузера --------------------------------
if ($isPoll) {
    if ($form['status'] !== 'published') {
        $errorTitle = $form['status'] === 'closed' ? 'Приём ответов закрыт' : 'Форма ещё не опубликована';
        $errorText = $form['status'] === 'closed'
            ? 'Форма больше не принимает ответы.'
            : 'Отправьте ссылку после публикации формы.';
        require TB_ROOT . '/app/views/error.php';
        exit;
    }
    if (poll_already_sent((int)$form['id'])) {
        redirect('/f/' . $form['token'] . '/done');
    }

    $seed = (int)($_SESSION['poll_seed'][(int)$form['id']] ?? 0);
    if ($seed === 0) {
        $seed = random_int(1, 1 << 20);
        $_SESSION['poll_seed'][(int)$form['id']] = $seed;
    }

    $identityFields = form_identity_fields($form);
    $public = public_questions($questions, $seed);
    require TB_ROOT . '/app/views/poll_take.php';
    exit;
}

// --- Тест: серверная попытка -----------------------------------------
$existing = attempt_for_visitor((int)$form['id']);
if ($existing && $existing['status'] === 'submitted') {
    redirect('/f/' . $form['token'] . '/done');
}

if ($form['status'] === 'closed' || $form['status'] === 'draft') {
    $errorTitle = $form['status'] === 'closed' ? 'Приём ответов закрыт' : 'Форма ещё не опубликована';
    $errorText = $form['status'] === 'closed'
        ? 'Форма больше не принимает ответы. Если вы уже отвечали, результат сохранился.'
        : 'Отправьте ссылку участникам после публикации формы.';
    require TB_ROOT . '/app/views/error.php';
    exit;
}

if (!$existing) {
    $identityFields = form_identity_fields($form);
    $identityValues = [];
    $startError = '';

    if (is_post()) {
        csrf_check();
        $participant = [];
        $rawIdentity = is_array($_POST['identity'] ?? null) ? $_POST['identity'] : [];
        foreach ($identityFields as $fi => $label) {
            $val = clip((string)($rawIdentity[$fi] ?? ''), 120);
            $identityValues[$fi] = $val;
            if ($val === '' && $startError === '') {
                $startError = 'Заполните поле «' . $label . '», чтобы начать тест.';
            }
            $participant[$label] = $val;
        }
        if ($startError === '') {
            $existing = start_attempt($form, $participant);
            redirect('/f/' . $form['token'] . '/take');
        }
    }
    // Попытка стартует по нажатию кнопки, а не при открытии страницы.
    $pageTitle = 'Начать — ' . $form['title'];
    require TB_ROOT . '/app/views/test_start.php';
    exit;
}

if ($existing['status'] === 'expired' || attempt_remaining($existing) <= 0) {
    if ($existing['status'] !== 'expired') {
        q("UPDATE attempts SET status = 'expired' WHERE id = ?", [$existing['id']]);
    }
    $attempt = $existing;
    $attempt['status'] = 'expired';
    require TB_ROOT . '/app/views/test_expired.php';
    exit;
}

$attempt = $existing;
$remaining = attempt_remaining($attempt);
// Зерно перемешивания привязано к попытке: перезагрузка не меняет порядок.
$seed = hexdec(substr($attempt['web_token'], 0, 8));
$public = public_questions($questions, (int)$seed, (int)($form['shuffle_questions'] ?? 0) === 1);

require TB_ROOT . '/app/views/test_take.php';