<?php
/**
 * Профиль автора: смена пароля (GET/POST /account).
 */

declare(strict_types=1);

$user = require_user();
$pageTitle = 'Профиль — testbox';
$pageRobots = 'noindex, nofollow';
$ok = flash('ok');
$error = '';

if (is_post()) {
    csrf_check();
    $current = (string)($_POST['current_password'] ?? '');
    $newPass = (string)($_POST['new_password'] ?? '');
    $newPass2 = (string)($_POST['new_password2'] ?? '');

    $row = q_one('SELECT pass_hash FROM users WHERE id = ?', [(int)$user['id']]);
    if (!$row || !password_verify($current, $row['pass_hash'])) {
        $error = 'Текущий пароль указан неверно.';
    } elseif (mb_strlen($newPass) < 8) {
        $error = 'Новый пароль должен быть не короче 8 символов.';
    } elseif ($newPass !== $newPass2) {
        $error = 'Новые пароли не совпадают.';
    } else {
        q(
            'UPDATE users SET pass_hash = ? WHERE id = ?',
            [password_hash($newPass, PASSWORD_DEFAULT), (int)$user['id']]
        );
        session_regenerate_id(true);
        flash('ok', 'Пароль обновлён.');
        redirect('/account');
    }
}

require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap--narrow auth">
    <div class="auth__head">
        <p class="eyebrow">Профиль</p>
        <h1>Смена пароля</h1>
        <p class="muted">Аккаунт: <strong><?= e($user['email']) ?></strong></p>
    </div>

    <?php if ($ok): ?>
        <div class="alert alert--ok" role="status"><?= e($ok) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert--error" role="alert">
            <div>
                <div class="alert__title">Не удалось сменить пароль</div>
                <?= e($error) ?>
            </div>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/account')) ?>" class="card">
        <?= csrf_field() ?>

        <div class="field">
            <label for="current-password">Текущий пароль</label>
            <input type="password" id="current-password" name="current_password" required autocomplete="current-password">
        </div>

        <div class="field">
            <label for="new-password">Новый пароль</label>
            <input type="password" id="new-password" name="new_password" required minlength="8" autocomplete="new-password">
            <p class="hint">Не короче 8 символов.</p>
        </div>

        <div class="field">
            <label for="new-password2">Новый пароль ещё раз</label>
            <input type="password" id="new-password2" name="new_password2" required minlength="8" autocomplete="new-password">
        </div>

        <div class="btn-row" style="margin-top:1.5rem">
            <button class="btn btn--primary" type="submit">Сохранить пароль</button>
            <a class="btn btn--quiet" href="<?= e(url('/dashboard')) ?>">К формам</a>
        </div>
    </form>
</div>
<?php require TB_ROOT . '/app/views/footer.php'; ?>
