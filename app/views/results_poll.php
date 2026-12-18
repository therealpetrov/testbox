<?php
/**
 * Сводка опроса: число ответов и голоса по вариантам.
 * Ожидает: $form, $questions.
 */
declare(strict_types=1);

$total = (int)q_val('SELECT COUNT(*) FROM poll_responses WHERE form_id = ?', [$form['id']]);

$votes = [];
if ($questions) {
    $qids = array_map(fn($q) => (int)$q['id'], $questions);
    $in = implode(',', array_fill(0, count($qids), '?'));
    $rows = q_all(
        "SELECT question_id, option_id, COUNT(*) AS cnt
         FROM poll_answers WHERE question_id IN ($in) GROUP BY question_id, option_id",
        $qids
    );
    foreach ($rows as $r) {
        $votes[(int)$r['question_id']][(int)$r['option_id']] = (int)$r['cnt'];
    }
}
?>
<div class="stat-row">
    <div class="stat">
        <span class="stat__label">Ответов получено</span>
        <span class="stat__value"><?= $total ?></span>
    </div>
    <div class="stat">
        <span class="stat__label">Вопросов</span>
        <span class="stat__value"><?= count($questions) ?></span>
    </div>
</div>

<?php if ($total === 0): ?>
    <div class="empty">
        <h2>Ответов пока нет</h2>
        <?php if ($form['status'] === 'published'): ?>
            <p>Отправьте ссылку участникам — как только придёт первый ответ, здесь появятся голоса.</p>
            <p><code><?= e(absolute_url('/f/' . $form['token'])) ?></code></p>
        <?php else: ?>
            <p>Форма не принимает ответы: статус «<?= e(status_label($form['status'])) ?>».</p>
        <?php endif; ?>
    </div>
<?php else: ?>
    <h2 style="margin-top:2.5rem">Голоса по вопросам</h2>
    <ol class="poll-summary">
        <?php foreach ($questions as $i => $q): ?>
            <li class="poll-summary__item">
                <p class="poll-summary__body"><span class="muted">Вопрос <?= $i + 1 ?>.</span> <?= e($q['body']) ?></p>
                <ul class="bars">
                    <?php foreach ($q['options'] as $o):
                        $n = $votes[(int)$q['id']][(int)$o['id']] ?? 0;
                        $pct = $total > 0 ? (int)round($n / $total * 100) : 0;
                        ?>
                        <li class="bar">
                            <div class="bar__top">
                                <span class="bar__label"><?= e($o['body']) ?></span>
                                <span class="bar__value"><?= $n ?> · <?= $pct ?>%</span>
                            </div>
                            <div class="bar__track" role="img" aria-label="<?= e($o['body']) ?>: <?= $pct ?> процентов, <?= $n ?> <?= plural($n, 'голос', 'голоса', 'голосов') ?>">
                                <span class="bar__fill" style="width: <?= $pct ?>%"></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </li>
        <?php endforeach; ?>
    </ol>
    <p class="hint">Проценты считаются от числа полученных ответов: <?= $total ?>.</p>
    <?php
    $identityColumns = form_identity_fields($form);
    $responses = $identityColumns
        ? q_all('SELECT id, participant_json, created_at FROM poll_responses WHERE form_id = ? ORDER BY created_at DESC, id DESC LIMIT 200', [$form['id']])
        : [];
    ?>
    <?php if ($identityColumns && $responses): ?>
        <h2 style="margin-top:2.5rem">Участники</h2>
        <div class="table-wrap">
            <table class="data">
                <caption class="visually-hidden">Участники опроса</caption>
                <thead>
                    <tr>
                        <th scope="col">№</th>
                        <?php foreach ($identityColumns as $col): ?>
                            <th scope="col"><?= e($col) ?></th>
                        <?php endforeach; ?>
                        <th scope="col">Отправлено</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($responses as $i => $r):
                        $pData = decode_participant_json($r['participant_json'] ?? null);
                        ?>
                        <tr>
                            <td class="muted"><?= count($responses) - $i ?></td>
                            <?php foreach ($identityColumns as $col): ?>
                                <td><?= e($pData[$col] ?? '—') ?></td>
                            <?php endforeach; ?>
                            <td class="muted"><?= e(human_datetime($r['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>