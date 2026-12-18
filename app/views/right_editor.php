<?php
/**
 * Правая часть пары сопоставления (значение).
 * Ожидает: $pre, $ri, $right, $locked.
 */

declare(strict_types=1);

$rightId = $right ? (int)$right['id'] : 0;
$rightBody = $right['body'] ?? '';
$nameRight = $pre . '[rights][' . $ri . ']';
?>
<div class="opt-row opt-row--plain">
    <input type="hidden" name="<?= e($nameRight) ?>[id]" value="<?= $rightId ?>">
    <input type="text" class="opt-row__input" name="<?= e($nameRight) ?>[body]" value="<?= e($rightBody) ?>"
           maxlength="190" placeholder="Значение, например «Отвечает за оформление»"
           aria-label="Значение правой колонки" <?= $locked ? 'readonly' : '' ?>>
    <?php if (!$locked): ?>
        <button class="btn btn--quiet btn--sm" type="button" data-remove-row>Удалить</button>
    <?php endif; ?>
</div>