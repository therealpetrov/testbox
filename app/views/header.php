<?php
/**
 * Общая шапка страницы.
 * Ожидает: $pageTitle, опционально $pageDescription, $bodyClass, $layout.
 */

declare(strict_types=1);

$pageTitle = $pageTitle ?? 'testbox';
$pageDescription = $pageDescription ?? 'testbox — конструктор онлайн-тестов и опросов: 5 типов вопросов, фото, ИИ-генерация, шкала оценок и таймер на сервере.';
$pageRobots = $pageRobots ?? 'index, follow';
$bodyClass = $bodyClass ?? '';
$user = current_user();
$currentPath = '/' . trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$base = base_path();
if ($base !== '' && str_starts_with($currentPath, $base)) {
    $currentPath = substr($currentPath, strlen($base));
}
if ($currentPath === '') {
    $currentPath = '/';
}
$pageCanonical = $pageCanonical ?? absolute_url($currentPath);
$isActive = static fn(string $p): string => $currentPath === $p ? ' aria-current="page"' : '';
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<meta name="description" content="<?= e($pageDescription) ?>">
<meta name="robots" content="<?= e($pageRobots) ?>">
<meta name="theme-color" content="#f4f1ea">
<?php if (str_starts_with($pageRobots, 'index')): ?>
<link rel="canonical" href="<?= e($pageCanonical) ?>">
<?php endif; ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="testbox">
<meta property="og:locale" content="ru_RU">
<meta property="og:title" content="<?= e($pageTitle) ?>">
<meta property="og:description" content="<?= e($pageDescription) ?>">
<meta property="og:url" content="<?= e($pageCanonical) ?>">
<meta name="twitter:card" content="summary">
<link rel="icon" href="<?= e(url('/assets/favicon.svg')) ?>" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Golos+Text:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset_url('/assets/app.css')) ?>">
<?= $extraHead ?? '' ?>
</head>
<body class="<?= e($bodyClass) ?>">
<a class="skip-link" href="#main">Перейти к содержимому</a>

<header class="site-header">
    <div class="wrap site-header__inner">
        <a class="brand" href="<?= e(url('/')) ?>">
            <svg class="brand__mark" viewBox="0 0 26 26" aria-hidden="true" fill="none">
                <rect x="1" y="1" width="24" height="24" rx="7" stroke="currentColor" stroke-width="1.6"/>
                <path d="M7.5 13.4l3.1 3.1 7.4-7.4" stroke="#b4442a" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            testbox
        </a>

        <nav class="site-nav" aria-label="Основная навигация">
            <?php if ($user): ?>
                <a href="<?= e(url('/dashboard')) ?>"<?= $isActive('/dashboard') ?>>Мои формы</a>
                <a href="<?= e(url('/demo')) ?>" class="hide-sm">Пример</a>
                <a href="<?= e(url('/account')) ?>"<?= $isActive('/account') ?>>Профиль</a>
                <span class="who" title="<?= e($user['email']) ?>"><?= e($user['email']) ?></span>
                <form method="post" action="<?= e(url('/logout')) ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn--quiet btn--sm" type="submit">Выйти</button>
                </form>
            <?php else: ?>
                <a href="<?= e(url('/demo')) ?>" class="hide-sm">Пример</a>
                <a href="<?= e(url('/login')) ?>"<?= $isActive('/login') ?>>Войти</a>
                <a class="btn btn--primary btn--sm" href="<?= e(url('/register')) ?>">Создать форму</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main id="main">