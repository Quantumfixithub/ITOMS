<?php
namespace ITOMS;
class LoanController extends Controller {
    private function gate(): void { if (!Auth::can('loans.request') && !Auth::can('loans.view_all')) { Response::abort(403, 'You do not have access to equipment loans.'); } }
    private function load(int $id): array {
        $this->gate();
        $l = Database::one('SELECT l.*, u.full_name requester, u.email requester_email FROM loan_requests l JOIN users u ON u.id=l.requester_id WHERE l.id=?', [$id]);
        if (!$l || ((int)$l['requester_id'] !== Auth::id() && !Auth::can('loans.view_all'))) { Response::abort(404, 'Loan not found.'); }
        return $l;
    }
    public function index(): void {
        $this->gate();
        LoanService::refreshOverdue();
        $w = [Auth::can('loans.view_all') ? '1=1' : 'l.requester_id=' . (int)Auth::id()]; $p = [];
        if (isset(LOAN_STATUSES[$this->in('status')])) { $w[] = 'l.status=?'; $p[] = $this->in('status'); }
        if ($this->in('q') !== '') { $w[] = '(l.reference LIKE ? OR u.full_name LIKE ?)'; $x = '%' . addcslashes($this->in('q'), '%_') . '%'; array_push($p, $x, $x); }
        $where = implode(' AND ', $w); $pg = paginate((int)Database::val("SELECT COUNT(*) FROM loan_requests l JOIN users u ON u.id=l.requester_id WHERE $where", $p), $this->page());
        $rows = Database::all("SELECT l.*, u.full_name requester, (SELECT GROUP_CONCAT(a.name SEPARATOR ', ') FROM loan_items i JOIN assets a ON a.id=i.asset_id WHERE i.loan_id=l.id) items FROM loan_requests l JOIN users u ON u.id=l.requester_id WHERE $where ORDER BY l.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p);
        $this->view('loans/index', ['rows' => $rows, 'pg' => $pg]);
    }
    public function create(): void {
        $items = Database::all('SELECT a.id, a.name, a.asset_tag, c.name category FROM assets a JOIN asset_categories c ON c.id=a.category_id WHERE c.loanable=1 AND a.status IN ("available","on_loan","assigned") ORDER BY c.name, a.name');
        $this->view('loans/form', ['items' => $items]);
    }
    public function store(): void {
        $d = $this->validate(['reason' => 'required|max:500', 'needed_from' => 'required|date', 'expected_return' => 'required|date'], '/loans/new');
        $r = LoanService::create($d, array_map('intval', (array)($_POST['asset_ids'] ?? [])), Auth::id(), preg_match('/^[0-9a-f-]{36}$/i', $_POST['client_uuid'] ?? '') ? $_POST['client_uuid'] : null);
        if (is_string($r)) { $_SESSION['_old'] = $_POST; flash('error', $r); Response::redirect('/loans/new'); }
        flash('success', 'Request ' . $r['reference'] . ' sent for approval.'); Response::redirect('/loans/' . $r['id']);
    }
    public function show(string $id): void {
        $l = $this->load((int)$id);
        $items = Database::all('SELECT i.*, a.name, a.asset_tag, a.status asset_status, a.asset_condition FROM loan_items i JOIN assets a ON a.id=i.asset_id WHERE i.loan_id=?', [$l['id']]);
        $this->view('loans/show', ['l' => $l, 'items' => $items, 'history' => Database::all('SELECT h.*, u.full_name FROM loan_history h LEFT JOIN users u ON u.id=h.user_id WHERE h.loan_id=? ORDER BY h.id DESC', [$l['id']])]);
    }
    public function decide(string $id): void { $this->load((int)$id); $ap = ($_POST['decision'] ?? '') === 'approve'; $this->result(LoanService::decide((int)$id, $ap, trim((string)($_POST['note'] ?? ''))), $ap ? 'Request approved.' : 'Request rejected.', "/loans/$id"); }
    public function checkout(string $id): void { $this->load((int)$id); $c = []; foreach ((array)($_POST['cond'] ?? []) as $k => $v) { $c[(int)$k] = $v; } $this->result(LoanService::checkout((int)$id, $c), 'Equipment checked out.', "/loans/$id"); }
    public function returnItems(string $id): void {
        $this->load((int)$id); $in = [];
        foreach ((array)($_POST['cond'] ?? []) as $k => $v) { $in[(int)$k]['condition'] = $v; }
        foreach ((array)($_POST['report'] ?? []) as $k => $v) { $in[(int)$k]['report'] = $v; }
        foreach ((array)($_POST['note'] ?? []) as $k => $v) { $in[(int)$k]['note'] = $v; }
        $this->result(LoanService::returnItems((int)$id, $in), 'Return recorded and inventory updated.', "/loans/$id");
    }
    public function cancel(string $id): void { $this->load((int)$id); $this->result(LoanService::cancel((int)$id), 'Request cancelled.', "/loans/$id"); }
    public function receipt(string $id): void {
        $l = $this->load((int)$id);
        if (!in_array($l['status'], ['checked_out', 'overdue', 'returned'], true)) { flash('error', 'Receipts are available after checkout.'); Response::redirect("/loans/$id"); }
        $items = Database::all('SELECT i.*, a.name, a.asset_tag, a.serial_number FROM loan_items i JOIN assets a ON a.id=i.asset_id WHERE i.loan_id=?', [$l['id']]);
        $this->view('loans/receipt', ['l' => $l, 'items' => $items], 'bare');
    }
}
