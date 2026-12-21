<?php
namespace ITOMS;
class WorkflowController extends Controller {
    private function load(string $id): array { $w = Database::one('SELECT * FROM workflows WHERE id=?', [(int)$id]); if (!$w) { Response::abort(404, 'Workflow not found.'); } return $w; }
    public function index(): void {
        $rows = Database::all('SELECT w.*, (SELECT COUNT(*) FROM workflow_runs r WHERE r.workflow_id=w.id AND r.started_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)) runs24, (SELECT COUNT(*) FROM workflow_runs r WHERE r.workflow_id=w.id AND r.status="failed") failed FROM workflows w ORDER BY w.enabled DESC, w.name');
        $this->view('workflows/index', ['rows' => $rows, 'lastTick' => (int)Database::setting('workflow_last_tick', 0), 'key' => can('workflows.manage') ? Database::setting('workflow_cron_key', '') : '', 'failedTotal' => (int)Database::val('SELECT COUNT(*) FROM workflow_runs WHERE status="failed"')]);
    }
    public function create(): void { $this->view('workflows/form', ['w' => null, 'cats' => Database::all('SELECT id, name FROM ticket_categories ORDER BY name')]); }
    private function save(?int $id): void {
        [$row, $err] = WorkflowService::clean($_POST);
        if ($err) { $_SESSION['_old'] = $_POST; flash('error', $err); Response::redirect($id ? "/admin/workflows/$id/edit" : '/admin/workflows/new'); }
        if ($id) { Database::update('workflows', $row, 'id=?', [$id]); AuditService::log('workflow.update', 'workflow', (string)$id, $row['name']); }
        else { $id = Database::insert('workflows', $row + ['enabled' => 0, 'created_by' => Auth::id()]); AuditService::log('workflow.create', 'workflow', (string)$id, $row['name']); }
        unset($_SESSION['_old']); flash('success', 'Workflow saved. Turn it on from the list when you are ready.'); Response::redirect('/admin/workflows');
    }
    public function store(): void { $this->save(null); }
    public function edit(string $id): void { $w = $this->load($id); $this->view('workflows/form', ['w' => $w, 'cats' => Database::all('SELECT id, name FROM ticket_categories ORDER BY name')]); }
    public function update(string $id): void { $w = $this->load($id); $this->save((int)$w['id']); }
    public function toggle(string $id): void {
        $w = $this->load($id); $on = (int)$w['enabled'] ? 0 : 1; Database::update('workflows', ['enabled' => $on], 'id=?', [$w['id']]); AuditService::log('workflow.' . ($on ? 'enable' : 'disable'), 'workflow', (string)$w['id'], $w['name']);
        flash('success', $on ? 'Workflow turned on.' : 'Workflow turned off.'); Response::redirect('/admin/workflows');
    }
    public function delete(string $id): void { $w = $this->load($id); Database::exec('DELETE FROM workflows WHERE id=?', [$w['id']]); AuditService::log('workflow.delete', 'workflow', (string)$w['id'], $w['name']); flash('success', 'Workflow deleted with its history.'); Response::redirect('/admin/workflows'); }
    public function starters(): void { $n = WorkflowService::loadStarters(); AuditService::log('workflow.starters', 'workflow', null, (string)$n); flash('success', $n ? "$n starter workflows added. They are all turned off until you enable them." : 'The starter workflows are already there.'); Response::redirect('/admin/workflows'); }
    public function runNow(): void { $r = WorkflowService::tick(true); AuditService::log('workflow.run_now', 'workflow', null, json_encode($r)); flash('success', 'Checked ' . $r['scanned'] . ' scheduled workflow' . ($r['scanned'] === 1 ? '' : 's') . ': ' . $r['runs'] . ' new run' . ($r['runs'] === 1 ? '' : 's') . ' recorded.'); Response::redirect('/admin/workflows'); }
    public function runs(): void {
        $w = ['1=1']; $p = []; $st = (string)$this->in('status'); $wid = (int)$this->in('workflow');
        if (in_array($st, ['success', 'failed', 'skipped'], true)) { $w[] = 'r.status=?'; $p[] = $st; } if ($wid) { $w[] = 'r.workflow_id=?'; $p[] = $wid; }
        $where = implode(' AND ', $w); $pg = paginate((int)Database::val("SELECT COUNT(*) FROM workflow_runs r WHERE $where", $p), $this->page(), 25);
        $rows = Database::all("SELECT r.*, w.name FROM workflow_runs r JOIN workflows w ON w.id=r.workflow_id WHERE $where ORDER BY r.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p);
        $this->view('workflows/runs', ['rows' => $rows, 'pg' => $pg, 'st' => $st, 'wid' => $wid, 'wfs' => opts(Database::all('SELECT id, name FROM workflows ORDER BY name'), 'id', 'name')]);
    }
    public function retry(string $id): void { $this->result(WorkflowService::retry((int)$id), 'Run retried. See the result below.', '/admin/workflows/runs'); }
    /** Real cron entry point. Needs the secret key from the workflows page. Never reveals anything but "ok". */
    public function cron(): void {
        $k = (string)($_GET['key'] ?? ''); $real = Database::setting('workflow_cron_key', '');
        if ($real === '' || $k === '' || !hash_equals($real, $k)) { http_response_code(403); header('Content-Type: text/plain'); echo 'forbidden'; return; }
        MaintenanceService::runDaily(); $r = WorkflowService::tick(); header('Content-Type: text/plain'); echo 'ok ' . $r['runs'];
    }
}
