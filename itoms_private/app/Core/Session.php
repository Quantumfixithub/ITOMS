<?php
namespace ITOMS;
class Session {
    public static function start(): void {
        if (session_status() === PHP_SESSION_ACTIVE) { return; }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_name('ITOMSSESS');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        ini_set('session.use_strict_mode', '1'); ini_set('session.use_only_cookies', '1');
        $dir = ITOMS_ROOT . '/storage/sessions';
        if (!is_dir($dir)) { @mkdir($dir, 0750, true); }
        if (is_dir($dir) && is_writable($dir)) { session_save_path($dir); }
        session_start();
        $life = (int)config('session_lifetime', 3600);
        if (isset($_SESSION['_last']) && time() - $_SESSION['_last'] > $life) { self::destroy(); session_start(); $_SESSION['_expired'] = 1; }
        $_SESSION['_last'] = time();
    }
    public static function regenerate(): void { session_regenerate_id(true); }
    public static function destroy(): void {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) { $p = session_get_cookie_params(); setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']); }
        session_destroy();
    }
    public static function flash(string $type, string $msg): void { $_SESSION['_flash'][] = [$type, $msg]; }
    public static function pullFlash(): array { $f = $_SESSION['_flash'] ?? []; unset($_SESSION['_flash']); return $f; }
}
