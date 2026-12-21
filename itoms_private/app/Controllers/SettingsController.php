<?php
namespace ITOMS;
class SettingsController extends Controller {
    public function index(): void { $this->view('settings/profile', ['sessions' => Database::all('SELECT ip, user_agent, created_at, revoked_at FROM user_sessions WHERE user_id=? ORDER BY created_at DESC LIMIT 5', [Auth::id()])]); }
    public function profile(): void {
        $d = $this->validate(['full_name' => 'required|max:150', 'phone' => 'max:40', 'theme' => 'required|in:light,dark'], '/settings');
        Database::update('users', ['full_name' => $d['full_name'], 'phone' => $d['phone'] ?: null, 'theme' => $d['theme'], 'notify_email' => empty($_POST['notify_email']) ? 0 : 1, 'notify_inapp' => empty($_POST['notify_inapp']) ? 0 : 1], 'id=?', [Auth::id()]);
        flash('success', 'Preferences saved.'); Response::redirect('/settings');
    }
    public function password(): void {
        $u = Database::one('SELECT * FROM users WHERE id=?', [Auth::id()]); $new = (string)($_POST['new_password'] ?? '');
        if (!password_verify((string)($_POST['current_password'] ?? ''), $u['password_hash'])) { flash('error', 'Current password is incorrect.'); Response::redirect('/settings'); }
        if ($new !== (string)($_POST['new_password2'] ?? '')) { flash('error', 'New passwords do not match.'); Response::redirect('/settings'); }
        if ($e = Auth::passwordProblem($new)) { flash('error', $e); Response::redirect('/settings'); }
        Database::update('users', ['password_hash' => Auth::hash($new)], 'id=?', [$u['id']]);
        Database::update('user_sessions', ['revoked_at' => now_utc()], 'user_id=? AND id<>? AND revoked_at IS NULL', [$u['id'], hash('sha256', session_id())]);
        AuditService::log('password.change', 'user', (string)$u['id']); flash('success', 'Password changed. Other devices were signed out.'); Response::redirect('/settings');
    }
    private const KEYS = ['org_name' => 'Organisation name', 'support_email' => 'Support email', 'loan_max_days' => 'Maximum loan length (days)'];
    public function system(): void {
        $vals = []; foreach (array_keys(self::KEYS) as $k) { $vals[$k] = Database::setting($k, ''); }
        $this->view('settings/system', ['vals' => $vals, 'labels' => self::KEYS, 'mail' => ['enabled' => EmailService::enabled(), 'host' => config('mail.host')], 'logs' => Database::all('SELECT * FROM email_logs ORDER BY id DESC LIMIT 10')]);
    }
    public function saveSystem(): void {
        foreach (self::KEYS as $k => $_) { Database::exec('REPLACE INTO settings (`key`,`value`) VALUES (?,?)', [$k, mb_substr(trim((string)($_POST[$k] ?? '')), 0, 190)]); }
        AuditService::log('settings.update', 'settings'); flash('success', 'Settings saved.'); Response::redirect('/admin/settings');
    }
    public function testMail(): void {
        $to = user()['email']; $ok = EmailService::send($to, 'ITOMS test email', 'If you can read this, SMTP is working.');
        flash($ok ? 'success' : 'error', $ok ? "Test email sent to $to." : 'Could not send. ' . (EmailService::enabled() ? 'Check the SMTP settings in config/local.php and the email log below.' : 'Email is not configured — see docs/INSTALLATION.md.')); Response::redirect('/admin/settings');
    }
    public function backups(): void {
        if (!empty($_GET['job'])) { $this->json(BackupService::step((string)$_GET['job'])); }
        $this->view('settings/backups', ['rows' => Database::all('SELECT b.*, u.full_name FROM system_backups b LEFT JOIN users u ON u.id=b.created_by ORDER BY b.id DESC LIMIT 50'), 'zip' => class_exists('ZipArchive')]);
    }
    public function createBackup(): void {
        $job = BackupService::start(); if (!empty($_POST['files'])) { BackupService::filesBackup(); }
        Response::redirect('/admin/backups?run=' . $job['id']);
    }
    private function find(string $id): array { $b = Database::one('SELECT * FROM system_backups WHERE id=?', [(int)$id]); if (!$b) { Response::abort(404); } return $b; }
    public function downloadBackup(string $id): void {
        $b = $this->find($id); $p = BackupService::path($b); if (!is_file($p)) { Response::abort(404, 'Backup file missing.'); }
        AuditService::log('backup.download', 'backup', $id, $b['filename']);
        header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="' . $b['filename'] . '"'); header('Content-Length: ' . filesize($p)); header('X-Content-Type-Options: nosniff'); readfile($p); exit;
    }
    public function verifyBackup(string $id): void { [$ok, $msg] = BackupService::verify($this->find($id)); flash($ok ? 'success' : 'error', ($ok ? 'Verified. ' : 'Verification failed. ') . $msg); Response::redirect('/admin/backups'); }
    public function deleteBackup(string $id): void { BackupService::delete($this->find($id)); flash('success', 'Backup deleted.'); Response::redirect('/admin/backups'); }
}
