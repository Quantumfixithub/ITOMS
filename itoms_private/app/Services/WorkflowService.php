<?php
namespace ITOMS;
/**
 * Workflow automation (Phase 15): trigger -> conditions -> actions, built for shared hosting with no background workers.
 *  - Event triggers (ticket created, status changed) run inside the request that caused them.
 *  - Scan and schedule triggers run from tick(): on a signed-in request at most every 15 minutes, or from a real cron URL if the host has one.
 * Safety: a workflow can never start another workflow (depth guard), each run is recorded once per subject (unique key, so no duplicate
 * notifications), one workflow is capped per hour, actions come from a fixed list, and any failure is logged and never reaches the user.
 */
class WorkflowService {
    const TRIGGERS = [
        'ticket_created' => ['A ticket is created', 'ticket', 'event'],
        'ticket_status_changed' => ['A ticket changes status (once per ticket and status)', 'ticket', 'event'],
        'ticket_overdue' => ['A ticket passes its resolution target', 'ticket', 'scan'],
        'ticket_due_soon' => ['A ticket is within N hours of its resolution target', 'ticket', 'scan'],
        'asset_warranty_expiring' => ['An asset warranty ends within N days', 'asset', 'scan'],
        'asset_maintenance_due' => ['Scheduled asset maintenance is due within N days', 'asset', 'scan'],
        'schedule' => ['On a schedule (hourly, daily or weekly)', 'summary', 'schedule'],
    ];
    const COND_FIELDS = [
        'ticket' => ['priority' => 'Priority', 'status' => 'Status', 'category_id' => 'Category', 'subject' => 'Subject', 'assignee' => 'Assignee', 'department' => 'Requester department'],
        'asset' => ['category_id' => 'Category', 'status' => 'Status', 'name' => 'Name'],
        'summary' => [],
    ];
    const OPS = ['eq' => 'is', 'ne' => 'is not', 'contains' => 'contains'];
    const ACTIONS = [
        'notify_permission' => ['Notify everyone who has a permission', 'any'],
        'notify_assignee' => ['Notify the assigned technician', 'ticket'],
        'notify_requester' => ['Notify the person who raised the ticket', 'ticket'],
        'set_priority' => ['Set the ticket priority', 'ticket'],
        'assign_least_loaded' => ['Assign an unassigned ticket to the technician with the fewest open tickets', 'ticket'],
        'add_note' => ['Add an internal note to the ticket', 'ticket'],
        'summary' => ['Send an operations summary to everyone who has a permission', 'summary'],
    ];
    /** Permissions a workflow may notify. Fixed list so a workflow cannot be used to message arbitrary groups. */
    const NOTIFY_PERMS = ['tickets.assign' => 'People who assign tickets', 'tickets.update' => 'IT technicians', 'tickets.view_all' => 'Everyone who sees all tickets', 'assets.view' => 'Asset managers', 'reports.view' => 'People who read reports', 'changes.approve' => 'Change approvers', 'workflows.manage' => 'Workflow administrators'];
    const MAX_ACTIONS = 5; const MAX_CONDITIONS = 4; const HOURLY_CAP = 200; const SCAN_LIMIT = 200; const RETRY_MAX = 3;
    private static bool $running = false;

