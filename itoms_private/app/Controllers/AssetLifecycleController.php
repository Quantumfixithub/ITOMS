<?php
namespace ITOMS;
class AssetLifecycleController extends Controller {
    // ----- import -----
    public function importForm(): void { $this->view('assets/import', ['preview' => $_SESSION['_import'] ?? null]); }
    public function importTemplate(): void { LifecycleService::importTemplate(); }
    public function importPreview(): void {
        $r = LifecycleService::importPreview($_FILES['csv'] ?? []);
        if ($r['error']) { unset($_SESSION['_import']); flash('error', $r['error']); Response::redirect('/assets/import'); }
        $_SESSION['_import'] = ['rows' => $r['rows'], 'report' => $r['report'], 'ignored' => $r['ignored'], 'token' => bin2hex(random_bytes(8)), 'user' => Auth::id()];
        Response::redirect('/assets/import');
    }
    public function importCommit(): void {
        $p = $_SESSION['_import'] ?? null;
        if (!$p || $p['user'] !== Auth::id() || !hash_equals($p['token'], (string)($_POST['token'] ?? ''))) { flash('error', 'That preview has expired. Upload the file again.'); Response::redirect('/assets/import'); }
        unset($_SESSION['_import']);
        if (!$p['rows']) { flash('error', 'There were no valid rows to import.'); Response::redirect('/assets/import'); }
        [$n, $skipped] = LifecycleService::importCommit($p['rows']);
        flash($skipped ? 'warning' : 'success', "$n asset" . ($n === 1 ? '' : 's') . ' imported.' . ($skipped ? ' Skipped: ' . implode(' ', $skipped) : ''));
        Response::redirect('/assets');
    }
    public function importCancel(): void { unset($_SESSION['_import']); Response::redirect('/assets/import'); }
    // ----- bulk -----
    public function bulk(): void {
        [$n, $err] = LifecycleService::bulkEdit((array)($_POST['ids'] ?? []), ['location_id' => $_POST['location_id'] ?? '', 'department_id' => $_POST['department_id'] ?? '', 'asset_condition' => $_POST['asset_condition'] ?? '']);
        $this->result($err, "$n asset" . ($n === 1 ? '' : 's') . ' updated.', '/assets');
    }
    // ----- employee side -----
    public function mine(): void {
        $this->view('assets/mine', ['rows' => Database::all('SELECT a.id,a.asset_tag,a.name,a.serial_number,a.status,c.name category, (SELECT k.status FROM asset_acknowledgements k WHERE k.asset_id=a.id AND k.user_id=a.assigned_user_id ORDER BY k.id DESC LIMIT 1) ack FROM assets a JOIN asset_categories c ON c.id=a.category_id WHERE a.assigned_user_id=? ORDER BY a.name', [Auth::id()])]);
    }
    private function mineOnly(int $id): array {
        $a = Database::one('SELECT * FROM assets WHERE id=? AND assigned_user_id=?', [$id, Auth::id()]); if (!$a) { Response::abort(404, 'Item not found.'); } return $a;
    }
    public function acknowledge(string $id): void {
        $this->mineOnly((int)$id); $acc = ($_POST['decision'] ?? '') === 'accept';
        $this->result(LifecycleService::respondAck((int)$id, $acc, (string)($_POST['note'] ?? '')), $acc ? 'Thanks. Receipt confirmed.' : 'IT has been told.', '/my-equipment');
    }
    public function reportMine(string $id): void {
        $a = $this->mineOnly((int)$id); $what = trim((string)($_POST['details'] ?? '')); if (mb_strlen($what) < 5) { flash('error', 'Describe the problem.'); Response::redirect('/my-equipment'); }
        if (!Auth::can('tickets.create')) { Response::abort(403); }
        $cat = (int)Database::val('SELECT id FROM ticket_categories WHERE name="Hardware" LIMIT 1') ?: (int)Database::val('SELECT id FROM ticket_categories ORDER BY id LIMIT 1');
        $r = TicketService::create(['subject' => 'Equipment problem: ' . $a['asset_tag'] . ' ' . $a['name'], 'description' => $what, 'category_id' => $cat, 'priority' => 'high', 'asset_id' => $a['id'], 'service_id' => null, 'kb_article_id' => null, 'urgency' => 'high'], Auth::id());
        flash('success', 'Ticket ' . $r['reference'] . ' raised for IT.'); Response::redirect('/tickets/' . $r['id']);
    }
    // ----- loss -----
    public function lost(string $id): void { $this->result(LifecycleService::reportLoss((int)$id, (string)($_POST['kind'] ?? ''), (string)($_POST['details'] ?? '')), 'Reported. Managers have been notified.', "/assets/$id"); }
    public function found(string $id): void { $this->result(LifecycleService::markFound((int)$id, (string)($_POST['note'] ?? '')), 'Asset returned to stock.', "/assets/$id"); }
    // ----- schedules -----
    public function addSchedule(string $id): void { Asset::findOrFail((int)$id); $this->result(LifecycleService::addSchedule((int)$id, (string)($_POST['title'] ?? ''), (int)($_POST['interval_days'] ?? 0), (string)($_POST['next_due'] ?? '')), 'Schedule added.', "/assets/$id"); }
    public function doneSchedule(string $id, string $sid): void { Asset::findOrFail((int)$id); $this->result(LifecycleService::completeSchedule((int)$id, (int)$sid), 'Recorded. Next date moved forward.', "/assets/$id"); }
    public function stopSchedule(string $id, string $sid): void { Asset::findOrFail((int)$id); LifecycleService::stopSchedule((int)$id, (int)$sid); flash('success', 'Schedule stopped.'); Response::redirect("/assets/$id"); }
    public function due(): void {
        LifecycleService::dailyAlerts();
        $this->view('assets/due', ['rows' => Database::all('SELECT s.*, a.asset_tag, a.name, a.status FROM asset_maintenance_schedules s JOIN assets a ON a.id=s.asset_id WHERE s.active=1 AND a.status NOT IN ("disposed","retired","lost","stolen") ORDER BY s.next_due LIMIT 300')]);
    }
    // ----- documents -----
    public function addDocument(string $id): void { Asset::findOrFail((int)$id); $this->result(LifecycleService::addDocument((int)$id, (string)($_POST['title'] ?? ''), (string)($_POST['kind'] ?? ''), $_FILES['file'] ?? []), 'Document stored.', "/assets/$id"); }
    public function document(string $id): void {
        $d = Database::one('SELECT * FROM asset_documents WHERE id=?', [(int)$id]); if (!$d) { Response::abort(404); }
        Uploads::send($d['stored_name'], $d['mime_type'], $d['original_name']);
    }
    // ----- audits -----
    public function audits(): void {
        $this->view('assets/audits', ['rows' => Database::all('SELECT a.*, l.name location, (SELECT COUNT(*) FROM asset_audit_items i WHERE i.audit_id=a.id) total, (SELECT COUNT(*) FROM asset_audit_items i WHERE i.audit_id=a.id AND i.result<>"pending") done, (SELECT COUNT(*) FROM asset_audit_items i WHERE i.audit_id=a.id AND i.result="missing") missing FROM asset_audits a LEFT JOIN asset_locations l ON l.id=a.location_id ORDER BY a.id DESC LIMIT 50'),
            'locs' => Database::all('SELECT id,name FROM asset_locations ORDER BY name')]);
    }
    public function startAudit(): void {
        try { $r = LifecycleService::startAudit((string)($_POST['name'] ?? ''), (int)($_POST['location_id'] ?? 0) ?: null); }
        catch (\RuntimeException $e) { if ($e->getMessage() !== 'NOASSETS') { throw $e; } $r = 'No active assets are registered there, so there is nothing to verify.'; }
        if (is_string($r)) { flash('error', $r); Response::redirect('/assets/audits'); }
        flash('success', $r['count'] . ' assets added to the audit.'); Response::redirect('/assets/audits/' . $r['id']);
    }
    private function audit(string $id): array { $a = Database::one('SELECT a.*, l.name location FROM asset_audits a LEFT JOIN asset_locations l ON l.id=a.location_id WHERE a.id=?', [(int)$id]); if (!$a) { Response::abort(404); } return $a; }
    private const AUDIT_ITEMS = 'SELECT i.*, a.asset_tag, a.name, a.serial_number, l.name location, u.full_name verifier FROM asset_audit_items i JOIN assets a ON a.id=i.asset_id LEFT JOIN asset_locations l ON l.id=i.expected_location_id LEFT JOIN users u ON u.id=i.verified_by WHERE i.audit_id=? ';
    public function showAudit(string $id): void {
        $au = $this->audit($id); $f = $this->in('show', 'pending');
        $w = ['pending' => 'AND i.result="pending"', 'issues' => 'AND i.result IN ("missing","wrong_location")', 'all' => ''][$f] ?? 'AND i.result="pending"';
        $this->view('assets/audit', ['au' => $au, 'items' => Database::all(self::AUDIT_ITEMS . "$w ORDER BY a.asset_tag LIMIT 500", [$au['id']]), 'show' => $f,
            'stats' => Database::one('SELECT COUNT(*) total, SUM(result="found") found, SUM(result="missing") missing, SUM(result="wrong_location") wrong, SUM(result="pending") pending FROM asset_audit_items WHERE audit_id=?', [$au['id']])]);
    }
    public function verify(string $id): void { $this->audit($id); $this->result(LifecycleService::verifyItem((int)$id, (int)($_POST['item_id'] ?? 0), (string)($_POST['result'] ?? ''), (string)($_POST['note'] ?? '')), 'Recorded.', "/assets/audits/$id?show=" . urlencode((string)($_POST['show'] ?? 'pending'))); }
    public function closeAudit(string $id): void { $this->audit($id); $this->result(LifecycleService::closeAudit((int)$id), 'Audit closed.', "/assets/audits/$id"); }
    public function auditReport(string $id): void {
        $au = $this->audit($id); $rows = Database::all(self::AUDIT_ITEMS . 'ORDER BY a.asset_tag', [$au['id']]);
        AuditService::log('export.asset_audit', 'asset_audit', $id, count($rows) . ' rows');
        Response::csv('asset-audit-' . $au['id'] . '.csv', ['Asset tag', 'Name', 'Serial', 'Expected location', 'Result', 'Note', 'Verified by', 'Verified at'], array_map(fn($r) => [$r['asset_tag'], $r['name'], $r['serial_number'], $r['location'], $r['result'], $r['note'], $r['verifier'], $r['verified_at']], $rows));
    }
}
