<?php
/**
 * Экран «Начать тест» — до старта отсчёта.
 * Ожидает: $form; опционально $identityFields, $identityValues, $startError.
 */
declare(strict_types=1);

$identityFields = $identityFields ?? form_identity_fields($form);
$identityValues = $identityValues ?? [];
$startError = $startError ?? '';

require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap--narrow" style="padding-block:3rem">
    <p class="eyebrow"><?= e($form['title']) ?></p>
    <h1>Готовы начать?</h1>

    <?php if ($startError !== ''): ?>
        <div class="alert alert--error" role="alert">
            <div><div class="alert__title">Заполните данные</div><?= e($startError) ?></div>
        </div>
    <?php endif; ?>

    <div class="card" style="margin-top:1.5rem">
        <p>Таймер запустится сразу после нажатия кнопки. Сервер запомнит время окончания попытки: перезагрузка страницы не перезапустит отсчёт.</p>
        <?php if ((int)$form['duration_seconds'] > 0): ?>
            <p style="margin:0"><strong>Время на работу:</strong> <?= e(human_duration((int)$form['duration_seconds'])) ?>.</p>
        <?php else: ?>
            <p style="margin:0"><strong>Без ограничения по времени.</strong></p>
        <?php endif; ?>
    </div>

    <form method="post" style="margin-top:1.5rem">
        <?= csrf_field() ?>

        <?php if ($identityFields): ?>
            <div class="card" style="margin-bottom:1.25rem">
                <h2 class="card__title">Данные участника</h2>
                <?php foreach ($identityFields as $fi => $label): ?>
                    <div class="field">
                        <label for="ident-<?= (int)$fi ?>"><?= e($label) ?></label>
                        <input type="text" id="ident-<?= (int)$fi ?>" name="identity[<?= (int)$fi ?>]"
                               value="<?= e($identityValues[$fi] ?? '') ?>" maxlength="120" required>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="btn-row">
            <button class="btn btn--primary" type="submit">Начать тест</button>
            <a class="btn btn--quiet" href="<?= e(url('/f/' . $form['token'])) ?>">Вернуться</a>
        </div>
    </form>
</div>
<?php require TB_ROOT . '/app/views/footer.php'; ?>