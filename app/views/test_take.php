<?php
/**
 * Форма теста для участника.
 * Ожидает: $form, $questions, $public, $attempt, $remaining.
 */
declare(strict_types=1);
require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap--form" style="padding-block:2rem">
    <div class="take-head">
        <div>
            <p class="eyebrow"><?= e($form['title']) ?></p>
            <h1>Прохождение</h1>
        </div>
        <?php if ((int)$form['duration_seconds'] > 0): ?>
        <div class="timer" id="timer" role="timer" aria-live="off"
             data-seconds="<?= (int)$remaining ?>" data-ends="<?= e($attempt['ends_at']) ?>"
             data-ends-ts="<?= e((string)strtotime($attempt['ends_at'])) ?>">
            <span class="timer__label">Осталось</span>
            <span class="timer__value" id="timer-value">—:—</span>
        </div>
        <?php endif; ?>
    </div>

    <div class="alert alert--error" id="form-error" role="alert" hidden>
        <div><div class="alert__title">Ответ не принят</div><span id="form-error-text"></span></div>
    </div>

    <div class="alert alert--warn" id="expired-panel" role="alert" hidden>
        <div>
            <div class="alert__title">Время вышло</div>
            Отправка больше не принимается. Обновите страницу, чтобы увидеть итог.
        </div>
    </div>

    <form id="test-form" class="take" data-submit="<?= e(url('/f/' . $form['token'] . '/submit')) ?>">
        <?php foreach ($public as $i => $q): ?>
            <section class="q-block" data-question-id="<?= (int)$q['id'] ?>" data-kind="<?= e($q['kind']) ?>">
                <header class="q-block__head">
                    <span class="q-block__num">Вопрос <?= $i + 1 ?></span>
                    <span class="q-block__points"><?= (int)$q['points'] ?> <?= plural((int)$q['points'], 'балл', 'балла', 'баллов') ?></span>
                </header>
                <h2 class="q-block__body"><?= e($q['body']) ?></h2>
                <?php if (!empty($q['image_path'])): ?>
                    <div class="q-block__media">
                        <img class="q-block__img" src="<?= e(url($q['image_path'])) ?>" alt="Иллюстрация к вопросу" loading="lazy">
                    </div>
                <?php endif; ?>

                <?php if ($q['kind'] === 'single'): ?>
                    <div class="choices" role="radiogroup" aria-label="<?= e($q['body']) ?>">
                        <?php foreach ($q['options'] as $o): ?>
                            <label class="choice">
                                <input type="radio" name="q<?= (int)$q['id'] ?>" value="<?= (int)$o['id'] ?>">
                                <span class="choice__mark" aria-hidden="true"></span>
                                <span class="choice__text"><?= e($o['body']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($q['kind'] === 'multi'): ?>
                    <p class="hint" style="margin-top:0;margin-bottom:0.6rem">Можно выбрать несколько вариантов.</p>
                    <div class="choices" role="group" aria-label="<?= e($q['body']) ?>">
                        <?php foreach ($q['options'] as $o): ?>
                            <label class="choice choice--check">
                                <input type="checkbox" name="q<?= (int)$q['id'] ?>[]" value="<?= (int)$o['id'] ?>">
                                <span class="choice__mark choice__mark--check" aria-hidden="true"></span>
                                <span class="choice__text"><?= e($o['body']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($q['kind'] === 'short'): ?>
                    <div class="field" style="margin-bottom:0">
                        <label class="visually-hidden" for="short-<?= (int)$q['id'] ?>">Ваш ответ</label>
                        <input type="text" id="short-<?= (int)$q['id'] ?>" class="short-answer-input" maxlength="190" placeholder="Введите ответ">
                    </div>
                <?php endif; ?>

                <?php if ($q['kind'] === 'order'): ?>
                    <p class="hint" id="hint-<?= (int)$q['id'] ?>">Перетащите шаги или используйте кнопки «выше» и «ниже». Первый шаг — самый первый по времени.</p>
                    <ol class="order-list" data-order aria-describedby="hint-<?= (int)$q['id'] ?>">
                        <?php foreach ($q['items'] as $item): ?>
                            <li class="order-item" draggable="true" data-id="<?= (int)$item['id'] ?>">
                                <span class="order-item__num" aria-hidden="true"></span>
                                <span class="order-item__grip" aria-hidden="true">⠿</span>
                                <span class="order-item__text"><?= e($item['body']) ?></span>
                                <span class="order-item__controls">
                                    <button type="button" class="btn btn--quiet btn--sm" data-move="up">Выше</button>
                                    <button type="button" class="btn btn--quiet btn--sm" data-move="down">Ниже</button>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>

                <?php if ($q['kind'] === 'match'): ?>
                    <p class="hint" id="hint-<?= (int)$q['id'] ?>">Выберите значение для каждой левой части.</p>
                    <ul class="match-list" data-match aria-describedby="hint-<?= (int)$q['id'] ?>">
                        <?php foreach ($q['left'] as $left): ?>
                            <li class="match-row">
                                <span class="match-row__left"><?= e($left['body']) ?></span>
                                <label class="visually-hidden" for="m<?= (int)$q['id'] ?>-<?= (int)$left['id'] ?>">Значение для «<?= e($left['body']) ?>»</label>
                                <select class="match-row__select" id="m<?= (int)$q['id'] ?>-<?= (int)$left['id'] ?>"
                                        data-left-id="<?= (int)$left['id'] ?>">
                                    <option value="">— выберите —</option>
                                    <?php foreach ($q['right'] as $right): ?>
                                        <option value="<?= (int)$right['id'] ?>"><?= e($right['body']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>

        <div class="take-foot">
            <button class="btn btn--primary" type="submit" id="submit-btn">Отправить ответы</button>
            <p class="hint" style="margin:0">Проверит сервер. Ключи не передаются в браузер, поэтому правильные ответы не видны.</p>
        </div>
    </form>
</div>
<?php require TB_ROOT . '/app/views/footer.php'; ?>