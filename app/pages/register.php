<?php
/**
 * Регистрация автора.
 */

declare(strict_types=1);

$pageTitle = 'Регистрация — testbox';
$pageDescription = 'Создайте аккаунт автора в testbox и соберите онлайн-тест или опрос за несколько минут без подтверждения почты.';
$error = '';
$email = '';

if (current_user()) {
    redirect('/dashboard');
}

if (is_post()) {
    csrf_check();
    $email = clip($_POST['email'] ?? '', 190);
    $password = (string)($_POST['password'] ?? '');
    $password2 = (string)($_POST['password2'] ?? '');

    if (!throttle('register', 6, 600)) {
        $error = 'Слишком много попыток регистрации. Подождите десять минут.';
    } elseif ($password !== $password2) {
        $error = 'Пароли не совпадают.';
    } else {
        [$uid, $err] = register_user($email, $password);
        if ($uid > 0) {
            sign_in($uid);
            flash('ok', 'Аккаунт создан. Черновик формы можно собрать прямо сейчас.');
            redirect('/dashboard');
        }
        $error = $err;
    }
}

require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap--narrow auth">
    <div class="auth__head">
        <p class="eyebrow">Кабинет автора</p>
        <h1>Регистрация</h1>
        <p class="muted">Нужна, чтобы хранить ваши формы и результаты. Подтверждение почты не требуется — сразу после регистрации можно создавать тест.</p>
    </div>

    <?php if ($error): ?>
        <div class="alert alert--error" role="alert">
            <div>
                <div class="alert__title">Не получилось создать аккаунт</div>
                <?= e($error) ?>
            </div>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/register')) ?>" class="card" novalidate>
        <?= csrf_field() ?>

        <div class="field">
            <label for="email">Почта</label>
            <input type="email" id="email" name="email" value="<?= e($email) ?>" required autocomplete="email" autofocus>
            <p class="hint">Адрес нужен только для входа. Письма сервис не отправляет.</p>
        </div>

        <div class="field">
            <label for="password">Пароль</label>
            <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
            <p class="hint">Не короче 8 символов. Восстановления пароля нет, поэтому сохраните его.</p>
        </div>

        <div class="field">
            <label for="password2">Пароль ещё раз</label>
            <input type="password" id="password2" name="password2" required minlength="8" autocomplete="new-password">
        </div>

        <div class="btn-row" style="margin-top:1.5rem">
            <button class="btn btn--primary" type="submit">Создать аккаунт</button>
            <a class="btn btn--quiet" href="<?= e(url('/login')) ?>">У меня уже есть аккаунт</a>
        </div>

        <p class="hint" style="margin-top:1rem">
            Создавая аккаунт, вы соглашаетесь с
            <a href="<?= e(url('/privacy')) ?>">политикой обработки данных</a>.
        </p>
    </form>
</div>
<?php require TB_ROOT . '/app/views/footer.php'; ?>