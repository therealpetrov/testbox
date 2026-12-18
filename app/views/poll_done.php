<?php
/**
 * Подтверждение отправки опроса.
 * Ожидает: $form, $sent.
 */
declare(strict_types=1);
require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap--narrow" style="padding-block:3rem">
    <p class="eyebrow">Опрос</p>

    <?php if ($sent): ?>
        <h1>Ответ отправлен</h1>
        <p class="muted">Спасибо. Автор увидит ваш голос только в общей сводке — без имён и адресов.</p>
        <div class="card" style="margin-top:1.5rem">
            <p style="margin:0">Повторная отправка из этого браузера заблокирована: сервер не примет второй ответ.</p>
        </div>
    <?php else: ?>
        <h1>Ответ не отправлен</h1>
        <p class="muted">Похоже, этот браузер ещё не отправлял ответы. Если вы их отправили из другого браузера, повторная попытка не увеличит число ответов.</p>
        <div class="btn-row" style="margin-top:1.5rem">
            <a class="btn btn--primary" href="<?= e(url('/f/' . $form['token'] . '/take')) ?>">Перейти к опросу</a>
        </div>
    <?php endif; ?>
</div>
<?php require TB_ROOT . '/app/views/footer.php'; ?>