<?php
namespace ITOMS;
/** Onboarding and offboarding checklists. A run is a snapshot of a template, so editing a template never changes a run in progress. */
class ChecklistService {
    public static function run(int $id): ?array { return Database::one('SELECT r.*, u.full_name AS user_name, u.status AS user_status FROM checklist_runs r LEFT JOIN users u ON u.id=r.person_user_id WHERE r.id=?', [$id]); }
    public static function items(int $runId): array { return Database::all('SELECT i.*, a.full_name AS assignee_name, d.full_name AS done_name FROM checklist_run_items i LEFT JOIN users a ON a.id=i.assigned_user_id LEFT JOIN users d ON d.id=i.done_by WHERE i.run_id=? ORDER BY i.sort_order, i.id', [$runId]); }
    private static function lines(string $text): array|string { $l = array_values(array_filter(array_map('trim', preg_split('/\R/', $text)), fn($x) => $x !== '')); if (!$l) { return 'Add at least one step.'; } if (count($l) > 40) { return 'Use 40 steps at most.'; } foreach ($l as $x) { if (mb_strlen($x) > 190) { return 'Keep each step under 190 characters.'; } } return $l; }
    public static function saveTemplate(?int $id, string $kind, string $name, string $text): int|string {
        if (!in_array($kind, ['onboarding', 'offboarding'], true)) { return 'Choose onboarding or offboarding.'; } $name = trim($name); if ($name === '' || mb_strlen($name) > 120) { return 'Give the template a name of up to 120 characters.'; }
        $l = self::lines($text); if (is_string($l)) { return $l; }
        return Database::transaction(function () use ($id, $kind, $name, $l) {
            if ($id === null) { $id = Database::insert('checklist_templates', ['kind' => $kind, 'name' => $name]); } else { if (!Database::val('SELECT 1 FROM checklist_templates WHERE id=?', [$id])) { return 'Template not found.'; } Database::update('checklist_templates', ['kind' => $kind, 'name' => $name, 'is_sample' => 0], 'id=?', [$id]); Database::exec('DELETE FROM checklist_template_items WHERE template_id=?', [$id]); }
            foreach ($l as $n => $t) { Database::insert('checklist_template_items', ['template_id' => $id, 'title' => $t, 'sort_order' => ($n + 1) * 10]); } AuditService::log('checklist.template', 'checklist_template', (string)$id, $name); return $id;
        });
    }
    public static function deleteTemplate(int $id): ?string { if (!Database::exec('DELETE FROM checklist_templates WHERE id=?', [$id])) { return 'Template not found.'; } AuditService::log('checklist.template_delete', 'checklist_template', (string)$id); return null; }
    public static function toggleTemplate(int $id): ?string { if (!Database::exec('UPDATE checklist_templates SET active=1-active WHERE id=?', [$id])) { return 'Template not found.'; } return null; }
    public static function templateText(int $id): string { return implode("\n", array_column(Database::all('SELECT title FROM checklist_template_items WHERE template_id=? ORDER BY sort_order,id', [$id]), 'title')); }
    /** @return int|string run id or error */
    public static function start(int $templateId, string $name, int $userId, string $due, ?int $uid = null): int|string {
        $t = Database::one('SELECT * FROM checklist_templates WHERE id=? AND active=1', [$templateId]); if (!$t) { return 'Choose an active template.'; }
        $u = $userId ? Database::one('SELECT id, full_name FROM users WHERE id=?', [$userId]) : null; if ($userId && !$u) { return 'That user does not exist.'; }
        $name = trim($name) ?: ($u['full_name'] ?? ''); if ($name === '' || mb_strlen($name) > 150) { return 'Enter the name of the person (up to 150 characters).'; }
        if ($due !== '') { $d = \DateTime::createFromFormat('Y-m-d', $due); if (!$d || $d->format('Y-m-d') !== $due) { return 'Write the date as YYYY-MM-DD.'; } }
        if ($t['kind'] === 'offboarding' && !$u) { return 'Pick the person\'s user account so equipment and access can be checked.'; }
        if ($u && Database::val('SELECT 1 FROM checklist_runs WHERE person_user_id=? AND kind=? AND status="open"', [$u['id'], $t['kind']])) { return 'There is already an open ' . $t['kind'] . ' checklist for that person.'; }
        return Database::transaction(function () use ($t, $name, $u, $due, $uid) {
            $rid = Database::insert('checklist_runs', ['kind' => $t['kind'], 'template_name' => $t['name'], 'person_name' => $name, 'person_user_id' => $u['id'] ?? null, 'due_date' => $due === '' ? null : $due, 'created_by' => $uid ?? Auth::id()]);
            foreach (Database::all('SELECT title, sort_order FROM checklist_template_items WHERE template_id=? ORDER BY sort_order,id', [$t['id']]) as $i) { Database::insert('checklist_run_items', ['run_id' => $rid, 'title' => $i['title'], 'sort_order' => $i['sort_order']]); }
            AuditService::log('checklist.start', 'checklist_run', (string)$rid, $t['kind'] . ': ' . $name); return $rid;
        });
    }
    private static function canTick(array $item): bool { return Auth::can('onboarding.manage') || ((int)($item['assigned_user_id'] ?? 0) === (int)Auth::id()); }
    public static function setDone(int $runId, int $itemId, bool $done, string $note): ?string {
        $r = self::run($runId); if (!$r || $r['status'] !== 'open') { return 'This checklist is not open.'; }
        $i = Database::one('SELECT * FROM checklist_run_items WHERE id=? AND run_id=?', [$itemId, $runId]); if (!$i) { return 'Step not found.'; }
        if (!self::canTick($i)) { return 'Only the person this step is assigned to, or an onboarding manager, can tick it.'; }
        $note = trim($note); if (mb_strlen($note) > 255) { return 'The note is too long (255 characters at most).'; }
        Database::update('checklist_run_items', ['done_at' => $done ? now_utc() : null, 'done_by' => $done ? Auth::id() : null, 'note' => $note === '' ? $i['note'] : $note], 'id=?', [$itemId]); return null;
    }
    public static function assign(int $runId, int $itemId, int $userId): ?string {
        $r = self::run($runId); if (!$r || $r['status'] !== 'open') { return 'This checklist is not open.'; } if ($userId && !Database::val('SELECT 1 FROM users WHERE id=? AND status="active"', [$userId])) { return 'That person is not an active user.'; }
        if (!Database::exec('UPDATE checklist_run_items SET assigned_user_id=? WHERE id=? AND run_id=?', [$userId ?: null, $itemId, $runId])) { return 'Nothing changed.'; }
        if ($userId && $userId !== (int)Auth::id()) { NotificationService::notify($userId, 'Checklist step assigned to you', $r['person_name'] . ' (' . $r['kind'] . ')', '/onboarding/' . $runId); } return null;
    }
    /** What an offboarding person still holds. */
    public static function outstanding(array $r): array {
        if (!$r['person_user_id']) { return ['assets' => [], 'loans' => []]; } $u = (int)$r['person_user_id'];
        return ['assets' => Database::all('SELECT id, asset_tag, name FROM assets WHERE assigned_user_id=? AND status IN ("assigned","on_loan") ORDER BY asset_tag', [$u]),
            'loans' => Database::all('SELECT id, reference FROM loan_requests WHERE requester_id=? AND status IN ("checked_out","overdue") ORDER BY id', [$u])];
    }
    public static function complete(int $runId): ?string {
        $r = self::run($runId); if (!$r || $r['status'] !== 'open') { return 'This checklist is not open.'; }
        $left = (int)Database::val('SELECT COUNT(*) FROM checklist_run_items WHERE run_id=? AND done_at IS NULL', [$runId]); if ($left) { return $left . ' step(s) are not done yet.'; }
        if ($r['kind'] === 'offboarding' && $r['person_user_id']) {
            $o = self::outstanding($r); if ($o['assets'] || $o['loans']) { return 'This person still holds ' . count($o['assets']) . ' asset(s) and ' . count($o['loans']) . ' open loan(s). Record the returns first.'; }
            if ($r['user_status'] === 'active') { return 'The user account is still active. Suspend it first on the Users page.'; }
        }
        Database::update('checklist_runs', ['status' => 'completed', 'completed_at' => now_utc()], 'id=?', [$runId]); AuditService::log('checklist.complete', 'checklist_run', (string)$runId, $r['kind'] . ': ' . $r['person_name']); return null;
    }
    public static function cancel(int $runId): ?string { if (!Database::exec('UPDATE checklist_runs SET status="cancelled" WHERE id=? AND status="open"', [$runId])) { return 'This checklist is not open.'; } AuditService::log('checklist.cancel', 'checklist_run', (string)$runId); return null; }
}
