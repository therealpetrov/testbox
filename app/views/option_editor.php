<?php
/**
 * Строка варианта ответа (single/multi), шага (order) или допустимого ответа (short).
 * Ожидает: $pre, $qi, $oi, $opt (null для нового), $isOrder (или $optMode), $locked.
 */

declare(strict_types=1);

$optId = $opt ? (int)$opt['id'] : 0;
$optBody = $opt['body'] ?? '';
$isCorrect = $opt ? (int)$opt['is_correct'] === 1 : false;
$nameOpt = $pre . '[options][' . $oi . ']';
$optMode = $optMode ?? (($isOrder ?? false) ? 'order' : 'single');
$isPlain = $optMode === 'short';
?>
<div class="opt-row <?= $isPlain ? 'opt-row--plain' : '' ?>">
    <?php if ($optMode === 'order'): ?>
        <span class="opt-row__num" aria-hidden="true" data-order-num><?= is_numeric($oi) ? (int)$oi + 1 : '' ?></span>
    <?php elseif ($optMode === 'multi'): ?>
        <label class="opt-row__radio">
            <input type="checkbox" name="<?= e($pre) ?>[correct_multi][]" value="<?= e((string)$oi) ?>"
                   <?= $isCorrect ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>
                   aria-label="Правильный вариант <?= e((string)$oi) ?>">
        </label>
    <?php elseif ($optMode === 'single'): ?>
        <label class="opt-row__radio">
            <input type="radio" name="<?= e($pre) ?>[correct]" value="<?= e((string)$oi) ?>"
                   <?= $isCorrect ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>
                   aria-label="Правильный вариант <?= e((string)$oi) ?>">
        </label>
    <?php endif; ?>

    <input type="hidden" name="<?= e($nameOpt) ?>[id]" value="<?= $optId ?>">
    <input type="text" class="opt-row__input" name="<?= e($nameOpt) ?>[body]" value="<?= e($optBody) ?>"
           maxlength="190" placeholder="<?= $optMode === 'order' ? 'Шаг' : ($optMode === 'short' ? 'Допустимый ответ (регистр не важен)' : 'Вариант ответа') ?>"
           aria-label="<?= $optMode === 'order' ? 'Шаг' : ($optMode === 'short' ? 'Допустимый ответ' : 'Вариант ответа') ?>" <?= $locked ? 'readonly' : '' ?>>

    <?php if (!$locked): ?>
        <button class="btn btn--quiet btn--sm" type="button" data-remove-row>Удалить</button>
    <?php endif; ?>
</div>
