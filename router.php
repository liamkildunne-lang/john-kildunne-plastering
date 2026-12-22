<?php
declare(strict_types=1);
/**
 * Router for PHP built-in dev server only:
 *   php -S 127.0.0.1:8088 -t public router.php
 * Mirrors Nginx rewrite rules on the Hostinger VPS.
 */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$full = __DIR__ . '/public' . $path;

if ($path === '/sitemap.xml') {
    $_GET['r'] = 'sitemap.xml';
    require __DIR__ . '/public/api/index.php';
    return true;
}
if (str_starts_with($path, '/api/')) {
    require __DIR__ . '/public/api/index.php';
    return true;
}
if ($path === '/app' || $path === '/app/') {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/public/app/index.html');
    return true;
}
if ($path === '/admin') {
    header('Location: /admin/', true, 301);
    return true;
}
if ($path === '/admin/' || $path === '/admin/index.php') {
    require __DIR__ . '/public/admin/index.php';
    return true;
}
if (is_file($full) && !str_ends_with($path, '.sqlite')) {
    return false;
}
require __DIR__ . '/public/index.php';
return true;
