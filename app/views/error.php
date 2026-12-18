<?php
/**
 * Страница ошибки. Ожидает $errorTitle, $errorText, опционально $errorCode.
 */

declare(strict_types=1);

$code = $errorCode ?? (http_response_code() ?: 500);
$pageTitle = ($errorTitle ?? 'Ошибка') . ' — testbox';
$pageRobots = 'noindex, nofollow';
$bodyClass = 'page-error';

require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap--narrow" style="padding-block:3.5rem">
    <p class="eyebrow">Ошибка <?= e((string)$code) ?></p>
    <h1><?= e($errorTitle ?? 'Что-то пошло не так') ?></h1>
    <p style="color:var(--ink-2)"><?= e($errorText ?? 'Попробуйте вернуться на главную и повторить действие.') ?></p>
    <div class="btn-row" style="margin-top:1.5rem">
        <a class="btn btn--primary" href="<?= e(url('/')) ?>">На главную</a>
        <?php $u = current_user(); if ($u): ?>
            <a class="btn" href="<?= e(url('/dashboard')) ?>">Мои формы</a>
        <?php endif; ?>
    </div>
</div>
<?php require TB_ROOT . '/app/views/footer.php'; ?>