    // ---------- validation of a definition coming from the form
    /** @return array{0:?array,1:?string} [clean row, error] */
    public static function clean(array $in): array {
        $name = trim((string)($in['name'] ?? '')); if ($name === '' || mb_strlen($name) > 120) { return [null, 'Give the workflow a name of up to 120 characters.']; }
        $trig = (string)($in['trigger_type'] ?? ''); if (!isset(self::TRIGGERS[$trig])) { return [null, 'Choose when the workflow should run.']; }
        [, $subject, $kind] = self::TRIGGERS[$trig]; $schedule = null; $threshold = null;
        if ($kind === 'schedule') { $schedule = (string)($in['schedule'] ?? ''); if (!in_array($schedule, ['hourly', 'daily', 'weekly'], true)) { return [null, 'Choose how often it should run.']; } }
        if (in_array($trig, ['ticket_due_soon', 'asset_warranty_expiring', 'asset_maintenance_due'], true)) { $threshold = (int)($in['threshold'] ?? 0); if ($threshold < 1 || $threshold > 365) { return [null, 'Enter a number between 1 and 365 for the lead time.']; } }
        $conds = []; foreach ((array)($in['cond_field'] ?? []) as $i => $f) {
            $f = (string)$f; if ($f === '') { continue; } $op = (string)($in['cond_op'][$i] ?? 'eq'); $val = trim((string)($in['cond_value'][$i] ?? ''));
            if (!isset(self::COND_FIELDS[$subject][$f])) { return [null, 'That condition field is not available for this trigger.']; } if (!isset(self::OPS[$op])) { return [null, 'Unknown condition operator.']; }
            if ($val === '' && $f !== 'assignee') { return [null, 'Fill in the value for every condition you use.']; } if (mb_strlen($val) > 100) { return [null, 'A condition value is too long.']; }
            if ($f === 'priority' && !isset(TICKET_PRIORITIES[$val])) { return [null, 'Unknown priority in a condition.']; } if ($f === 'status' && $subject === 'ticket' && !isset(TICKET_STATUSES[$val])) { return [null, 'Unknown status in a condition.']; }
            if ($f === 'category_id' && !ctype_digit($val)) { return [null, 'Pick a category for the category condition.']; } if ($f === 'assignee') { $val = $val === 'any' ? 'any' : 'none'; }
            $conds[] = ['field' => $f, 'op' => $op, 'value' => $val]; if (count($conds) > self::MAX_CONDITIONS) { return [null, 'Use at most ' . self::MAX_CONDITIONS . ' conditions.']; }
        }
        $acts = []; foreach ((array)($in['act_type'] ?? []) as $i => $a) {
            $a = (string)$a; if ($a === '') { continue; } if (!isset(self::ACTIONS[$a])) { return [null, 'Unknown action.']; } $need = self::ACTIONS[$a][1];
            if ($need !== 'any' && $need !== $subject) { return [null, 'The action "' . self::ACTIONS[$a][0] . '" does not fit this trigger.']; }
            $p = ['type' => $a]; $arg = trim((string)($in['act_arg'][$i] ?? '')); $msg = trim((string)($in['act_msg'][$i] ?? ''));
            if (in_array($a, ['notify_permission', 'summary'], true)) { if (!isset(self::NOTIFY_PERMS[$arg])) { return [null, 'Choose who should be notified.']; } $p['perm'] = $arg; }
            if ($a === 'set_priority') { if (!isset(TICKET_PRIORITIES[$arg])) { return [null, 'Choose a priority to set.']; } $p['priority'] = $arg; }
            if (in_array($a, ['notify_permission', 'notify_assignee', 'notify_requester', 'add_note'], true)) { if ($msg === '' || mb_strlen($msg) > 250) { return [null, 'Write a message of up to 250 characters for "' . self::ACTIONS[$a][0] . '".']; } $p['message'] = $msg; }
            $acts[] = $p; if (count($acts) > self::MAX_ACTIONS) { return [null, 'Use at most ' . self::MAX_ACTIONS . ' actions.']; }
        }
        if (!$acts) { return [null, 'Add at least one action.']; }
        return [['name' => $name, 'description' => mb_substr(trim((string)($in['description'] ?? '')), 0, 300) ?: null, 'trigger_type' => $trig, 'conditions' => $conds ? json_encode($conds) : null, 'actions' => json_encode($acts), 'schedule' => $schedule, 'threshold' => $threshold], null];
    }

    // ---------- event entry point, called from TicketService::history()
    public static function fire(string $trigger, array $ctx): void {
        if (self::$running) { return; } // a workflow never starts another workflow
        try {
            $rows = Database::all('SELECT * FROM workflows WHERE trigger_type=? AND enabled=1', [$trigger]); if (!$rows) { return; }
            self::$running = true; $tid = (int)($ctx['ticket_id'] ?? 0); if ($tid < 1) { return; }
            foreach ($rows as $wf) { self::execute($wf, 'ticket', $tid, $trigger === 'ticket_status_changed' ? "ticket:$tid:" . preg_replace('/\W/', '', (string)($ctx['to'] ?? '')) : "ticket:$tid"); }
        } catch (\Throwable $e) { Logger::exception($e); } finally { self::$running = false; }
    }

