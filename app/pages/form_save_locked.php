<?php
/**
 * Часть сохранения: проверка блокировки структуры.
 * Подключается из form_save.php. Ожидает $form, $locked, $type,
 * $durationSeconds, $structure.
 */

declare(strict_types=1);

if ($locked) {
    $changes = [];
    if ($type !== $form['type']) {
        $changes[] = 'тип формы';
    }
    if ($type !== 'poll' && $durationSeconds !== (int)$form['duration_seconds']) {
        $changes[] = 'длительность';
    }
    if ($requireIdentity !== (int)($form['require_identity'] ?? 0)
        || ($requireIdentity === 1 && $identityFields !== form_identity_fields($form))) {
        $changes[] = 'поля участника';
    }
    if ($shuffleQuestions !== (int)($form['shuffle_questions'] ?? 0)) {
        $changes[] = 'перемешивание вопросов';
    }

    $existing = load_questions((int)$form['id']);
    if (count($existing) !== count($structure)) {
        $changes[] = 'состав вопросов';
    } else {
        foreach ($existing as $i => $old) {
            $new = $structure[$i];
            if ((int)$old['id'] !== (int)$new['id'] || $old['kind'] !== $new['kind']) {
                $changes[] = 'состав вопросов';
                break;
            }
            if ((int)$old['points'] !== (int)$new['points']) {
                $changes[] = 'баллы';
                break;
            }
            if (mb_strtolower(trim($old['body'])) !== mb_strtolower(trim($new['body']))) {
                $changes[] = 'текст вопроса';
                break;
            }
            if ((string)($old['image_path'] ?? '') !== (string)($new['image_path'] ?? '')) {
                $changes[] = 'фото вопроса';
                break;
            }
            if ($old['kind'] === 'single') {
                $oldCorrect = (int)q_val('SELECT id FROM options WHERE question_id = ? AND is_correct = 1', [$old['id']]);
                $newCorrectId = 0;
                foreach ($new['options'] as $o) {
                    if ((int)$o['is_correct'] === 1) {
                        $newCorrectId = (int)$o['id'];
                    }
                }
                if ($oldCorrect !== $newCorrectId) {
                    $changes[] = 'ключи правильных ответов';
                    break;
                }
            }
            if ($old['kind'] === 'multi') {
                $oldCorrect = array_map(
                    fn($o) => (int)$o['id'],
                    array_values(array_filter($old['options'], fn($o) => (int)$o['is_correct'] === 1))
                );
                $newCorrect = [];
                foreach ($new['options'] as $o) {
                    if ((int)$o['is_correct'] === 1) {
                        $newCorrect[] = (int)$o['id'];
                    }
                }
                sort($oldCorrect);
                sort($newCorrect);
                if ($oldCorrect !== $newCorrect) {
                    $changes[] = 'ключи правильных ответов';
                    break;
                }
            }
            if ($old['kind'] === 'short') {
                $oldAnswers = array_map(fn($o) => mb_strtolower(trim($o['body'])), $old['options']);
                $newAnswers = array_map(fn($o) => mb_strtolower(trim($o['body'])), $new['options']);
                if ($oldAnswers !== $newAnswers) {
                    $changes[] = 'правильные ответы';
                    break;
                }
            }
            if ($old['kind'] === 'order') {
                $oldOrder = array_map(fn($o) => (int)$o['id'], $old['options']);
                $newOrder = array_map(fn($o) => (int)$o['id'], $new['options']);
                if ($oldOrder !== $newOrder) {
                    $changes[] = 'последовательность шагов';
                    break;
                }
            }
            if ($old['kind'] === 'match') {
                // right_key — индекс правой колонки; мапим в id опции,
                // чтобы сравнить с correct_option_id из БД.
                $rightIdByKey = [];
                foreach ($new['rights'] as $r) {
                    $rightIdByKey[(int)$r['key']] = (int)$r['id'];
                }
                $oldKeys = array_map(fn($p) => (int)$p['correct_option_id'], $old['pairs']);
                $newKeys = [];
                foreach ($new['pairs'] as $p) {
                    $newKeys[] = $rightIdByKey[(int)$p['right_key']] ?? 0;
                }
                if ($oldKeys !== $newKeys) {
                    $changes[] = 'ключи сопоставления';
                    break;
                }
            }
        }
    }

    if ($changes) {
        http_response_code(409);
        $list = implode(', ', array_unique($changes));
        flash('error', 'Сервер отклонил изменение: по форме уже есть принятые ответы. Нельзя менять ' . $list . '. Создайте копию без ответов.');
        flash_draft('form_' . $form['id'], build_form_draft($_POST, $form));
        redirect('/forms/' . $form['id']);
    }
}

require TB_ROOT . '/app/pages/form_save_write.php';