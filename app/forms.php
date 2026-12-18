<?php
/**
 * Домен: формы, вопросы, попытки, проверка ответов.
 */

declare(strict_types=1);

const TB_QUESTION_KINDS = ['single', 'multi', 'order', 'match', 'short'];

/** Форма по публичной ссылке. */
function form_by_token(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{16}$/', $token)) {
        return null;
    }
    return q_one('SELECT * FROM forms WHERE token = ?', [$token]);
}

/** Форма, доступная автору (или null). */
function form_for_author(int $formId, int $userId): ?array
{
    return q_one('SELECT * FROM forms WHERE id = ? AND user_id = ?', [$formId, $userId]);
}

/** Все вопросы формы вместе с вариантами и парами. */
function load_questions(int $formId): array
{
    $questions = q_all('SELECT * FROM questions WHERE form_id = ? ORDER BY position, id', [$formId]);
    foreach ($questions as &$question) {
        $question['options'] = q_all(
            'SELECT id, body, is_correct, position FROM options WHERE question_id = ? ORDER BY position, id',
            [$question['id']]
        );
        if ($question['kind'] === 'match') {
            $question['pairs'] = q_all(
                'SELECT id, left_body, correct_option_id, position FROM matches WHERE question_id = ? ORDER BY position, id',
                [$question['id']]
            );
        } else {
            $question['pairs'] = [];
        }
    }
    unset($question);
    return $questions;
}

function form_max_score(array $questions): int
{
    $sum = 0;
    foreach ($questions as $q) {
        $sum += (int)$q['points'];
    }
    return $sum;
}

/**
 * Перемешивание, устойчивое к перезагрузке страницы:
 * одно и то же зерно даёт тот же порядок.
 */
