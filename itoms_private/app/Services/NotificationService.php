<?php
namespace ITOMS;
class NotificationService {
    /** In-app notification plus (when enabled and the user opted in) an email. Never throws. */
    public static function notify(int $userId, string $title, string $body = '', ?string $link = null, bool $email = true): void {
        try {
            $u = Database::one('SELECT email, notify_email, notify_inapp, full_name FROM users WHERE id=? AND status="active"', [$userId]);
            if (!$u) { return; }
            if ($u['notify_inapp']) { Database::insert('notifications', ['user_id' => $userId, 'title' => mb_substr($title, 0, 190), 'body' => mb_substr($body, 0, 500), 'link' => $link]); }
            if ($email && $u['notify_email']) { EmailService::send($u['email'], $title, $body . ($link ? "\n\n" . (config('url') ?: '') . url($link) : '')); }
        } catch (\Throwable $e) { Logger::error('notify failed: ' . $e->getMessage()); }
    }
    public static function notifyPermission(string $perm, string $title, string $body = '', ?string $link = null, ?int $exclude = null): void {
        $ids = Database::all('SELECT DISTINCT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE u.status="active" AND (r.slug="super_admin" OR p.slug=?)', [$perm]);
        foreach ($ids as $r) { if ($r['id'] != $exclude) { self::notify((int)$r['id'], $title, $body, $link); } }
    }
    public static function unread(int $userId): int { return (int)Database::val('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL', [$userId]); }
}
