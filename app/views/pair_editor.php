<?php
/**
 * Строка левой части пары сопоставления.
 * Ожидает: $pre, $pi, $pair (null для нового), $rightOptions, $correctKey, $locked.
 *
 * Значение select — индекс правой колонки, а не её id:
 * у новых строк id ещё нет, а индекс есть всегда.
 */

declare(strict_types=1);

$pairId = $pair ? (int)$pair['id'] : 0;
$leftBody = $pair['left_body'] ?? '';
$correctKey = $correctKey ?? '';
$namePair = $pre . '[pairs][' . $pi . ']';
?>
<div class="pair-row">
    <input type="hidden" name="<?= e($namePair) ?>[id]" value="<?= $pairId ?>">

    <input type="text" class="opt-row__input" name="<?= e($namePair) ?>[left_body]" value="<?= e($leftBody) ?>"
           maxlength="190" placeholder="HTML" aria-label="Левая часть пары" <?= $locked ? 'readonly' : '' ?>>

    <?php if ($locked): ?>
        <input type="hidden" name="<?= e($namePair) ?>[correct]" value="<?= (int)$correctKey ?>">
        <span class="pair-row__static"><?= e($rightOptions[$correctKey]['body'] ?? 'значение удалено') ?></span>
    <?php else: ?>
        <select name="<?= e($namePair) ?>[correct]" aria-label="Верное значение">
            <option value="">— выберите значение —</option>
            <?php foreach ($rightOptions as $ri => $right): ?>
                <option value="<?= e((string)$ri) ?>" <?= ($correctKey !== '' && (int)$ri === (int)$correctKey) ? 'selected' : '' ?>>
                    <?= e($right['body']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn--quiet btn--sm" type="button" data-remove-row>Удалить</button>
    <?php endif; ?>
</div>
