<?php
/**
 * Итог теста для участника.
 * Ожидает: $form, $questions, $byQuestion, $score, $max, $percent, $attempt.
 */
declare(strict_types=1);
$participant = decode_participant_json($attempt['participant_json'] ?? null);
$grade = grade_result($form, $score, $max);
$showAnswers = (int)($form['show_answers'] ?? 0) === 1;
require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap--narrow" style="padding-block:2.5rem">
    <p class="eyebrow"><?= e($form['title']) ?></p>
    <h1>Работа отправлена</h1>

    <div class="result-card">
        <div class="result-card__score">
            <span class="result-card__num"><?= $score ?></span>
            <span class="result-card__of">из <?= $max ?></span>
        </div>
        <div class="result-card__meta">
            <?php if ($participant): ?>
                <p style="margin:0 0 0.25rem"><strong><?= e(implode(' · ', array_values($participant))) ?></strong></p>
            <?php endif; ?>
            <p style="margin:0 0 0.25rem">
                <strong><?= $percent ?>%</strong> от максимального балла
                <?php if ($grade): ?>
                    · <span class="badge badge--<?= e($grade['tone']) ?>"><?= e($grade['label']) ?></span>
                <?php endif; ?>
            </p>
            <p class="muted" style="margin:0">Отправлено: <?= e(human_datetime($attempt['submitted_at'])) ?></p>
        </div>
    </div>

    <h2 style="margin-top:2rem">Разбор по вопросам</h2>
    <ul class="breakdown">
        <?php foreach ($questions as $i => $q):
            $row = $byQuestion[(int)$q['id']] ?? null;
            $got = $row ? (int)$row['points'] : 0;
            $mark = $got > 0 ? 'Верно' : 'Не зачтено';
            $decoded = ($showAnswers && $row) ? json_decode((string)($row['answer_json'] ?? ''), true) : null;
            ?>
            <li class="breakdown__item <?= $got > 0 ? 'is-correct' : 'is-wrong' ?>">
                <div class="breakdown__top">
                    <span class="breakdown__num">Вопрос <?= $i + 1 ?></span>
                    <span class="breakdown__mark"><?= $mark ?></span>
                </div>
                <p class="breakdown__body"><?= e($q['body']) ?></p>
                <?php if ($showAnswers):
                    $img = valid_question_image_path($q['image_path'] ?? null);
                    if ($img): ?>
                        <div class="q-block__media">
                            <img class="q-block__img q-block__img--sm" src="<?= e(url($img)) ?>" alt="Иллюстрация к вопросу" loading="lazy">
                        </div>
                    <?php endif; ?>
                    <p class="breakdown__detail"><strong>Ваш ответ:</strong> <?= e(format_participant_answer($q, $decoded)) ?></p>
                    <p class="breakdown__detail"><strong>Правильный ответ:</strong> <?= e(format_correct_answer($q)) ?></p>
                <?php endif; ?>
                <p class="breakdown__points"><?= $got ?> из <?= (int)$q['points'] ?> <?= plural((int)$q['points'], 'балл', 'балла', 'баллов') ?></p>
            </li>
        <?php endforeach; ?>
    </ul>

    <p class="hint">
        <?= $showAnswers
            ? 'Правильные ответы показаны по настройке автора теста.'
            : 'Правильные ответы не показываются: ключи остаются на сервере.' ?>
    </p>

    <div class="btn-row" style="margin-top:2rem">
        <a class="btn" href="<?= e(url('/')) ?>">Что такое testbox</a>
    </div>
</div>
<?php require TB_ROOT . '/app/views/footer.php'; ?>