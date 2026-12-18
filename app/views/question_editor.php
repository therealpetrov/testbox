<?php
/**
 * Редактор одного вопроса.
 * Ожидает: $q (массив или null), $qi (индекс или __QI__), $kind (для нового).
 */

declare(strict_types=1);

$kind = $q['kind'] ?? ($kind ?? 'single');
$qid = $q ? (int)$q['id'] : 0;
$body = $q['body'] ?? '';
$imagePath = valid_question_image_path($q['image_path'] ?? null);
$points = $q ? (int)$q['points'] : 1;
$options = $q['options'] ?? [];
$pairs = $q['pairs'] ?? [];
$pre = 'q[' . $qi . ']';

// Ключ правой части для сохранённой пары: индекс в списке значений
$rightKeyByOptionId = [];
foreach ($options as $oi => $opt) {
    $rightKeyByOptionId[(int)$opt['id']] = $oi;
}
$rightOptions = ($kind === 'match') ? $options : [];
?>
<fieldset class="q-card" data-kind="<?= e($kind) ?>">
    <legend class="visually-hidden">Вопрос <?= e((string)$qi) ?></legend>

    <div class="q-card__head">
        <span class="q-card__kind"><?= e(kind_label($kind)) ?></span>
        <div class="q-card__tools">
            <?php if (!$locked): ?>
                <label class="q-score">
                    <span>Балл</span>
                    <input type="number" name="<?= e($pre) ?>[points]" value="<?= $points ?>" min="0" max="100"
                           <?= $kind === 'single' && ($editType ?? $form['type']) === 'poll' ? 'readonly' : '' ?>>
                </label>
                <button class="btn btn--quiet btn--sm" type="button" data-move-question="up" title="Переместить выше" aria-label="Переместить вопрос выше">↑</button>
                <button class="btn btn--quiet btn--sm" type="button" data-move-question="down" title="Переместить ниже" aria-label="Переместить вопрос ниже">↓</button>
                <button class="btn btn--quiet btn--sm" type="button" data-duplicate-question>Дублировать</button>
                <button class="btn btn--quiet btn--sm" type="button" data-remove-question>Удалить</button>
            <?php endif; ?>
        </div>
    </div>

    <input type="hidden" name="<?= e($pre) ?>[id]" value="<?= $qid ?>">
    <input type="hidden" name="<?= e($pre) ?>[kind]" value="<?= e($kind) ?>">

    <div class="field">
        <label for="qbody-<?= e((string)$qi) ?>">Текст вопроса</label>
        <input type="text" id="qbody-<?= e((string)$qi) ?>" name="<?= e($pre) ?>[body]" value="<?= e($body) ?>"
               maxlength="500" required placeholder="<?= $kind === 'order' ? 'Расставьте шаги по порядку' : ($kind === 'match' ? 'Сопоставьте понятия и назначение' : ($kind === 'short' ? 'Введите краткий ответ (слово или число)' : 'Что произойдёт после сохранения файла?')) ?>"
               <?= $locked ? 'readonly' : '' ?>>
    </div>

    <div class="field q-photo" data-photo-wrap>
        <input type="hidden" name="<?= e($pre) ?>[image_path]" value="<?= e($imagePath ?? '') ?>" data-photo-input>
        <div class="q-photo__preview" data-photo-preview <?= $imagePath ? '' : 'hidden' ?>>
            <img src="<?= $imagePath ? e(url($imagePath)) : '' ?>" alt="Иллюстрация к вопросу" data-photo-img>
        </div>
        <?php if (!$locked): ?>
            <div class="btn-row">
                <label class="btn btn--quiet btn--sm q-photo__btn">
                    <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="visually-hidden" data-photo-file>
                    <span data-photo-btn-label><?= $imagePath ? 'Заменить фото' : '+ Прикрепить фото' ?></span>
                </label>
                <button class="btn btn--quiet btn--sm" type="button" data-photo-remove <?= $imagePath ? '' : 'hidden' ?>>Убрать фото</button>
                <span class="hint" data-photo-status style="margin:0">JPG, PNG, WebP, GIF до 4 МБ</span>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($kind === 'single' || $kind === 'multi'): ?>
        <div class="field">
            <span class="label">Варианты ответа <span class="muted">— <?= $kind === 'multi' ? 'отметьте все правильные' : 'отметьте правильный' ?></span></span>
            <div class="opt-list" data-options>
                <?php foreach ($options as $oi => $opt): ?>
                    <?php $optMode = $kind; $isOrder = false; require TB_ROOT . '/app/views/option_editor.php'; ?>
                <?php endforeach; ?>
            </div>
            <?php if (!$locked): ?>
                <button class="btn btn--quiet btn--sm" type="button" data-add-option>Добавить вариант</button>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($kind === 'short'): ?>
        <div class="field">
            <span class="label">Правильные ответы <span class="muted">— регистр и лишние пробелы не учитываются</span></span>
            <div class="opt-list" data-options>
                <?php foreach ($options as $oi => $opt): ?>
                    <?php $optMode = 'short'; $isOrder = false; require TB_ROOT . '/app/views/option_editor.php'; ?>
                <?php endforeach; ?>
            </div>
            <?php if (!$locked): ?>
                <button class="btn btn--quiet btn--sm" type="button" data-add-option>Добавить вариант ответа</button>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($kind === 'order'): ?>
        <div class="field">
            <span class="label">Элементы в правильном порядке</span>
            <p class="hint" style="margin-top:0;margin-bottom:0.6rem">Участник увидит их перемешанными. Полный балл — если порядок совпадёт целиком.</p>
            <div class="opt-list" data-options>
                <?php foreach ($options as $oi => $opt): ?>
                    <?php $optMode = 'order'; $isOrder = true; require TB_ROOT . '/app/views/option_editor.php'; ?>
                <?php endforeach; ?>
            </div>
            <?php if (!$locked): ?>
                <button class="btn btn--quiet btn--sm" type="button" data-add-option>Добавить шаг</button>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($kind === 'match'): ?>
        <div class="field">
            <span class="label">Правая колонка — значения</span>
            <p class="hint" style="margin-top:0;margin-bottom:0.6rem">Участник увидит их перемешанными и будет подставлять к левой колонке.</p>
            <div class="opt-list" data-rights>
                <?php foreach ($rightOptions as $ri => $right): ?>
                    <?php require TB_ROOT . '/app/views/right_editor.php'; ?>
                <?php endforeach; ?>
            </div>
            <?php if (!$locked): ?>
                <button class="btn btn--quiet btn--sm" type="button" data-add-right>Добавить значение</button>
            <?php endif; ?>
        </div>

        <div class="field">
            <span class="label">Пары: левая часть и верное значение</span>
            <div class="pair-list" data-pairs>
                <?php foreach ($pairs as $pi => $pair): ?>
                    <?php $correctKey = array_key_exists('correct_key', $pair) ? $pair['correct_key'] : ($rightKeyByOptionId[(int)$pair['correct_option_id']] ?? ''); ?>
                    <?php require TB_ROOT . '/app/views/pair_editor.php'; ?>
                <?php endforeach; ?>
            </div>
            <?php if (!$locked): ?>
                <button class="btn btn--quiet btn--sm" type="button" data-add-pair>Добавить пару</button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</fieldset>