<?php
/**
 * Попытки прохождения: cookie участника, старт, проверка срока.
 */

declare(strict_types=1);

/** Имя cookie для теста. */
function attempt_cookie(int $formId): string
{
    return 'tb_a' . $formId;
}

/** Имя cookie для опроса. */
function poll_cookie(int $formId): string
{
    return 'tb_p' . $formId;
}

function set_visitor_cookie(string $name, string $value, int $ttl = 2592000): void
{
    setcookie($name, $value, [
        'expires'  => time() + $ttl,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    $_COOKIE[$name] = $value;
}

/** Активная или завершённая попытка этого браузера. */
function attempt_for_visitor(int $formId, bool $refresh = false): ?array
{
    static $cache = [];
    if (!$refresh && array_key_exists($formId, $cache)) {
        return $cache[$formId];
    }
    $token = (string)($_COOKIE[attempt_cookie($formId)] ?? '');
    if ($token === '' || !preg_match('/^[a-f0-9]{32}$/', $token)) {
        return $cache[$formId] = null;
    }
    $row = q_one('SELECT * FROM attempts WHERE web_token = ? AND form_id = ?', [$token, $formId]);
    return $cache[$formId] = $row;
}

/** Отметка об отправленном опросе. */
function poll_already_sent(int $formId): bool
{
    $v = (string)($_COOKIE[poll_cookie($formId)] ?? '');
    return preg_match('/^[a-f0-9]{32}$/', $v) === 1;
}

/**
 * Начинает попытку или возвращает уже начатую.
 * Время окончания фиксируется сервером и не зависит от клиента.
 */
function start_attempt(array $form, array $participant = []): array
{
    $existing = attempt_for_visitor((int)$form['id'], true);
    if ($existing) {
        if ($existing['status'] === 'active' && strtotime($existing['ends_at']) <= time()) {
            q("UPDATE attempts SET status = 'expired' WHERE id = ?", [$existing['id']]);
            $existing['status'] = 'expired';
        }
        return $existing;
    }

    $duration = (int)$form['duration_seconds'];
    $startedAt = time();
    // Без ограничения даём сутки, чтобы попытка не «зависла» навсегда.
    $endsAt = $duration > 0 ? $startedAt + $duration : $startedAt + 86400;

    $webToken = bin2hex(random_bytes(16));
    $participantJson = $participant ? json_encode($participant, JSON_UNESCAPED_UNICODE) : null;
    q(
        'INSERT INTO attempts (form_id, web_token, participant_json, started_at, ends_at, status) VALUES (?, ?, ?, ?, ?, "active")',
        [$form['id'], $webToken, $participantJson, date('Y-m-d H:i:s', $startedAt), date('Y-m-d H:i:s', $endsAt)]
    );
    // Фиксируем факт первой попытки: с этого момента структура формы закреплена.
    if ((int)$form['locked'] === 0) {
        q('UPDATE forms SET locked = 1, started_at = COALESCE(started_at, ?) WHERE id = ?', [now(), $form['id']]);
    }

    set_visitor_cookie(attempt_cookie((int)$form['id']), $webToken);

    return q_one('SELECT * FROM attempts WHERE web_token = ?', [$webToken]);
}

/** Остаток времени в секундах (0, если срок вышел). */
function attempt_remaining(array $attempt): int
{
    return max(0, strtotime($attempt['ends_at']) - time());
}

/**
 * Единая проверка приёма ответа: форма, статус, попытка, срок.
 * Возвращает ['ok' => bool, 'error' => string, 'code' => int].
 */
function guard_submission(array $form, ?array $attempt): array
{
    if ($form['status'] === 'draft') {
        return ['ok' => false, 'code' => 409, 'error' => 'Форма ещё не опубликована.'];
    }
    if ($form['status'] === 'closed') {
        return ['ok' => false, 'code' => 409, 'error' => 'Приём ответов закрыт. Ответ не принят.'];
    }
    if (!$attempt) {
        return ['ok' => false, 'code' => 409, 'error' => 'Попытка не найдена. Начните тест заново по ссылке.'];
    }
    if ($attempt['status'] === 'submitted') {
        return ['ok' => false, 'code' => 409, 'error' => 'Ответ по этой попытке уже принят.'];
    }
    if ($attempt['status'] === 'expired' || strtotime($attempt['ends_at']) <= time()) {
        if ($attempt['status'] !== 'expired') {
            q("UPDATE attempts SET status = 'expired' WHERE id = ?", [$attempt['id']]);
        }
        return ['ok' => false, 'code' => 410, 'error' => 'Время вышло. Ответ не принят.'];
    }
    return ['ok' => true, 'code' => 200, 'error' => ''];
}