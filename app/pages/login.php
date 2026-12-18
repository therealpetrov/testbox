<?php
/**
 * Вход автора.
 */

declare(strict_types=1);

$pageTitle = 'Вход — testbox';
$pageDescription = 'Вход в кабинет автора testbox для создания тестов, опросов и просмотра результатов участников.';
$error = '';
$email = '';

if (current_user()) {
    redirect('/dashboard');
}

if (is_post()) {
    csrf_check();
    $email = clip($_POST['email'] ?? '', 190);
    $password = (string)($_POST['password'] ?? '');

    if (!throttle('login', 8, 300)) {
        $error = 'Слишком много попыток входа. Подождите несколько минут.';
    } else {
        [$uid, $err] = login_user($email, $password);
        if ($uid > 0) {
            sign_in($uid);
            $after = $_SESSION['after_login'] ?? '/dashboard';
            unset($_SESSION['after_login']);
            redirect(is_string($after) && str_starts_with($after, '/') ? $after : '/dashboard');
        }
        $error = $err;
    }
}

require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap--narrow auth">
    <div class="auth__head">
        <p class="eyebrow">Кабинет автора</p>
        <h1>Вход</h1>
    </div>

    <?php if ($error): ?>
        <div class="alert alert--error" role="alert">
            <div>
                <div class="alert__title">Проверьте данные</div>
                <?= e($error) ?>
            </div>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/login')) ?>" class="card">
        <?= csrf_field() ?>

        <div class="field">
            <label for="email">Почта</label>
            <input type="email" id="email" name="email" value="<?= e($email) ?>" required autocomplete="email" autofocus>
        </div>

        <div class="field">
            <label for="password">Пароль</label>
            <input type="password" id="password" name="password" required autocomplete="current-password">
            <p class="hint">Забыли пароль? Восстановления нет — понадобится новый аккаунт.</p>
        </div>

        <div class="btn-row" style="margin-top:1.5rem">
            <button class="btn btn--primary" type="submit">Войти</button>
            <a class="btn btn--quiet" href="<?= e(url('/register')) ?>">Создать аккаунт</a>
        </div>
    </form>
</div>
<?php require TB_ROOT . '/app/views/footer.php'; ?>