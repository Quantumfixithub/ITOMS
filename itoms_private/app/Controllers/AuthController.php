<?php
namespace ITOMS;
class AuthController extends Controller {
    public function loginForm(): void { $this->view('auth/login', ['expired' => !empty($_SESSION['_expired'])], 'auth'); unset($_SESSION['_expired']); }
    public function login(): void {
        $err = Auth::attempt((string)$this->in('email'), (string)($_POST['password'] ?? ''));
        if ($err) { flash('error', $err); $_SESSION['_old'] = ['email' => $this->in('email')]; Response::redirect('/login'); }
        $to = $_SESSION['_intended'] ?? '/'; unset($_SESSION['_intended']);
        $base = base_path(); if ($base && str_starts_with($to, $base)) { $to = substr($to, strlen($base)); }
        Response::redirect(str_starts_with($to, '/') && !str_starts_with($to, '//') && !str_contains($to, '/login') ? $to : '/');
    }
    public function logout(): void { Auth::logout(); Session::start(); flash('success', 'You have been signed out.'); Response::redirect('/login'); }
    public function forgotForm(): void { $this->view('auth/forgot', [], 'auth'); }
    public function forgot(): void {
        $email = mb_substr(strtolower(trim((string)$this->in('email'))), 0, 190); $ip = client_ip();
        // Throttle: 5 requests per address per 15 minutes, 3 per mailbox per hour. A throttled request gets the same answer as any other, so nothing is revealed.
        $byIp = (int)Database::val('SELECT COUNT(*) FROM password_reset_requests WHERE ip=? AND created_at>DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)', [$ip]);
        $byMail = (int)Database::val('SELECT COUNT(*) FROM password_reset_requests WHERE email=? AND created_at>DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR) AND throttled=0', [$email]);
        $throttled = $byIp >= 5 || $byMail >= 3;
        Database::insert('password_reset_requests', ['email' => $email, 'ip' => $ip, 'throttled' => $throttled ? 1 : 0]);
        if ($throttled) { Logger::info('Password reset throttled for ' . $ip); AuditService::log('password.reset_throttled', 'user', null, $ip, null); }
        // Same response whether or not the account exists (no user enumeration).
        $u = $throttled ? null : Database::one('SELECT id, email FROM users WHERE email=? AND status="active"', [$email]);
        if ($u && !Auth::locked($email)) {
            $tok = bin2hex(random_bytes(32));
            Database::update('users', ['reset_token_hash' => hash('sha256', $tok), 'reset_expires_at' => gmdate('Y-m-d H:i:s', time() + 3600)], 'id=?', [$u['id']]);
            $link = (config('url') ?: ((!empty($_SERVER['HTTPS']) ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost'))) . url('/reset?token=' . $tok);
            $sent = EmailService::send($u['email'], 'Reset your ITOMS password', "Use this link within 1 hour to choose a new password:\n$link\n\nIf you did not ask for this, ignore this email.");
            if (!$sent) { Logger::info('Password reset requested for user ' . $u['id'] . ' but email is not configured/failed. Admin can set a password from Users.'); }
            AuditService::log('password.reset_requested', 'user', (string)$u['id'], null, (int)$u['id']);
        }
        flash('success', 'If that email has an account, a reset link is on its way. If email is not set up on this system, ask your IT administrator to reset your password.');
        Response::redirect('/login');
    }
    private function tokenUser(): ?array {
        $t = (string)($_GET['token'] ?? $_POST['token'] ?? ''); if (!preg_match('/^[0-9a-f]{64}$/', $t)) { return null; }
        return Database::one('SELECT id FROM users WHERE reset_token_hash=? AND reset_expires_at>UTC_TIMESTAMP() AND status="active"', [hash('sha256', $t)]);
    }
    public function resetForm(): void {
        if (!$this->tokenUser()) { flash('error', 'That reset link is invalid or has expired.'); Response::redirect('/forgot'); }
        $this->view('auth/reset', ['token' => $_GET['token']], 'auth');
    }
    public function reset(): void {
        $u = $this->tokenUser(); if (!$u) { flash('error', 'That reset link is invalid or has expired.'); Response::redirect('/forgot'); }
        $pw = (string)($_POST['password'] ?? '');
        if ($pw !== (string)($_POST['password2'] ?? '')) { flash('error', 'Passwords do not match.'); Response::redirect('/reset?token=' . rawurlencode((string)($_POST['token'] ?? ''))); }
        if ($p = Auth::passwordProblem($pw)) { flash('error', $p); Response::redirect('/reset?token=' . rawurlencode((string)($_POST['token'] ?? ''))); }
        Database::update('users', ['password_hash' => Auth::hash($pw), 'reset_token_hash' => null, 'reset_expires_at' => null], 'id=?', [$u['id']]);
        Database::update('user_sessions', ['revoked_at' => now_utc()], 'user_id=? AND revoked_at IS NULL', [$u['id']]);
        AuditService::log('password.reset', 'user', (string)$u['id'], null, (int)$u['id']);
        flash('success', 'Password updated. Sign in with your new password.'); Response::redirect('/login');
    }
}
