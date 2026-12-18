<?php
/**
 * testbox — единственная точка входа.
 * Все запросы приходят сюда и разбираются по пути.
 */

declare(strict_types=1);

$bootstrap = is_file(__DIR__ . '/app/bootstrap.php')
    ? __DIR__ . '/app/bootstrap.php'
    : dirname(__DIR__) . '/app/bootstrap.php';
require $bootstrap;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = base_path();
if ($base !== '' && str_starts_with($rawPath, $base)) {
    $rawPath = substr($rawPath, strlen($base));
}
$path = '/' . trim($rawPath, '/');

// ---------- Публичные страницы ----------
if ($path === '/robots.txt' && $method === 'GET') {
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: public, max-age=3600');
    header_remove('Pragma');
    $base = base_path();
    echo "User-agent: *\n";
    echo "Allow: " . ($base !== '' ? $base . '/' : '/') . "\n";
    echo "Disallow: " . url('/dashboard') . "\n";
    echo "Disallow: " . url('/account') . "\n";
    echo "Disallow: " . url('/forms/') . "\n";
    echo "Disallow: " . url('/f/') . "\n";
    echo "Disallow: " . url('/logout') . "\n\n";
    echo "Sitemap: " . absolute_url('/sitemap.xml') . "\n";
    exit;
}

if ($path === '/sitemap.xml' && $method === 'GET') {
    header('Content-Type: application/xml; charset=UTF-8');
    header('Cache-Control: public, max-age=3600');
    header_remove('Pragma');
    $urls = [
        ['/', '1.0', 'weekly'],
        ['/demo', '0.8', 'weekly'],
        ['/register', '0.7', 'monthly'],
        ['/login', '0.6', 'monthly'],
        ['/privacy', '0.4', 'yearly'],
        ['/offer', '0.4', 'yearly'],
    ];
    echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
    echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
    foreach ($urls as [$loc, $prio, $freq]) {
        echo "  <url>\n";
        echo "    <loc>" . e(absolute_url($loc)) . "</loc>\n";
        echo "    <changefreq>" . $freq . "</changefreq>\n";
        echo "    <priority>" . $prio . "</priority>\n";
        echo "  </url>\n";
    }
    echo "</urlset>\n";
    exit;
}

if ($path === '/' && $method === 'GET') {
    require TB_ROOT . '/app/pages/home.php';
    exit;
}

if ($path === '/login') {
    require TB_ROOT . '/app/pages/login.php';
    exit;
}

if ($path === '/register') {
    require TB_ROOT . '/app/pages/register.php';
    exit;
}

if ($path === '/logout' && $method === 'POST') {
    csrf_check();
    sign_out();
    flash('ok', 'Вы вышли из кабинета.');
    redirect('/');
    exit;
}

if ($path === '/dashboard' && $method === 'GET') {
    require TB_ROOT . '/app/pages/dashboard.php';
    exit;
}

if ($path === '/account') {
    require TB_ROOT . '/app/pages/account.php';
    exit;
}

if ($path === '/demo' && $method === 'GET') {
    require TB_ROOT . '/app/pages/demo.php';
    exit;
}

if ($path === '/privacy' && $method === 'GET') {
    $docTitle = 'Политика обработки данных';
    $docName = 'privacy';
    require TB_ROOT . '/app/views/doc.php';
    exit;
}

if ($path === '/offer' && $method === 'GET') {
    $docTitle = 'Публичная оферта';
    $docName = 'offer';
    require TB_ROOT . '/app/views/doc.php';
    exit;
}

// ---------- Формы автора ----------
if ($path === '/forms/new' && $method === 'POST') {
    csrf_check();
    require TB_ROOT . '/app/pages/form_new.php';
    exit;
}

if (preg_match('#^/forms/(\d+)$#', $path, $m)) {
    $formId = (int)$m[1];
    if ($method === 'GET') {
        require TB_ROOT . '/app/pages/form_edit.php';
        exit;
    }
    if ($method === 'POST') {
        csrf_check();
        require TB_ROOT . '/app/pages/form_save.php';
        exit;
    }
}

if (preg_match('#^/forms/(\d+)/(publish|close|reopen|copy|delete)$#', $path, $m)) {
    if ($method === 'POST') {
        $formId = (int)$m[1];
        $formAction = $m[2];
        csrf_check();
        require TB_ROOT . '/app/pages/form_action.php';
        exit;
    }
}

if (preg_match('#^/forms/(\d+)/results$#', $path, $m) && $method === 'GET') {
    $formId = (int)$m[1];
    require TB_ROOT . '/app/pages/results.php';
    exit;
}

if (preg_match('#^/forms/(\d+)/export$#', $path, $m) && $method === 'GET') {
    $formId = (int)$m[1];
    require TB_ROOT . '/app/pages/results_export.php';
    exit;
}

if (preg_match('#^/forms/(\d+)/attempts/(\d+)$#', $path, $m) && $method === 'GET') {
    $formId = (int)$m[1];
    $attemptId = (int)$m[2];
    require TB_ROOT . '/app/pages/attempt_view.php';
    exit;
}

if (preg_match('#^/forms/(\d+)/ai$#', $path, $m) && $method === 'POST') {
    $formId = (int)$m[1];
    require TB_ROOT . '/app/pages/form_ai.php';
    exit;
}

if (preg_match('#^/forms/(\d+)/upload$#', $path, $m) && $method === 'POST') {
    $formId = (int)$m[1];
    require TB_ROOT . '/app/pages/form_upload.php';
    exit;
}

// ---------- Прохождение ----------
if (preg_match('#^/f/([a-f0-9]{16})$#', $path, $m)) {
    $token = $m[1];
    require TB_ROOT . '/app/pages/public_start.php';
    exit;
}

if (preg_match('#^/f/([a-f0-9]{16})/take$#', $path, $m) && in_array($method, ['GET', 'POST'], true)) {
    $token = $m[1];
    require TB_ROOT . '/app/pages/public_take.php';
    exit;
}

if (preg_match('#^/f/([a-f0-9]{16})/submit$#', $path, $m) && $method === 'POST') {
    $token = $m[1];
    require TB_ROOT . '/app/pages/public_submit.php';
    exit;
}

if (preg_match('#^/f/([a-f0-9]{16})/done$#', $path, $m) && $method === 'GET') {
    $token = $m[1];
    require TB_ROOT . '/app/pages/public_done.php';
    exit;
}

// ---------- 404 ----------
http_response_code(404);
$errorTitle = 'Страница не найдена';
$errorText = 'Возможно, ссылка устарела или в адресе опечатка.';
require TB_ROOT . '/app/views/error.php';