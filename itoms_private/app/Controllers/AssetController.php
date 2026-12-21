<?php
namespace ITOMS;
class AssetController extends Controller {
    private function refs(): array {
        return ['cats' => Database::all('SELECT id,name FROM asset_categories ORDER BY name'), 'locs' => Database::all('SELECT id,name FROM asset_locations ORDER BY name'),
            'vendors' => Database::all('SELECT id,name FROM asset_vendors ORDER BY name'), 'depts' => Database::all('SELECT id,name FROM departments ORDER BY name'),
            'users' => Database::all('SELECT id, full_name name FROM users WHERE status="active" ORDER BY full_name')];
    }
    private function filter(): array {
        $w = ['1=1']; $p = []; $q = $this->in('q');
        if ($q !== '') { $w[] = '(a.name LIKE ? OR a.asset_tag LIKE ? OR a.serial_number LIKE ? OR a.model LIKE ? OR a.manufacturer LIKE ?)'; $l = '%' . addcslashes($q, '%_') . '%'; array_push($p, $l, $l, $l, $l, $l); }
        if (isset(ASSET_STATUSES[$this->in('status')])) { $w[] = 'a.status=?'; $p[] = $this->in('status'); }
        if ($this->in('category') !== '') { $w[] = 'a.category_id=?'; $p[] = (int)$this->in('category'); }
        if ($this->in('location') !== '') { $w[] = 'a.location_id=?'; $p[] = (int)$this->in('location'); }
        if ($this->in('warranty') === 'soon') { $w[] = 'a.warranty_expiry IS NOT NULL AND a.warranty_expiry<=DATE_ADD(UTC_DATE(), INTERVAL 60 DAY) AND a.status NOT IN ("disposed","retired")'; }
        return [implode(' AND ', $w), $p];
    }
    private const FROM = 'FROM assets a JOIN asset_categories c ON c.id=a.category_id LEFT JOIN asset_locations l ON l.id=a.location_id LEFT JOIN users u ON u.id=a.assigned_user_id LEFT JOIN departments d ON d.id=a.department_id';
    public function index(): void {
        if (Auth::can('assets.edit')) { LifecycleService::dailyAlerts(); }
        [$w, $p] = $this->filter();
        $pg = paginate((int)Database::val('SELECT COUNT(*) ' . self::FROM . " WHERE $w", $p), $this->page());
        $rows = Database::all('SELECT a.id,a.asset_tag,a.name,a.status,a.asset_condition,a.warranty_expiry,a.serial_number,c.name category,l.name location,u.full_name holder ' . self::FROM . " WHERE $w ORDER BY a.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p);
        // Distinguish "nothing registered yet" from "your filters matched nothing" so the empty state can say the right thing.
        $filtered = $this->in('q') !== '' || $this->in('status') !== '' || $this->in('category') !== '' || $this->in('location') !== '' || $this->in('warranty') !== '';
        $registerEmpty = !$rows && !$filtered && (int)Database::val('SELECT COUNT(*) FROM assets') === 0;
        $this->view('assets/index', ['rows' => $rows, 'pg' => $pg, 'filtered' => $filtered, 'registerEmpty' => $registerEmpty] + $this->refs());
    }
    public function export(): void {
        [$w, $p] = $this->filter();
        $rows = Database::all('SELECT a.asset_tag,a.name,c.name category,a.serial_number,a.manufacturer,a.model,a.status,a.asset_condition,l.name location,d.name department,u.full_name holder,a.purchase_date,a.purchase_cost,a.warranty_expiry ' . self::FROM . " WHERE $w ORDER BY a.asset_tag", $p);
        AuditService::log('export.assets', 'asset', null, count($rows) . ' rows');
        Response::csv('assets-' . gmdate('Ymd') . '.csv', ['Asset tag', 'Name', 'Category', 'Serial', 'Manufacturer', 'Model', 'Status', 'Condition', 'Location', 'Department', 'Assigned to', 'Purchase date', 'Purchase cost', 'Warranty expiry'], array_map('array_values', $rows));
    }
    /** Locations and vendors had no way to be created anywhere in the app, so new installs could not use them. */
    public function reference(): void {
        $this->view('assets/reference', ['locations' => Database::all('SELECT l.id,l.name,(SELECT COUNT(*) FROM assets a WHERE a.location_id=l.id) n FROM asset_locations l ORDER BY l.name'),
            'vendorRows' => Database::all('SELECT v.id,v.name,v.contact,(SELECT COUNT(*) FROM assets a WHERE a.vendor_id=v.id) n FROM asset_vendors v ORDER BY v.name')]);
    }
    public function storeLocation(): void {
        $d = $this->validate(['name' => 'required|max:120'], '/assets/reference');
        if (Database::val('SELECT 1 FROM asset_locations WHERE name=?', [$d['name']])) { $this->result('That location already exists.', '', '/assets/reference'); }
        $id = Database::insert('asset_locations', ['name' => $d['name']]); AuditService::log('asset.location.create', 'asset_location', (string)$id, $d['name']);
        $this->result(null, 'Location added.', '/assets/reference');
    }
    public function storeVendor(): void {
        $d = $this->validate(['name' => 'required|max:150', 'contact' => 'max:190'], '/assets/reference');
        if (Database::val('SELECT 1 FROM asset_vendors WHERE name=?', [$d['name']])) { $this->result('That vendor already exists.', '', '/assets/reference'); }
        $id = Database::insert('asset_vendors', ['name' => $d['name'], 'contact' => $d['contact'] ?: null]); AuditService::log('asset.vendor.create', 'asset_vendor', (string)$id, $d['name']);
        $this->result(null, 'Vendor added.', '/assets/reference');
    }
    public function create(): void { $this->view('assets/form', ['a' => null] + $this->refs()); }
    private function rules(): array { return ['name' => 'required|max:160', 'category_id' => 'required|int', 'serial_number' => 'max:120', 'manufacturer' => 'max:120', 'model' => 'max:120', 'purchase_date' => 'date', 'purchase_cost' => 'decimal', 'warranty_expiry' => 'date', 'asset_condition' => 'required|in:new,good,fair,poor,broken', 'notes' => 'max:2000', 'useful_life_months' => 'int', 'salvage_value' => 'decimal']; }
    private function fk(array $d): array { foreach (['vendor_id', 'location_id', 'department_id'] as $k) { $d[$k] = !empty($_POST[$k]) ? (int)$_POST[$k] : null; } foreach (['serial_number', 'manufacturer', 'model', 'purchase_date', 'purchase_cost', 'warranty_expiry', 'notes', 'useful_life_months', 'salvage_value'] as $k) { $d[$k] ??= ''; } return $d; }
    public function store(): void {
        $d = $this->fk($this->validate($this->rules(), '/assets/new'));
        if ($d['serial_number'] && Database::val('SELECT 1 FROM assets WHERE serial_number=?', [$d['serial_number']])) { $_SESSION['_old'] = $_POST; flash('error', 'An asset with that serial number already exists.'); Response::redirect('/assets/new'); }
        [$cfv, $cfe] = CustomFieldService::collect('asset'); if ($cfe) { $_SESSION['_old'] = $_POST; flash('error', $cfe); Response::redirect('/assets/new'); }
        $id = AssetService::create($d); CustomFieldService::save('asset', (int)$id, $cfv); flash('success', 'Asset registered.'); Response::redirect("/assets/$id");
    }
    public function show(string $id): void {
        $a = Database::one('SELECT a.*, c.name category, c.loanable, l.name location, v.name vendor, d.name department, u.full_name holder ' . self::FROM . ' LEFT JOIN asset_vendors v ON v.id=a.vendor_id WHERE a.id=?', [(int)$id]);
        if (!$a) { Response::abort(404, 'Asset not found.'); }
        $this->view('assets/show', ['a' => $a,
            'events' => Database::all('SELECT e.*, u.full_name who, t.full_name subject_user FROM asset_assignments e LEFT JOIN users u ON u.id=e.actor_id LEFT JOIN users t ON t.id=e.user_id WHERE e.asset_id=? ORDER BY e.id DESC LIMIT 60', [$a['id']]),
            'maint' => Database::all('SELECT * FROM asset_maintenance WHERE asset_id=? ORDER BY performed_on DESC, id DESC', [$a['id']]),
            'tickets' => Auth::can('tickets.view_all') ? Database::all('SELECT id, reference, subject, status FROM tickets WHERE asset_id=? ORDER BY id DESC LIMIT 10', [$a['id']]) : [],
            'disposal' => Database::one('SELECT * FROM asset_disposals WHERE asset_id=?', [$a['id']]),
            'book' => LifecycleService::bookValue($a),
            'docs' => Database::all('SELECT id, title, kind, original_name, size_bytes, created_at FROM asset_documents WHERE asset_id=? ORDER BY id DESC', [$a['id']]),
            'scheds' => Database::all('SELECT * FROM asset_maintenance_schedules WHERE asset_id=? AND active=1 ORDER BY next_due', [$a['id']]),
            'ack' => $a['assigned_user_id'] ? Database::one('SELECT status, note, responded_at FROM asset_acknowledgements WHERE asset_id=? AND user_id=? ORDER BY id DESC LIMIT 1', [$a['id'], $a['assigned_user_id']]) : null] + $this->refs());
    }
    public function edit(string $id): void { $a = Asset::findOrFail((int)$id); $this->view('assets/form', ['a' => $a] + $this->refs()); }
    public function update(string $id): void {
        $a = Asset::findOrFail((int)$id); $d = $this->fk($this->validate($this->rules(), "/assets/$id/edit"));
        if ($d['serial_number'] && Database::val('SELECT 1 FROM assets WHERE serial_number=? AND id<>?', [$d['serial_number'], $a['id']])) { flash('error', 'Another asset already uses that serial number.'); Response::redirect("/assets/$id/edit"); }
        [$cfv, $cfe] = CustomFieldService::collect('asset'); if ($cfe) { $_SESSION['_old'] = $_POST; flash('error', $cfe); Response::redirect("/assets/$id/edit"); }
        $err = AssetService::update((int)$a['id'], $d, (int)($_POST['version'] ?? 0)); if (!$err) { CustomFieldService::save('asset', (int)$a['id'], $cfv); }
        $this->result($err, 'Asset updated.', "/assets/$id");
    }
    public function assign(string $id): void { $u = (int)($_POST['user_id'] ?? 0) ?: null; $this->result(AssetService::assign((int)$id, $u, trim((string)($_POST['reason'] ?? '')) ?: null), $u ? 'Asset assigned.' : 'Asset released.', "/assets/$id"); }
    public function transfer(string $id): void { $this->result(AssetService::transfer((int)$id, ['location_id' => (int)($_POST['location_id'] ?? 0), 'department_id' => (int)($_POST['department_id'] ?? 0), 'reason' => trim((string)($_POST['reason'] ?? ''))]), 'Transfer recorded.', "/assets/$id"); }
    public function maintenance(string $id): void {
        $d = $this->validate(['kind' => 'required|in:maintenance,repair', 'description' => 'required|max:1000', 'cost' => 'decimal', 'performed_on' => 'required|date', 'performed_by' => 'max:150', 'outcome' => 'required|in:log,start,done,damaged'], "/assets/$id");
        $d += ['cost' => '', 'performed_by' => '']; $this->result(AssetService::maintenance((int)$id, $d), 'Maintenance recorded.', "/assets/$id");
    }
    public function dispose(string $id): void {
        $d = $this->validate(['method' => 'required|in:recycled,sold,donated,destroyed,returned_to_vendor', 'reason' => 'required|max:255', 'proceeds' => 'decimal', 'disposed_on' => 'required|date'], "/assets/$id");
        $d += ['proceeds' => '']; if (($_POST['confirm'] ?? '') !== 'DISPOSE') { flash('error', 'Type DISPOSE to confirm.'); Response::redirect("/assets/$id"); }
        $this->result(AssetService::dispose((int)$id, $d), 'Asset disposed.', "/assets/$id");
    }
    public function label(string $id): void { $a = Asset::findOrFail((int)$id); $this->view('assets/label', ['a' => $a], 'bare'); }
}
