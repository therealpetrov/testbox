<?php
/**
 * Результаты теста: сводка и таблица попыток.
 * Ожидает: $form, $questions.
 */
declare(strict_types=1);

$max = form_max_score($questions);
$attempts = q_all(
    "SELECT id, started_at, submitted_at, score, max_score, status, participant_json
     FROM attempts WHERE form_id = ? AND status = 'submitted'
     ORDER BY submitted_at DESC, id DESC LIMIT 500",
    [$form['id']]
);
$identityColumns = form_identity_fields($form);
if (!$identityColumns) {
    foreach ($attempts as $a) {
        foreach (decode_participant_json($a['participant_json'] ?? null) as $k => $_v) {
            if (!in_array($k, $identityColumns, true)) {
                $identityColumns[] = $k;
            }
        }
    }
}

$count = count($attempts);
$avg = 0.0;
$best = 0;
if ($count > 0) {
    $sum = 0;
    foreach ($attempts as $a) {
        $sum += (int)$a['score'];
        $best = max($best, (int)$a['score']);
    }
    $avg = $sum / $count;
}

$expired = (int)q_val("SELECT COUNT(*) FROM attempts WHERE form_id = ? AND status = 'expired'", [$form['id']]);
?>
<div class="stat-row">
    <div class="stat">
        <span class="stat__label">Принято работ</span>
        <span class="stat__value"><?= $count ?></span>
    </div>
    <div class="stat">
        <span class="stat__label">Средний балл</span>
        <span class="stat__value"><?= $count ? number_format($avg, 1, ',', ' ') : '—' ?><span class="stat__of"> из <?= $max ?></span></span>
    </div>
    <div class="stat">
        <span class="stat__label">Лучший результат</span>
        <span class="stat__value"><?= $count ? $best : '—' ?><span class="stat__of"> из <?= $max ?></span></span>
    </div>
    <div class="stat">
        <span class="stat__label">Не успели</span>
        <span class="stat__value"><?= $expired ?></span>
    </div>
</div>

