<?php
namespace ITOMS;
class ProblemController extends Controller {
    private function load(string $id): array { $p = ProblemService::find((int)$id); if (!$p) { Response::abort(404, 'Problem not found.'); } return $p; }
    private function users(): array { return opts(Database::all('SELECT id, full_name FROM users WHERE status="active" ORDER BY full_name'), 'id', 'full_name'); }
    private function data(): array { $d = []; foreach (['title', 'description', 'priority', 'owner_id', 'root_cause', 'workaround', 'resolution'] as $k) { if (isset($_POST[$k])) { $d[$k] = (string)$_POST[$k]; } } return $d; }
    public function index(): void {
        $w = ['1=1']; $p = []; $st = (string)$this->in('status'); $q = trim((string)$this->in('q'));
        if ($st === 'open') { $w[] = 'p.status IN ("new","investigating","known_error")'; } elseif (isset(PROBLEM_STATUSES[$st])) { $w[] = 'p.status=?'; $p[] = $st; }
        if ($q !== '') { $l = '%' . addcslashes($q, '%_') . '%'; $w[] = '(p.title LIKE ? OR p.reference LIKE ? OR p.root_cause LIKE ? OR p.workaround LIKE ?)'; array_push($p, $l, $l, $l, $l); }
        $where = implode(' AND ', $w); $pg = paginate((int)Database::val("SELECT COUNT(*) FROM problems p WHERE $where", $p), $this->page(), 20);
        $rows = Database::all("SELECT p.*, o.full_name AS owner_name, (SELECT COUNT(*) FROM problem_tickets x WHERE x.problem_id=p.id) AS tickets FROM problems p LEFT JOIN users o ON o.id=p.owner_id WHERE $where ORDER BY FIELD(p.status,'new','investigating','known_error','resolved','closed'), FIELD(p.priority,'critical','high','medium','low'), p.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p);
        $this->view('problems/index', ['rows' => $rows, 'pg' => $pg, 'st' => $st, 'q' => $q]);
    }
    public function create(): void { $this->view('problems/form', ['p' => null, 'users' => $this->users()]); }
    public function store(): void {
        $r = ProblemService::create($this->data()); if (is_string($r)) { $_SESSION['_old'] = $_POST; flash('error', $r); Response::redirect('/problems/new'); }
        unset($_SESSION['_old']); flash('success', 'Problem recorded.'); Response::redirect("/problems/$r");
    }
    public function show(string $id): void {
        $p = $this->load($id);
        $this->view('problems/show', ['p' => $p, 'tickets' => Database::all('SELECT t.id, t.reference, t.subject, t.status, t.major_incident FROM problem_tickets pt JOIN tickets t ON t.id=pt.ticket_id WHERE pt.problem_id=? ORDER BY t.id DESC', [$p['id']]),
            'hist' => Database::all('SELECT h.*, u.full_name FROM problem_history h LEFT JOIN users u ON u.id=h.user_id WHERE h.problem_id=? ORDER BY h.id DESC LIMIT 50', [$p['id']]), 'changes' => Database::all('SELECT id, reference, title, status FROM changes WHERE problem_id=? ORDER BY id DESC', [$p['id']])]);
    }
    public function edit(string $id): void { $p = $this->load($id); $this->view('problems/form', ['p' => $p, 'users' => $this->users()]); }
    public function update(string $id): void { $p = $this->load($id); $this->result(ProblemService::update((int)$p['id'], $this->data(), (int)$this->in('version')), 'Problem saved.', "/problems/$id"); }
    public function status(string $id): void { $p = $this->load($id); $this->result(ProblemService::setStatus((int)$p['id'], (string)$this->in('to'), (int)$this->in('version') ?: null), 'Status updated.', "/problems/$id"); }
    public function link(string $id): void { $p = $this->load($id); $this->result(ProblemService::linkTicket((int)$p['id'], (string)$this->in('reference')), 'Ticket linked.', "/problems/$id"); }
    public function unlink(string $id, string $tid): void { $p = $this->load($id); $this->result(ProblemService::unlinkTicket((int)$p['id'], (int)$tid), 'Ticket unlinked.', "/problems/$id"); }
}