    // ---------- scan and schedule entry point
    /** Runs at most every 15 minutes unless forced. Returns a short report. */
    public static function tick(bool $force = false): array {
        $out = ['scanned' => 0, 'runs' => 0, 'skipped' => 'no'];
        if (self::$running) { return $out; }
        if (!$force) { $now = time(); $last = (int)Database::setting('workflow_last_tick', 0); if ($now - $last < 900) { $out['skipped'] = 'too soon'; return $out; }
            if (!Database::exec('UPDATE settings SET `value`=? WHERE `key`="workflow_last_tick" AND `value`=?', [(string)$now, (string)$last])) { $out['skipped'] = 'another request'; return $out; } } // compare-and-swap: only one request runs the scan
        else { Database::exec('REPLACE INTO settings (`key`,`value`) VALUES ("workflow_last_tick", ?)', [(string)time()]); }
        try {
            self::$running = true;
            foreach (Database::all('SELECT * FROM workflows WHERE enabled=1 AND trigger_type IN ("ticket_overdue","ticket_due_soon","asset_warranty_expiring","asset_maintenance_due","schedule")') as $wf) {
                $before = (int)Database::val('SELECT COUNT(*) FROM workflow_runs WHERE workflow_id=?', [$wf['id']]); $out['scanned']++;
                try { self::scan($wf); } catch (\Throwable $e) { Logger::exception($e); }
                $out['runs'] += (int)Database::val('SELECT COUNT(*) FROM workflow_runs WHERE workflow_id=?', [$wf['id']]) - $before;
            }
            if (random_int(1, 30) === 1) { Database::exec('DELETE FROM workflow_runs WHERE started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 90 DAY)'); }
        } catch (\Throwable $e) { Logger::exception($e); } finally { self::$running = false; }
        return $out;
    }
    private static function scan(array $wf): void {
        $lim = self::SCAN_LIMIT; $t = $wf['trigger_type']; $th = (int)$wf['threshold'];
        if ($t === 'ticket_overdue') { foreach (Database::all('SELECT t.id, s.resolution_due_at d FROM tickets t JOIN ticket_sla s ON s.ticket_id=t.id WHERE t.status IN ("new","open","assigned","in_progress","pending_user","pending_vendor","pending_approval","reopened") AND s.resolution_due_at < UTC_TIMESTAMP() ORDER BY s.resolution_due_at LIMIT ' . $lim) as $r) { if (!self::execute($wf, 'ticket', (int)$r['id'], 'ticket:' . $r['id'] . ':overdue:' . $r['d'])) { break; } } }
        elseif ($t === 'ticket_due_soon') { foreach (Database::all('SELECT t.id, s.resolution_due_at d FROM tickets t JOIN ticket_sla s ON s.ticket_id=t.id WHERE t.status IN ("new","open","assigned","in_progress","pending_user","pending_vendor","pending_approval","reopened") AND s.resolution_due_at >= UTC_TIMESTAMP() AND s.resolution_due_at < DATE_ADD(UTC_TIMESTAMP(), INTERVAL ' . max(1, $th) . ' HOUR) ORDER BY s.resolution_due_at LIMIT ' . $lim) as $r) { if (!self::execute($wf, 'ticket', (int)$r['id'], 'ticket:' . $r['id'] . ':soon:' . $r['d'])) { break; } } }
        elseif ($t === 'asset_warranty_expiring') { foreach (Database::all('SELECT id, warranty_expiry d FROM assets WHERE status NOT IN ("disposed","retired") AND warranty_expiry BETWEEN UTC_DATE() AND DATE_ADD(UTC_DATE(), INTERVAL ' . max(1, $th) . ' DAY) ORDER BY warranty_expiry LIMIT ' . $lim) as $r) { if (!self::execute($wf, 'asset', (int)$r['id'], 'asset:' . $r['id'] . ':warranty:' . $r['d'])) { break; } } }
        elseif ($t === 'asset_maintenance_due') { foreach (Database::all('SELECT a.id, s.id sid, s.next_due d FROM asset_maintenance_schedules s JOIN assets a ON a.id=s.asset_id WHERE s.active=1 AND a.status NOT IN ("disposed","retired") AND s.next_due <= DATE_ADD(UTC_DATE(), INTERVAL ' . max(1, $th) . ' DAY) ORDER BY s.next_due LIMIT ' . $lim) as $r) { if (!self::execute($wf, 'asset', (int)$r['id'], 'asset:' . $r['id'] . ':maint:' . $r['sid'] . ':' . $r['d'])) { break; } } }
        elseif ($t === 'schedule') { $b = ['hourly' => gmdate('Y-m-d-H'), 'daily' => gmdate('Y-m-d'), 'weekly' => gmdate('o-\WW')][$wf['schedule']] ?? gmdate('Y-m-d'); self::execute($wf, 'summary', 0, 'sched:' . $b); }
    }

