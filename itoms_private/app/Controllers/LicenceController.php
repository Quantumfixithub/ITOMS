<?php
namespace ITOMS;
class LicenceController extends Controller {
    private function find(string $id): array { $l = Database::one('SELECT * FROM software_licences WHERE id=?', [(int)$id]); if (!$l) { Response::abort(404, 'Licence not found.'); } return $l; }
    public function index(): void {
        LifecycleService::dailyAlerts();
        $this->view('licences/index', ['rows' => Database::all('SELECT l.*, (SELECT COUNT(*) FROM software_licence_assignments a WHERE a.licence_id=l.id) used FROM software_licences l ORDER BY l.status="active" DESC, l.renewal_date IS NULL, l.renewal_date, l.name LIMIT 500')]);
    }
    public function create(): void { $this->view('licences/form', ['l' => null]); }
    private function data(): array { $d = []; foreach (['name', 'vendor', 'licence_type', 'seats_total', 'purchase_date', 'renewal_date', 'cost', 'reference', 'notes'] as $k) { $d[$k] = trim((string)($_POST[$k] ?? '')); } return $d; }
    public function store(): void {
        $r = LifecycleService::saveLicence(null, $this->data()); if (is_string($r)) { $_SESSION['_old'] = $_POST; flash('error', $r); Response::redirect('/licences/new'); }
        unset($_SESSION['_old']); flash('success', 'Licence added.'); Response::redirect("/licences/$r");
    }
    public function show(string $id): void {
        $l = $this->find($id);
        $this->view('licences/show', ['l' => $l, 'used' => LifecycleService::seatsUsed((int)$l['id']), 'edit' => false,
            'assigned' => Database::all('SELECT a.id, a.created_at, u.full_name, u.email, s.asset_tag, s.name asset_name FROM software_licence_assignments a LEFT JOIN users u ON u.id=a.user_id LEFT JOIN assets s ON s.id=a.asset_id WHERE a.licence_id=? ORDER BY a.id DESC', [$l['id']]),
            'users' => Database::all('SELECT id, full_name name FROM users WHERE status="active" ORDER BY full_name'), 'assets' => Database::all('SELECT id, CONCAT(asset_tag," ",name) name FROM assets WHERE status NOT IN ("disposed","retired","lost","stolen") ORDER BY asset_tag LIMIT 500')]);
    }
    public function edit(string $id): void { $this->view('licences/form', ['l' => $this->find($id)]); }
    public function update(string $id): void {
        $l = $this->find($id); $r = LifecycleService::saveLicence((int)$l['id'], $this->data());
        $this->result(is_string($r) ? $r : null, 'Licence saved.', "/licences/$id");
    }
    public function setStatus(string $id): void {
        $l = $this->find($id); $s = (string)($_POST['status'] ?? ''); if (!in_array($s, ['active', 'expired', 'cancelled'], true)) { Response::abort(422); }
        Database::update('software_licences', ['status' => $s], 'id=?', [$l['id']]); AuditService::log('licence.status', 'licence', $id, $s); flash('success', 'Status changed.'); Response::redirect("/licences/$id");
    }
    public function assign(string $id): void { $this->find($id); $this->result(LifecycleService::assignLicence((int)$id, (int)($_POST['user_id'] ?? 0) ?: null, (int)($_POST['asset_id'] ?? 0) ?: null), 'Seat assigned.', "/licences/$id"); }
    public function unassign(string $id, string $aid): void {
        $this->find($id); Database::exec('DELETE FROM software_licence_assignments WHERE id=? AND licence_id=?', [(int)$aid, (int)$id]); AuditService::log('licence.unassign', 'licence', $id, $aid); flash('success', 'Seat freed.'); Response::redirect("/licences/$id");
    }
}
