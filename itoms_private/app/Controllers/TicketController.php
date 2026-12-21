<?php
namespace ITOMS;
class TicketController extends Controller {
    private function refs(): array {
        return ['categories' => Database::all('SELECT id,name FROM ticket_categories ORDER BY name'),
            'assets' => Auth::can('assets.view') ? Database::all('SELECT id, CONCAT(asset_tag," — ",name) AS name FROM assets WHERE status<>"disposed" ORDER BY name LIMIT 300') : [],
            'services' => Auth::can('monitoring.view') ? Database::all('SELECT id,name FROM monitored_services ORDER BY name') : [],
            'articles' => Auth::can('knowledge.view') ? Database::all('SELECT id,title AS name FROM kb_articles WHERE status="published" ORDER BY title LIMIT 300') : []];
    }
    private const QUEUES = ['all' => 'All', 'unassigned' => 'Unassigned', 'mine' => 'My tickets', 'overdue' => 'Overdue', 'pending' => 'Waiting', 'resolved' => 'Awaiting confirmation', 'major' => 'Major incidents'];
    private function techList(): array {
        return Database::all('SELECT DISTINCT u.id,u.full_name name FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE u.status="active" AND (r.slug="super_admin" OR p.slug="tickets.update") ORDER BY u.full_name');
    }
    public function index(): void {
        $staff = Auth::isStaff(); if ($staff) { TicketService::escalateOverdue(); }
        [$w, $p] = TicketService::visibleClause('t'); $w = [$w];
        $q = $this->in('q'); $st = $this->in('status'); $pr = $this->in('priority'); $cat = $this->in('category'); $as = $this->in('assignee');
        $queue = $staff && isset(self::QUEUES[$this->in('queue')]) ? $this->in('queue') : 'all';
        $act = '"' . implode('","', TICKET_ACTIVE) . '"';
        $qw = ['unassigned' => "t.assignee_id IS NULL AND t.status IN (\"new\",\"open\",\"reopened\")", 'mine' => "t.assignee_id=" . (int)Auth::id() . " AND t.status IN ($act)",
            'overdue' => "t.status IN ($act) AND s.resolution_due_at<UTC_TIMESTAMP()", 'pending' => 't.status IN ("pending_user","pending_vendor","pending_approval")', 'resolved' => 't.status="resolved"', 'major' => "t.major_incident=1 AND t.status IN ($act)"];
        if ($queue !== 'all') { $w[] = $qw[$queue]; }
        if ($q !== '') { $w[] = '(t.subject LIKE ? OR t.reference LIKE ? OR t.description LIKE ?)'; $l = '%' . addcslashes($q, '%_') . '%'; array_push($p, $l, $l, $l); }
        if ($st === 'active') { $w[] = "t.status IN ($act)"; } elseif (isset(TICKET_STATUSES[$st])) { $w[] = 't.status=?'; $p[] = $st; }
        if (isset(TICKET_PRIORITIES[$pr])) { $w[] = 't.priority=?'; $p[] = $pr; }
        if ($cat !== '') { $w[] = 't.category_id=?'; $p[] = (int)$cat; }
        if ($as === 'none') { $w[] = 't.assignee_id IS NULL'; } elseif ($as === 'me') { $w[] = 't.assignee_id=?'; $p[] = Auth::id(); } elseif ($as !== '') { $w[] = 't.assignee_id=?'; $p[] = (int)$as; }
        if ($this->in('overdue') && $staff) { $w[] = "t.status IN ($act) AND s.resolution_due_at<UTC_TIMESTAMP()"; }
        $where = implode(' AND ', $w);
        $from = 'FROM tickets t JOIN ticket_categories c ON c.id=t.category_id JOIN users ru ON ru.id=t.requester_id LEFT JOIN users au ON au.id=t.assignee_id LEFT JOIN ticket_sla s ON s.ticket_id=t.id';
        $pg = paginate((int)Database::val("SELECT COUNT(*) $from WHERE $where", $p), $this->page());
        $rows = Database::all("SELECT t.id,t.reference,t.subject,t.status,t.priority,t.created_at,t.escalated,t.major_incident,t.estimated_completion,c.name category,ru.full_name requester,au.full_name assignee,s.resolution_due_at $from WHERE $where ORDER BY t.major_incident DESC, FIELD(t.priority,'critical','high','medium','low'), t.created_at DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p);
        $counts = [];
        if ($staff) {
            $c = Database::one("SELECT COUNT(*) all_n, SUM({$qw['unassigned']}) unassigned, SUM({$qw['mine']}) mine, SUM({$qw['overdue']}) overdue, SUM({$qw['pending']}) pending, SUM({$qw['resolved']}) resolved, SUM({$qw['major']}) major FROM tickets t LEFT JOIN ticket_sla s ON s.ticket_id=t.id");
            $counts = ['all' => (int)$c['all_n']] + array_map('intval', array_diff_key($c, ['all_n' => 1]));
        }
        $this->view('tickets/index', ['rows' => $rows, 'pg' => $pg, 'cats' => $this->refs()['categories'], 'techs' => $staff ? $this->techList() : [], 'queue' => $queue, 'queues' => self::QUEUES, 'counts' => $counts]);
    }
    /** Technician workload: who holds how much, and how much of it is late. */
    public function workload(): void {
        $act = '"' . implode('","', TICKET_ACTIVE) . '"';
        $rows = Database::all("SELECT u.id, u.full_name, COUNT(t.id) active_n, SUM(t.priority IN ('high','critical')) urgent_n, SUM(s.resolution_due_at<UTC_TIMESTAMP()) overdue_n, SUM(t.status IN ('pending_user','pending_vendor','pending_approval')) waiting_n,
            (SELECT COALESCE(SUM(w.minutes_spent),0) FROM ticket_work_logs w WHERE w.user_id=u.id AND w.created_at>=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)) minutes_7d,
            (SELECT COUNT(*) FROM tickets r WHERE r.resolved_by=u.id AND r.resolved_at>=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)) resolved_30d
            FROM users u LEFT JOIN tickets t ON t.assignee_id=u.id AND t.status IN ($act) LEFT JOIN ticket_sla s ON s.ticket_id=t.id
            WHERE u.id IN (" . implode(',', array_map(fn($x) => (int)$x['id'], $this->techList()) ?: [0]) . ") GROUP BY u.id, u.full_name ORDER BY active_n DESC, u.full_name");
        $unassigned = (int)Database::val('SELECT COUNT(*) FROM tickets WHERE assignee_id IS NULL AND status IN ("new","open","reopened")');
        $this->view('tickets/workload', ['rows' => $rows, 'unassigned' => $unassigned]);
    }
    public function create(): void {
        $me = Database::one('SELECT u.full_name, u.email, u.phone, dp.name AS dept FROM users u LEFT JOIN departments dp ON dp.id=u.department_id WHERE u.id=?', [Auth::id()]);
        $this->view('tickets/form', $this->refs() + ['me' => $me]);
    }
    public function store(): void {
        $d = $this->validate(['subject' => 'required|max:190', 'description' => 'required|max:5000', 'category_id' => 'required|int', 'priority' => 'required|in:low,medium,high,critical'], '/tickets/new');
        if (!Database::val('SELECT 1 FROM ticket_categories WHERE id=?', [$d['category_id']])) { flash('error', 'Pick a category.'); Response::redirect('/tickets/new'); }
        foreach (['asset_id', 'service_id', 'kb_article_id'] as $k) { $d[$k] = !empty($_POST[$k]) ? (int)$_POST[$k] : null; }
        foreach (['subcategory', 'office_location', 'building', 'floor', 'room', 'impact', 'urgency', 'contact_method'] as $k) { $d[$k] = trim((string)($_POST[$k] ?? '')); }
        if (!Auth::can('assets.view')) { $d['asset_id'] = null; } if (!Auth::can('monitoring.view')) { $d['service_id'] = null; } if (!Auth::can('knowledge.view')) { $d['kb_article_id'] = null; }
        [$cfv, $cfe] = CustomFieldService::collect('ticket'); if ($cfe) { $_SESSION['_old'] = $_POST; flash('error', $cfe); Response::redirect('/tickets/new'); }
        $r = TicketService::create($d, Auth::id(), preg_match('/^[0-9a-f-]{36}$/i', $_POST['client_uuid'] ?? '') ? $_POST['client_uuid'] : null);
        CustomFieldService::save('ticket', (int)$r['id'], $cfv);
        if (!empty($_FILES['file']['name'])) { $m = TicketService::attach($r['id'], $_FILES['file']); if ($m) { flash('warning', 'Ticket created, but the attachment failed: ' . $m); Response::redirect('/tickets/' . $r['id']); } }
        flash('success', 'Ticket ' . $r['reference'] . ' submitted. IT will pick it up shortly.'); Response::redirect('/tickets/' . $r['id']);
    }
    public function show(string $id): void {
        $t = TicketService::loadVisible((int)$id); $staff = Auth::can('tickets.update');
        $comments = Database::all('SELECT c.*, u.full_name FROM ticket_comments c JOIN users u ON u.id=c.user_id WHERE c.ticket_id=? ' . (Auth::can('tickets.update') ? '' : 'AND c.is_internal=0 ') . 'ORDER BY c.id', [$t['id']]);
        $history = Database::all('SELECT h.*, u.full_name FROM ticket_history h LEFT JOIN users u ON u.id=h.user_id WHERE h.ticket_id=? ' . (Auth::can('tickets.update') ? '' : 'AND h.action<>"internal_note" ') . 'ORDER BY h.id DESC LIMIT 40', [$t['id']]);
        $atts = Database::all('SELECT id, original_name, size_bytes, mime_type FROM ticket_attachments WHERE ticket_id=?', [$t['id']]);
        $sla = Database::one('SELECT * FROM ticket_sla WHERE ticket_id=?', [$t['id']]);
        $fb = Database::one('SELECT * FROM ticket_feedback WHERE ticket_id=?', [$t['id']]);
        $techs = Auth::can('tickets.assign') ? $this->techList() : [];
        $this->view('tickets/show', ['t' => $t, 'comments' => $comments, 'history' => $history, 'atts' => $atts, 'sla' => $sla, 'fb' => $fb, 'techs' => $techs, 'allTechs' => $staff ? $this->techList() : [], 'staff' => $staff] + $this->extras($t, $staff) + $this->refs());
    }
    /** Helpdesk data that only staff (or, for public work updates, the requester) may see. */
    private function extras(array $t, bool $staff): array {
        $id = (int)$t['id'];
        $logs = Database::all('SELECT w.*, u.full_name FROM ticket_work_logs w JOIN users u ON u.id=w.user_id WHERE w.ticket_id=? ' . ($staff ? '' : 'AND w.visible_to_requester=1 ') . 'ORDER BY w.id DESC', [$id]);
        if (!$staff) { foreach ($logs as &$l) { unset($l['minutes_spent'], $l['client_uuid']); } unset($l); return ['logs' => $logs, 'tasks' => [], 'watchers' => [], 'watching' => false, 'links' => [], 'assignments' => [], 'minutes' => 0, 'manager' => null]; }
        return ['logs' => $logs,
            'tasks' => Database::all('SELECT k.*, u.full_name assignee FROM ticket_tasks k LEFT JOIN users u ON u.id=k.assigned_to WHERE k.ticket_id=? ORDER BY k.id', [$id]),
            'watchers' => Database::all('SELECT w.user_id, u.full_name FROM ticket_watchers w JOIN users u ON u.id=w.user_id WHERE w.ticket_id=? ORDER BY u.full_name', [$id]),
            'watching' => (bool)Database::val('SELECT 1 FROM ticket_watchers WHERE ticket_id=? AND user_id=?', [$id, Auth::id()]),
            'links' => Database::all('SELECT l.link_type, o.id, o.reference, o.subject, o.status FROM ticket_links l JOIN tickets o ON o.id=l.related_ticket_id WHERE l.ticket_id=? UNION SELECT l.link_type, o.id, o.reference, o.subject, o.status FROM ticket_links l JOIN tickets o ON o.id=l.ticket_id WHERE l.related_ticket_id=?', [$id, $id]),
            'assignments' => Database::all('SELECT a.*, p.full_name prev_name, n.full_name new_name, b.full_name by_name FROM ticket_assignments a LEFT JOIN users p ON p.id=a.previous_assignee_id LEFT JOIN users n ON n.id=a.new_assignee_id LEFT JOIN users b ON b.id=a.assigned_by WHERE a.ticket_id=? ORDER BY a.id DESC', [$id]),
            'minutes' => TicketService::totalMinutes($id),
            'manager' => $t['assigned_manager_id'] ? Database::val('SELECT full_name FROM users WHERE id=?', [$t['assigned_manager_id']]) : null];
    }
    public function printable(string $id): void {
        $t = TicketService::loadVisible((int)$id); $staff = Auth::can('tickets.update');
        $comments = Database::all('SELECT c.*, u.full_name FROM ticket_comments c JOIN users u ON u.id=c.user_id WHERE c.ticket_id=? ' . ($staff ? '' : 'AND c.is_internal=0 ') . 'ORDER BY c.id', [$t['id']]);
        $this->view('tickets/print', ['t' => $t, 'staff' => $staff, 'comments' => $comments] + $this->extras($t, $staff), 'bare');
    }
    public function comment(string $id): void {
        $t = TicketService::loadVisible((int)$id); $body = trim((string)($_POST['body'] ?? ''));
        if ($body === '' || mb_strlen($body) > 5000) { flash('error', 'Write a comment (up to 5000 characters).'); Response::redirect('/tickets/' . $t['id']); }
        if ($t['status'] === 'closed') { flash('error', 'This ticket is closed.'); Response::redirect('/tickets/' . $t['id']); }
        TicketService::comment((int)$t['id'], $body, !empty($_POST['internal'])); flash('success', 'Comment added.'); Response::redirect('/tickets/' . $t['id']);
    }
    public function update(string $id): void {
        $t = TicketService::loadVisible((int)$id); $in = [];
        foreach (['status', 'priority', 'category_id', 'reason', 'subcategory', 'impact', 'urgency', 'estimated_completion'] as $k) { if (isset($_POST[$k])) { $in[$k] = trim((string)$_POST[$k]); } }
        foreach (['asset_id', 'service_id', 'kb_article_id'] as $k) { if (isset($_POST[$k])) { $in[$k] = $_POST[$k] === '' ? null : (int)$_POST[$k]; } }
        if (isset($in['status']) && !isset(TICKET_STATUSES[$in['status']])) { unset($in['status']); }
        if (isset($in['priority']) && !isset(TICKET_PRIORITIES[$in['priority']])) { unset($in['priority']); }
        foreach (['impact', 'urgency'] as $k) { if (isset($in[$k]) && !in_array($in[$k], ['low', 'medium', 'high'], true)) { unset($in[$k]); } }
        $this->result(TicketService::update((int)$t['id'], $in, (int)($_POST['version'] ?? 0)), 'Ticket updated.', '/tickets/' . $t['id']);
    }
    public function assign(string $id): void {
        $t = TicketService::loadVisible((int)$id); $a = (int)($_POST['assignee_id'] ?? 0) ?: null;
        $this->result(TicketService::assign((int)$t['id'], $a, (string)($_POST['reason'] ?? '')), $a ? 'Ticket assigned.' : 'Ticket unassigned.', '/tickets/' . $t['id']);
    }
    public function claim(string $id): void { $t = TicketService::loadVisible((int)$id); $this->result(TicketService::claim((int)$t['id']), 'You claimed ' . $t['reference'] . '.', '/tickets/' . $t['id']); }
    public function release(string $id): void { $t = TicketService::loadVisible((int)$id); $this->result(TicketService::release((int)$t['id'], (string)($_POST['reason'] ?? '')), 'Ticket released.', '/tickets/' . $t['id']); }
    public function resolve(string $id): void {
        $t = TicketService::loadVisible((int)$id);
        $in = []; foreach (['outcome', 'root_cause', 'solution', 'verification'] as $k) { $in[$k] = (string)($_POST[$k] ?? ''); }
        $this->result(TicketService::resolve((int)$t['id'], $in, isset($_POST['version']) ? (int)$_POST['version'] : null), 'Resolved. The requester has been asked to confirm.', '/tickets/' . $t['id']);
    }
    public function reopen(string $id): void { $t = TicketService::loadVisible((int)$id); $this->result(TicketService::reopen((int)$t['id'], (string)($_POST['reason'] ?? '')), 'Ticket reopened.', '/tickets/' . $t['id']); }
    public function close(string $id): void { $t = TicketService::loadVisible((int)$id); $this->result(TicketService::close((int)$t['id']), 'Ticket closed.', '/tickets/' . $t['id']); }
    public function worklog(string $id): void {
        $t = TicketService::loadVisible((int)$id); $in = [];
        foreach (['work_type', 'description', 'minutes_spent', 'next_step', 'estimated_completion', 'visible_to_requester'] as $k) { $in[$k] = $_POST[$k] ?? ''; }
        $uuid = preg_match('/^[0-9a-f-]{36}$/i', $_POST['client_uuid'] ?? '') ? $_POST['client_uuid'] : null;
        $this->result(TicketService::addWorkLog((int)$t['id'], $in, null, $uuid), 'Work recorded.', '/tickets/' . $t['id']);
    }
    public function task(string $id): void { $t = TicketService::loadVisible((int)$id); $this->result(TicketService::addTask((int)$t['id'], (string)($_POST['title'] ?? ''), (int)($_POST['assigned_to'] ?? 0) ?: null), 'Task added.', '/tickets/' . $t['id']); }
    public function toggleTask(string $id, string $tid): void { $t = TicketService::loadVisible((int)$id); $this->result(TicketService::toggleTask((int)$t['id'], (int)$tid), 'Task updated.', '/tickets/' . $t['id']); }
    public function watch(string $id): void { $t = TicketService::loadVisible((int)$id); $on = ($_POST['on'] ?? '1') === '1'; $this->result(TicketService::watch((int)$t['id'], Auth::id(), $on), $on ? 'You are now watching this ticket.' : 'You stopped watching this ticket.', '/tickets/' . $t['id']); }
    public function link(string $id): void {
        $t = TicketService::loadVisible((int)$id); $ref = strtoupper(trim((string)($_POST['reference'] ?? '')));
        $o = Database::one('SELECT id FROM tickets WHERE reference=?', [$ref]);
        $this->result($o ? TicketService::link((int)$t['id'], (int)$o['id'], (string)($_POST['link_type'] ?? 'related')) : 'No ticket has reference ' . $ref . '.', 'Tickets linked.', '/tickets/' . $t['id']);
    }
    public function duplicate(string $id): void {
        $t = TicketService::loadVisible((int)$id); $o = Database::one('SELECT id FROM tickets WHERE reference=?', [strtoupper(trim((string)($_POST['reference'] ?? '')))]);
        $this->result($o ? TicketService::markDuplicate((int)$t['id'], (int)$o['id']) : 'No ticket has that reference.', 'Marked as a duplicate and resolved.', '/tickets/' . $t['id']);
    }
    public function major(string $id): void { $t = TicketService::loadVisible((int)$id); $on = ($_POST['on'] ?? '1') === '1'; $this->result(TicketService::setMajorIncident((int)$t['id'], $on), $on ? 'Major incident declared. Staff have been notified.' : 'Major incident cleared.', '/tickets/' . $t['id']); }
    public function manager(string $id): void { $t = TicketService::loadVisible((int)$id); $this->result(TicketService::setManager((int)$t['id'], (int)($_POST['manager_id'] ?? 0) ?: null), 'Manager saved.', '/tickets/' . $t['id']); }
    public function confirm(string $id): void {
        $t = TicketService::loadVisible((int)$id);
        $accept = ($_POST['decision'] ?? '') === 'accept';
        $this->result(TicketService::confirm($t, $accept, (int)($_POST['rating'] ?? 0), (string)($_POST['comment'] ?? '')), $accept ? 'Thanks. Ticket closed.' : 'Ticket reopened for IT.', '/tickets/' . $t['id']);
    }
    public function attach(string $id): void {
        $t = TicketService::loadVisible((int)$id);
        $this->result(TicketService::attach((int)$t['id'], $_FILES['file'] ?? []), 'File attached.', '/tickets/' . $t['id']);
    }
    public function download(string $id): void {
        $a = Database::one('SELECT * FROM ticket_attachments WHERE id=?', [(int)$id]);
        if (!$a) { Response::abort(404); }
        $t = Database::one('SELECT * FROM tickets WHERE id=?', [$a['ticket_id']]);
        if (!$t || !TicketService::canView($t)) { Response::abort(404); } // IDOR guard
        Uploads::send($a['stored_name'], $a['mime_type'], $a['original_name']);
    }
}
