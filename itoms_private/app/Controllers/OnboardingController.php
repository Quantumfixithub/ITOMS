<?php
namespace ITOMS;
class OnboardingController extends Controller {
    private function load(string $id): array { $r = ChecklistService::run((int)$id); if (!$r) { Response::abort(404, 'Checklist not found.'); } return $r; }
    private function users(): array { return opts(Database::all('SELECT id, full_name FROM users ORDER BY full_name'), 'id', 'full_name'); }
    public function index(): void {
        $st = (string)$this->in('status', 'open'); if (!in_array($st, ['open', 'completed', 'cancelled'], true)) { $st = 'open'; }
        $rows = Database::all('SELECT r.*, (SELECT COUNT(*) FROM checklist_run_items i WHERE i.run_id=r.id) AS total, (SELECT COUNT(*) FROM checklist_run_items i WHERE i.run_id=r.id AND i.done_at IS NOT NULL) AS done FROM checklist_runs r WHERE r.status=? ORDER BY r.due_date IS NULL, r.due_date, r.id DESC LIMIT 100', [$st]);
        $this->view('onboarding/index', ['rows' => $rows, 'st' => $st, 'tpls' => Database::all('SELECT id, kind, name FROM checklist_templates WHERE active=1 ORDER BY kind, name'), 'users' => $this->users()]);
    }
    public function start(): void {
        $r = ChecklistService::start((int)$this->in('template_id'), (string)$this->in('person_name'), (int)$this->in('person_user_id'), (string)$this->in('due_date'));
        if (is_string($r)) { $_SESSION['_old'] = $_POST; flash('error', $r); Response::redirect('/onboarding'); } unset($_SESSION['_old']); flash('success', 'Checklist started.'); Response::redirect("/onboarding/$r");
    }
    public function show(string $id): void {
        $r = $this->load($id); $this->view('onboarding/show', ['r' => $r, 'items' => ChecklistService::items((int)$r['id']), 'out' => ChecklistService::outstanding($r), 'staff' => opts(Database::all('SELECT id, full_name FROM users WHERE status="active" ORDER BY full_name'), 'id', 'full_name')]);
    }
    public function done(string $id, string $iid): void { $r = $this->load($id); $this->result(ChecklistService::setDone((int)$r['id'], (int)$iid, (string)$this->in('done') === '1', (string)$this->in('note')), 'Step updated.', "/onboarding/$id"); }
    public function assign(string $id, string $iid): void { $r = $this->load($id); $this->result(ChecklistService::assign((int)$r['id'], (int)$iid, (int)$this->in('user_id')), 'Step assigned.', "/onboarding/$id"); }
    public function complete(string $id): void { $r = $this->load($id); $this->result(ChecklistService::complete((int)$r['id']), 'Checklist completed.', "/onboarding/$id"); }
    public function cancel(string $id): void { $r = $this->load($id); $this->result(ChecklistService::cancel((int)$r['id']), 'Checklist cancelled.', '/onboarding'); }
    public function templates(): void { $this->view('onboarding/templates', ['rows' => Database::all('SELECT t.*, (SELECT COUNT(*) FROM checklist_template_items i WHERE i.template_id=t.id) AS n FROM checklist_templates t ORDER BY t.kind, t.name'), 't' => null, 'text' => '']); }
    public function templateEdit(string $id): void { $t = Database::one('SELECT * FROM checklist_templates WHERE id=?', [(int)$id]); if (!$t) { Response::abort(404, 'Template not found.'); } $this->view('onboarding/templates', ['rows' => [], 't' => $t, 'text' => ChecklistService::templateText((int)$t['id'])]); }
    public function templateSave(?string $id = null): void {
        $r = ChecklistService::saveTemplate($id === null ? null : (int)$id, (string)$this->in('kind'), (string)$this->in('name'), (string)($_POST['items'] ?? ''));
        if (is_string($r)) { $_SESSION['_old'] = $_POST; flash('error', $r); Response::redirect($id === null ? '/onboarding/templates' : "/onboarding/templates/$id"); } unset($_SESSION['_old']); flash('success', 'Template saved.'); Response::redirect('/onboarding/templates');
    }
    public function templateToggle(string $id): void { $this->result(ChecklistService::toggleTemplate((int)$id), 'Template updated.', '/onboarding/templates'); }
    public function templateDelete(string $id): void { $this->result(ChecklistService::deleteTemplate((int)$id), 'Template deleted. Checklists already started are kept.', '/onboarding/templates'); }
}
