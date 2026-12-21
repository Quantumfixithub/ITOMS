<?php
namespace ITOMS;
class ControlCentreController extends Controller {
    public function index(): void {
        $n = fn(string $sql, array $p = []) => (int)Database::val($sql, $p);
        $mig = new MigrationService(Database::pdo());
        $checks = [];
        $checks[] = ['Database schema', $mig->current() >= ITOMS_SCHEMA_VERSION ? 'ok' : 'warn', 'Version ' . $mig->current() . ' of ' . ITOMS_SCHEMA_VERSION . (count($mig->pending()) ? ', ' . count($mig->pending()) . ' update(s) waiting' : ''), '/admin/migrations'];
        $checks[] = ['Debug mode', config('debug') ? 'warn' : 'ok', config('debug') ? 'On. Turn APP_DEBUG off on a live site.' : 'Off', null];
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $checks[] = ['HTTPS', $https ? 'ok' : 'warn', $https ? 'This page was served over HTTPS' : 'This page was not served over HTTPS', null];
        $checks[] = ['Application key', strlen((string)config('key', '')) >= 32 ? 'ok' : 'warn', strlen((string)config('key', '')) >= 32 ? 'Set' : 'Missing or short', null];
        $checks[] = ['Storage folder', is_writable(ITOMS_ROOT . '/storage') ? 'ok' : 'warn', is_writable(ITOMS_ROOT . '/storage') ? 'Writable' : 'Not writable', null];
        $checks[] = ['Email', EmailService::enabled() ? 'ok' : 'info', EmailService::enabled() ? 'Configured' : 'Not configured. Notifications stay in the app.', '/admin/settings'];
        $last = Database::one('SELECT created_at, verified_at FROM system_backups ORDER BY id DESC LIMIT 1');
        $checks[] = ['Last backup', $last ? ($last['verified_at'] ? 'ok' : 'warn') : 'warn', $last ? fmt_dt($last['created_at']) . ($last['verified_at'] ? ', verified' : ', not verified') : 'No backup has been made', '/admin/backups'];
        $checks[] = ['Daily housekeeping', 'info', Database::setting('last_maintenance', '') ?: 'Has not run yet', '/admin/policies'];
        $checks[] = ['AI provider', 'info', AssistantService::aiConfigured() ? 'On' : 'Off (assistant uses built-in rules)', '/admin/assistant'];
        $mods = ModuleService::list();
        $this->view('admin/control', ['checks' => $checks, 'versions' => ['PHP' => PHP_VERSION, 'Database' => (string)Database::val('SELECT VERSION()'), 'Schema' => (string)$mig->current()],
            'mods' => ['on' => count(array_filter($mods, fn($m) => $m['enabled'] || $m['is_core'])), 'total' => count($mods)],
            'work' => [
                ['Tickets with nobody assigned', $n('SELECT COUNT(*) FROM tickets WHERE assignee_id IS NULL AND status IN ("new","open","reopened")'), '/tickets'],
                ['Knowledge articles due for review', $n('SELECT COUNT(*) FROM kb_articles WHERE status="published" AND review_due_at IS NOT NULL AND review_due_at < UTC_DATE()'), '/knowledge?review=due'],
                ['Training lessons still in draft', $n('SELECT COUNT(*) FROM training_lessons WHERE status="draft"'), '/learning/manage'],
                ['Old learning rows waiting for cleanup', array_sum(LearningService::oldCounts()), '/learning/manage'],
                ['Accounts with recent failed sign-ins', $n('SELECT COUNT(DISTINCT email) FROM login_attempts WHERE success=0 AND attempted_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)'), '/audit'],
            ],
            'counts' => ['Users' => $n('SELECT COUNT(*) FROM users WHERE status="active"'), 'Roles' => $n('SELECT COUNT(*) FROM roles'), 'Custom fields' => $n('SELECT COUNT(*) FROM custom_fields WHERE active=1')]]);
    }
    // ---------- modules
    public function modules(): void { $this->view('admin/modules', ['mods' => ModuleService::list()]); }
    public function toggleModule(string $slug): void { $on = ($_POST['on'] ?? '') === '1'; $this->result(ModuleService::toggle($slug, $on), $on ? 'Module turned on.' : 'Module turned off. Its data is kept.', '/admin/modules'); }
    // ---------- custom fields
    public function fields(): void { $this->view('admin/custom_fields', ['tf' => CustomFieldService::fields('ticket', false), 'af' => CustomFieldService::fields('asset', false)]); }
    public function createField(): void { $this->result(CustomFieldService::create((string)($_POST['entity'] ?? ''), $_POST), 'Field added.', '/admin/custom-fields'); }
    public function toggleField(string $id): void { $this->result(CustomFieldService::toggle((int)$id), 'Field updated.', '/admin/custom-fields'); }
    public function deleteField(string $id): void { $this->result(CustomFieldService::delete((int)$id), 'Field deleted.', '/admin/custom-fields'); }
    // ---------- policies
    const POLICY = ['pw_min_length' => [8, 64, 'Minimum password length'], 'login_max_fails' => [3, 20, 'Failed sign-ins before a temporary lock'], 'login_lock_minutes' => [5, 1440, 'Lock time (minutes)'],
        'auto_close_resolved_days' => [0, 365, 'Close resolved tickets after (days, 0 = never)'], 'retention_notifications_days' => [30, 3650, 'Delete read notifications after (days)'], 'retention_audit_days' => [0, 3650, 'Delete audit log entries older than (days, 0 = keep forever, otherwise 90 or more)']];
    public function policies(): void { $v = []; foreach (self::POLICY as $k => $_) { $v[$k] = Database::setting($k, ''); } $this->view('admin/policies', ['vals' => $v, 'spec' => self::POLICY, 'brand' => Database::setting('brand_color', ''), 'last' => Database::setting('last_maintenance', '')]); }
    public function savePolicies(): void {
        $new = [];
        foreach (self::POLICY as $k => [$min, $max, $label]) {
            $raw = trim((string)($_POST[$k] ?? '')); if (!preg_match('/^\d{1,5}$/', $raw)) { flash('error', "$label must be a whole number."); Response::redirect('/admin/policies'); }
            $v = (int)$raw; if ($k === 'retention_audit_days' && $v !== 0 && $v < 90) { flash('error', 'Audit log retention must be 0 (keep forever) or at least 90 days.'); Response::redirect('/admin/policies'); }
            if ($k !== 'retention_audit_days' && $k !== 'auto_close_resolved_days' && ($v < $min || $v > $max)) { flash('error', "$label must be between $min and $max."); Response::redirect('/admin/policies'); }
            if (($k === 'auto_close_resolved_days' || $k === 'retention_audit_days') && $v > $max) { flash('error', "$label must be at most $max."); Response::redirect('/admin/policies'); }
            $new[$k] = (string)$v;
        }
        $bc = trim((string)($_POST['brand_color'] ?? '')); if ($bc !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $bc)) { flash('error', 'Brand colour must look like #2358d6, or be left empty.'); Response::redirect('/admin/policies'); }
        $new['brand_color'] = $bc;
        foreach ($new as $k => $v) { Database::exec('REPLACE INTO settings (`key`,`value`) VALUES (?,?)', [$k, $v]); }
        AuditService::log('policies.update', 'settings', null, json_encode($new)); flash('success', 'Policies saved. A new minimum password length applies to new passwords only.'); Response::redirect('/admin/policies');
    }
    public function runMaintenance(): void { $r = MaintenanceService::run(); Database::exec('REPLACE INTO settings (`key`,`value`) VALUES ("last_maintenance",?)', [gmdate('Y-m-d')]); flash('success', "Housekeeping done: {$r['closed']} ticket(s) closed, {$r['notifications']} notification(s) and {$r['audit']} audit entries removed."); Response::redirect('/admin/policies'); }
    // ---------- custom roles (permissions are edited on the Roles page)
    public function customRoles(): void { $this->view('admin/custom_roles', ['roles' => Database::all('SELECT r.*, (SELECT COUNT(*) FROM user_roles ur WHERE ur.role_id=r.id) users, (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id=r.id) perms FROM roles r ORDER BY r.is_system DESC, r.name')]); }
    public function createRole(): void {
        $name = trim((string)($_POST['name'] ?? '')); $desc = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 255);
        if ($name === '' || mb_strlen($name) > 80) { flash('error', 'Role name is required (80 characters at most).'); Response::redirect('/admin/custom-roles'); }
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $name), '_')); if ($slug === '' || strlen($slug) > 50) { flash('error', 'Use letters and numbers in the role name.'); Response::redirect('/admin/custom-roles'); }
        if (Database::val('SELECT 1 FROM roles WHERE slug=? OR name=?', [$slug, $name])) { flash('error', 'A role with that name already exists.'); Response::redirect('/admin/custom-roles'); }
        $id = Database::insert('roles', ['slug' => $slug, 'name' => $name, 'description' => $desc ?: null, 'is_system' => 0]); Database::exec('INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT ?, id FROM permissions WHERE slug IN ("assistant.use","learning.view","knowledge.view")', [$id]);
        AuditService::log('role.create', 'role', (string)$id, $name); flash('success', 'Role created with basic read access. Set its permissions on the Roles page.'); Response::redirect('/admin/custom-roles');
    }
    public function deleteRole(string $id): void {
        $r = Database::one('SELECT * FROM roles WHERE id=?', [(int)$id]); if (!$r) { Response::abort(404); }
        if ((int)$r['is_system']) { flash('error', 'Built-in roles cannot be deleted.'); Response::redirect('/admin/custom-roles'); }
        if ((int)Database::val('SELECT COUNT(*) FROM user_roles WHERE role_id=?', [$r['id']]) > 0) { flash('error', 'People still have this role. Move them to another role first.'); Response::redirect('/admin/custom-roles'); }
        Database::exec('DELETE FROM role_permissions WHERE role_id=?', [$r['id']]); Database::exec('DELETE FROM roles WHERE id=?', [$r['id']]); AuditService::log('role.delete', 'role', (string)$r['id'], $r['name']); flash('success', 'Role deleted.'); Response::redirect('/admin/custom-roles');
    }
}
