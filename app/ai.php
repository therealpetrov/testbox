<?php
/**
 * Генерация вопросов по тексту через Groq Chat Completions API.
 */

declare(strict_types=1);

/**
 * Генерирует вопросы из текста.
 * Возвращает ['ok' => bool, 'questions' => array, 'error' => string].
 */
function ai_generate_questions(string $text, string $formType, int $count, array $kinds): array
{
    global $config;
    $apiKey = trim((string)($config['ai']['groq_api_key'] ?? ''));
    $model = trim((string)($config['ai']['model'] ?? 'openai/gpt-oss-120b'));
    if ($model === '') {
        $model = 'openai/gpt-oss-120b';
    }
    if ($apiKey === '') {
        return [
            'ok'        => false,
            'questions' => [],
            'error'     => 'API-ключ Groq не задан. Добавьте его в config.php в раздел "ai" => ["groq_api_key" => "..."].',
        ];
    }

    $text = clip_multiline($text, 12000);
    if (mb_strlen($text) < 30) {
        return ['ok' => false, 'questions' => [], 'error' => 'Вставьте текст подлиннее (хотя бы пару предложений).'];
    }

    $count = max(1, min(15, $count));
    $isPoll = $formType === 'poll';
    $allowedKinds = [];
    foreach ($kinds as $k) {
        $k = (string)$k;
        if (question_kind_allowed($formType, $k) && !in_array($k, $allowedKinds, true)) {
            $allowedKinds[] = $k;
        }
    }
    if (!$allowedKinds) {
        $allowedKinds = $isPoll ? ['single'] : ['single', 'multi', 'short'];
    }

    $systemPrompt = ai_build_system_prompt($isPoll, $count, $allowedKinds);
    $userPrompt = "Исходный текст (на его основе составь вопросы на языке этого текста):\n\n" . $text;

    $payload = [
        'model'           => $model,
        'temperature'     => 0.3,
        'max_tokens'      => 3500,
        'response_format' => ['type' => 'json_object'],
        'messages'        => [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt],
        ],
    ];

    $headers = [
        'Authorization: Bearer ' . $apiKey,
        'Content-Type: application/json',
    ];

    [$status, $rawBody, $netErr] = ai_post_json(
        'https://api.groq.com/openai/v1/chat/completions',
        $payload,
        $headers
    );

    if ($netErr !== '') {
        return ['ok' => false, 'questions' => [], 'error' => $netErr];
    }

    // Если указанная модель недоступна на аккаунте — подбираем доступную из /v1/models
    if ($status === 404 || $status === 403) {
        $fallbackModel = ai_pick_available_model($apiKey, $model);
        if ($fallbackModel !== '' && $fallbackModel !== $model) {
            $payload['model'] = $fallbackModel;
            [$status, $rawBody, $netErr] = ai_post_json(
                'https://api.groq.com/openai/v1/chat/completions',
                $payload,
                $headers
            );
            if ($netErr !== '') {
                return ['ok' => false, 'questions' => [], 'error' => $netErr];
            }
        }
    }

    $resp = json_decode($rawBody, true);
    if ($status < 200 || $status >= 300) {
        $msg = (string)($resp['error']['message'] ?? '');
        if ($status === 401) {
            return ['ok' => false, 'questions' => [], 'error' => 'Groq отклонил API-ключ (401). Проверьте groq_api_key в config.php.'];
        }
        if ($status === 429) {
            return ['ok' => false, 'questions' => [], 'error' => 'Превышен лимит запросов Groq (429). Подождите минуту и попробуйте снова.'];
        }
        return [
            'ok'        => false,
            'questions' => [],
            'error'     => 'Ошибка Groq API (' . $status . ')' . ($msg !== '' ? ': ' . $msg : '.'),
        ];
    }

    $content = trim((string)($resp['choices'][0]['message']['content'] ?? ''));
    if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $content, $m)) {
        $content = $m[1];
    }
    $parsed = json_decode($content, true);
    if (!is_array($parsed) || !is_array($parsed['questions'] ?? null)) {
        return ['ok' => false, 'questions' => [], 'error' => 'Модель вернула некорректный JSON. Попробуйте сгенерировать ещё раз.'];
    }

    $clean = ai_normalize_questions($parsed['questions'], $formType, $allowedKinds);
    if (!$clean) {
        return ['ok' => false, 'questions' => [], 'error' => 'Не удалось собрать ни одного валидного вопроса из ответа модели. Попробуйте другой текст или тип вопросов.'];
    }

    return ['ok' => true, 'questions' => $clean, 'error' => ''];
}

