<?php
/**
 * Страница приветствия перед началом (GET /f/{token}).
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

$questions = load_questions((int)$form['id']);
$isPoll = $form['type'] === 'poll';
$maxScore = form_max_score($questions);
$status = $form['status'];
$identityFields = form_identity_fields($form);

// Уже была попытка в этом браузере?
$existing = attempt_for_visitor((int)$form['id']);

$pageTitle = $form['title'] . ' — testbox';
$pageDescription = trim((string)$form['description']) !== ''
    ? clip($form['description'], 160)
    : (($isPoll ? 'Опрос' : 'Онлайн-тест') . ' в testbox — откройте ссылку, чтобы принять участие.');
$pageRobots = 'noindex, nofollow';
$bodyClass = 'page-public';

require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap--narrow public-head">
    <p class="eyebrow"><?= $isPoll ? 'Опрос' : 'Тест' ?></p>
    <h1><?= e($form['title']) ?></h1>

    <?php if (trim((string)$form['description']) !== ''): ?>
        <p class="public-head__desc"><?= nl2br(e($form['description'])) ?></p>
    <?php endif; ?>

    <ul class="facts">
        <li><span class="facts__k">Вопросов</span><span class="facts__v"><?= count($questions) ?></span></li>
        <?php if (!$isPoll): ?>
            <li><span class="facts__k">Максимальный балл</span><span class="facts__v"><?= $maxScore ?></span></li>
            <li><span class="facts__k">Время</span><span class="facts__v"><?= e(human_duration((int)$form['duration_seconds'])) ?></span></li>
        <?php endif; ?>
        <li><span class="facts__k">Участие</span><span class="facts__v"><?= $identityFields ? e(implode(', ', $identityFields)) : 'Анонимно' ?></span></li>
    </ul>

    <?php if ($status === 'draft'): ?>
        <div class="alert alert--warn" role="status">
            <div>
                <div class="alert__title">Форма ещё не опубликована</div>
                Автор видит её как черновик. Отправьте ссылку после публикации.
            </div>
        </div>
    <?php elseif ($status === 'closed'): ?>
        <div class="alert alert--warn" role="status">
            <div>
                <div class="alert__title">Приём ответов закрыт</div>
                Форма больше не принимает ответы. Если вы уже отвечали, результат остался у автора.
            </div>
        </div>
    <?php elseif ($existing && $existing['status'] === 'submitted' && !$isPoll): ?>
        <div class="alert alert--ok" role="status">
            <div>
                <div class="alert__title">Вы уже прошли этот тест</div>
                Результат: <?= (int)$existing['score'] ?> из <?= (int)$existing['max_score'] ?>.
                Повторное прохождение в этом браузере недоступно.
            </div>
        </div>
        <div class="btn-row" style="margin-top:1.5rem">
            <a class="btn" href="<?= e(url('/f/' . $form['token'] . '/done')) ?>">Посмотреть результат</a>
        </div>
    <?php else: ?>
        <div class="start-panel">
            <?php if (!$isPoll && (int)$form['duration_seconds'] > 0): ?>
                <h2>Отсчёт начнётся сразу</h2>
                <p>После нажатия «Начать тест» сервер зафиксирует время окончания попытки. Обновление страницы отсчёт не перезапустит и не добавит времени.</p>
            <?php else: ?>
                <h2>Можно приступать</h2>
                <p><?= $isPoll ? 'Ответьте на вопросы и отправьте форму. Автор увидит только сводку голосов.' : 'Ответьте на вопросы и отправьте работу — баллы посчитает сервер.' ?></p>
            <?php endif; ?>

            <?php if ($existing && $existing['status'] === 'active'): ?>
                <div class="alert alert--warn" role="status">
                    <div>
                        <div class="alert__title">Попытка уже начата</div>
                        Продолжите её — таймер идёт с момента первого нажатия.
                    </div>
                </div>
            <?php endif; ?>

            <div class="btn-row" style="margin-top:1.25rem">
                <a class="btn btn--primary" href="<?= e(url('/f/' . $form['token'] . '/take')) ?>">
                    <?= $existing && $existing['status'] === 'active' ? 'Продолжить' : ($isPoll ? 'Начать опрос' : 'Начать тест') ?>
                </a>
            </div>

            <?php if ($isPoll): ?>
                <p class="hint">Регистрация не нужна. Одна отправка от одного браузера.</p>
            <?php else: ?>
                <p class="hint">Регистрация не нужна. Одна попытка от одного браузера.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<?php require TB_ROOT . '/app/views/footer.php'; ?>