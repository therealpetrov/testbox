<?php
/**
 * Кабинет автора: список форм и создание новой.
 */

declare(strict_types=1);

$user = require_user();
$pageTitle = 'Мои формы — testbox';
$pageRobots = 'noindex, nofollow';

$forms = q_all(
    'SELECT f.*, (SELECT COUNT(*) FROM questions q WHERE q.form_id = f.id) AS q_count
     FROM forms f WHERE f.user_id = ? ORDER BY f.updated_at DESC, f.id DESC',
    [$user['id']]
);

// Статистика по каждой форме — одним набором запросов
$stats = [];
if ($forms) {
    $ids = array_map(fn($f) => (int)$f['id'], $forms);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $attempts = q_all(
        "SELECT form_id, COUNT(*) AS cnt, COALESCE(AVG(score), 0) AS avg_score
         FROM attempts WHERE form_id IN ($in) AND status = 'submitted' GROUP BY form_id",
        $ids
    );
    foreach ($attempts as $row) {
        $stats[(int)$row['form_id']]['attempts'] = (int)$row['cnt'];
        $stats[(int)$row['form_id']]['avg'] = (float)$row['avg_score'];
    }
    $polls = q_all(
        "SELECT form_id, COUNT(*) AS cnt FROM poll_responses WHERE form_id IN ($in) GROUP BY form_id",
        $ids
    );
    foreach ($polls as $row) {
        $stats[(int)$row['form_id']]['responses'] = (int)$row['cnt'];
    }
    $scores = q_all(
        "SELECT form_id, COALESCE(SUM(points), 0) AS max_score FROM questions WHERE form_id IN ($in) GROUP BY form_id",
        $ids
    );
    foreach ($scores as $row) {
        $stats[(int)$row['form_id']]['max'] = (int)$row['max_score'];
    }
}

$ok = flash('ok');
$error = flash('error');

require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap" style="padding-block:2.5rem">
    <?php if ($ok): ?>
        <div class="alert alert--ok" role="status"><?= e($ok) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert--error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="dash-head">
        <div>
            <p class="eyebrow">Кабинет</p>
            <h1 style="margin-bottom:0.25rem">Мои формы</h1>
            <p class="muted" style="margin:0">
                <?= count($forms) ?> <?= plural(count($forms), 'форма', 'формы', 'форм') ?>,
                <?= count(array_filter($forms, fn($f) => $f['status'] === 'published')) ?> принимают ответы
            </p>
        </div>

        <form method="post" action="<?= e(url('/forms/new')) ?>" class="new-form">
            <?= csrf_field() ?>
            <div class="field" style="margin:0">
                <label class="label" for="title">Название новой формы</label>
                <input type="text" id="title" name="title" placeholder="Например: Основы вёрстки, занятие 4" maxlength="190" required>
            </div>
            <div class="new-form__row">
                <div class="field" style="margin:0">
                    <label class="label" for="type">Тип</label>
                    <select id="type" name="type">
                        <option value="test">Тест с баллами</option>
                        <option value="poll">Опрос без оценки</option>
                    </select>
                </div>
                <button class="btn btn--primary" type="submit">Создать</button>
            </div>
        </form>
    </div>

    <?php if (!$forms): ?>
        <div class="empty">
            <h2>Пока ни одной формы</h2>
            <p>Начните с теста на три вопроса: один вариант, порядок действий и сопоставление пар. Это как раз сценарий защиты.</p>
            <form method="post" action="<?= e(url('/forms/new')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="title" value="Основы вёрстки, занятие 4">
                <input type="hidden" name="type" value="test">
                <button class="btn btn--primary" type="submit">Создать тест из примера</button>
            </form>
        </div>
    <?php else: ?>
        <div class="table-wrap" style="margin-top:2rem">
            <table class="data">
                <caption class="visually-hidden">Ваши формы, тип, статус и статистика</caption>
                <thead>
                    <tr>
                        <th scope="col">Название</th>
                        <th scope="col">Тип</th>
                        <th scope="col">Статус</th>
                        <th scope="col">Вопросы</th>
                        <th scope="col">Ответы</th>
                        <th scope="col">Обновлена</th>
                        <th scope="col"><span class="visually-hidden">Действия</span></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($forms as $f):
                    $id = (int)$f['id'];
                    $s = $stats[$id] ?? [];
                    $isPoll = $f['type'] === 'poll';
                    $max = (int)($s['max'] ?? 0);
                    ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('/forms/' . $id)) ?>" style="font-weight:500"><?= e($f['title']) ?></a>
                            <?php if ((int)$f['locked'] === 1): ?>
                                <div class="hint" style="margin:0">Есть принятые ответы — структура закреплена</div>
                            <?php endif; ?>
                        </td>
                        <td><?= $isPoll ? 'Опрос' : 'Тест' ?></td>
                        <td><span class="badge badge--<?= e($f['status']) ?>"><?= e(status_label($f['status'])) ?></span></td>
                        <td><?= (int)$f['q_count'] ?><?= !$isPoll && $max > 0 ? ' · ' . $max . ' б.' : '' ?></td>
                        <td>
                            <?php if ($isPoll): ?>
                                <?= (int)($s['responses'] ?? 0) ?>
                            <?php else: ?>
                                <?php if ((int)($s['attempts'] ?? 0) > 0): ?>
                                    <?= (int)$s['attempts'] ?>, средний <?= number_format((float)$s['avg'], 1, ',', ' ') ?> из <?= $max ?>
                                <?php else: ?>
                                    0
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td class="muted"><?= e(human_datetime($f['updated_at'])) ?></td>
                        <td>
                            <div class="btn-row" style="gap:0.4rem;justify-content:flex-end">
                                <?php if ($f['status'] === 'published'): ?>
                                    <a class="btn btn--sm" href="<?= e(url('/f/' . $f['token'])) ?>" target="_blank" rel="noopener">Открыть</a>
                                <?php endif; ?>
                                <a class="btn btn--sm" href="<?= e(url('/forms/' . $id . '/results')) ?>">
                                    <?= $isPoll ? 'Сводка' : 'Результаты' ?>
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php require TB_ROOT . '/app/views/footer.php'; ?>