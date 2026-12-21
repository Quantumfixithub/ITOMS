<?php
namespace ITOMS;
/** Housekeeping that runs at most once per UTC day, triggered by the first signed-in request. InfinityFree has no cron, so nothing here depends on a timer. */
class MaintenanceService {
    public static function runDaily(): void {
        try { WorkflowService::tick(); } catch (\Throwable $e) { Logger::exception($e); } // scan and schedule workflows, at most every 15 minutes (own guard)
        $today = gmdate('Y-m-d'); if (Database::setting('last_maintenance', '') === $today) { return; }
        if (!Database::exec('UPDATE settings SET `value`=? WHERE `key`="last_maintenance" AND `value`<>?', [$today, $today])) { return; } // another request got there first
        try { self::run(); } catch (\Throwable $e) { Logger::exception($e); }
    }
    /** @return array<string,int> what was done */
    public static function run(): array {
        $r = ['closed' => 0, 'notifications' => 0, 'audit' => 0, 'logins' => 0];
        $days = (int)Database::setting('auto_close_resolved_days', '0');
        if ($days > 0) {
            foreach (Database::all('SELECT id, reference FROM tickets WHERE status="resolved" AND resolved_at IS NOT NULL AND resolved_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY) LIMIT 200', [$days]) as $t) {
                $n = Database::exec('UPDATE tickets SET status="closed", closed_at=?, version=version+1 WHERE id=? AND status="resolved"', [now_utc(), $t['id']]);
                if ($n) { Database::insert('ticket_history', ['ticket_id' => $t['id'], 'user_id' => null, 'action' => 'status', 'old_value' => 'resolved', 'new_value' => 'closed']); Database::insert('audit_logs', ['user_id' => null, 'action' => 'ticket.auto_close', 'entity' => 'ticket', 'entity_id' => (string)$t['id'], 'detail' => "after $days days resolved"]); $r['closed']++; }
            }
        }
        $nd = (int)Database::setting('retention_notifications_days', '180'); if ($nd >= 30) { $r['notifications'] = Database::exec('DELETE FROM notifications WHERE read_at IS NOT NULL AND created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)', [$nd]); }
        $ad = (int)Database::setting('retention_audit_days', '0'); if ($ad >= 90) { $r['audit'] = Database::exec('DELETE FROM audit_logs WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)', [$ad]); }
        $r['logins'] = Database::exec('DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)');
        $r['resets'] = Database::exec('DELETE FROM password_reset_requests WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)');
        Database::insert('audit_logs', ['user_id' => null, 'action' => 'maintenance.daily', 'entity' => 'system', 'detail' => json_encode($r)]); return $r;
    }
}
