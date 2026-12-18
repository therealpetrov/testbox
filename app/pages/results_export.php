<?php
/**
 * Экспорт результатов формы в CSV (GET /forms/{id}/export).
 */

declare(strict_types=1);

$user = require_user();
$form = form_for_author((int)$formId, (int)$user['id']);
if (!$form) {
    http_response_code(404);
    $errorTitle = 'Форма не найдена';
    $errorText = 'Возможно, форма удалена или принадлежит другому автору.';
    require TB_ROOT . '/app/views/error.php';
    exit;
}

$safeCell = static function (string $val): string {
    if ($val !== '' && in_array($val[0], ['=', '+', '-', '@'], true)) {
        return "'" . $val;
    }
    return $val;
};

$questions = load_questions((int)$form['id']);
$identityColumns = form_identity_fields($form);
$isPoll = $form['type'] === 'poll';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="results-form-' . (int)$form['id'] . '.csv"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'wb');
fwrite($out, "\xEF\xBB\xBF");

if ($isPoll) {
    $responses = q_all(
        'SELECT id, participant_json, created_at FROM poll_responses WHERE form_id = ? ORDER BY id ASC',
        [$form['id']]
    );
    if (!$identityColumns) {
        foreach ($responses as $r) {
            foreach (decode_participant_json($r['participant_json'] ?? null) as $k => $_v) {
                if (!in_array($k, $identityColumns, true)) {
                    $identityColumns[] = $k;
                }
            }
        }
    }

    $optById = [];
    foreach ($questions as $q) {
        foreach ($q['options'] as $o) {
            $optById[(int)$o['id']] = $o['body'];
        }
    }

    $answersByResponse = [];
    if ($responses) {
        $rids = array_map(fn($r) => (int)$r['id'], $responses);
        $in = implode(',', array_fill(0, count($rids), '?'));
        $ansRows = q_all("SELECT response_id, question_id, option_id FROM poll_answers WHERE response_id IN ($in)", $rids);
        foreach ($ansRows as $ar) {
            $answersByResponse[(int)$ar['response_id']][(int)$ar['question_id']] = $optById[(int)$ar['option_id']] ?? '';
        }
    }

    $header = ['№'];
    foreach ($identityColumns as $col) {
        $header[] = $safeCell($col);
    }
    $header[] = 'Отправлено';
    foreach ($questions as $i => $q) {
        $header[] = $safeCell('Вопрос ' . ($i + 1) . ': ' . $q['body']);
    }
    fputcsv($out, $header, ';');

    foreach ($responses as $i => $r) {
        $pData = $identityColumns ? decode_participant_json($r['participant_json'] ?? null) : [];
        $row = [(string)($i + 1)];
        foreach ($identityColumns as $col) {
            $row[] = $safeCell($pData[$col] ?? '');
        }
        $row[] = (string)$r['created_at'];
        foreach ($questions as $q) {
            $row[] = $safeCell($answersByResponse[(int)$r['id']][(int)$q['id']] ?? '');
        }
        fputcsv($out, $row, ';');
    }
} else {
    $attempts = q_all(
        "SELECT id, started_at, submitted_at, score, max_score, participant_json
         FROM attempts WHERE form_id = ? AND status = 'submitted'
         ORDER BY submitted_at DESC, id DESC",
        [$form['id']]
    );
    if (!$identityColumns) {
        foreach ($attempts as $a) {
            foreach (decode_participant_json($a['participant_json'] ?? null) as $k => $_v) {
                if (!in_array($k, $identityColumns, true)) {
                    $identityColumns[] = $k;
                }
            }
        }
    }

    $hasGrade = ($form['grading_mode'] ?? 'none') !== 'none';
    $header = ['№'];
    foreach ($identityColumns as $col) {
        $header[] = $safeCell($col);
    }
    $header[] = 'Начата';
    $header[] = 'Отправлена';
    $header[] = 'Баллы';
    $header[] = 'Максимум';
    $header[] = 'Процент';
    if ($hasGrade) {
        $header[] = 'Оценка';
    }
    fputcsv($out, $header, ';');

    $totalCount = count($attempts);
    foreach ($attempts as $i => $a) {
        $s = (int)$a['score'];
        $m = (int)$a['max_score'];
        $pct = $m > 0 ? (int)round($s / $m * 100) : 0;
        $pData = $identityColumns ? decode_participant_json($a['participant_json'] ?? null) : [];
        $row = [(string)($totalCount - $i)];
        foreach ($identityColumns as $col) {
            $row[] = $safeCell($pData[$col] ?? '');
        }
        $row[] = (string)$a['started_at'];
        $row[] = (string)$a['submitted_at'];
        $row[] = (string)$s;
        $row[] = (string)$m;
        $row[] = $pct . '%';
        if ($hasGrade) {
            $grade = grade_result($form, $s, $m);
            $row[] = $safeCell($grade ? $grade['label'] : '');
        }
        fputcsv($out, $row, ';');
    }
}

fclose($out);
exit;
