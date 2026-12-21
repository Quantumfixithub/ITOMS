<?php
declare(strict_types=1);
// Application bootstrap: constants, autoloading, configuration, error handling.
if (!defined('ITOMS_ROOT')) { define('ITOMS_ROOT', dirname(__DIR__)); }
require_once ITOMS_ROOT . '/config/constants.php';
require_once __DIR__ . '/Helpers/functions.php';
require_once __DIR__ . '/Helpers/forms.php';

spl_autoload_register(static function (string $class): void {
    $class = ltrim(str_replace('ITOMS\\', '', $class), '\\');
    foreach (['Core','Controllers','Models','Services','Middleware'] as $dir) {
        $f = __DIR__ . "/$dir/$class.php";
        if (is_file($f)) { require_once $f; return; }
    }
});
// Views live in the global namespace; alias the few core classes they use.
foreach (['Auth', 'Session', 'CSRF', 'Database', 'NotificationService', 'Permissions'] as $c) { class_alias('ITOMS\\' . $c, $c); }
// PHPMailer (vendored; no Composer needed on the host)
foreach (['Exception','PHPMailer','SMTP'] as $f) { require_once ITOMS_ROOT . "/lib/PHPMailer/$f.php"; }

$GLOBALS['itoms_config'] = require ITOMS_ROOT . '/config/app.php';
date_default_timezone_set('UTC');

set_exception_handler(static function (Throwable $e): void {
    $errorRef = \ITOMS\Logger::exception($e);
    if (!headers_sent()) { http_response_code(500); }
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/') || str_contains($accept, 'application/json')) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Internal error', 'reference' => $errorRef]);
    } else {
        $debug = config('debug') ? $e->getMessage() : null;
        include ITOMS_ROOT . '/app/Views/errors/500.php';
    }
    exit;
});
set_error_handler(static function (int $no, string $str, string $file, int $line): bool {
    if (!(error_reporting() & $no)) { return false; }
    throw new ErrorException($str, 0, $no, $file, $line);
});
ini_set('display_errors', '0');
