<?php
namespace ITOMS;
class AuthMiddleware { public static function handle(bool $api): void {
    if (Auth::user()) { return; }
    if ($api) { Response::json(['ok' => false, 'error' => 'Not signed in', 'code' => 'auth'], 401); }
    $_SESSION['_intended'] = $_SERVER['REQUEST_URI'] ?? '/'; Response::redirect('/login');
} }
