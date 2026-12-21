<?php
declare(strict_types=1);
// PHP built-in server (local dev only): let it serve real files such as /static/*.
if (PHP_SAPI === 'cli-server') {
    $p = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($p && $p !== '/' && is_file(__DIR__ . $p) && $p !== '/index.php') { return false; }
    $dir = rtrim((string)$p, '/'); // Apache's DirectoryIndex equivalent, e.g. /install/ -> /install/index.php
    if ($dir !== '' && is_file(__DIR__ . $dir . '/index.php')) { $_SERVER['SCRIPT_NAME'] = $dir . '/index.php'; require __DIR__ . $dir . '/index.php'; return true; }
}
// Front controller. Private code can live next to htdocs (../app) or in ./itoms_private (InfinityFree layout).
$root = is_dir(__DIR__ . '/../app') ? dirname(__DIR__) : (is_dir(__DIR__ . '/itoms_private') ? __DIR__ . '/itoms_private' : null);
if ($root === null) { http_response_code(500); exit('ITOMS: application folder not found. See docs/INFINITYFREE_DEPLOYMENT.md'); }
define('ITOMS_ROOT', $root);
require ITOMS_ROOT . '/app/bootstrap.php';

if (!is_file(ITOMS_ROOT . '/storage/installed.lock')) {
    $inst = is_dir(__DIR__ . '/install') ? 'install/' : null;
    if ($inst) { header('Location: ' . base_path() . '/install/'); exit; }
    http_response_code(503); exit('ITOMS is not installed yet. Upload the install/ folder and open /install/.');
}
if (config('force_https') && empty($_SERVER['HTTPS']) && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') !== 'https') {
    header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301); exit;
}
// Security headers
header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: DENY'); header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
if (config('force_https')) { header('Strict-Transport-Security: max-age=31536000'); }

\ITOMS\Session::start();
try { \ITOMS\Database::connect(); }
catch (\Throwable $e) { \ITOMS\Logger::error('DB connect: ' . $e->getMessage()); http_response_code(503); $message = 'The database is temporarily unavailable. Try again in a minute.'; include ITOMS_ROOT . '/app/Views/errors/503.php'; exit; }

// Outdated schema guard: after uploading a new version, only the migration screen (and sign-in) works until it has been run.
try { $outdated = (new \ITOMS\MigrationService(\ITOMS\Database::pdo()))->isOutdated(); } catch (\Throwable $e) { $outdated = false; \ITOMS\Logger::error('schema check: ' . $e->getMessage()); }
if ($outdated) {
    $rp = '/' . trim((string)preg_replace('#^' . preg_quote(base_path(), '#') . '#', '', (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)), '/');
    if (!preg_match('#^/(login|logout|admin/migrations(/run)?|forgot|reset)#', $rp)) {
        if (!\ITOMS\Auth::id()) { \ITOMS\Response::redirect('/login'); } // not signed in: send to sign-in so an admin can reach the update screen
        if (\ITOMS\Permissions::allows((int)(\ITOMS\Auth::id() ?? 0), 'system.migrate')) { \ITOMS\Response::redirect('/admin/migrations'); }
        http_response_code(503); header('Retry-After: 300'); $message = 'ITOMS is being updated. Please try again in a few minutes.'; include ITOMS_ROOT . '/app/Views/errors/503.php'; exit;
    }
}

$router = new \ITOMS\Router();
$router->load(ITOMS_ROOT . '/routes/web.php'); $router->load(ITOMS_ROOT . '/routes/api.php');
$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