function seeded_shuffle(array $items, int $seed): array
{
    $items = array_values($items);
    $n = count($items);
    $state = ($seed & 0x7fffffff) ?: 1;
    $next = function () use (&$state): int {
        $state ^= ($state << 13) & 0x7fffffff;
        $state ^= $state >> 17;
        $state ^= ($state << 5) & 0x7fffffff;
        return $state & 0x7fffffff;
    };
    for ($i = $n - 1; $i > 0; $i--) {
        $j = $next() % ($i + 1);
        [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
    }
    return $items;
}

/**
 * Вопросы для участника: без ключей, с перемешанными элементами.
 */
function public_questions(array $questions, int $seed, bool $shuffleQuestions = false): array
{
    if ($shuffleQuestions && count($questions) > 1) {
        $questions = seeded_shuffle($questions, $seed + 31);
    }
    $out = [];
    foreach ($questions as $index => $q) {
        $item = [
            'id'         => (int)$q['id'],
            'kind'       => $q['kind'],
            'body'       => $q['body'],
            'image_path' => valid_question_image_path($q['image_path'] ?? null),
            'points'     => (int)$q['points'],
        ];
        $qSeed = $seed + (int)$q['id'] * 7919 + $index;

        if ($q['kind'] === 'single' || $q['kind'] === 'multi') {
            $options = array_map(
                fn($o) => ['id' => (int)$o['id'], 'body' => $o['body']],
                $q['options']
            );
            $item['options'] = seeded_shuffle($options, $qSeed);
        }

        if ($q['kind'] === 'order') {
            $options = array_map(
                fn($o) => ['id' => (int)$o['id'], 'body' => $o['body']],
                $q['options']
            );
            $shuffled = seeded_shuffle($options, $qSeed);
            $correct = array_map(fn($o) => (int)$o['id'], $q['options']);
            if (count($shuffled) > 1 && array_map(fn($o) => $o['id'], $shuffled) === $correct) {
                $shuffled[] = array_shift($shuffled);
            }
            $item['items'] = $shuffled;
        }

        if ($q['kind'] === 'match') {
            $left = [];
            foreach ($q['pairs'] as $p) {
                $left[] = ['id' => (int)$p['id'], 'body' => $p['left_body']];
            }
            $rightIds = array_map(fn($p) => (int)$p['correct_option_id'], $q['pairs']);
            $rights = [];
            if ($rightIds) {
                $placeholders = implode(',', array_fill(0, count($rightIds), '?'));
                $rights = q_all("SELECT id, body FROM options WHERE id IN ($placeholders)", $rightIds);
            }
            $rights = array_map(fn($r) => ['id' => (int)$r['id'], 'body' => $r['body']], $rights);
            $item['left'] = seeded_shuffle($left, $qSeed + 1);
            $item['right'] = seeded_shuffle($rights, $qSeed + 2);
        }

        $out[] = $item;
    }
    return $out;
}

/**
 * Проверка ответа участника по вопросу.
 * Возвращает ['correct' => bool, 'points' => int].
 */
function grade_answer(array $question, mixed $answer): array
{
    $points = (int)$question['points'];

    if ($question['kind'] === 'single') {
        $chosen = is_array($answer) ? ($answer['option_id'] ?? null) : $answer;
        $chosen = is_numeric($chosen) ? (int)$chosen : 0;
        foreach ($question['options'] as $o) {
            if ((int)$o['id'] === $chosen) {
                return ['correct' => (bool)$o['is_correct'], 'points' => $o['is_correct'] ? $points : 0];
            }
        }
        return ['correct' => false, 'points' => 0];
    }

    if ($question['kind'] === 'order') {
        $given = is_array($answer) ? ($answer['order'] ?? $answer) : [];
        $given = is_array($given) ? array_map('intval', $given) : [];
        $correct = array_map(fn($o) => (int)$o['id'], $question['options']);
        $ok = $given === $correct;
        return ['correct' => $ok, 'points' => $ok ? $points : 0];
    }

    if ($question['kind'] === 'match') {
        $given = is_array($answer) ? ($answer['pairs'] ?? []) : [];
        if (!is_array($given) || !$given) {
            return ['correct' => false, 'points' => 0];
        }
        $map = [];
        foreach ($given as $pair) {
            if (!is_array($pair)) {
                return ['correct' => false, 'points' => 0];
            }
            $lid = (int)($pair['left_id'] ?? 0);
            $rid = (int)($pair['right_id'] ?? 0);
            if ($lid > 0 && $rid > 0) {
                $map[$lid] = $rid;
            }
        }
        $keys = [];
        foreach ($question['pairs'] as $p) {
            $keys[(int)$p['id']] = (int)$p['correct_option_id'];
        }
        if (count($map) !== count($keys)) {
            return ['correct' => false, 'points' => 0];
        }
        foreach ($keys as $lid => $rid) {
            if (($map[$lid] ?? 0) !== $rid) {
                return ['correct' => false, 'points' => 0];
            }
        }
        return ['correct' => true, 'points' => $points];
    }

    if ($question['kind'] === 'multi') {
        $chosen = is_array($answer) ? ($answer['option_ids'] ?? []) : [];
        if (!is_array($chosen)) {
            return ['correct' => false, 'points' => 0];
        }
        $given = array_values(array_unique(array_filter(array_map('intval', $chosen), fn($id) => $id > 0)));
        sort($given);
        $correct = [];
        foreach ($question['options'] as $o) {
            if ((int)$o['is_correct'] === 1) {
                $correct[] = (int)$o['id'];
            }
        }
        sort($correct);
        $ok = $correct !== [] && $given === $correct;
        return ['correct' => $ok, 'points' => $ok ? $points : 0];
    }

    if ($question['kind'] === 'short') {
        $text = is_array($answer) ? (string)($answer['text'] ?? '') : (string)$answer;
        $norm = mb_strtolower(clip($text, 190));
        if ($norm === '') {
            return ['correct' => false, 'points' => 0];
        }
        foreach ($question['options'] as $o) {
            if (mb_strtolower(clip((string)$o['body'], 190)) === $norm) {
                return ['correct' => true, 'points' => $points];
            }
        }
        return ['correct' => false, 'points' => 0];
    }

    return ['correct' => false, 'points' => 0];
}

/**
 * Проверяет, что ответы относятся к вопросам этой формы и покрывают их все.
 */
function normalize_submission(array $questions, array $payload): array
{
    $given = $payload['answers'] ?? [];
    if (!is_array($given)) {
        return ['answers' => [], 'error' => 'Не удалось прочитать ответы.'];
    }
    $byId = [];
    foreach ($questions as $q) {
        $byId[(int)$q['id']] = $q;
    }

    $clean = [];
    foreach ($given as $item) {
        if (!is_array($item)) {
            continue;
        }
        $qid = (int)($item['question_id'] ?? 0);
        if (!isset($byId[$qid])) {
            return ['answers' => [], 'error' => 'Ответ относится к другому вопросу.'];
        }
        $clean[$qid] = $item['value'] ?? null;
    }

    if (count($clean) !== count($byId)) {
        return ['answers' => [], 'error' => 'Ответьте на все вопросы, чтобы отправить работу.'];
    }

    return ['answers' => $clean, 'error' => ''];
}

/** Отбор вопросов под тип формы: в опросе только один вариант. */
function question_kind_allowed(string $formType, string $kind): bool
{
    if ($formType === 'poll') {
        return $kind === 'single';
    }
    return in_array($kind, TB_QUESTION_KINDS, true);
}

/** Число вопросов и сумма баллов. */
function form_summary(int $formId): array
{
    $row = q_one(
        'SELECT COUNT(*) AS total, COALESCE(SUM(points), 0) AS score FROM questions WHERE form_id = ?',
        [$formId]
    );
    return ['total' => (int)$row['total'], 'score' => (int)$row['score']];
}

/** Статистика приёма. */
function form_stats(array $form): array
{
    if ($form['type'] === 'poll') {
        $responses = (int)q_val('SELECT COUNT(*) FROM poll_responses WHERE form_id = ?', [$form['id']]);
        return ['responses' => $responses, 'attempts' => 0, 'avg' => 0.0, 'best' => 0, 'max' => 0];
    }
    $max = form_max_score(load_questions((int)$form['id']));
    $row = q_one(
        "SELECT COUNT(*) AS attempts, COALESCE(AVG(score), 0) AS avg, COALESCE(MAX(score), 0) AS best
         FROM attempts WHERE form_id = ? AND status = 'submitted'",
        [$form['id']]
    );
    return [
        'responses' => 0,
        'attempts'  => (int)$row['attempts'],
        'avg'       => (float)$row['avg'],
        'best'      => (int)$row['best'],
        'max'       => $max,
    ];
}

/** Метка статуса для интерфейса. */
function status_label(string $status): string
{
    return match ($status) {
        'draft'     => 'Черновик',
        'published' => 'Опубликована',
        'closed'    => 'Приём закрыт',
        default     => $status,
    };
}

function kind_label(string $kind): string
{
    return match ($kind) {
        'single' => 'Один вариант',
        'multi'  => 'Несколько вариантов',
        'order'  => 'Порядок действий',
        'match'  => 'Сопоставление пар',
        'short'  => 'Короткий ответ',
        default  => $kind,
    };
}

/** Оценка / зачёт по настройкам формы и проценту выполнения. */
function grade_result(array $form, int $score, int $max): ?array
{
    $mode = (string)($form['grading_mode'] ?? 'none');
    if ($mode === 'none') {
        return null;
    }
    $pct = $max > 0 ? ($score / $max) * 100.0 : 0.0;
    if ($mode === 'pass') {
        $pass = max(1, min(100, (int)($form['pass_percent'] ?? 60)));
        return $pct >= $pass
            ? ['label' => 'Зачёт', 'tone' => 'ok']
            : ['label' => 'Незачёт', 'tone' => 'danger'];
    }
    if ($mode === 'scale5') {
        $s5 = max(1, min(100, (int)($form['scale_5'] ?? 85)));
        $s4 = max(1, min($s5, (int)($form['scale_4'] ?? 70)));
        $s3 = max(1, min($s4, (int)($form['scale_3'] ?? 50)));
        if ($pct >= $s5) {
            return ['label' => 'Оценка 5', 'tone' => 'ok'];
        }
        if ($pct >= $s4) {
            return ['label' => 'Оценка 4', 'tone' => 'ok'];
        }
        if ($pct >= $s3) {
            return ['label' => 'Оценка 3', 'tone' => 'warn'];
        }
        return ['label' => 'Оценка 2', 'tone' => 'danger'];
    }
    return null;
}

/** Форматирует ответ участника по вопросу в читаемую строку. */
function format_participant_answer(array $question, mixed $answer): string
{
    if ($answer === null || $answer === '') {
        return 'Нет ответа';
    }
    $optById = [];
    foreach ($question['options'] as $o) {
        $optById[(int)$o['id']] = $o['body'];
    }
    $kind = $question['kind'];

    if ($kind === 'single') {
        $id = is_array($answer) ? (int)($answer['option_id'] ?? 0) : (int)$answer;
        return $optById[$id] ?? 'Не выбрано';
    }
    if ($kind === 'multi') {
        $ids = is_array($answer) ? ($answer['option_ids'] ?? []) : [];
        if (!is_array($ids) || !$ids) {
            return 'Не выбрано';
        }
        $names = [];
        foreach ($ids as $id) {
            if (isset($optById[(int)$id])) {
                $names[] = $optById[(int)$id];
            }
        }
        return $names ? implode(', ', $names) : 'Не выбрано';
    }
    if ($kind === 'order') {
        $ids = is_array($answer) ? ($answer['order'] ?? $answer) : [];
        if (!is_array($ids) || !$ids) {
            return 'Нет ответа';
        }
        $steps = [];
        foreach ($ids as $i => $id) {
            $steps[] = ($i + 1) . '. ' . ($optById[(int)$id] ?? '?');
        }
        return implode(' → ', $steps);
    }
    if ($kind === 'match') {
        $pairs = is_array($answer) ? ($answer['pairs'] ?? []) : [];
        if (!is_array($pairs) || !$pairs) {
            return 'Нет ответа';
        }
        $leftById = [];
        foreach ($question['pairs'] as $p) {
            $leftById[(int)$p['id']] = $p['left_body'];
        }
        $parts = [];
        foreach ($pairs as $pair) {
            if (!is_array($pair)) {
                continue;
            }
            $lid = (int)($pair['left_id'] ?? 0);
            $rid = (int)($pair['right_id'] ?? 0);
            if (isset($leftById[$lid])) {
                $parts[] = $leftById[$lid] . ' — ' . ($optById[$rid] ?? '?');
            }
        }
        return $parts ? implode('; ', $parts) : 'Нет ответа';
    }
    if ($kind === 'short') {
        $text = is_array($answer) ? (string)($answer['text'] ?? '') : (string)$answer;
        $text = clip($text, 190);
        return $text !== '' ? $text : 'Нет ответа';
    }
    return '—';
}

/** Форматирует правильный ответ (ключ) по вопросу в читаемую строку. */
function format_correct_answer(array $question): string
{
    $kind = $question['kind'];
    if ($kind === 'single' || $kind === 'multi') {
        $names = [];
        foreach ($question['options'] as $o) {
            if ((int)$o['is_correct'] === 1) {
                $names[] = $o['body'];
            }
        }
        return $names ? implode(', ', $names) : '—';
    }
    if ($kind === 'order') {
        $steps = [];
        foreach ($question['options'] as $i => $o) {
            $steps[] = ($i + 1) . '. ' . $o['body'];
        }
        return $steps ? implode(' → ', $steps) : '—';
    }
    if ($kind === 'match') {
        $rightById = [];
        foreach ($question['options'] as $o) {
            $rightById[(int)$o['id']] = $o['body'];
        }
        $parts = [];
        foreach ($question['pairs'] as $p) {
            $parts[] = $p['left_body'] . ' — ' . ($rightById[(int)$p['correct_option_id']] ?? '?');
        }
        return $parts ? implode('; ', $parts) : '—';
    }
    if ($kind === 'short') {
        $vals = array_map(fn($o) => $o['body'], $question['options']);
        return $vals ? implode(' / ', $vals) : '—';
    }
    return '—';
}

/** Собирает состояние редактора из POST для восстановления после ошибки валидации. */
function build_form_draft(array $post, array $form): array
{
    $title = clip($post['title'] ?? '', 190);
    $description = clip_multiline($post['description'] ?? '', 1000);
    $type = ($post['type'] ?? $form['type']) === 'poll' ? 'poll' : 'test';
    $durationMinutes = max(0, min(600, (int)($post['duration_minutes'] ?? 0)));
    $requireIdentity = ((string)($post['require_identity'] ?? '0')) === '1' ? 1 : 0;
    $shuffleQuestions = ((string)($post['shuffle_questions'] ?? '0')) === '1' ? 1 : 0;
    $showAnswers = ((string)($post['show_answers'] ?? '0')) === '1' ? 1 : 0;
    $gradingMode = in_array((string)($post['grading_mode'] ?? 'none'), ['none', 'pass', 'scale5'], true)
        ? (string)$post['grading_mode']
        : 'none';
    $passPercent = max(1, min(100, (int)($post['pass_percent'] ?? 60)));
    $scale5 = max(1, min(100, (int)($post['scale_5'] ?? 85)));
    $scale4 = max(1, min($scale5, (int)($post['scale_4'] ?? 70)));
    $scale3 = max(1, min($scale4, (int)($post['scale_3'] ?? 50)));
    $rawIdentityFields = $post['identity_fields'] ?? [];
    $identityFields = [];
    if (is_array($rawIdentityFields)) {
        foreach ($rawIdentityFields as $f) {
            $identityFields[] = clip((string)$f, 80);
        }
    }

    $rawQuestions = $post['q'] ?? [];
    if (!is_array($rawQuestions)) {
        $rawQuestions = [];
    }

    $questions = [];
    foreach ($rawQuestions as $raw) {
        if (!is_array($raw)) {
            continue;
        }
        $kind = (string)($raw['kind'] ?? 'single');
        if (!in_array($kind, TB_QUESTION_KINDS, true)) {
            $kind = 'single';
        }
        $q = [
            'id'         => (int)($raw['id'] ?? 0),
            'kind'       => $kind,
            'body'       => clip($raw['body'] ?? '', 500),
            'image_path' => valid_question_image_path($raw['image_path'] ?? null),
            'points'     => max(0, min(100, (int)($raw['points'] ?? 1))),
            'options'    => [],
            'pairs'      => [],
        ];

        if ($kind === 'single' || $kind === 'multi' || $kind === 'order' || $kind === 'short') {
            $correctIndex = $raw['correct'] ?? null;
            $correctMulti = is_array($raw['correct_multi'] ?? null)
                ? array_map('strval', $raw['correct_multi'])
                : [];
            $optionsRaw = is_array($raw['options'] ?? null) ? $raw['options'] : [];
            foreach ($optionsRaw as $oi => $o) {
                if (!is_array($o)) {
                    continue;
                }
                $isCorrect = 0;
                if ($kind === 'single' && $correctIndex !== null && (string)$correctIndex === (string)$oi) {
                    $isCorrect = 1;
                } elseif ($kind === 'multi' && in_array((string)$oi, $correctMulti, true)) {
                    $isCorrect = 1;
                } elseif ($kind === 'short') {
                    $isCorrect = 1;
                }
                $q['options'][] = [
                    'id'         => (int)($o['id'] ?? 0),
                    'body'       => clip($o['body'] ?? '', 190),
                    'is_correct' => $isCorrect,
                ];
            }
        } elseif ($kind === 'match') {
            $rightsRaw = is_array($raw['rights'] ?? null) ? $raw['rights'] : [];
            $rightIndexByKey = [];
            foreach ($rightsRaw as $ri => $r) {
                if (!is_array($r)) {
                    continue;
                }
                $rightIndexByKey[(string)$ri] = count($q['options']);
                $q['options'][] = [
                    'id'         => (int)($r['id'] ?? 0),
                    'body'       => clip($r['body'] ?? '', 190),
                    'is_correct' => 0,
                ];
            }
            $pairsRaw = is_array($raw['pairs'] ?? null) ? $raw['pairs'] : [];
            foreach ($pairsRaw as $p) {
                if (!is_array($p)) {
                    continue;
                }
                $rawCorrect = (string)($p['correct'] ?? '');
                $correctKey = ($rawCorrect !== '' && isset($rightIndexByKey[$rawCorrect]))
                    ? $rightIndexByKey[$rawCorrect]
                    : '';
                $q['pairs'][] = [
                    'id'                => (int)($p['id'] ?? 0),
                    'left_body'         => clip($p['left_body'] ?? '', 190),
                    'correct_option_id' => 0,
                    'correct_key'       => $correctKey,
                ];
            }
        }

        $questions[] = $q;
    }

    return [
        'title'             => $title,
        'description'       => $description,
        'type'              => $type,
        'duration_minutes'  => $durationMinutes,
        'require_identity'  => $requireIdentity,
        'identity_fields'   => $identityFields,
        'shuffle_questions' => $shuffleQuestions,
        'show_answers'      => $showAnswers,
        'grading_mode'      => $gradingMode,
        'pass_percent'      => $passPercent,
        'scale_5'           => $scale5,
        'scale_4'           => $scale4,
        'scale_3'           => $scale3,
        'questions'         => $questions,
    ];
}

/** Поля участника по умолчанию, когда автор включает неанонимный режим. */
function default_identity_fields(): array
{
    return ['Имя', 'Фамилия', 'Класс'];
}

/** Список обязательных полей участника для формы (пустой массив = анонимно). */
function form_identity_fields(array $form): array
{
    if ((int)($form['require_identity'] ?? 0) !== 1) {
        return [];
    }
    $decoded = json_decode((string)($form['identity_fields'] ?? ''), true);
    if (!is_array($decoded)) {
        return ['Имя'];
    }
    $out = [];
    $seen = [];
    foreach ($decoded as $label) {
        $clean = clip((string)$label, 80);
        if ($clean === '') {
            continue;
        }
        $low = mb_strtolower($clean);
        if (isset($seen[$low])) {
            continue;
        }
        $seen[$low] = true;
        $out[] = $clean;
        if (count($out) >= 10) {
            break;
        }
    }
    return $out ?: ['Имя'];
}

/** Разбор массива названий полей участника из POST. */
function parse_identity_fields_post(mixed $raw): array
{
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    $seen = [];
    foreach ($raw as $label) {
        $clean = clip((string)$label, 80);
        if ($clean === '') {
            continue;
        }
        $low = mb_strtolower($clean);
        if (isset($seen[$low])) {
            continue;
        }
        $seen[$low] = true;
        $out[] = $clean;
        if (count($out) >= 10) {
            break;
        }
    }
    return $out;
}

/** Проверяет, что путь к фото вопроса безопасен и указывает на /uploads/. */
function valid_question_image_path(?string $path): ?string
{
    $p = trim((string)$path);
    if ($p === '') {
        return null;
    }
    return preg_match('#^/uploads/[a-f0-9]{24}\.(jpg|png|webp|gif)$#', $p) ? $p : null;
}

/** Безопасно декодирует данные участника из participant_json. */
function decode_participant_json(?string $json): array
{
    if (!$json) {
        return [];
    }
    $data = json_decode($json, true);
    if (!is_array($data)) {
        return [];
    }
    $out = [];
    foreach ($data as $k => $v) {
        $key = clip((string)$k, 80);
        if ($key === '') {
            continue;
        }
        $out[$key] = clip((string)$v, 120);
    }
    return $out;
}