    // ---------- one run
    /** @return bool false when the hourly cap stops further runs of this workflow */
    public static function execute(array $wf, string $stype, int $sid, string $dedupe, bool $retry = false): bool {
        $wid = (int)$wf['id'];
        if (!$retry) {
            if ((int)Database::val('SELECT COUNT(*) FROM workflow_runs WHERE workflow_id=? AND started_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR)', [$wid]) >= self::HOURLY_CAP) { return false; }
            if (Database::exec('INSERT IGNORE INTO workflow_runs (workflow_id, subject_type, subject_id, dedupe_key, status, message) VALUES (?,?,?,?,"skipped","started")', [$wid, $stype, $sid, mb_substr($dedupe, 0, 90)]) < 1) { return true; } // already handled: no duplicate
        }
        $run = (int)Database::val('SELECT id FROM workflow_runs WHERE workflow_id=? AND dedupe_key=?', [$wid, mb_substr($dedupe, 0, 90)]);
        $subject = $stype === 'ticket' ? Database::one('SELECT t.*, c.name category FROM tickets t JOIN ticket_categories c ON c.id=t.category_id WHERE t.id=?', [$sid]) : ($stype === 'asset' ? Database::one('SELECT a.*, c.name category FROM assets a LEFT JOIN asset_categories c ON c.id=a.category_id WHERE a.id=?', [$sid]) : []);
        $done = function (string $status, string $msg) use ($run, $wid) { Database::exec('UPDATE workflow_runs SET status=?, message=?, finished_at=UTC_TIMESTAMP() WHERE id=?', [$status, mb_substr($msg, 0, 500), $run]); Database::exec('UPDATE workflows SET last_run_at=UTC_TIMESTAMP() WHERE id=?', [$wid]); };
        if (!$subject && $stype !== 'summary') { $done('failed', 'The record no longer exists.'); return true; }
        if (!self::matches((array)json_decode((string)$wf['conditions'], true), $stype, $subject)) { $done('skipped', 'Conditions not met.'); return true; }
        $was = self::$running; self::$running = true; $log = [];
        try { foreach ((array)json_decode((string)$wf['actions'], true) as $a) { $log[] = self::act($a, $stype, $subject); } $done('success', implode(' ', $log)); }
        catch (\Throwable $e) { Logger::exception($e); $done('failed', ($log ? implode(' ', $log) . ' ' : '') . 'Error: ' . mb_substr($e->getMessage(), 0, 160)); }
        finally { self::$running = $was; }
        return true;
    }
    public static function retry(int $runId): ?string {
        $r = Database::one('SELECT r.*, w.* , r.id run_id, r.status rstatus, r.attempts attempts FROM workflow_runs r JOIN workflows w ON w.id=r.workflow_id WHERE r.id=?', [$runId]); if (!$r) { return 'Run not found.'; }
        if ($r['rstatus'] !== 'failed') { return 'Only failed runs can be retried.'; } if ((int)$r['attempts'] >= self::RETRY_MAX) { return 'This run has already been retried ' . self::RETRY_MAX . ' times.'; }
        Database::exec('UPDATE workflow_runs SET attempts=attempts+1 WHERE id=?', [$runId]); self::execute($r, (string)$r['subject_type'], (int)$r['subject_id'], (string)$r['dedupe_key'], true); return null;
    }
    private static function matches(array $conds, string $stype, array $s): bool {
        foreach ($conds as $c) {
            $f = $c['field']; $v = (string)$c['value'];
            $have = match ($f) { 'assignee' => $s['assignee_id'] ? 'any' : 'none', 'department' => (string)($s['requester_department'] ?? ''), default => (string)($s[$f] ?? '') };
            $ok = match ($c['op']) { 'eq' => mb_strtolower($have) === mb_strtolower($v), 'ne' => mb_strtolower($have) !== mb_strtolower($v), 'contains' => $v !== '' && mb_stripos($have, $v) !== false, default => false };
            if (!$ok) { return false; }
        } return true;
    }
    private static function text(string $tpl, string $stype, array $s): string {
        $map = $stype === 'ticket' ? ['{reference}' => $s['reference'] ?? '', '{subject}' => $s['subject'] ?? '', '{priority}' => $s['priority'] ?? '', '{status}' => $s['status'] ?? ''] : ($stype === 'asset' ? ['{asset}' => ($s['name'] ?? '') . ' (' . ($s['asset_tag'] ?? '') . ')', '{date}' => (string)($s['warranty_expiry'] ?? '')] : []);
        return mb_substr(strtr($tpl, array_map(fn($x) => (string)$x, $map)), 0, 400);
    }
    private static function link(string $stype, array $s): ?string { return $stype === 'ticket' ? '/tickets/' . $s['id'] : ($stype === 'asset' ? '/assets/' . $s['id'] : null); }
    private static function act(array $a, string $stype, array $s): string {
        $type = $a['type'] ?? '';
        switch ($type) {
            case 'notify_permission': NotificationService::notifyPermission($a['perm'], 'Workflow: ' . self::text($a['message'], $stype, $s), '', self::link($stype, $s)); return 'Notified ' . (self::NOTIFY_PERMS[$a['perm']] ?? $a['perm']) . '.';
            case 'notify_assignee': if (empty($s['assignee_id'])) { return 'No assignee to notify.'; } NotificationService::notify((int)$s['assignee_id'], 'Workflow: ' . self::text($a['message'], $stype, $s), '', self::link($stype, $s)); return 'Notified the assignee.';
            case 'notify_requester': NotificationService::notify((int)$s['requester_id'], self::text($a['message'], $stype, $s), '', self::link($stype, $s)); return 'Notified the requester.';
            case 'set_priority':
                if (!isset(TICKET_PRIORITIES[$a['priority']]) || $s['priority'] === $a['priority']) { return 'Priority already ' . $s['priority'] . '.'; }
                Database::update('tickets', ['priority' => $a['priority']], 'id=?', [$s['id']]); TicketService::history((int)$s['id'], 'priority', $s['priority'], $a['priority'], null); return 'Priority set to ' . $a['priority'] . '.';
            case 'assign_least_loaded':
                if (!empty($s['assignee_id'])) { return 'Already assigned.'; }
                $u = Database::one('SELECT DISTINCT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN role_permissions rp ON rp.role_id=ur.role_id JOIN permissions p ON p.id=rp.permission_id AND p.slug="tickets.claim" WHERE u.status="active" ORDER BY (SELECT COUNT(*) FROM tickets x WHERE x.assignee_id=u.id AND x.status IN ("assigned","in_progress","open","reopened")) ASC, u.id ASC LIMIT 1');
                if (!$u) { return 'No technician available to assign.'; } $err = TicketService::assign((int)$s['id'], (int)$u['id'], '', null); return $err ? 'Assignment refused: ' . $err : 'Assigned to the technician with the fewest open tickets.';
            case 'add_note':
                $by = (int)Database::val('SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE r.slug="super_admin" AND u.status="active" ORDER BY u.id LIMIT 1'); if (!$by) { return 'No system account to author the note.'; }
                Database::insert('ticket_comments', ['ticket_id' => $s['id'], 'user_id' => $by, 'body' => 'Workflow note: ' . self::text($a['message'], $stype, $s), 'is_internal' => 1]); TicketService::history((int)$s['id'], 'internal_note', null, null, $by); return 'Internal note added.';
            case 'summary': return self::sendSummary($a['perm']);
        }
        throw new \RuntimeException('Unknown action ' . $type);
    }
    public static function summaryText(): string {
        $open = 'status IN ("new","open","assigned","in_progress","pending_user","pending_vendor","pending_approval","reopened")';
        $n = fn(string $sql) => (int)Database::val($sql);
        return 'Open tickets: ' . $n("SELECT COUNT(*) FROM tickets WHERE $open") . '. Unassigned: ' . $n("SELECT COUNT(*) FROM tickets WHERE $open AND assignee_id IS NULL") . '. Critical: ' . $n("SELECT COUNT(*) FROM tickets WHERE $open AND priority='critical'")
            . '. Past target: ' . $n("SELECT COUNT(*) FROM tickets t JOIN ticket_sla s ON s.ticket_id=t.id WHERE t.$open AND s.resolution_due_at < UTC_TIMESTAMP()") . '. Assets under maintenance: ' . $n('SELECT COUNT(*) FROM assets WHERE status="under_maintenance"')
            . '. Warranties ending in 30 days: ' . $n('SELECT COUNT(*) FROM assets WHERE status NOT IN ("disposed","retired") AND warranty_expiry BETWEEN UTC_DATE() AND DATE_ADD(UTC_DATE(), INTERVAL 30 DAY)') . '.';
    }
    private static function sendSummary(string $perm): string { NotificationService::notifyPermission($perm, 'IT summary ' . gmdate('d M Y H:i') . ' UTC', self::summaryText(), '/'); return 'Summary sent to ' . (self::NOTIFY_PERMS[$perm] ?? $perm) . '.'; }

