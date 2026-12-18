<?php
/**
 * Попытка истекла.
 * Ожидает: $form, $attempt.
 */
declare(strict_types=1);
require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap--narrow" style="padding-block:3rem">
    <p class="eyebrow"><?= e($form['title']) ?></p>
    <h1>Время вышло</h1>
    <p class="muted">Сервер зафиксировал срок попытки: <?= e(human_datetime($attempt['ends_at'])) ?>. Ответы после этого времени не принимаются — даже если вкладка оставалась открытой.</p>

    <div class="card" style="margin-top:1.5rem">
        <p style="margin:0">Если нужен новый результат, попросите автора открыть приём или создать копию формы.</p>
    </div>

    <div class="btn-row" style="margin-top:1.5rem">
        <a class="btn" href="<?= e(url('/f/' . $form['token'])) ?>">К описанию формы</a>
    </div>
</div>
<?php require TB_ROOT . '/app/views/footer.php'; ?>