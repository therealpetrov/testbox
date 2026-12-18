<?php
/**
 * Отправка ответов (POST /f/{token}/submit).
 * Всё важное проверяется здесь: статус формы, срок попытки, принадлежность ответов.
 */

declare(strict_types=1);

$form = form_by_token((string)$token);
if (!$form) {
    json_out(['ok' => false, 'error' => 'Форма не найдена.'], 404);
}

$payload = json_in();
$questions = load_questions((int)$form['id']);
$isPoll = $form['type'] === 'poll';

// ---------- Опрос ----------
if ($isPoll) {
    if ($form['status'] !== 'published') {
        json_out(['ok' => false, 'error' => 'Приём ответов закрыт. Ответ не принят.'], 409);
    }
    if (poll_already_sent((int)$form['id'])) {
        json_out(['ok' => false, 'error' => 'Ответ уже отправлен. Повторная отправка не увеличивает число ответов.'], 409);
    }

    $identityFields = form_identity_fields($form);
    $participant = [];
    $rawIdentity = is_array($payload['identity'] ?? null) ? $payload['identity'] : [];
    foreach ($identityFields as $fi => $label) {
        $val = clip((string)($rawIdentity[$fi] ?? ''), 120);
        if ($val === '') {
            json_out(['ok' => false, 'error' => 'Заполните поле «' . $label . '».'], 422);
        }
        $participant[$label] = $val;
    }
    $participantJson = $participant ? json_encode($participant, JSON_UNESCAPED_UNICODE) : null;

    $norm = normalize_submission($questions, $payload);
    if ($norm['error'] !== '') {
        json_out(['ok' => false, 'error' => $norm['error']], 422);
    }

    $byId = [];
    foreach ($questions as $q) {
        $byId[(int)$q['id']] = $q;
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        q('INSERT INTO poll_responses (form_id, participant_json, created_at) VALUES (?, ?, ?)', [$form['id'], $participantJson, now()]);
        $responseId = (int)$pdo->lastInsertId();

        foreach ($norm['answers'] as $qid => $value) {
            $optionId = is_array($value) ? (int)($value['option_id'] ?? 0) : (int)$value;
            if ($optionId <= 0) {
                continue;
            }
            $valid = false;
            foreach ($byId[$qid]['options'] as $o) {
                if ((int)$o['id'] === $optionId) {
                    $valid = true;
                    break;
                }
            }
            if (!$valid) {
                $pdo->rollBack();
                json_out(['ok' => false, 'error' => 'Вариант ответа не относится к этому вопросу.'], 422);
            }
            q(
                'INSERT INTO poll_answers (response_id, question_id, option_id) VALUES (?, ?, ?)',
                [$responseId, $qid, $optionId]
            );
        }

        q('UPDATE forms SET locked = 1 WHERE id = ?', [$form['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_out(['ok' => false, 'error' => 'Не удалось сохранить ответ. Попробуйте ещё раз.'], 500);
    }

    set_visitor_cookie(poll_cookie((int)$form['id']), bin2hex(random_bytes(16)));
    json_out(['ok' => true, 'redirect' => url('/f/' . $form['token'] . '/done')]);
}

// ---------- Тест ----------
$attempt = attempt_for_visitor((int)$form['id']);
$guard = guard_submission($form, $attempt);
if (!$guard['ok']) {
    json_out(['ok' => false, 'error' => $guard['error']], $guard['code']);
}

$norm = normalize_submission($questions, $payload);
if ($norm['error'] !== '') {
    json_out(['ok' => false, 'error' => $norm['error']], 422);
}

// Пересчитываем остаток прямо перед записью
$remaining = attempt_remaining($attempt);
if ($remaining <= 0) {
    q("UPDATE attempts SET status = 'expired' WHERE id = ?", [$attempt['id']]);
    json_out(['ok' => false, 'error' => 'Время вышло. Ответ не принят.'], 410);
}

$total = 0;
$maxTotal = 0;
$perQuestion = [];

foreach ($questions as $q) {
    $qid = (int)$q['id'];
    $maxTotal += (int)$q['points'];
    $result = grade_answer($q, $norm['answers'][$qid] ?? null);
    $total += $result['points'];
    $perQuestion[$qid] = $result;
}

$pdo = db();
$pdo->beginTransaction();
try {
    // Блокируем строку попытки, чтобы две вкладки не приняли ответ дважды.
    $fresh = q_one('SELECT * FROM attempts WHERE id = ? FOR UPDATE', [$attempt['id']]);
    if (!$fresh || $fresh['status'] !== 'active' || strtotime($fresh['ends_at']) <= time()) {
        if ($fresh && $fresh['status'] === 'active') {
            q("UPDATE attempts SET status = 'expired' WHERE id = ?", [$attempt['id']]);
        }
        $pdo->rollBack();
        json_out(['ok' => false, 'error' => 'Время вышло. Ответ не принят.'], 410);
    }

    foreach ($perQuestion as $qid => $result) {
        $stored = $norm['answers'][$qid] ?? null;
        q(
            'INSERT INTO attempt_answers (attempt_id, question_id, answer_json, is_correct, points)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE answer_json = VALUES(answer_json), is_correct = VALUES(is_correct), points = VALUES(points)',
            [$attempt['id'], $qid, json_encode($stored, JSON_UNESCAPED_UNICODE), $result['correct'] ? 1 : 0, $result['points']]
        );
    }

    q(
        "UPDATE attempts SET status = 'submitted', score = ?, max_score = ?, submitted_at = ? WHERE id = ?",
        [$total, $maxTotal, now(), $attempt['id']]
    );
    // Первый принятый ответ закрепляет структуру формы.
    q('UPDATE forms SET locked = 1 WHERE id = ?', [$form['id']]);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    json_out(['ok' => false, 'error' => 'Не удалось сохранить ответ. Попробуйте ещё раз.'], 500);
}

json_out([
    'ok'       => true,
    'score'    => $total,
    'max'      => $maxTotal,
    'redirect' => url('/f/' . $form['token'] . '/done'),
]);