/** Системная инструкция под формат вопросов testbox. */
function ai_build_system_prompt(bool $isPoll, int $count, array $allowedKinds): string
{
    $kindsStr = implode(', ', $allowedKinds);
    if ($isPoll) {
        return <<<PROMPT
Ты — методист, составляющий вопросы для опроса по тексту.
Верни строго один JSON-объект вида {"questions": [...]} без пояснений и markdown.
Создай ровно {$count} вопросов типа "single" (без правильных ответов, нейтральные варианты для мнения).
Формат элемента:
{"kind":"single","body":"Текст вопроса","points":0,"options":[{"body":"Вариант 1","is_correct":false},{"body":"Вариант 2","is_correct":false}]}
PROMPT;
    }

    return <<<PROMPT
Ты — опытный преподаватель. Составь тест по присланному тексту.
Верни строго один JSON-объект вида {"questions": [...]} без markdown и лишнего текста.
Создай {$count} качественных вопросов, используя только разрешённые типы: {$kindsStr}.

Формат каждого вопроса в массиве "questions":
1) kind = "single" (один правильный из 3–4 вариантов):
   {"kind":"single","body":"Вопрос","points":1,"options":[{"body":"Вариант","is_correct":true},{"body":"Неверный","is_correct":false}]}
   Ровно один элемент должен иметь is_correct: true.
2) kind = "multi" (несколько правильных из 4–5 вариантов):
   {"kind":"multi","body":"Вопрос","points":2,"options":[{"body":"Верный 1","is_correct":true},{"body":"Верный 2","is_correct":true},{"body":"Неверный","is_correct":false}]}
   От 2 до 4 правильных ответов (is_correct: true) и хотя бы 1 неверный.
3) kind = "order" (шаги в правильном хронологическом/логическом порядке, 3–5 шагов):
   {"kind":"order","body":"Расставьте по порядку","points":2,"options":[{"body":"Шаг 1"},{"body":"Шаг 2"},{"body":"Шаг 3"}]}
4) kind = "match" (сопоставление 1 к 1, от 3 до 4 пар, все значения справа УНИКАЛЬНЫ):
   {"kind":"match","body":"Сопоставьте понятия","points":2,"pairs":[{"left":"Термин 1","right":"Определение 1"},{"left":"Термин 2","right":"Определение 2"}]}
5) kind = "short" (краткий точный ответ 1–2 словами или числом):
   {"kind":"short","body":"Вопрос","points":1,"options":[{"body":"точный ответ"},{"body":"синоним если есть"}]}

Все формулировки должны опираться на факты из текста.
PROMPT;
}

/** Запрашивает доступные модели на аккаунте Groq и выбирает подходящую текстовую. */
function ai_pick_available_model(string $apiKey, string $exclude = ''): string
{
    [$code, $raw] = ai_http_request('GET', 'https://api.groq.com/openai/v1/models', null, [
        'Authorization: Bearer ' . $apiKey,
    ]);
    if ($code < 200 || $code >= 300) {
        return '';
    }
    $data = json_decode($raw, true);
    if (!is_array($data['data'] ?? null)) {
        return '';
    }
    $available = [];
    foreach ($data['data'] as $m) {
        $id = (string)($m['id'] ?? '');
        if ($id === '' || $id === $exclude) {
            continue;
        }
        if (isset($m['active']) && $m['active'] === false) {
            continue;
        }
        if (preg_match('/whisper|tts|orpheus|guard|safeguard|embed/i', $id)) {
            continue;
        }
        $available[] = $id;
    }
    if (!$available) {
        return '';
    }
    $preferred = [
        'openai/gpt-oss-120b',
        'openai/gpt-oss-20b',
        'qwen/qwen3-32b',
        'meta-llama/llama-4-maverick-17b-128e-instruct',
        'meta-llama/llama-4-scout-17b-16e-instruct',
        'llama-3.3-70b-versatile',
        'llama-3.1-8b-instant',
    ];
    foreach ($preferred as $p) {
        if (in_array($p, $available, true)) {
            return $p;
        }
    }
    return $available[0];
}

