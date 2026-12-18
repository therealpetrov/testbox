<?php
/**
 * Сохранение формы (POST /forms/{id}).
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

$locked = (int)$form['locked'] === 1;
$title = clip($_POST['title'] ?? '', 190);
$description = clip_multiline($_POST['description'] ?? '', 1000);
$type = ($_POST['type'] ?? $form['type']) === 'poll' ? 'poll' : 'test';
$durationMinutes = max(0, min(600, (int)($_POST['duration_minutes'] ?? 0)));
$durationSeconds = $durationMinutes * 60;
$requireIdentity = ((string)($_POST['require_identity'] ?? '0')) === '1' ? 1 : 0;
$identityFields = $requireIdentity ? parse_identity_fields_post($_POST['identity_fields'] ?? []) : [];
$shuffleQuestions = ((string)($_POST['shuffle_questions'] ?? '0')) === '1' ? 1 : 0;
$showAnswers = ((string)($_POST['show_answers'] ?? '0')) === '1' ? 1 : 0;
$gradingMode = in_array((string)($_POST['grading_mode'] ?? 'none'), ['none', 'pass', 'scale5'], true)
    ? (string)$_POST['grading_mode']
    : 'none';
$passPercent = max(1, min(100, (int)($_POST['pass_percent'] ?? 60)));
$scale5 = max(1, min(100, (int)($_POST['scale_5'] ?? 85)));
$scale4 = max(1, min($scale5, (int)($_POST['scale_4'] ?? 70)));
$scale3 = max(1, min($scale4, (int)($_POST['scale_3'] ?? 50)));

$rawQuestions = $_POST['q'] ?? [];
if (!is_array($rawQuestions)) {
    $rawQuestions = [];
}

$problems = [];
if ($requireIdentity === 1 && !$identityFields) {
    $problems[] = 'Укажите хотя бы одно поле участника (например, Имя), или переключите форму в анонимный режим.';
}
$structure = [];

$qNum = 0;
foreach ($rawQuestions as $raw) {
    if (!is_array($raw)) {
        continue;
    }
    $qNum++;
    $kind = (string)($raw['kind'] ?? 'single');
    if (!question_kind_allowed($type, $kind)) {
        if ($type === 'poll' && in_array($kind, TB_QUESTION_KINDS, true)) {
            $kind = 'single';
        } else {
            continue;
        }
    }

    $body = clip($raw['body'] ?? '', 500);
    $points = max(0, min(100, (int)($raw['points'] ?? 1)));
    $qid = (int)($raw['id'] ?? 0);

    if ($body === '') {
        $problems[] = 'У вопроса № ' . $qNum . ' пустой текст.';
        continue;
    }

    $question = [
        'id'         => $qid,
        'kind'       => $kind,
        'body'       => $body,
        'image_path' => valid_question_image_path($raw['image_path'] ?? null),
        'points'     => $type === 'poll' ? 0 : $points,
        'options'    => [],
        'pairs'      => [],
        'rights'     => [],
    ];

    if ($kind === 'single') {
        $correctIndex = $raw['correct'] ?? null;
        $optionsRaw = is_array($raw['options'] ?? null) ? $raw['options'] : [];
        foreach ($optionsRaw as $oi => $o) {
            $oBody = clip($o['body'] ?? '', 190);
            if ($oBody === '') {
                continue;
            }
            $question['options'][] = [
                'id'         => (int)($o['id'] ?? 0),
                'body'       => $oBody,
                'is_correct' => ((string)$correctIndex === (string)$oi) ? 1 : 0,
            ];
        }
        if (count($question['options']) < 2) {
            $problems[] = 'В вопросе «' . $body . '» нужно минимум два варианта ответа.';
            continue;
        }
        if ($type === 'test' && array_sum(array_column($question['options'], 'is_correct')) !== 1) {
            $problems[] = 'В вопросе «' . $body . '» отметьте ровно один правильный вариант.';
            continue;
        }
    }

    if ($kind === 'multi') {
        $correctMulti = is_array($raw['correct_multi'] ?? null)
            ? array_map('strval', $raw['correct_multi'])
            : [];
        $optionsRaw = is_array($raw['options'] ?? null) ? $raw['options'] : [];
        foreach ($optionsRaw as $oi => $o) {
            if (!is_array($o)) {
                continue;
            }
            $oBody = clip($o['body'] ?? '', 190);
            if ($oBody === '') {
                continue;
            }
            $question['options'][] = [
                'id'         => (int)($o['id'] ?? 0),
                'body'       => $oBody,
                'is_correct' => in_array((string)$oi, $correctMulti, true) ? 1 : 0,
            ];
        }
        if (count($question['options']) < 2) {
            $problems[] = 'В вопросе «' . $body . '» нужно минимум два варианта ответа.';
            continue;
        }
        if (array_sum(array_column($question['options'], 'is_correct')) < 1) {
            $problems[] = 'В вопросе «' . $body . '» отметьте хотя бы один правильный вариант.';
            continue;
        }
    }

    if ($kind === 'short') {
        $optionsRaw = is_array($raw['options'] ?? null) ? $raw['options'] : [];
        foreach ($optionsRaw as $o) {
            if (!is_array($o)) {
                continue;
            }
            $oBody = clip($o['body'] ?? '', 190);
            if ($oBody === '') {
                continue;
            }
            $question['options'][] = [
                'id'         => (int)($o['id'] ?? 0),
                'body'       => $oBody,
                'is_correct' => 1,
            ];
        }
        if (count($question['options']) < 1) {
            $problems[] = 'В вопросе «' . $body . '» укажите хотя бы один правильный ответ.';
            continue;
        }
    }

    if ($kind === 'order') {
        $optionsRaw = is_array($raw['options'] ?? null) ? $raw['options'] : [];
        foreach ($optionsRaw as $o) {
            $oBody = clip($o['body'] ?? '', 190);
            if ($oBody === '') {
                continue;
            }
            $question['options'][] = [
                'id'         => (int)($o['id'] ?? 0),
                'body'       => $oBody,
                'is_correct' => 0,
            ];
        }
        if (count($question['options']) < 2) {
            $problems[] = 'В вопросе «' . $body . '» нужно минимум два шага.';
            continue;
        }
    }

    if ($kind === 'match') {
        $rightsRaw = is_array($raw['rights'] ?? null) ? $raw['rights'] : [];
        $rightsByKey = [];
        foreach ($rightsRaw as $ri => $r) {
            if (!is_array($r)) {
                continue;
            }
            $rBody = clip($r['body'] ?? '', 190);
            if ($rBody === '') {
                continue;
            }
            $key = (int)$ri;
            $question['rights'][] = [
                'key'  => $key,
                'id'   => (int)($r['id'] ?? 0),
                'body' => $rBody,
            ];
            $rightsByKey[$key] = true;
        }
        $pairsRaw = is_array($raw['pairs'] ?? null) ? $raw['pairs'] : [];
        foreach ($pairsRaw as $p) {
            if (!is_array($p)) {
                continue;
            }
            $leftBody = clip($p['left_body'] ?? '', 190);
            if ($leftBody === '') {
                continue;
            }
            $rawCorrect = $p['correct'] ?? '';
            $rightKey = ($rawCorrect !== '' && $rawCorrect !== null && is_numeric($rawCorrect))
                ? (int)$rawCorrect
                : -1;
            $question['pairs'][] = [
                'id'        => (int)($p['id'] ?? 0),
                'left_body' => $leftBody,
                'right_key' => $rightKey,
            ];
        }
        if (count($question['rights']) < 2 || count($question['pairs']) < 2) {
            $problems[] = 'В вопросе «' . $body . '» нужно минимум две пары и два значения.';
            continue;
        }
        if (count($question['rights']) !== count($question['pairs'])) {
            $problems[] = 'В вопросе «' . $body . '» число пар и значений должно совпадать.';
            continue;
        }
        $missing = false;
        $usedKeys = [];
        foreach ($question['pairs'] as $p) {
            $rk = (int)$p['right_key'];
            if (!isset($rightsByKey[$rk])) {
                $problems[] = 'У пары «' . $p['left_body'] . '» не выбрано значение.';
                $missing = true;
                break;
            }
            if (isset($usedKeys[$rk])) {
                $problems[] = 'Значение выбрано дважды. Каждое значение должно использоваться ровно один раз.';
                $missing = true;
                break;
            }
            $usedKeys[$rk] = true;
        }
        if ($missing) {
            continue;
        }
    }

    $structure[] = $question;
}

if ($type === 'test' && !$structure) {
    $problems[] = 'В тесте должен быть хотя бы один вопрос.';
}

require TB_ROOT . '/app/pages/form_save_locked.php';