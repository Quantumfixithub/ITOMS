<?php
namespace ITOMS;
class CsrfMiddleware { public static function handle(): void {
    $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!CSRF::valid($t)) { Response::abort(419, 'Your session expired or the form was invalid. Reload the page and try again.'); }
} }
