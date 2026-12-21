<?php
namespace ITOMS;
/** Problem management: find and record the cause behind repeat incidents. Known errors carry a documented workaround. */
class ProblemService {
    public static function find(int $id): ?array { return Database::one('SELECT p.*, o.full_name AS owner_name, c.full_name AS creator_name FROM problems p LEFT JOIN users o ON o.id=p.owner_id JOIN users c ON c.id=p.created_by WHERE p.id=?', [$id]); }
    public static function history(int $id, string $action, ?string $detail = null, ?int $uid = null): void { Database::insert('problem_history', ['problem_id' => $id, 'user_id' => $uid ?? Auth::id(), 'action' => $action, 'detail' => $detail === null ? null : mb_substr($detail, 0, 255)]); }
    private static function clean(array $d): array|string {
        $title = trim((string)($d['title'] ?? '')); if ($title === '' || mb_strlen($title) > 190) { return 'Give the problem a title of up to 190 characters.'; }
        $pri = (string)($d['priority'] ?? 'medium'); if (!isset(TICKET_PRIORITIES[$pri])) { return 'Choose a priority from the list.'; }
        $owner = (int)($d['owner_id'] ?? 0); if ($owner && !Database::val('SELECT 1 FROM users WHERE id=? AND status="active"', [$owner])) { return 'That owner is not an active user.'; }
        $o = ['title' => $title, 'priority' => $pri, 'owner_id' => $owner ?: null];
        foreach (['description' => 5000, 'root_cause' => 5000, 'workaround' => 5000, 'resolution' => 5000] as $k => $max) { if (array_key_exists($k, $d)) { $v = trim((string)$d[$k]); if (mb_strlen($v) > $max) { return "$k is too long."; } $o[$k] = $v === '' ? null : $v; } }
        return $o;
    }
    /** @return int|string new id or error */
    public static function create(array $d, ?int $uid = null): int|string {
        $uid ??= Auth::id(); $c = self::clean($d); if (is_string($c)) { return $c; }
        return Database::transaction(function () use ($c, $uid) {
            $id = Database::insert('problems', $c + ['reference' => 'TMP-' . bin2hex(random_bytes(6)), 'created_by' => $uid]);
            $ref = 'PRB-' . gmdate('Y') . '-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT); Database::update('problems', ['reference' => $ref], 'id=?', [$id]);
            self::history($id, 'created', $ref, $uid); AuditService::log('problem.create', 'problem', (string)$id, $ref, $uid); return $id;
        });
    }
    public static function update(int $id, array $d, int $expectedVersion): ?string {
        $p = self::find($id); if (!$p) { return 'Problem not found.'; }
        if ((int)$p['version'] !== $expectedVersion) { return 'Someone else changed this problem. Reload and try again.'; }
        $c = self::clean($d); if (is_string($c)) { return $c; }
        if ($p['status'] === 'closed') { return 'A closed problem cannot be edited. Reopen it first.'; }
        Database::update('problems', $c + ['version' => (int)$p['version'] + 1], 'id=?', [$id]); self::history($id, 'edited'); AuditService::log('problem.update', 'problem', (string)$id, $p['reference']); return null;
    }
    public static function setStatus(int $id, string $to, ?int $expectedVersion = null): ?string {
        $p = self::find($id); if (!$p) { return 'Problem not found.'; }
        if ($expectedVersion !== null && (int)$p['version'] !== $expectedVersion) { return 'Someone else changed this problem. Reload and try again.'; }
        if (!in_array($to, PROBLEM_TRANSITIONS[$p['status']] ?? [], true)) { return 'A ' . strtolower(PROBLEM_STATUSES[$p['status']]) . ' problem cannot move to ' . strtolower(PROBLEM_STATUSES[$to] ?? $to) . '.'; }
        if ($to === 'known_error' && (trim((string)$p['root_cause']) === '' || trim((string)$p['workaround']) === '')) { return 'A known error needs both a root cause and a workaround. Save them first.'; }
        if ($to === 'resolved' && trim((string)$p['resolution']) === '') { return 'Describe the permanent fix in Resolution before marking it resolved.'; }
        $upd = ['status' => $to, 'version' => (int)$p['version'] + 1]; if ($to === 'resolved') { $upd['resolved_at'] = now_utc(); } if ($to === 'investigating') { $upd['resolved_at'] = null; }
        Database::update('problems', $upd, 'id=?', [$id]); self::history($id, 'status', $p['status'] . ' > ' . $to); AuditService::log('problem.status', 'problem', (string)$id, $p['reference'] . ' ' . $to);
        if (in_array($to, ['known_error', 'resolved'], true)) {
            foreach (Database::all('SELECT t.id, t.reference, t.assignee_id FROM problem_tickets pt JOIN tickets t ON t.id=pt.ticket_id WHERE pt.problem_id=?', [$id]) as $t) {
                TicketService::history((int)$t['id'], 'problem_' . $to, null, $p['reference']);
                if ($t['assignee_id'] && in_array((string)Database::val('SELECT status FROM tickets WHERE id=?', [$t['id']]), TICKET_ACTIVE, true)) { NotificationService::notify((int)$t['assignee_id'], $p['reference'] . ' is now ' . strtolower(PROBLEM_STATUSES[$to]), 'Linked ticket ' . $t['reference'] . '. ' . $p['title'], '/problems/' . $id); }
            }
        }
        return null;
    }
    public static function linkTicket(int $id, string $ref): ?string {
        $p = self::find($id); if (!$p) { return 'Problem not found.'; }
        $ref = strtoupper(trim($ref)); $t = Database::one('SELECT id, reference FROM tickets WHERE reference=?', [$ref]); if (!$t) { return 'No ticket has the reference "' . mb_substr($ref, 0, 40) . '".'; }
        if (Database::exec('INSERT IGNORE INTO problem_tickets (problem_id, ticket_id, linked_by) VALUES (?,?,?)', [$id, $t['id'], Auth::id()]) === 0) { return 'That ticket is already linked.'; }
        TicketService::history((int)$t['id'], 'problem_linked', null, $p['reference']); self::history($id, 'ticket_linked', $t['reference']); return null;
    }
    public static function unlinkTicket(int $id, int $ticketId): ?string {
        if (Database::exec('DELETE FROM problem_tickets WHERE problem_id=? AND ticket_id=?', [$id, $ticketId]) === 0) { return 'That ticket was not linked.'; }
        self::history($id, 'ticket_unlinked', (string)Database::val('SELECT reference FROM tickets WHERE id=?', [$ticketId])); return null;
    }
    /** Open problems and known errors that a ticket is linked to, for the ticket page. */
    public static function forTicket(int $ticketId): array { return Database::all('SELECT p.id, p.reference, p.title, p.status, p.workaround FROM problem_tickets pt JOIN problems p ON p.id=pt.problem_id WHERE pt.ticket_id=? ORDER BY p.id DESC', [$ticketId]); }
}
