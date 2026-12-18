<?php
/**
 * Результаты: для теста — попытки и разбор, для опроса — сводка голосов.
 */

declare(strict_types=1);

$user = require_user();
$form = form_for_author((int)$formId, (int)$user['id']);
if (!$form) {
    http_response_code(404);
    $errorTitle = 'Форма не найдена';
    $errorText = 'Возможно, форма удалена или принадлежит другому автору.';
    require TB_ROOT . '/app/views/error.php';
    exit;
}

$isPoll = $form['type'] === 'poll';
$questions = load_questions((int)$form['id']);
$pageTitle = ($isPoll ? 'Сводка' : 'Результаты') . ' — ' . $form['title'];
$pageRobots = 'noindex, nofollow';
$ok = flash('ok');

require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap" style="padding-block:2rem">
    <nav class="crumbs" aria-label="Хлебные крошки">
        <a href="<?= e(url('/dashboard')) ?>">Мои формы</a>
        <span aria-hidden="true">/</span>
        <a href="<?= e(url('/forms/' . $form['id'])) ?>"><?= e($form['title']) ?></a>
        <span aria-hidden="true">/</span>
        <span><?= $isPoll ? 'Сводка' : 'Результаты' ?></span>
    </nav>

    <?php if ($ok): ?>
        <div class="alert alert--ok" role="status"><?= e($ok) ?></div>
    <?php endif; ?>

    <div class="section__head" style="margin-top:1rem">
        <div>
            <h1 style="margin-bottom:0.25rem"><?= $isPoll ? 'Сводка опроса' : 'Результаты теста' ?></h1>
            <p class="muted" style="margin:0"><?= e($form['title']) ?> · <?= e(status_label($form['status'])) ?></p>
        </div>
        <div class="btn-row">
            <a class="btn btn--sm" href="<?= e(url('/forms/' . $form['id'] . '/export')) ?>">Скачать CSV</a>
            <a class="btn btn--sm" href="<?= e(url('/forms/' . $form['id'])) ?>">Редактировать форму</a>
        </div>
    </div>

    <?php if ($isPoll): ?>
        <?php require TB_ROOT . '/app/views/results_poll.php'; ?>
    <?php else: ?>
        <?php require TB_ROOT . '/app/views/results_test.php'; ?>
    <?php endif; ?>
</div>
<?php require TB_ROOT . '/app/views/footer.php'; ?>