    // ---------- starter workflows (created disabled so nothing starts without a decision)
    public static function starters(): array {
        return [
            ['Critical ticket alert', 'Tells IT staff the moment a critical ticket is raised.', 'ticket_created', [['field' => 'priority', 'op' => 'eq', 'value' => 'critical']], [['type' => 'notify_permission', 'perm' => 'tickets.assign', 'message' => 'Critical ticket {reference}: {subject}']], null, null],
            ['Auto-assign new tickets', 'Gives each new unassigned ticket to the technician with the fewest open tickets.', 'ticket_created', [['field' => 'assignee', 'op' => 'eq', 'value' => 'none']], [['type' => 'assign_least_loaded']], null, null],
            ['Warn before a ticket is overdue', 'Tells the assigned technician 4 hours before the resolution target.', 'ticket_due_soon', [], [['type' => 'notify_assignee', 'message' => '{reference} is close to its resolution target']], null, 4],
            ['Overdue ticket escalation', 'Tells IT managers when a ticket passes its target and leaves a note on it.', 'ticket_overdue', [], [['type' => 'notify_permission', 'perm' => 'tickets.view_all', 'message' => 'Overdue: {reference} {subject}'], ['type' => 'add_note', 'message' => 'Past its resolution target. IT management was notified.']], null, null],
            ['Warranty reminder', 'Tells asset managers when a warranty ends within 30 days.', 'asset_warranty_expiring', [], [['type' => 'notify_permission', 'perm' => 'assets.view', 'message' => 'Warranty ending {date}: {asset}']], null, 30],
            ['Maintenance due reminder', 'Tells asset managers about maintenance due within 7 days.', 'asset_maintenance_due', [], [['type' => 'notify_permission', 'perm' => 'assets.view', 'message' => 'Maintenance due soon: {asset}']], null, 7],
            ['Daily operations summary', 'Sends open, unassigned, overdue and asset counts to IT managers each day.', 'schedule', [], [['type' => 'summary', 'perm' => 'tickets.view_all']], 'daily', null],
            ['Weekly management summary', 'Sends the same counts to report readers each week.', 'schedule', [], [['type' => 'summary', 'perm' => 'reports.view']], 'weekly', null],
        ];
    }
    public static function loadStarters(): int {
        $n = 0; foreach (self::starters() as [$name, $desc, $trig, $conds, $acts, $sch, $th]) {
            if (Database::val('SELECT 1 FROM workflows WHERE is_sample=1 AND name=?', [$name])) { continue; }
            Database::insert('workflows', ['name' => $name, 'description' => $desc, 'trigger_type' => $trig, 'conditions' => $conds ? json_encode($conds) : null, 'actions' => json_encode($acts), 'schedule' => $sch, 'threshold' => $th, 'enabled' => 0, 'is_sample' => 1, 'created_by' => Auth::id()]); $n++;
        } return $n;
    }
}