/** Выполняет HTTP-запрос (GET/POST) через cURL или file_get_contents. */
function ai_http_request(string $method, string $url, ?string $body, array $headers): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 45,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $opts);
        $respBody = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($respBody === false) {
            return [0, '', 'Не удалось соединиться с Groq API (' . ($err ?: 'cURL заблокирован хостингом') . ').'];
        }
        return [$code, (string)$respBody, ''];
    }

    if (ini_get('allow_url_fopen')) {
        $http = [
            'method'        => $method,
            'header'        => implode("\r\n", $headers),
            'timeout'       => 45,
            'ignore_errors' => true,
        ];
        if ($body !== null) {
            $http['content'] = $body;
        }
        $ctx = stream_context_create(['http' => $http]);
        $respBody = @file_get_contents($url, false, $ctx);
        if ($respBody === false) {
            return [0, '', 'Не удалось подключиться к Groq API (хостинг блокирует исходящие запросы).'];
        }
        $code = 200;
        if (isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $m)) {
            $code = (int)$m[1];
        }
        return [$code, (string)$respBody, ''];
    }

    return [0, '', 'На сервере отключены cURL и allow_url_fopen для внешних запросов.'];
}

/** Выполняет POST JSON-запрос через cURL или file_get_contents. */
function ai_post_json(string $url, array $payload, array $headers): array
{
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return [0, '', 'Не удалось подготовить запрос к ИИ.'];
    }
    return ai_http_request('POST', $url, $json, $headers);
}

/** Приводит вопросы от модели к строгой структуре редактора testbox. */
function ai_normalize_questions(array $rawList, string $formType, array $allowedKinds): array
{
    $isPoll = $formType === 'poll';
    $out = [];

    foreach ($rawList as $raw) {
        if (!is_array($raw)) {
            continue;
        }
        $kind = (string)($raw['kind'] ?? 'single');
        if ($isPoll) {
            $kind = 'single';
        } elseif (!in_array($kind, $allowedKinds, true)) {
            continue;
        }

        $body = clip((string)($raw['body'] ?? ''), 500);
        if ($body === '') {
            continue;
        }
        $points = $isPoll ? 0 : max(1, min(10, (int)($raw['points'] ?? 1)));

        if ($kind === 'single' || $kind === 'multi') {
            $opts = [];
            $correctCount = 0;
            foreach ((array)($raw['options'] ?? []) as $o) {
                $oBody = is_array($o) ? clip((string)($o['body'] ?? ''), 190) : clip((string)$o, 190);
                if ($oBody === '') {
                    continue;
                }
                $isCor = is_array($o) && !empty($o['is_correct']);
                if ($kind === 'single' && $isCor && $correctCount > 0) {
                    $isCor = false;
                }
                if ($isCor) {
                    $correctCount++;
                }
                $opts[] = ['body' => $oBody, 'is_correct' => $isCor];
            }
            if (count($opts) < 2) {
                continue;
            }
            if (!$isPoll && $correctCount === 0) {
                $opts[0]['is_correct'] = true;
            }
            $out[] = ['kind' => $kind, 'body' => $body, 'points' => $points, 'options' => $opts];
        } elseif ($kind === 'order') {
            $steps = [];
            foreach ((array)($raw['options'] ?? []) as $o) {
                $oBody = is_array($o) ? clip((string)($o['body'] ?? ''), 190) : clip((string)$o, 190);
                if ($oBody !== '') {
                    $steps[] = ['body' => $oBody];
                }
            }
            if (count($steps) < 2) {
                continue;
            }
            $out[] = ['kind' => 'order', 'body' => $body, 'points' => $points, 'options' => $steps];
        } elseif ($kind === 'short') {
            $answers = [];
            foreach ((array)($raw['options'] ?? []) as $o) {
                $oBody = is_array($o) ? clip((string)($o['body'] ?? ''), 190) : clip((string)$o, 190);
                if ($oBody !== '') {
                    $answers[] = ['body' => $oBody];
                }
            }
            if (!$answers) {
                continue;
            }
            $out[] = ['kind' => 'short', 'body' => $body, 'points' => $points, 'options' => $answers];
        } elseif ($kind === 'match') {
            $pairs = [];
            $seenRight = [];
            foreach ((array)($raw['pairs'] ?? []) as $p) {
                if (!is_array($p)) {
                    continue;
                }
                $left = clip((string)($p['left'] ?? $p['left_body'] ?? ''), 190);
                $right = clip((string)($p['right'] ?? $p['right_body'] ?? ''), 190);
                if ($left === '' || $right === '') {
                    continue;
                }
                $rKey = mb_strtolower($right);
                if (isset($seenRight[$rKey])) {
                    continue;
                }
                $seenRight[$rKey] = true;
                $pairs[] = ['left' => $left, 'right' => $right];
            }
            if (count($pairs) < 2) {
                continue;
            }
            $out[] = ['kind' => 'match', 'body' => $body, 'points' => $points, 'pairs' => $pairs];
        }
    }

    return $out;
}
