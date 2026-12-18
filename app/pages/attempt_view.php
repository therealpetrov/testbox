<?php
/**
 * Детальный разбор одной попытки участника (GET /forms/{id}/attempts/{attemptId}).
 */

declare(strict_types=1);

$user = require_user();
$form = form_for_author((int)$formId, (int)$user['id']);
if (!$form || $form['type'] !== 'test') {
    http_response_code(404);
    $errorTitle = 'Форма не найдена';
    $errorText = 'Возможно, форма удалена или принадлежит другому автору.';
    require TB_ROOT . '/app/views/error.php';
    exit;
}

$attempt = q_one(
    'SELECT * FROM attempts WHERE id = ? AND form_id = ?',
    [(int)$attemptId, (int)$form['id']]
);
if (!$attempt) {
    http_response_code(404);
    $errorTitle = 'Работа не найдена';
    $errorText = 'Возможно, попытка была удалена вместе с формой.';
    require TB_ROOT . '/app/views/error.php';
    exit;
}

$questions = load_questions((int)$form['id']);
$rows = q_all(
    'SELECT question_id, answer_json, is_correct, points FROM attempt_answers WHERE attempt_id = ?',
    [(int)$attempt['id']]
);
$byQuestion = [];
foreach ($rows as $r) {
    $byQuestion[(int)$r['question_id']] = $r;
}

$participant = decode_participant_json($attempt['participant_json'] ?? null);
$score = (int)($attempt['score'] ?? 0);
$max = (int)($attempt['max_score'] ?? form_max_score($questions));
$percent = $max > 0 ? (int)round($score / $max * 100) : 0;
$grade = grade_result($form, $score, $max);

$pageTitle = 'Разбор работы — ' . $form['title'];
$pageRobots = 'noindex, nofollow';
require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap--narrow" style="padding-block:2rem">
    <nav class="crumbs" aria-label="Хлебные крошки">
        <a href="<?= e(url('/dashboard')) ?>">Мои формы</a>
        <span aria-hidden="true">/</span>
        <a href="<?= e(url('/forms/' . $form['id'])) ?>"><?= e($form['title']) ?></a>
        <span aria-hidden="true">/</span>
        <a href="<?= e(url('/forms/' . $form['id'] . '/results')) ?>">Результаты</a>
        <span aria-hidden="true">/</span>
        <span>Работа #<?= (int)$attempt['id'] ?></span>
    </nav>

    <h1>Разбор работы</h1>

    <div class="result-card" style="margin-top:1rem">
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
            <p class="muted" style="margin:0">
                Начата: <?= e(human_datetime($attempt['started_at'])) ?> ·
                Отправлена: <?= e(human_datetime($attempt['submitted_at'])) ?>
            </p>
        </div>
    </div>

    <?php if ($participant): ?>
        <div class="card" style="margin-top:1rem">
            <h2 class="card__title">Данные участника</h2>
            <dl class="kv">
                <?php foreach ($participant as $label => $val): ?>
                    <div class="kv__row">
                        <dt><?= e($label) ?></dt>
                        <dd><?= e($val) ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </div>
    <?php endif; ?>

    <h2 style="margin-top:2rem">Ответы по вопросам</h2>
    <ul class="breakdown">
        <?php foreach ($questions as $i => $q):
            $row = $byQuestion[(int)$q['id']] ?? null;
            $got = $row ? (int)$row['points'] : 0;
            $ok = $row && (int)$row['is_correct'] === 1;
            $decoded = $row ? json_decode((string)$row['answer_json'], true) : null;
            ?>
            <li class="breakdown__item <?= $ok ? 'is-correct' : 'is-wrong' ?>">
                <div class="breakdown__top">
                    <span class="breakdown__num">Вопрос <?= $i + 1 ?> · <?= e(kind_label($q['kind'])) ?></span>
                    <span class="breakdown__mark"><?= $ok ? 'Верно' : 'Неверно' ?></span>
                </div>
                <p class="breakdown__body"><?= e($q['body']) ?></p>
                <?php $img = valid_question_image_path($q['image_path'] ?? null); if ($img): ?>
                    <div class="q-block__media">
                        <img class="q-block__img q-block__img--sm" src="<?= e(url($img)) ?>" alt="Иллюстрация к вопросу" loading="lazy">
                    </div>
                <?php endif; ?>
                <p class="breakdown__detail"><strong>Ответ участника:</strong> <?= e(format_participant_answer($q, $decoded)) ?></p>
                <p class="breakdown__detail"><strong>Верный ответ:</strong> <?= e(format_correct_answer($q)) ?></p>
                <p class="breakdown__points"><?= $got ?> из <?= (int)$q['points'] ?> <?= plural((int)$q['points'], 'балл', 'балла', 'баллов') ?></p>
            </li>
        <?php endforeach; ?>
    </ul>

    <div class="btn-row" style="margin-top:1.5rem">
        <a class="btn" href="<?= e(url('/forms/' . $form['id'] . '/results')) ?>">Назад к результатам</a>
    </div>
</div>
<?php require TB_ROOT . '/app/views/footer.php'; ?>
