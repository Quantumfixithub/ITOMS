<?php
namespace ITOMS;
class Auth {
    private static ?array $user = null; private static bool $loaded = false;
    const MAX_FAILS_EMAIL = 5; const MAX_FAILS_IP = 25; const WINDOW_MIN = 15;

    public static function maxFails(): int { return max(3, min(20, (int)Database::setting('login_max_fails', (string)self::MAX_FAILS_EMAIL))); }
    public static function lockMinutes(): int { return max(5, min(1440, (int)Database::setting('login_lock_minutes', (string)self::WINDOW_MIN))); }
    public static function hash(string $pw): string {
        return defined('PASSWORD_ARGON2ID') ? password_hash($pw, PASSWORD_ARGON2ID) : password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]);
    }
    public static function passwordProblem(string $pw): ?string {
        $min = max(8, min(64, (int)Database::setting('pw_min_length', '10')));
        if (strlen($pw) < $min) { return "Password must be at least $min characters."; }
        if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) { return 'Password must mix letters and numbers.'; }
        return null;
    }
    public static function locked(string $email): bool {
        $since = gmdate('Y-m-d H:i:s', time() - self::lockMinutes() * 60);
        $byEmail = (int)Database::val('SELECT COUNT(*) FROM login_attempts WHERE email=? AND success=0 AND attempted_at>?', [strtolower($email), $since]);
        $byIp = (int)Database::val('SELECT COUNT(*) FROM login_attempts WHERE ip=? AND success=0 AND attempted_at>?', [client_ip(), $since]);
        return $byEmail >= self::maxFails() || $byIp >= self::MAX_FAILS_IP;
    }
    /** @return string|null error message, null on success */
    public static function attempt(string $email, string $password): ?string {
        $email = strtolower(trim($email));
        if (self::locked($email)) { return 'Too many failed attempts. Try again in ' . self::lockMinutes() . ' minutes.'; }
        $u = Database::one('SELECT * FROM users WHERE email=?', [$email]);
        // Always run a hash verify so timing does not reveal whether the account exists.
        $ok = password_verify($password, $u['password_hash'] ?? '$2y$12$invalidinvalidinvalidinvalidinvalidinvalidinvalidinvali');
        if (!$u || !$ok) {
            Database::insert('login_attempts', ['email' => $email, 'ip' => client_ip(), 'success' => 0]);
            AuditService::log('login.failed', 'user', null, $email, $u['id'] ?? null);
            return 'Incorrect email or password.';
        }
        if ($u['status'] !== 'active') { AuditService::log('login.blocked', 'user', (string)$u['id'], 'suspended', (int)$u['id']); return 'This account is suspended. Contact IT.'; }
        if (password_needs_rehash($u['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT)) {
            Database::update('users', ['password_hash' => self::hash($password)], 'id=?', [$u['id']]);
        }
        Session::regenerate();
        $_SESSION['uid'] = (int)$u['id'];
        $sid = hash('sha256', session_id());
        Database::insert('user_sessions', ['id' => $sid, 'user_id' => $u['id'], 'ip' => client_ip(), 'user_agent' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255)]);
        Database::update('users', ['last_login_at' => now_utc(), 'last_login_ip' => client_ip(), 'failed_logins' => 0], 'id=?', [$u['id']]);
        Database::insert('login_attempts', ['email' => $email, 'ip' => client_ip(), 'success' => 1]);
        AuditService::log('login.success', 'user', (string)$u['id'], null, (int)$u['id']);
        return null;
    }
    public static function logout(): void {
        if (isset($_SESSION['uid'])) {
            Database::update('user_sessions', ['revoked_at' => now_utc()], 'id=?', [hash('sha256', session_id())]);
            AuditService::log('logout', 'user', (string)$_SESSION['uid']);
        }
        Session::destroy();
    }
    public static function user(): ?array {
        if (self::$loaded) { return self::$user; }
        self::$loaded = true;
        if (empty($_SESSION['uid'])) { return null; }
        $u = Database::one('SELECT u.*, d.name AS department FROM users u LEFT JOIN departments d ON d.id=u.department_id WHERE u.id=?', [$_SESSION['uid']]);
        $sess = Database::one('SELECT revoked_at FROM user_sessions WHERE id=?', [hash('sha256', session_id())]);
        if (!$u || $u['status'] !== 'active' || ($sess && $sess['revoked_at'])) { self::$user = null; Session::destroy(); Session::start(); return null; }
        $u['roles'] = Permissions::roles((int)$u['id']);
        return self::$user = $u;
    }
    public static function id(): ?int { $u = self::user(); return $u ? (int)$u['id'] : null; }
    public static function can(string $perm): bool { $id = self::id(); return $id !== null && Permissions::allows($id, $perm); }
    public static function hasRole(string $slug): bool { foreach ((self::user()['roles'] ?? []) as $r) { if ($r['slug'] === $slug) { return true; } } return false; }
    public static function isStaff(): bool { return self::can('tickets.view_all'); }
    public static function reset(): void { self::$user = null; self::$loaded = false; }
}
