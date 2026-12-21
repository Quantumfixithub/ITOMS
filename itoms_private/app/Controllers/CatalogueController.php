<?php
namespace ITOMS;
class CatalogueController extends Controller {
    private function load(string $id): array { $i = CatalogueService::find((int)$id); if (!$i) { Response::abort(404, 'Item not found.'); } return $i; }
    private function cats(): array { return opts(Database::all('SELECT id, name FROM ticket_categories ORDER BY name')); }
    public function index(): void {
        $q = trim((string)$this->in('q')); $w = ['i.active=1']; $p = []; if ($q !== '') { $l = '%' . addcslashes($q, '%_') . '%'; $w[] = '(i.name LIKE ? OR i.description LIKE ? OR i.grp LIKE ?)'; array_push($p, $l, $l, $l); }
        $by = []; foreach (Database::all('SELECT i.* FROM catalogue_items i WHERE ' . implode(' AND ', $w) . ' ORDER BY i.grp, i.sort_order, i.name', $p) as $r) { $by[$r['grp']][] = $r; }
        $this->view('catalogue/index', ['groups' => $by, 'q' => $q]);
    }
    public function show(string $id): void { $i = $this->load($id); if (!$i['active'] && !Auth::can('catalogue.manage')) { Response::abort(404, 'Item not found.'); } $this->view('catalogue/show', ['i' => $i, 'qs' => CatalogueService::prompts($i)]); }
    public function request(string $id): void {
        $i = $this->load($id); $ans = $_POST['answer'] ?? []; if (!is_array($ans)) { $ans = []; }
        $r = CatalogueService::request((int)$i['id'], array_map('strval', array_filter($ans, 'is_scalar')), (string)$this->in('extra'), (int)Auth::id());
        if (is_string($r)) { $_SESSION['_old'] = $_POST; flash('error', $r); Response::redirect("/catalogue/$id"); }
        unset($_SESSION['_old']); flash('success', 'Request sent as ticket ' . $r['reference'] . '.'); Response::redirect('/tickets/' . $r['id']);
    }
    public function manage(): void { $this->view('catalogue/manage', ['rows' => Database::all('SELECT i.*, (SELECT COUNT(*) FROM catalogue_requests r WHERE r.item_id=i.id) AS n FROM catalogue_items i ORDER BY i.grp, i.sort_order, i.name'), 'cats' => $this->cats(), 'i' => null]); }
    public function editForm(string $id): void { $this->view('catalogue/manage', ['rows' => [], 'cats' => $this->cats(), 'i' => $this->load($id)]); }
    private function data(): array { $d = []; foreach (['name', 'grp', 'description', 'prompts', 'expected_days', 'ticket_category_id', 'priority', 'sort_order'] as $k) { $d[$k] = (string)($_POST[$k] ?? ''); } return $d; }
    public function store(): void { $r = CatalogueService::save(null, $this->data()); if (is_string($r)) { $_SESSION['_old'] = $_POST; flash('error', $r); Response::redirect('/admin/catalogue'); } unset($_SESSION['_old']); flash('success', 'Item added.'); Response::redirect('/admin/catalogue'); }
    public function update(string $id): void { $i = $this->load($id); $r = CatalogueService::save((int)$i['id'], $this->data()); if (is_string($r)) { $_SESSION['_old'] = $_POST; flash('error', $r); Response::redirect("/admin/catalogue/$id"); } unset($_SESSION['_old']); flash('success', 'Item saved.'); Response::redirect('/admin/catalogue'); }
    public function toggle(string $id): void { $this->result(CatalogueService::toggle((int)$id), 'Item updated.', '/admin/catalogue'); }
    public function delete(string $id): void { $this->result(CatalogueService::delete((int)$id), 'Item deleted. Tickets already raised from it are kept.', '/admin/catalogue'); }
}
