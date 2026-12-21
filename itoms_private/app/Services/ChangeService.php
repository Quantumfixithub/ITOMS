<?php
namespace ITOMS;
/** Change management. Rules enforced here, not in the views: separation of duties, required plans, window sanity, asset clashes. */
class ChangeService {
    public static function find(int $id): ?array { return Database::one('SELECT c.*, r.full_name AS requester_name, o.full_name AS owner_name, d.full_name AS decider_name FROM changes c JOIN users r ON r.id=c.requester_id LEFT JOIN users o ON o.id=c.owner_id LEFT JOIN users d ON d.id=c.decided_by WHERE c.id=?', [$id]); }
    public static function assets(int $id): array { return Database::all('SELECT a.id, a.asset_tag, a.name FROM change_assets ca JOIN assets a ON a.id=ca.asset_id WHERE ca.change_id=? ORDER BY a.asset_tag', [$id]); }
    public static function history(int $id, string $action, ?string $detail = null, ?int $uid = null): void { Database::insert('change_history', ['change_id' => $id, 'user_id' => $uid ?? Auth::id(), 'action' => $action, 'detail' => $detail === null ? null : mb_substr($detail, 0, 255)]); }
    /** The person who raised or owns it, or anyone who may manage changes. */
    public static function canRun(array $c): bool { $u = (int)Auth::id(); return Auth::can('changes.manage') || (int)$c['requester_id'] === $u || (int)($c['owner_id'] ?? 0) === $u; }
    public static function canEdit(array $c): bool { return in_array($c['status'], ['draft', 'rejected'], true) && self::canRun($c); }
    private static function dt(string $v): string|false|null {
        $v = trim($v); if ($v === '') { return null; } $v = str_replace('T', ' ', $v);
        $d = \DateTime::createFromFormat('Y-m-d H:i', $v) ?: \DateTime::createFromFormat('Y-m-d H:i:s', $v); if (!$d || $d->format('Y-m-d H:i') !== substr($v, 0, 16)) { return false; } return $d->format('Y-m-d H:i:s');
    }
    /** @return array|string cleaned fields or an error */
    private static function clean(array $d): array|string {
        $title = trim((string)($d['title'] ?? '')); if ($title === '' || mb_strlen($title) > 190) { return 'Give the change a title of up to 190 characters.'; }
        $type = (string)($d['change_type'] ?? 'normal'); if (!isset(CHANGE_TYPES[$type])) { return 'Choose a change type from the list.'; }
        $risk = (string)($d['risk'] ?? 'medium'); if (!isset(CHANGE_RISKS[$risk])) { return 'Choose a risk level from the list.'; }
        $o = ['title' => $title, 'change_type' => $type, 'risk' => $risk];
        foreach (['description', 'reason', 'impact_text', 'test_plan', 'rollback_plan'] as $k) { $v = trim((string)($d[$k] ?? '')); if (mb_strlen($v) > 5000) { return 'One of the text fields is too long (5000 characters at most).'; } $o[$k] = $v === '' ? null : $v; }
        $s = self::dt((string)($d['window_start'] ?? '')); $e = self::dt((string)($d['window_end'] ?? ''));
        if ($s === false || $e === false) { return 'Write the window as a date and time, for example 2026-03-14 22:00.'; }
        if (($s === null) !== ($e === null)) { return 'Give both a window start and a window end, or neither.'; }
        if ($s !== null) { if (strtotime($e) <= strtotime($s)) { return 'The window must end after it starts.'; } if (strtotime($e) - strtotime($s) > 14 * 86400) { return 'A change window can be 14 days long at most.'; } }
        $o['window_start'] = $s; $o['window_end'] = $e;
        $owner = (int)($d['owner_id'] ?? 0); if ($owner && !Database::val('SELECT 1 FROM users WHERE id=? AND status="active"', [$owner])) { return 'That owner is not an active user.'; } $o['owner_id'] = $owner ?: null;
        foreach (['problem_id' => 'problems', 'ticket_id' => 'tickets'] as $k => $tbl) { $v = (int)($d[$k] ?? 0); if ($v && !Database::val("SELECT 1 FROM $tbl WHERE id=?", [$v])) { return 'The linked ' . rtrim($tbl, 's') . ' does not exist.'; } $o[$k] = $v ?: null; }
        return $o;
    }
    private static function assetIds(array $d): array|string {
        $ids = []; foreach (preg_split('/[\s,;]+/', trim((string)($d['asset_tags'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) as $tag) { $a = Database::val('SELECT id FROM assets WHERE asset_tag=?', [$tag]); if (!$a) { return 'No asset has the tag "' . mb_substr($tag, 0, 40) . '".'; } $ids[(int)$a] = true; }
        if (count($ids) > 30) { return 'Attach 30 assets at most.'; } return array_keys($ids);
    }
    /** @return int|string id or error */
    public static function save(?int $id, array $d, ?int $uid = null): int|string {
        $uid ??= Auth::id(); $c = self::clean($d); if (is_string($c)) { return $c; } $assets = self::assetIds($d); if (is_string($assets)) { return $assets; }
        if ($id === null) {
            return Database::transaction(function () use ($c, $assets, $uid) {
                $id = Database::insert('changes', $c + ['reference' => 'TMP-' . bin2hex(random_bytes(6)), 'requester_id' => $uid, 'status' => 'draft']);
                $ref = 'CHG-' . gmdate('Y') . '-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT); Database::update('changes', ['reference' => $ref], 'id=?', [$id]);
                foreach ($assets as $a) { Database::exec('INSERT IGNORE INTO change_assets (change_id, asset_id) VALUES (?,?)', [$id, $a]); }
                self::history($id, 'created', $ref, $uid); AuditService::log('change.create', 'change', (string)$id, $ref, $uid); return $id;
            });
        }
        $cur = self::find($id); if (!$cur) { return 'Change not found.'; } if (!self::canEdit($cur)) { return 'This change can no longer be edited.'; }
        Database::transaction(function () use ($id, $c, $assets, $cur) {
            Database::update('changes', $c + ['version' => (int)$cur['version'] + 1], 'id=?', [$id]); Database::exec('DELETE FROM change_assets WHERE change_id=?', [$id]);
            foreach ($assets as $a) { Database::exec('INSERT IGNORE INTO change_assets (change_id, asset_id) VALUES (?,?)', [$id, $a]); }
            self::history($id, 'edited'); AuditService::log('change.update', 'change', (string)$id, $cur['reference']);
        });
        return $id;
    }
    /** Changes whose window overlaps and which are still going to happen. Marks the ones that touch the same assets. */
    public static function clashes(array $c): array {
        if (!$c['window_start'] || !$c['window_end']) { return []; }
        $rows = Database::all('SELECT x.id, x.reference, x.title, x.status, x.window_start, x.window_end, (SELECT COUNT(*) FROM change_assets a1 JOIN change_assets a2 ON a1.asset_id=a2.asset_id AND a2.change_id=? WHERE a1.change_id=x.id) AS shared FROM changes x WHERE x.id<>? AND x.status IN ("approved","scheduled","implementing") AND x.window_start<? AND x.window_end>? ORDER BY x.window_start', [$c['id'], $c['id'], $c['window_end'], $c['window_start']]);
        return $rows;
    }
    /** Problems with what is missing before this change may be submitted. */
    public static function submitProblems(array $c): array {
        $p = []; if ($c['change_type'] !== 'standard') {
            if (trim((string)$c['reason']) === '') { $p[] = 'Say why the change is needed.'; } if (trim((string)$c['test_plan']) === '') { $p[] = 'Describe how you will test it.'; } if (trim((string)$c['rollback_plan']) === '') { $p[] = 'Describe how to roll it back.'; }
            if ($c['change_type'] === 'normal' && (!$c['window_start'] || !$c['window_end'])) { $p[] = 'Give a planned window.'; }
        }
        if ($c['risk'] === 'high' && trim((string)$c['impact_text']) === '') { $p[] = 'A high-risk change needs the impact written down.'; }
        return $p;
    }
    public static function transition(int $id, string $to, string $note = ''): ?string {
        $c = self::find($id); if (!$c) { return 'Change not found.'; } $from = $c['status']; $uid = (int)Auth::id(); $note = trim($note);
        if (!in_array($to, CHANGE_TRANSITIONS[$from] ?? [], true)) { return 'A change that is ' . strtolower(CHANGE_STATUSES[$from]) . ' cannot move to ' . strtolower(CHANGE_STATUSES[$to] ?? $to) . '.'; }
        if (mb_strlen($note) > 500) { return 'The note is too long (500 characters at most).'; }
        $upd = []; $detail = null;
        if (in_array($to, ['approved', 'rejected'], true) && $from === 'submitted') {
            if (!Auth::can('changes.approve')) { return 'You may not approve or reject changes.'; }
            if ((int)$c['requester_id'] === $uid) { return 'You cannot decide on a change you raised. Another approver must do it.'; }
            if ($to === 'rejected' && $note === '') { return 'Say why the change is rejected.'; }
            $upd = ['decided_by' => $uid, 'decided_at' => now_utc(), 'decision_note' => $note === '' ? null : $note];
        } elseif ($to === 'submitted') {
            if (!self::canRun($c)) { return 'Only the requester or a change manager can submit this change.'; }
            $miss = self::submitProblems($c); if ($miss) { return 'Not ready to submit. ' . implode(' ', $miss); }
            if ($c['change_type'] === 'standard' && $c['risk'] === 'low') { $to = 'approved'; $upd = ['decided_by' => null, 'decided_at' => now_utc(), 'decision_note' => 'Standard low-risk change, pre-approved']; $detail = 'auto-approved (standard, low risk)'; }
        } elseif ($to === 'scheduled') {
            if (!Auth::can('changes.manage')) { return 'Only a change manager can schedule a change.'; }
            if (!$c['window_start']) { return 'Set a window before scheduling.'; }
            if (strtotime($c['window_end'] . ' UTC') < time()) { return 'That window has already ended.'; }
            foreach (self::clashes($c) as $x) { if ((int)$x['shared'] > 0 && in_array($x['status'], ['scheduled', 'implementing'], true)) { return 'Clashes with ' . $x['reference'] . ', already scheduled on the same equipment in the same window.'; } }
        } elseif ($to === 'implementing') {
            if (!self::canRun($c)) { return 'Only the requester, the owner or a change manager can start this change.'; }
            if ($c['window_start'] && (time() < strtotime($c['window_start'] . ' UTC') || time() > strtotime($c['window_end'] . ' UTC'))) { $detail = 'started outside the planned window'; }
        } elseif (in_array($to, ['completed', 'failed'], true)) {
            if (!self::canRun($c)) { return 'Only the requester, the owner or a change manager can close this change.'; }
            if ($note === '') { return 'Write what happened in the outcome note.'; } $upd = ['outcome_notes' => $note];
        } elseif ($to === 'cancelled' || $to === 'draft') {
            if (!self::canRun($c)) { return 'Only the requester or a change manager can do that.'; }
        }
        Database::update('changes', $upd + ['status' => $to, 'version' => (int)$c['version'] + 1], 'id=?', [$id]);
        self::history($id, 'status', $from . ' > ' . $to . ($detail ? ' (' . $detail . ')' : '') . ($note !== '' && !isset($upd['outcome_notes']) ? ': ' . $note : '')); AuditService::log('change.' . $to, 'change', (string)$id, $c['reference']);
        if ($to === 'submitted') { NotificationService::notifyPermission('changes.approve', 'Change waiting for approval: ' . $c['reference'], $c['title'], '/changes/' . $id, $uid); }
        if (in_array($to, ['approved', 'rejected'], true) && (int)$c['requester_id'] !== $uid) { NotificationService::notify((int)$c['requester_id'], 'Your change was ' . $to . ': ' . $c['reference'], $c['title'], '/changes/' . $id); }
        if ($to === 'failed' || ($to === 'implementing' && $c['change_type'] === 'emergency')) { NotificationService::notifyPermission('changes.manage', 'Change ' . $to . ': ' . $c['reference'], $c['title'], '/changes/' . $id, $uid); }
        return null;
    }
    public static function review(int $id, string $notes): ?string {
        $c = self::find($id); if (!$c) { return 'Change not found.'; } if (!in_array($c['status'], ['completed', 'failed'], true)) { return 'A review can be written once the change is completed or failed.'; }
        if (!self::canRun($c)) { return 'Only the requester, the owner or a change manager can write the review.'; }
        $notes = trim($notes); if ($notes === '') { return 'Write what went well, what did not and what to change next time.'; } if (mb_strlen($notes) > 5000) { return 'The review is too long.'; }
        Database::update('changes', ['review_notes' => $notes, 'review_done_at' => now_utc(), 'version' => (int)$c['version'] + 1], 'id=?', [$id]); self::history($id, 'review'); AuditService::log('change.review', 'change', (string)$id, $c['reference']); return null;
    }
}
