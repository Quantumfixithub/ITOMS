<?php
namespace ITOMS;
class ChangeController extends Controller {
    private function load(string $id): array { $c = ChangeService::find((int)$id); if (!$c) { Response::abort(404, 'Change not found.'); } return $c; }
    private function lookups(): array { return ['users' => opts(Database::all('SELECT id, full_name FROM users WHERE status="active" ORDER BY full_name'), 'id', 'full_name')]; }
    private function data(): array { $d = []; foreach (['title', 'description', 'reason', 'change_type', 'risk', 'impact_text', 'test_plan', 'rollback_plan', 'window_start', 'window_end', 'owner_id', 'problem_id', 'ticket_id', 'asset_tags'] as $k) { $d[$k] = (string)($_POST[$k] ?? ''); } return $d; }
    public function index(): void {
        $w = ['1=1']; $p = []; $st = (string)$this->in('status'); $ty = (string)$this->in('type');
        if ($st === 'active') { $w[] = 'c.status IN ("submitted","approved","scheduled","implementing")'; } elseif (isset(CHANGE_STATUSES[$st])) { $w[] = 'c.status=?'; $p[] = $st; }
        if (isset(CHANGE_TYPES[$ty])) { $w[] = 'c.change_type=?'; $p[] = $ty; }
        $where = implode(' AND ', $w); $pg = paginate((int)Database::val("SELECT COUNT(*) FROM changes c WHERE $where", $p), $this->page(), 20);
        $rows = Database::all("SELECT c.*, r.full_name AS requester_name FROM changes c JOIN users r ON r.id=c.requester_id WHERE $where ORDER BY (c.status='submitted') DESC, COALESCE(c.window_start,'9999-12-31'), c.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p);
        $upcoming = Database::all('SELECT id, reference, title, status, window_start, window_end FROM changes WHERE status IN ("approved","scheduled","implementing") AND window_end>=UTC_TIMESTAMP() ORDER BY window_start LIMIT 8');
        $this->view('changes/index', ['rows' => $rows, 'pg' => $pg, 'st' => $st, 'ty' => $ty, 'upcoming' => $upcoming]);
    }
    public function create(): void { $this->view('changes/form', ['c' => null, 'tags' => ''] + $this->lookups()); }
    public function store(): void {
        $r = ChangeService::save(null, $this->data()); if (is_string($r)) { $_SESSION['_old'] = $_POST; flash('error', $r); Response::redirect('/changes/new'); }
        unset($_SESSION['_old']); flash('success', 'Draft saved. Submit it when it is ready.'); Response::redirect("/changes/$r");
    }
    public function show(string $id): void {
        $c = $this->load($id);
        $this->view('changes/show', ['c' => $c, 'assets' => ChangeService::assets((int)$c['id']), 'clashes' => ChangeService::clashes($c), 'missing' => ChangeService::submitProblems($c),
            'hist' => Database::all('SELECT h.*, u.full_name FROM change_history h LEFT JOIN users u ON u.id=h.user_id WHERE h.change_id=? ORDER BY h.id DESC LIMIT 60', [$c['id']]),
            'problem' => $c['problem_id'] ? Database::one('SELECT id, reference, title FROM problems WHERE id=?', [$c['problem_id']]) : null, 'ticket' => $c['ticket_id'] ? Database::one('SELECT id, reference, subject FROM tickets WHERE id=?', [$c['ticket_id']]) : null]);
    }
    public function edit(string $id): void { $c = $this->load($id); if (!ChangeService::canEdit($c)) { Response::abort(403, 'This change can no longer be edited.'); } $this->view('changes/form', ['c' => $c, 'tags' => implode(' ', array_column(ChangeService::assets((int)$c['id']), 'asset_tag'))] + $this->lookups()); }
    public function update(string $id): void {
        $c = $this->load($id); $r = ChangeService::save((int)$c['id'], $this->data()); if (is_string($r)) { $_SESSION['_old'] = $_POST; flash('error', $r); Response::redirect("/changes/$id/edit"); }
        unset($_SESSION['_old']); flash('success', 'Change saved.'); Response::redirect("/changes/$id");
    }
    public function status(string $id): void { $c = $this->load($id); $to = (string)$this->in('to'); $this->result(ChangeService::transition((int)$c['id'], $to, (string)$this->in('note')), 'Change is now ' . strtolower(CHANGE_STATUSES[$to] ?? $to) . '.', "/changes/$id"); }
    public function review(string $id): void { $c = $this->load($id); $this->result(ChangeService::review((int)$c['id'], (string)$this->in('review_notes')), 'Review saved.', "/changes/$id"); }
}
