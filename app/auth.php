<?php
/**
 * Регистрация, вход и текущий пользователь.
 */

declare(strict_types=1);

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $id = (int)($_SESSION['uid'] ?? 0);
    if ($id <= 0) {
        return $user = null;
    }
    $user = q_one('SELECT id, email, created_at FROM users WHERE id = ?', [$id]);
    if (!$user) {
        unset($_SESSION['uid']);
        $user = null;
    }
    return $user;
}

function require_user(): array
{
    $u = current_user();
    if (!$u) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '/dashboard';
        flash('error', 'Войдите, чтобы продолжить.');
        redirect('/login');
    }
    return $u;
}

/**
 * Создаёт пользователя. Возвращает [id, error].
 */
function register_user(string $email, string $password): array
{
    $email = mb_strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return [0, 'Похоже, в адресе опечатка. Проверьте формат: name@example.com'];
    }
    if (mb_strlen($password) < 8) {
        return [0, 'Пароль должен быть не короче 8 символов.'];
    }
    if (q_val('SELECT id FROM users WHERE email = ?', [$email])) {
        return [0, 'Этот адрес уже зарегистрирован. Войдите или восстановите доступ.'];
    }
    q(
        'INSERT INTO users (email, pass_hash, created_at) VALUES (?, ?, ?)',
        [$email, password_hash($password, PASSWORD_DEFAULT), now()]
    );
    return [(int)db()->lastInsertId(), ''];
}

/**
 * Проверяет вход. Возвращает [id, error].
 */
function login_user(string $email, string $password): array
{
    $email = mb_strtolower(trim($email));
    $u = q_one('SELECT id, pass_hash FROM users WHERE email = ?', [$email]);
    // Одинаковое сообщение для неверного адреса и пароля.
    if (!$u || !password_verify($password, $u['pass_hash'])) {
        usleep(250000);
        return [0, 'Не удалось войти. Проверьте адрес и пароль.'];
    }
    if (password_needs_rehash($u['pass_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE users SET pass_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    return [(int)$u['id'], ''];
}

function sign_in(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $userId;
}

function sign_out(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** Простая защита от перебора: не больше 8 попыток за 5 минут на сессию. */
function throttle(string $key, int $max = 8, int $window = 300): bool
{
    $now = time();
    $bucket = $_SESSION['throttle'][$key] ?? ['count' => 0, 'start' => $now];
    if ($now - $bucket['start'] > $window) {
        $bucket = ['count' => 0, 'start' => $now];
    }
    $bucket['count']++;
    $_SESSION['throttle'][$key] = $bucket;
    return $bucket['count'] <= $max;
}