<?php if ($count === 0): ?>
    <div class="empty">
        <h2>Работ пока нет</h2>
        <?php if ($form['status'] === 'published'): ?>
            <p>Ссылка готова — отправьте её участникам. Как только придёт первый ответ, здесь появится разбор.</p>
            <p><code><?= e(absolute_url('/f/' . $form['token'])) ?></code></p>
        <?php else: ?>
            <p>Форма не принимает ответы: статус «<?= e(status_label($form['status'])) ?>». Откройте приём, чтобы собрать результаты.</p>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="section__head" style="margin-top:2.5rem;margin-bottom:1rem">
        <h2 style="margin:0">Принятые работы</h2>
        <div class="results-tools">
            <input type="search" id="results-search" class="results-tools__search" placeholder="Поиск по участнику…" aria-label="Поиск по участнику">
            <select id="results-sort" class="results-tools__sort" aria-label="Сортировка">
                <option value="newest">Сначала новые</option>
                <option value="oldest">Сначала старые</option>
                <option value="score-desc">По баллам ↓</option>
                <option value="score-asc">По баллам ↑</option>
                <?php if ($identityColumns): ?>
                    <option value="name-asc">По имени А–Я</option>
                <?php endif; ?>
            </select>
        </div>
    </div>
    <?php $hasGrade = ($form['grading_mode'] ?? 'none') !== 'none'; ?>
    <div class="table-wrap">
        <table class="data" id="results-table">
            <caption class="visually-hidden">Список принятых работ с баллами</caption>
            <thead>
                <tr>
                    <th scope="col">№</th>
                    <?php foreach ($identityColumns as $col): ?>
                        <th scope="col"><?= e($col) ?></th>
                    <?php endforeach; ?>
                    <th scope="col">Начата</th>
                    <th scope="col">Отправлена</th>
                    <th scope="col">Баллы</th>
                    <th scope="col">Доля</th>
                    <?php if ($hasGrade): ?>
                        <th scope="col">Итог</th>
                    <?php endif; ?>
                    <th scope="col"><span class="visually-hidden">Разбор</span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($attempts as $i => $a):
                    $s = (int)$a['score'];
                    $m = (int)$a['max_score'] ?: 1;
                    $pct = (int)round($s / $m * 100);
                    $pData = $identityColumns ? decode_participant_json($a['participant_json'] ?? null) : [];
                    $searchText = mb_strtolower(implode(' ', array_values($pData)) . ' ' . $s . ' ' . $pct . '%');
                    $firstName = $identityColumns ? mb_strtolower((string)($pData[$identityColumns[0]] ?? '')) : '';
                    $grade = $hasGrade ? grade_result($form, $s, (int)$a['max_score']) : null;
                    ?>
                    <tr data-search="<?= e($searchText) ?>"
                        data-ts="<?= (int)strtotime((string)$a['submitted_at']) ?>"
                        data-score="<?= $s ?>"
                        data-name="<?= e($firstName) ?>">
                        <td class="muted"><?= $count - $i ?></td>
                        <?php foreach ($identityColumns as $col): ?>
                            <td><?= e($pData[$col] ?? '—') ?></td>
                        <?php endforeach; ?>
                        <td class="muted"><?= e(human_datetime($a['started_at'])) ?></td>
                        <td class="muted"><?= e(human_datetime($a['submitted_at'])) ?></td>
                        <td><?= $s ?> из <?= (int)$a['max_score'] ?></td>
                        <td><?= $pct ?>%</td>
                        <?php if ($hasGrade): ?>
                            <td><?php if ($grade): ?><span class="badge badge--<?= e($grade['tone']) ?>"><?= e($grade['label']) ?></span><?php else: ?>—<?php endif; ?></td>
                        <?php endif; ?>
                        <td>
                            <a class="btn btn--sm" href="<?= e(url('/forms/' . $form['id'] . '/attempts/' . $a['id'])) ?>">Подробнее</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="hint" id="results-empty" hidden>По вашему запросу ничего не найдено.</p>
    <p class="hint">
        <?= $identityColumns
            ? 'Указанные участниками данные сохраняются вместе с попыткой.'
            : 'Имена и адреса участников не собираются: сервис не требует регистрации, поэтому работы различаются по времени.' ?>
    </p>
<?php endif; ?>

<h2 style="margin-top:2.5rem">Ключи вопросов</h2>
<p class="muted" style="max-width:65ch">Пока эти данные видны только вам. Участник получает вопросы без ключей.</p>

<ol class="key-list">
    <?php foreach ($questions as $i => $q): ?>
        <li class="key-item">
            <div class="key-item__head">
                <span class="key-item__num">Вопрос <?= $i + 1 ?></span>
                <span class="badge"><?= e(kind_label($q['kind'])) ?></span>
                <span class="muted"><?= (int)$q['points'] ?> <?= plural((int)$q['points'], 'балл', 'балла', 'баллов') ?></span>
            </div>
            <p class="key-item__body"><?= e($q['body']) ?></p>

            <?php if ($q['kind'] === 'single' || $q['kind'] === 'multi'): ?>
                <ul class="key-values">
                    <?php foreach ($q['options'] as $o): ?>
                        <li class="<?= (int)$o['is_correct'] === 1 ? 'is-key' : '' ?>">
                            <?= e($o['body']) ?><?php if ((int)$o['is_correct'] === 1): ?> — верно<?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if ($q['kind'] === 'short'): ?>
                <ul class="key-values">
                    <?php foreach ($q['options'] as $o): ?>
                        <li class="is-key"><?= e($o['body']) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if ($q['kind'] === 'order'): ?>
                <ol class="key-values">
                    <?php foreach ($q['options'] as $o): ?>
                        <li><?= e($o['body']) ?></li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>

            <?php if ($q['kind'] === 'match'):
                $rightById = [];
                foreach ($q['options'] as $o) {
                    $rightById[(int)$o['id']] = $o['body'];
                }
                ?>
                <ul class="key-values">
                    <?php foreach ($q['pairs'] as $p): ?>
                        <li><?= e($p['left_body']) ?> — <?= e($rightById[(int)$p['correct_option_id']] ?? 'значение удалено') ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ol>