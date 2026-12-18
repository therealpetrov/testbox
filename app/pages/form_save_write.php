<?php
/**
 * Часть сохранения: валидация и запись в базу.
 * Ожидает $form, $locked, $type, $durationSeconds, $title,
 * $description, $structure, $problems.
 */

declare(strict_types=1);

if ($problems) {
    flash('error', implode(' ', array_slice(array_unique($problems), 0, 3)));
    flash_draft('form_' . $form['id'], build_form_draft($_POST, $form));
    redirect('/forms/' . $form['id']);
}

$pdo = db();
$pdo->beginTransaction();

try {
    if (!$locked) {
        q(
            'UPDATE forms SET title = ?, description = ?, type = ?, duration_seconds = ?, require_identity = ?, identity_fields = ?,
             shuffle_questions = ?, show_answers = ?, grading_mode = ?, pass_percent = ?, scale_5 = ?, scale_4 = ?, scale_3 = ?, updated_at = ?
             WHERE id = ?',
            [
                $title !== '' ? $title : $form['title'],
                $description,
                $type,
                $type === 'poll' ? 0 : $durationSeconds,
                $requireIdentity,
                $requireIdentity ? json_encode($identityFields, JSON_UNESCAPED_UNICODE) : null,
                $shuffleQuestions,
                $showAnswers,
                $gradingMode,
                $passPercent,
                $scale5,
                $scale4,
                $scale3,
                now(),
                $form['id'],
            ]
        );
    } else {
        q(
            'UPDATE forms SET title = ?, description = ?, show_answers = ?, grading_mode = ?, pass_percent = ?, scale_5 = ?, scale_4 = ?, scale_3 = ?, updated_at = ? WHERE id = ?',
            [
                $title !== '' ? $title : $form['title'],
                $description,
                $showAnswers,
                $gradingMode,
                $passPercent,
                $scale5,
                $scale4,
                $scale3,
                now(),
                $form['id'],
            ]
        );
    }

    $existingIds = array_map(
        fn($r) => (int)$r['id'],
        q_all('SELECT id FROM questions WHERE form_id = ?', [$form['id']])
    );

    $keepQuestionIds = [];

    foreach ($structure as $position => $item) {
        $qid = (int)$item['id'];
        if ($qid > 0 && in_array($qid, $existingIds, true)) {
            q(
                'UPDATE questions SET kind = ?, body = ?, image_path = ?, points = ?, position = ? WHERE id = ? AND form_id = ?',
                [$item['kind'], $item['body'], $item['image_path'], $item['points'], $position, $qid, $form['id']]
            );
        } else {
            q(
                'INSERT INTO questions (form_id, kind, body, image_path, points, position) VALUES (?, ?, ?, ?, ?, ?)',
                [$form['id'], $item['kind'], $item['body'], $item['image_path'], $item['points'], $position]
            );
            $qid = (int)$pdo->lastInsertId();
        }
        $keepQuestionIds[] = $qid;

        if ($item['kind'] === 'single' || $item['kind'] === 'multi' || $item['kind'] === 'order' || $item['kind'] === 'short') {
            $existingOptions = array_map(
                fn($r) => (int)$r['id'],
                q_all('SELECT id FROM options WHERE question_id = ?', [$qid])
            );
            $keepOptions = [];
            foreach ($item['options'] as $optPosition => $o) {
                $oid = (int)$o['id'];
                if ($oid > 0 && in_array($oid, $existingOptions, true)) {
                    q(
                        'UPDATE options SET body = ?, is_correct = ?, position = ? WHERE id = ?',
                        [$o['body'], $o['is_correct'], $optPosition, $oid]
                    );
                } else {
                    q(
                        'INSERT INTO options (question_id, body, is_correct, position) VALUES (?, ?, ?, ?)',
                        [$qid, $o['body'], $o['is_correct'], $optPosition]
                    );
                    $oid = (int)$pdo->lastInsertId();
                }
                $keepOptions[] = $oid;
            }
            $toDelete = array_diff($existingOptions, $keepOptions);
            if ($toDelete) {
                $ph = implode(',', array_fill(0, count($toDelete), '?'));
                q("DELETE FROM options WHERE id IN ($ph)", array_values($toDelete));
            }
        }

        if ($item['kind'] === 'match') {
            $existingOptions = array_map(
                fn($r) => (int)$r['id'],
                q_all('SELECT id FROM options WHERE question_id = ?', [$qid])
            );

            $rightIdByKey = [];
            $keepOptions = [];
            foreach ($item['rights'] as $rightPosition => $r) {
                $oid = (int)$r['id'];
                if ($oid > 0 && in_array($oid, $existingOptions, true)) {
                    q(
                        'UPDATE options SET body = ?, is_correct = 0, position = ? WHERE id = ?',
                        [$r['body'], $rightPosition, $oid]
                    );
                } else {
                    q(
                        'INSERT INTO options (question_id, body, is_correct, position) VALUES (?, ?, 0, ?)',
                        [$qid, $r['body'], $rightPosition]
                    );
                    $oid = (int)$pdo->lastInsertId();
                }
                $rightIdByKey[$r['key']] = $oid;
                $keepOptions[] = $oid;
            }

            $existingPairs = array_map(
                fn($r) => (int)$r['id'],
                q_all('SELECT id FROM matches WHERE question_id = ?', [$qid])
            );
            $keepPairs = [];
            foreach ($item['pairs'] as $pairPosition => $p) {
                $mappedRight = $rightIdByKey[$p['right_key']] ?? 0;
                if ($mappedRight === 0) {
                    $fallback = $item['rights'][$pairPosition] ?? null;
                    $mappedRight = $fallback ? ($rightIdByKey[$fallback['key']] ?? 0) : 0;
                }
                if ($mappedRight === 0) {
                    continue;
                }
                $pid = (int)$p['id'];
                if ($pid > 0 && in_array($pid, $existingPairs, true)) {
                    q(
                        'UPDATE matches SET left_body = ?, correct_option_id = ?, position = ? WHERE id = ?',
                        [$p['left_body'], $mappedRight, $pairPosition, $pid]
                    );
                } else {
                    q(
                        'INSERT INTO matches (question_id, left_body, correct_option_id, position) VALUES (?, ?, ?, ?)',
                        [$qid, $p['left_body'], $mappedRight, $pairPosition]
                    );
                    $pid = (int)$pdo->lastInsertId();
                }
                $keepPairs[] = $pid;
            }

            $delPairs = array_diff($existingPairs, $keepPairs);
            if ($delPairs) {
                $ph = implode(',', array_fill(0, count($delPairs), '?'));
                q("DELETE FROM matches WHERE id IN ($ph)", array_values($delPairs));
            }
            $delOptions = array_diff($existingOptions, $keepOptions);
            if ($delOptions) {
                $ph = implode(',', array_fill(0, count($delOptions), '?'));
                q("DELETE FROM options WHERE id IN ($ph)", array_values($delOptions));
            }
        }
    }

    $toDelete = array_diff($existingIds, $keepQuestionIds);
    if ($toDelete) {
        $ph = implode(',', array_fill(0, count($toDelete), '?'));
        q("DELETE FROM questions WHERE id IN ($ph)", array_values($toDelete));
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    if (!empty($GLOBALS['config']['debug'])) {
        throw $e;
    }
    flash('error', 'Не удалось сохранить форму. Попробуйте ещё раз.');
    flash_draft('form_' . $form['id'], build_form_draft($_POST, $form));
    redirect('/forms/' . $form['id']);
}

flash('ok', $locked
    ? 'Название и описание сохранены. Структура осталась прежней.'
    : 'Форма сохранена.');
redirect('/forms/' . $form['id']);