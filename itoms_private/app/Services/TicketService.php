<?php
namespace ITOMS;
class TicketService {
    public static function visibleClause(string $alias = 't'): array {
        return Auth::can('tickets.view_all') ? ['1=1', []] : ["$alias.requester_id=?", [Auth::id()]];
    }
    public static function canView(array $t): bool { return Auth::can('tickets.view_all') || (int)$t['requester_id'] === Auth::id(); }
    public static function loadVisible(int $id): array {
        $t = Database::one('SELECT t.*, c.name AS category, ru.full_name AS requester, au.full_name AS assignee, a.asset_tag, a.name AS asset_name, s.name AS service_name, k.title AS kb_title FROM tickets t JOIN ticket_categories c ON c.id=t.category_id JOIN users ru ON ru.id=t.requester_id LEFT JOIN users au ON au.id=t.assignee_id LEFT JOIN assets a ON a.id=t.asset_id LEFT JOIN monitored_services s ON s.id=t.service_id LEFT JOIN kb_articles k ON k.id=t.kb_article_id WHERE t.id=?', [$id]);
        if (!$t || !self::canView($t)) { Response::abort(404, 'Ticket not found.'); } // 404 (not 403) so IDs cannot be probed
        return $t;
    }
    /** Fields a requester may supply when raising a ticket. Everything is optional except what the controller validates. */
    private const CREATE_EXTRA = ['subcategory', 'office_location', 'building', 'floor', 'room'];
    public static function create(array $d, int $requesterId, ?string $clientUuid = null): array {
        if ($clientUuid) { $dup = Database::one('SELECT id, reference FROM tickets WHERE client_uuid=?', [$clientUuid]); if ($dup) { return $dup + ['duplicate' => true]; } }
        return Database::transaction(function () use ($d, $requesterId, $clientUuid) {
            $u = Database::one('SELECT u.full_name, u.email, u.phone, dp.name AS dept FROM users u LEFT JOIN departments dp ON dp.id=u.department_id WHERE u.id=?', [$requesterId]) ?: [];
            $row = [
                'reference' => 'TMP-' . bin2hex(random_bytes(6)), 'client_uuid' => $clientUuid, 'subject' => $d['subject'], 'description' => $d['description'],
                'category_id' => $d['category_id'], 'priority' => $d['priority'], 'requester_id' => $requesterId, 'status' => 'new',
                'asset_id' => $d['asset_id'] ?: null, 'service_id' => $d['service_id'] ?: null, 'kb_article_id' => $d['kb_article_id'] ?: null,
                'requester_name' => $u['full_name'] ?? null, 'requester_email' => $u['email'] ?? null, 'requester_phone' => $u['phone'] ?? null, 'requester_department' => $u['dept'] ?? null,
                'impact' => in_array($d['impact'] ?? '', ['low', 'medium', 'high'], true) ? $d['impact'] : 'medium',
                'urgency' => in_array($d['urgency'] ?? '', ['low', 'medium', 'high'], true) ? $d['urgency'] : 'medium',
                'contact_method' => isset(TICKET_CONTACT[$d['contact_method'] ?? '']) ? $d['contact_method'] : 'email',
            ];
            foreach (self::CREATE_EXTRA as $f) { $v = trim((string)($d[$f] ?? '')); $row[$f] = $v === '' ? null : mb_substr($v, 0, 120); }
            $id = Database::insert('tickets', $row);
            $ref = 'TKT-' . gmdate('Y') . '-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
            Database::update('tickets', ['reference' => $ref], 'id=?', [$id]);
            $p = Database::one('SELECT response_minutes, resolution_minutes FROM ticket_priorities WHERE slug=?', [$d['priority']]) ?: ['response_minutes' => 240, 'resolution_minutes' => 2880];
            Database::insert('ticket_sla', ['ticket_id' => $id, 'response_due_at' => gmdate('Y-m-d H:i:s', time() + $p['response_minutes'] * 60), 'resolution_due_at' => gmdate('Y-m-d H:i:s', time() + $p['resolution_minutes'] * 60)]);
            self::history($id, 'created', null, $ref, $requesterId);
            AuditService::log('ticket.create', 'ticket', (string)$id, $ref, $requesterId);
            NotificationService::notifyPermission('tickets.assign', "New ticket $ref", $d['subject'], "/tickets/$id", $requesterId);
            NotificationService::notifyPermission('tickets.claim', "New ticket $ref", $d['subject'], "/tickets/$id", $requesterId);
            return ['id' => $id, 'reference' => $ref];
        });
    }
    public static function history(int $id, string $action, ?string $old, ?string $new, ?int $uid = null): void {
        Database::insert('ticket_history', ['ticket_id' => $id, 'user_id' => $uid ?? Auth::id(), 'action' => $action, 'old_value' => $old !== null ? mb_substr($old, 0, 255) : null, 'new_value' => $new !== null ? mb_substr($new, 0, 255) : null]);
        if ($action === 'created') { WorkflowService::fire('ticket_created', ['ticket_id' => $id]); } elseif ($action === 'status') { WorkflowService::fire('ticket_status_changed', ['ticket_id' => $id, 'from' => $old, 'to' => $new]); }
    }
    public static function canMove(string $from, string $to): bool { return in_array($to, TICKET_TRANSITIONS[$from] ?? [], true); }
    /** Optimistic-concurrency update for the staff "update ticket" form and offline sync. Resolving, closing and reopening have their own methods with their own rules. */
    public static function update(int $id, array $in, ?int $expectedVersion = null, ?int $actor = null): ?string {
        $actor ??= Auth::id();
        return Database::transaction(function () use ($id, $in, $expectedVersion, $actor) {
            $t = Database::one('SELECT * FROM tickets WHERE id=? FOR UPDATE', [$id]);
            if (!$t) { return 'Ticket not found.'; }
            if (!Permissions::allows($actor, 'tickets.update')) { return 'You are not allowed to update tickets.'; }
            if ($expectedVersion !== null && (int)$t['version'] !== $expectedVersion) { return 'This ticket was changed by someone else (version ' . $t['version'] . '). Reload and try again.'; }
            $upd = [];
            if (isset($in['status']) && $in['status'] !== $t['status']) {
                $to = $in['status'];
                if (!isset(TICKET_STATUSES[$to])) { return 'Unknown status.'; }
                if (in_array($to, ['resolved', 'closed', 'reopened'], true)) { return 'Use the Resolve, Close or Reopen buttons for that. They collect the details that have to be recorded.'; }
                if (!self::canMove($t['status'], $to)) { return 'A ticket cannot move from ' . label('TICKET_STATUSES', $t['status']) . ' to ' . label('TICKET_STATUSES', $to) . '.'; }
                if ($to === 'cancelled' && trim((string)($in['reason'] ?? '')) === '') { return 'Say why the ticket is being cancelled.'; }
                if (in_array($to, ['assigned', 'in_progress'], true) && !$t['assignee_id']) { return 'Assign or claim the ticket first.'; }
                if ($to === 'in_progress' && (int)$t['assignee_id'] !== $actor && !Permissions::allows($actor, 'tickets.assign')) { return 'Only the assigned technician or a manager can start work on this ticket.'; }
                $upd['status'] = $to;
                if (in_array($to, TICKET_PENDING, true)) { $upd['pending_reason'] = mb_substr(trim((string)($in['reason'] ?? '')), 0, 255) ?: null; } else { $upd['pending_reason'] = null; }
                if (!$t['first_response_at'] && !in_array($to, ['new', 'open'], true)) { $upd['first_response_at'] = now_utc(); }
                self::history($id, 'status', $t['status'], $to, $actor);
                if ($to === 'cancelled') { self::history($id, 'cancel_reason', null, mb_substr(trim((string)$in['reason']), 0, 250), $actor); }
            }
            foreach (['priority', 'category_id', 'asset_id', 'service_id', 'kb_article_id', 'subcategory', 'impact', 'urgency', 'estimated_completion'] as $f) {
                if (!array_key_exists($f, $in)) { continue; }
                $new = $in[$f] === '' ? null : $in[$f];
                if ($f === 'estimated_completion' && $new !== null) { $ts = strtotime((string)$new . ' UTC'); if (!$ts) { return 'Estimated completion is not a valid date.'; } $new = gmdate('Y-m-d H:i:s', $ts); }
                if ((string)$new !== (string)$t[$f]) { $upd[$f] = $new; if ($f !== 'status') { self::history($id, $f, $t[$f] === null ? null : (string)$t[$f], $new === null ? null : (string)$new, $actor); } }
            }
            if (!$upd) { return null; }
            if (isset($upd['priority'])) {
                $p = Database::one('SELECT response_minutes, resolution_minutes FROM ticket_priorities WHERE slug=?', [$upd['priority']]);
                if ($p) { Database::update('ticket_sla', ['resolution_due_at' => gmdate('Y-m-d H:i:s', strtotime($t['created_at'] . ' UTC') + $p['resolution_minutes'] * 60)], 'ticket_id=?', [$id]); }
            }
            $upd['version'] = (int)$t['version'] + 1;
            Database::update('tickets', $upd, 'id=?', [$id]);
            AuditService::log('ticket.update', 'ticket', (string)$id, implode(',', array_keys($upd)), $actor);
            if (isset($upd['status'])) {
                NotificationService::notify((int)$t['requester_id'], $t['reference'] . ' is now ' . label('TICKET_STATUSES', $upd['status']), $t['subject'], "/tickets/$id");
                self::notifyWatchers($t, $t['reference'] . ' is now ' . label('TICKET_STATUSES', $upd['status']), $actor);
            }
            return null;
        });
    }
    /**
     * Take an unassigned ticket. Two technicians pressing the button at the same moment: the row lock plus the
     * conditional UPDATE guarantee exactly one wins; the other gets a clear message naming the winner.
     */
    public static function claim(int $id, ?int $actor = null): ?string {
        $actor ??= Auth::id();
        if (!Permissions::allows($actor, 'tickets.claim')) { return 'You are not allowed to claim tickets.'; }
        return Database::transaction(function () use ($id, $actor) {
            $t = Database::one('SELECT * FROM tickets WHERE id=? FOR UPDATE', [$id]);
            if (!$t) { return 'Ticket not found.'; }
            if ($t['assignee_id']) { $who = Database::val('SELECT full_name FROM users WHERE id=?', [$t['assignee_id']]); return (int)$t['assignee_id'] === $actor ? 'You already have this ticket.' : 'Already claimed by ' . $who . '.'; }
            if (!in_array($t['status'], ['new', 'open', 'reopened'], true)) { return 'This ticket is ' . strtolower(label('TICKET_STATUSES', $t['status'])) . ' and cannot be claimed.'; }
            $n = Database::exec('UPDATE tickets SET assignee_id=?, status="assigned", claimed_at=UTC_TIMESTAMP(), version=version+1 WHERE id=? AND assignee_id IS NULL', [$actor, $id]);
            if ($n !== 1) { return 'Someone else claimed this ticket a moment ago.'; }
            Database::insert('ticket_assignments', ['ticket_id' => $id, 'previous_assignee_id' => null, 'new_assignee_id' => $actor, 'assigned_by' => $actor, 'assignment_type' => 'claim', 'reason' => null]);
            self::history($id, 'claimed', null, (string)Database::val('SELECT full_name FROM users WHERE id=?', [$actor]), $actor);
            AuditService::log('ticket.claim', 'ticket', (string)$id, $t['reference'], $actor);
            NotificationService::notify((int)$t['requester_id'], $t['reference'] . ' has been picked up', 'A technician is now working on your ticket.', "/tickets/$id");
            return null;
        });
    }
    /** Give up a ticket you hold so someone else can take it. */
    public static function release(int $id, string $reason, ?int $actor = null): ?string {
        $actor ??= Auth::id(); $reason = trim($reason);
        if ($reason === '') { return 'Say why you are releasing this ticket.'; }
        return Database::transaction(function () use ($id, $reason, $actor) {
            $t = Database::one('SELECT * FROM tickets WHERE id=? FOR UPDATE', [$id]);
            if (!$t) { return 'Ticket not found.'; }
            if ((int)$t['assignee_id'] !== $actor && !Permissions::allows($actor, 'tickets.assign')) { return 'Only the assigned technician or a manager can release this ticket.'; }
            if (!in_array($t['status'], TICKET_ACTIVE, true)) { return 'This ticket is no longer active.'; }
            $to = in_array($t['status'], ['assigned', 'in_progress'], true) ? 'open' : $t['status'];
            Database::update('tickets', ['assignee_id' => null, 'status' => $to, 'version' => (int)$t['version'] + 1], 'id=?', [$id]);
            Database::insert('ticket_assignments', ['ticket_id' => $id, 'previous_assignee_id' => $t['assignee_id'], 'new_assignee_id' => null, 'assigned_by' => $actor, 'assignment_type' => 'release', 'reason' => mb_substr($reason, 0, 255)]);
            self::history($id, 'released', null, mb_substr($reason, 0, 250), $actor);
            AuditService::log('ticket.release', 'ticket', (string)$id, $t['reference'], $actor);
            return null;
        });
    }
    /** Manager assignment or reassignment. Records who, to whom, when and why. */
    public static function assign(int $id, ?int $assigneeId, string $reason = '', ?int $actor = null): ?string {
        $actor ??= Auth::id();
        return Database::transaction(function () use ($id, $assigneeId, $reason, $actor) {
            $t = Database::one('SELECT * FROM tickets WHERE id=? FOR UPDATE', [$id]); if (!$t) { return 'Ticket not found.'; }
            if (!in_array($t['status'], TICKET_ACTIVE, true)) { return 'A ' . strtolower(label('TICKET_STATUSES', $t['status'])) . ' ticket cannot be assigned. Reopen it first.'; }
            if ($assigneeId) { if (!Database::val('SELECT 1 FROM users WHERE id=? AND status="active"', [$assigneeId]) || !Permissions::allows($assigneeId, 'tickets.update')) { return 'That person cannot work tickets.'; } }
            if ((int)$assigneeId === (int)$t['assignee_id']) { return null; }
            $type = !$assigneeId ? 'unassign' : ($t['assignee_id'] ? 'reassign' : 'assign');
            if ($type === 'reassign' && trim($reason) === '') { return 'Give a reason when moving a ticket from one technician to another.'; }
            $upd = ['assignee_id' => $assigneeId, 'version' => (int)$t['version'] + 1];
            if ($assigneeId && in_array($t['status'], ['new', 'open', 'reopened'], true)) { $upd['status'] = 'assigned'; }
            if (!$assigneeId && in_array($t['status'], ['assigned', 'in_progress'], true)) { $upd['status'] = 'open'; }
            Database::update('tickets', $upd, 'id=?', [$id]);
            Database::insert('ticket_assignments', ['ticket_id' => $id, 'previous_assignee_id' => $t['assignee_id'], 'new_assignee_id' => $assigneeId, 'assigned_by' => $actor, 'assignment_type' => $type, 'reason' => trim($reason) === '' ? null : mb_substr(trim($reason), 0, 255)]);
            $nm = fn($u) => $u ? (string)Database::val('SELECT full_name FROM users WHERE id=?', [$u]) : null;
            self::history($id, 'assignee', $nm($t['assignee_id']), $nm($assigneeId) ?? 'Unassigned', $actor);
            AuditService::log('ticket.' . $type, 'ticket', (string)$id, (string)$assigneeId, $actor);
            if ($assigneeId && $assigneeId !== $actor) { NotificationService::notify($assigneeId, 'Ticket assigned: ' . $t['reference'], $t['subject'], "/tickets/$id"); }
            if ($t['assignee_id'] && (int)$t['assignee_id'] !== $actor && (int)$t['assignee_id'] !== (int)$assigneeId) { NotificationService::notify((int)$t['assignee_id'], 'Ticket moved: ' . $t['reference'], 'This ticket was reassigned.', "/tickets/$id"); }
            return null;
        });
    }
    public static function comment(int $id, string $body, bool $internal, ?int $uid = null): int {
        $uid ??= Auth::id();
        $internal = $internal && Permissions::allows($uid, 'tickets.update'); // employees can never write internal notes
        $cid = Database::insert('ticket_comments', ['ticket_id' => $id, 'user_id' => $uid, 'body' => $body, 'is_internal' => $internal ? 1 : 0]);
        self::history($id, $internal ? 'internal_note' : 'comment', null, $internal ? null : mb_substr($body, 0, 80), $uid); // never copy internal text into history
        $t = Database::one('SELECT * FROM tickets WHERE id=?', [$id]);
        if (!$internal) {
            $target = $uid === (int)$t['requester_id'] ? $t['assignee_id'] : $t['requester_id'];
            if ($target) { NotificationService::notify((int)$target, 'New reply on ' . $t['reference'], mb_substr($body, 0, 200), "/tickets/$id"); }
        }
        self::notifyWatchers($t, ($internal ? 'Internal note on ' : 'New reply on ') . $t['reference'], $uid, $internal);
        if (!$t['first_response_at'] && !$internal && Permissions::allows($uid, 'tickets.update')) { Database::update('tickets', ['first_response_at' => now_utc()], 'id=?', [$id]); }
        return $cid;
    }
    /** Structured resolution. The only way a ticket reaches Resolved. */
    public static function resolve(int $id, array $in, ?int $expectedVersion = null, ?int $actor = null): ?string {
        $actor ??= Auth::id();
        if (!Permissions::allows($actor, 'tickets.resolve')) { return 'You are not allowed to resolve tickets.'; }
        $f = []; foreach (['root_cause', 'solution', 'verification'] as $k) { $f[$k] = trim((string)($in[$k] ?? '')); }
        $outcome = (string)($in['outcome'] ?? '');
        if (!isset(TICKET_OUTCOMES[$outcome])) { return 'Choose an outcome.'; }
        if (mb_strlen($f['solution']) < 10) { return 'Describe the solution in at least a sentence. The requester will read it.'; }
        if (mb_strlen($f['verification']) < 5) { return 'Say how you confirmed it works.'; }
        if ($f['root_cause'] === '' && in_array($outcome, ['fixed', 'workaround'], true)) { return 'Record the root cause (or "unknown" if you could not find it).'; }
        return Database::transaction(function () use ($id, $f, $outcome, $expectedVersion, $actor) {
            $t = Database::one('SELECT * FROM tickets WHERE id=? FOR UPDATE', [$id]); if (!$t) { return 'Ticket not found.'; }
            if ($expectedVersion !== null && (int)$t['version'] !== $expectedVersion) { return 'This ticket was changed by someone else (version ' . $t['version'] . '). Reload and try again.'; }
            if (!self::canMove($t['status'], 'resolved')) { return 'A ' . strtolower(label('TICKET_STATUSES', $t['status'])) . ' ticket cannot be resolved.'; }
            if (!$t['assignee_id']) { return 'Claim or assign the ticket before resolving it.'; }
            if ((int)$t['assignee_id'] !== $actor && !Permissions::allows($actor, 'tickets.assign')) { return 'Only the assigned technician or a manager can resolve this ticket.'; }
            $upd = ['status' => 'resolved', 'resolved_at' => now_utc(), 'resolved_by' => $actor, 'root_cause' => $f['root_cause'] ?: null, 'solution' => $f['solution'], 'verification' => $f['verification'], 'outcome' => $outcome,
                'resolution_notes' => $f['solution'], 'pending_reason' => null, 'version' => (int)$t['version'] + 1];
            if (!$t['first_response_at']) { $upd['first_response_at'] = now_utc(); }
            Database::update('tickets', $upd, 'id=?', [$id]);
            self::history($id, 'status', $t['status'], 'resolved', $actor);
            AuditService::log('ticket.resolve', 'ticket', (string)$id, $outcome, $actor);
            NotificationService::notify((int)$t['requester_id'], $t['reference'] . ' is resolved. Please confirm', 'Open the ticket to confirm the fix or tell us it is still broken.', "/tickets/$id");
            self::notifyWatchers($t, $t['reference'] . ' was resolved', $actor);
            return null;
        });
    }
    /** Staff reopen (resolved, closed or cancelled). Needs a reason. */
    public static function reopen(int $id, string $reason, ?int $actor = null): ?string {
        $actor ??= Auth::id(); $reason = trim($reason);
        if (!Permissions::allows($actor, 'tickets.reopen')) { return 'You are not allowed to reopen tickets.'; }
        if (mb_strlen($reason) < 5) { return 'Say why the ticket is being reopened.'; }
        return Database::transaction(function () use ($id, $reason, $actor) {
            $t = Database::one('SELECT * FROM tickets WHERE id=? FOR UPDATE', [$id]); if (!$t) { return 'Ticket not found.'; }
            if (!self::canMove($t['status'], 'reopened')) { return 'Only resolved, closed or cancelled tickets can be reopened.'; }
            self::applyReopen($t, $reason, $actor); return null;
        });
    }
    private static function applyReopen(array $t, string $reason, int $actor): void {
        Database::update('tickets', ['status' => 'reopened', 'reopen_reason' => mb_substr($reason, 0, 2000), 'resolved_at' => null, 'closed_at' => null, 'resolved_by' => null, 'version' => (int)$t['version'] + 1], 'id=?', [$t['id']]);
        Database::update('ticket_sla', ['resolution_breached' => 0], 'ticket_id=?', [$t['id']]);
        self::history((int)$t['id'], 'status', $t['status'], 'reopened', $actor); self::history((int)$t['id'], 'reopen_reason', null, mb_substr($reason, 0, 250), $actor);
        AuditService::log('ticket.reopen', 'ticket', (string)$t['id'], $t['reference'], $actor);
        if ($t['assignee_id'] && (int)$t['assignee_id'] !== $actor) { NotificationService::notify((int)$t['assignee_id'], 'Ticket reopened: ' . $t['reference'], mb_substr($reason, 0, 200), '/tickets/' . $t['id']); }
        else { NotificationService::notifyPermission('tickets.assign', 'Ticket reopened: ' . $t['reference'], mb_substr($reason, 0, 200), '/tickets/' . $t['id'], $actor); }
    }
    /** Requester accepts (closes) or rejects (reopens, with a reason) the resolution. Staff close separately with tickets.close. */
    public static function confirm(array $t, bool $accept, ?int $rating, string $comment): ?string {
        if ((int)$t['requester_id'] !== Auth::id()) { return 'Only the requester can confirm resolution.'; }
        return Database::transaction(function () use ($t, $accept, $rating, $comment) {
            $t = Database::one('SELECT * FROM tickets WHERE id=? FOR UPDATE', [$t['id']]);
            if ($t['status'] !== 'resolved') { return 'This ticket is not waiting for confirmation.'; }
            if ($accept) {
                Database::update('tickets', ['status' => 'closed', 'closed_at' => now_utc(), 'version' => $t['version'] + 1], 'id=?', [$t['id']]);
                self::history((int)$t['id'], 'status', 'resolved', 'closed');
                if ($rating) { Database::exec('REPLACE INTO ticket_feedback (ticket_id,user_id,rating,comment) VALUES (?,?,?,?)', [$t['id'], Auth::id(), max(1, min(5, $rating)), mb_substr($comment, 0, 500) ?: null]); }
                return null;
            }
            if (mb_strlen(trim($comment)) < 5) { return 'Tell IT what is still wrong so they can fix it.'; }
            self::applyReopen($t, $comment, Auth::id()); return null;
        });
    }
    /** Staff close without waiting for the requester. */
    public static function close(int $id, ?int $actor = null): ?string {
        $actor ??= Auth::id();
        if (!Permissions::allows($actor, 'tickets.close')) { return 'You are not allowed to close tickets.'; }
        return Database::transaction(function () use ($id, $actor) {
            $t = Database::one('SELECT * FROM tickets WHERE id=? FOR UPDATE', [$id]); if (!$t) { return 'Ticket not found.'; }
            if ($t['status'] !== 'resolved') { return 'Only resolved tickets can be closed.'; }
            Database::update('tickets', ['status' => 'closed', 'closed_at' => now_utc(), 'version' => $t['version'] + 1], 'id=?', [$id]);
            self::history($id, 'status', 'resolved', 'closed', $actor); AuditService::log('ticket.close', 'ticket', (string)$id, $t['reference'], $actor);
            NotificationService::notify((int)$t['requester_id'], $t['reference'] . ' is closed', $t['subject'], "/tickets/$id");
            return null;
        });
    }
    /** Mark a ticket as a duplicate of another: resolves it with the Duplicate outcome. */
    public static function markDuplicate(int $id, int $ofId, ?int $actor = null): ?string {
        $actor ??= Auth::id();
        if ($id === $ofId) { return 'A ticket cannot duplicate itself.'; }
        $o = Database::one('SELECT id, reference FROM tickets WHERE id=?', [$ofId]); if (!$o) { return 'The other ticket does not exist.'; }
        $err = self::resolve($id, ['outcome' => 'duplicate', 'root_cause' => '', 'solution' => 'Duplicate of ' . $o['reference'] . '. Follow that ticket for updates.', 'verification' => 'Checked that the other ticket covers the same problem.'], null, $actor);
        if ($err) { return $err; }
        Database::update('tickets', ['duplicate_of_id' => $ofId], 'id=?', [$id]);
        Database::exec('INSERT IGNORE INTO ticket_links (ticket_id, related_ticket_id, link_type, created_by) VALUES (?,?,"duplicate",?)', [$id, $ofId, $actor]);
        self::history($id, 'duplicate_of', null, $o['reference'], $actor); return null;
    }
    public static function link(int $id, int $otherId, string $type, ?int $actor = null): ?string {
        $actor ??= Auth::id();
        if (!in_array($type, ['related', 'caused_by'], true)) { return 'Unknown link type.'; }
        if ($id === $otherId) { return 'A ticket cannot link to itself.'; }
        if (!Database::val('SELECT 1 FROM tickets WHERE id=?', [$otherId])) { return 'That ticket does not exist.'; }
        if (Database::exec('INSERT IGNORE INTO ticket_links (ticket_id, related_ticket_id, link_type, created_by) VALUES (?,?,?,?)', [$id, $otherId, $type, $actor]) === 0) { return 'Those tickets are already linked.'; }
        self::history($id, 'linked', null, (string)Database::val('SELECT reference FROM tickets WHERE id=?', [$otherId]), $actor); return null;
    }
    public static function setMajorIncident(int $id, bool $on, ?int $actor = null): ?string {
        $actor ??= Auth::id();
        $t = Database::one('SELECT * FROM tickets WHERE id=?', [$id]); if (!$t) { return 'Ticket not found.'; }
        if ((int)$t['major_incident'] === (int)$on) { return null; }
        $upd = ['major_incident' => $on ? 1 : 0, 'version' => (int)$t['version'] + 1]; if ($on) { $upd['priority'] = 'critical'; }
        Database::update('tickets', $upd, 'id=?', [$id]);
        self::history($id, $on ? 'major_incident_declared' : 'major_incident_cleared', null, null, $actor); AuditService::log($on ? 'ticket.major_on' : 'ticket.major_off', 'ticket', (string)$id, $t['reference'], $actor);
        if ($on) { NotificationService::notifyPermission('tickets.assign', 'MAJOR INCIDENT: ' . $t['reference'], $t['subject'], "/tickets/$id", $actor); NotificationService::notifyPermission('tickets.claim', 'MAJOR INCIDENT: ' . $t['reference'], $t['subject'], "/tickets/$id", $actor); }
        return null;
    }
    public static function setManager(int $id, ?int $managerId, ?int $actor = null): ?string {
        if ($managerId && (!Database::val('SELECT 1 FROM users WHERE id=? AND status="active"', [$managerId]) || !Permissions::allows($managerId, 'tickets.assign'))) { return 'That person is not a manager.'; }
        $t = Database::one('SELECT * FROM tickets WHERE id=?', [$id]); if (!$t) { return 'Ticket not found.'; }
        Database::update('tickets', ['assigned_manager_id' => $managerId, 'version' => (int)$t['version'] + 1], 'id=?', [$id]);
        self::history($id, 'manager', null, $managerId ? (string)Database::val('SELECT full_name FROM users WHERE id=?', [$managerId]) : 'None', $actor);
        if ($managerId && $managerId !== ($actor ?? Auth::id())) { NotificationService::notify($managerId, 'You are the manager for ' . $t['reference'], $t['subject'], "/tickets/$id"); }
        return null;
    }
    // ---- work reports, time, tasks, watchers ----
    public static function addWorkLog(int $id, array $in, ?int $actor = null, ?string $clientUuid = null): ?string {
        $actor ??= Auth::id();
        if (!Permissions::allows($actor, 'tickets.worklog')) { return 'You are not allowed to record work.'; }
        if ($clientUuid && Database::val('SELECT 1 FROM ticket_work_logs WHERE client_uuid=?', [$clientUuid])) { return null; } // offline retry: already stored
        $t = Database::one('SELECT * FROM tickets WHERE id=?', [$id]); if (!$t) { return 'Ticket not found.'; }
        if (!in_array($t['status'], TICKET_ACTIVE, true)) { return 'Work cannot be added to a ' . strtolower(label('TICKET_STATUSES', $t['status'])) . ' ticket.'; }
        if ((int)$t['assignee_id'] !== $actor && !Permissions::allows($actor, 'tickets.assign')) { return 'Only the assigned technician or a manager can record work on this ticket.'; }
        $desc = trim((string)($in['description'] ?? '')); if (mb_strlen($desc) < 5 || mb_strlen($desc) > 5000) { return 'Describe what was done (5 to 5000 characters).'; }
        $type = (string)($in['work_type'] ?? 'other'); if (!isset(WORK_TYPES[$type])) { return 'Choose a work type.'; }
        $min = (int)($in['minutes_spent'] ?? 0); if ($min < 0 || $min > 1440) { return 'Time spent must be between 0 and 1440 minutes for one entry.'; }
        $eta = null; if (!empty($in['estimated_completion'])) { $ts = strtotime((string)$in['estimated_completion'] . ' UTC'); if (!$ts) { return 'Estimated completion is not a valid date.'; } $eta = gmdate('Y-m-d H:i:s', $ts); }
        $vis = !empty($in['visible_to_requester']) ? 1 : 0;
        Database::transaction(function () use ($id, $actor, $clientUuid, $type, $desc, $min, $eta, $in, $vis, $t) {
            Database::insert('ticket_work_logs', ['ticket_id' => $id, 'user_id' => $actor, 'client_uuid' => $clientUuid, 'work_type' => $type, 'description' => $desc, 'minutes_spent' => $min, 'next_step' => mb_substr(trim((string)($in['next_step'] ?? '')), 0, 255) ?: null, 'estimated_completion' => $eta, 'visible_to_requester' => $vis]);
            $upd = []; if ($eta && $eta !== $t['estimated_completion']) { $upd['estimated_completion'] = $eta; }
            if (!$t['first_response_at']) { $upd['first_response_at'] = now_utc(); }
            if ($upd) { $upd['version'] = (int)$t['version'] + 1; Database::update('tickets', $upd, 'id=?', [$id]); }
            self::history($id, 'work_logged', WORK_TYPES[$type], $min . ' min', $actor);
            if ($vis) { NotificationService::notify((int)$t['requester_id'], 'Update on ' . $t['reference'], mb_substr($desc, 0, 200), "/tickets/$id"); }
        });
        return null;
    }
    public static function addTask(int $id, string $title, ?int $assignedTo, ?int $actor = null): ?string {
        $title = trim($title); if ($title === '' || mb_strlen($title) > 190) { return 'Give the task a short title.'; }
        if ($assignedTo && !Permissions::allows($assignedTo, 'tickets.update')) { return 'That person cannot work tickets.'; }
        Database::insert('ticket_tasks', ['ticket_id' => $id, 'title' => $title, 'assigned_to' => $assignedTo, 'created_by' => $actor ?? Auth::id()]);
        self::history($id, 'task_added', null, mb_substr($title, 0, 80), $actor); return null;
    }
    public static function toggleTask(int $ticketId, int $taskId, ?int $actor = null): ?string {
        $k = Database::one('SELECT * FROM ticket_tasks WHERE id=? AND ticket_id=?', [$taskId, $ticketId]); if (!$k) { return 'Task not found.'; }
        $done = $k['is_done'] ? 0 : 1; $actor ??= Auth::id();
        Database::update('ticket_tasks', ['is_done' => $done, 'done_by' => $done ? $actor : null, 'done_at' => $done ? now_utc() : null], 'id=?', [$taskId]);
        self::history($ticketId, $done ? 'task_done' : 'task_reopened', null, mb_substr($k['title'], 0, 80), $actor); return null;
    }
    public static function watch(int $id, int $userId, bool $on, ?int $actor = null): ?string {
        if ($on) {
            if (!Permissions::allows($userId, 'tickets.view_all')) { return 'Only IT staff can watch tickets.'; }
            Database::exec('INSERT IGNORE INTO ticket_watchers (ticket_id, user_id, added_by) VALUES (?,?,?)', [$id, $userId, $actor ?? Auth::id()]);
        } else { Database::exec('DELETE FROM ticket_watchers WHERE ticket_id=? AND user_id=?', [$id, $userId]); }
        return null;
    }
    private static function notifyWatchers(array $t, string $title, ?int $exclude, bool $internal = false): void {
        foreach (Database::all('SELECT user_id FROM ticket_watchers WHERE ticket_id=?', [$t['id']]) as $w) {
            $uid = (int)$w['user_id']; if ($uid === $exclude || $uid === (int)$t['assignee_id']) { continue; }
            NotificationService::notify($uid, $title, $t['subject'], '/tickets/' . $t['id'], false);
        }
    }
    public static function totalMinutes(int $id): int { return (int)Database::val('SELECT COALESCE(SUM(minutes_spent),0) FROM ticket_work_logs WHERE ticket_id=?', [$id]); }
    /** Escalation without cron: runs lazily (at most every 5 minutes) when staff open the helpdesk or dashboard. */
    public static function escalateOverdue(): void {
        $last = (int)Database::setting('last_escalation_run', 0);
        if (time() - $last < 300) { return; }
        Database::exec('REPLACE INTO settings (`key`,`value`) VALUES ("last_escalation_run", ?)', [(string)time()]);
        $rows = Database::all('SELECT t.id, t.reference, t.priority, t.subject FROM tickets t JOIN ticket_sla s ON s.ticket_id=t.id WHERE t.status IN ("new","open","assigned","in_progress","pending_user","pending_vendor","pending_approval","reopened") AND t.escalated=0 AND s.resolution_due_at < UTC_TIMESTAMP()');
        foreach ($rows as $r) {
            $new = ['low' => 'medium', 'medium' => 'high', 'high' => 'critical', 'critical' => 'critical'][$r['priority']];
            Database::update('tickets', ['escalated' => 1, 'priority' => $new], 'id=?', [$r['id']]);
            Database::update('ticket_sla', ['resolution_breached' => 1], 'ticket_id=?', [$r['id']]);
            self::history((int)$r['id'], 'escalated', $r['priority'], $new, null);
            NotificationService::notifyPermission('tickets.assign', 'SLA breached: ' . $r['reference'], $r['subject'], '/tickets/' . $r['id']);
        }
    }
    public static function attach(int $ticketId, array $file): ?string {
        $res = Uploads::store($file); if (is_string($res)) { return $res; }
        Database::insert('ticket_attachments', ['ticket_id' => $ticketId, 'user_id' => Auth::id(), 'original_name' => $res['original'], 'stored_name' => $res['stored'], 'mime_type' => $res['mime'], 'size_bytes' => $res['size']]);
        self::history($ticketId, 'attachment', null, $res['original']); return null;
    }
}
