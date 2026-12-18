<?php
/**
 * Форма опроса для участника.
 * Ожидает: $form, $public.
 */
declare(strict_types=1);
$identityFields = $identityFields ?? form_identity_fields($form);
require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap--narrow" style="padding-block:2.5rem">
    <p class="eyebrow">Опрос</p>
    <h1><?= e($form['title']) ?></h1>
    <?php if (trim((string)$form['description']) !== ''): ?>
        <p class="muted"><?= nl2br(e($form['description'])) ?></p>
    <?php endif; ?>

    <div class="alert alert--error" id="form-error" role="alert" hidden>
        <div><div class="alert__title">Ответ не принят</div><span id="form-error-text"></span></div>
    </div>

    <form id="poll-form" class="take" data-submit="<?= e(url('/f/' . $form['token'] . '/submit')) ?>" style="margin-top:1.5rem">
        <?php if ($identityFields): ?>
            <section class="card" data-identity-block>
                <h2 class="card__title">Данные участника</h2>
                <?php foreach ($identityFields as $fi => $label): ?>
                    <div class="field">
                        <label for="poll-ident-<?= (int)$fi ?>"><?= e($label) ?></label>
                        <input type="text" id="poll-ident-<?= (int)$fi ?>" name="identity[<?= (int)$fi ?>]"
                               data-identity-input data-identity-index="<?= (int)$fi ?>" maxlength="120" required>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
        <?php foreach ($public as $i => $q): ?>
            <section class="q-block" data-question-id="<?= (int)$q['id'] ?>" data-kind="single">
                <header class="q-block__head">
                    <span class="q-block__num">Вопрос <?= $i + 1 ?></span>
                </header>
                <h2 class="q-block__body"><?= e($q['body']) ?></h2>
                <?php if (!empty($q['image_path'])): ?>
                    <div class="q-block__media">
                        <img class="q-block__img" src="<?= e(url($q['image_path'])) ?>" alt="Иллюстрация к вопросу" loading="lazy">
                    </div>
                <?php endif; ?>
                <div class="choices" role="radiogroup" aria-label="<?= e($q['body']) ?>">
                    <?php foreach ($q['options'] as $o): ?>
                        <label class="choice">
                            <input type="radio" name="q<?= (int)$q['id'] ?>" value="<?= (int)$o['id'] ?>">
                            <span class="choice__mark" aria-hidden="true"></span>
                            <span class="choice__text"><?= e($o['body']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>

        <div class="take-foot">
            <button class="btn btn--primary" type="submit" id="submit-btn">Отправить ответы</button>
            <p class="hint" style="margin:0">После отправки изменить ответ нельзя. Одна отправка от одного браузера.</p>
        </div>
    </form>
</div>
<?php require TB_ROOT . '/app/views/footer.php'; ?>