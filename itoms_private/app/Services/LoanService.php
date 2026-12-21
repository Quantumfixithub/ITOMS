<?php
namespace ITOMS;
class LoanService {
    public static function refreshOverdue(): void {
        $rows = Database::all('SELECT id, reference, requester_id FROM loan_requests WHERE status="checked_out" AND expected_return < UTC_DATE()');
        foreach ($rows as $r) {
            Database::update('loan_requests', ['status' => 'overdue'], 'id=? AND status="checked_out"', [$r['id']]);
            self::log((int)$r['id'], 'overdue', 'Expected return date passed', null);
            NotificationService::notify((int)$r['requester_id'], 'Equipment return overdue: ' . $r['reference'], 'Please return the borrowed equipment.', '/loans/' . $r['id']);
            NotificationService::notifyPermission('loans.checkout', 'Overdue loan ' . $r['reference'], '', '/loans/' . $r['id']);
        }
    }
    public static function log(int $loanId, string $action, ?string $detail, ?int $uid = null): void {
        Database::insert('loan_history', ['loan_id' => $loanId, 'user_id' => $uid ?? Auth::id(), 'action' => $action, 'detail' => $detail]);
    }
    /** Is the asset reserved by another open loan for an overlapping period? */
    private static function conflicts(int $assetId, string $from, string $to, ?int $ignoreLoan = null): bool {
        return (bool)Database::val('SELECT 1 FROM loan_items li JOIN loan_requests lr ON lr.id=li.loan_id WHERE li.asset_id=? AND lr.status IN ("approved","checked_out","overdue") AND lr.needed_from<=? AND lr.expected_return>=? AND lr.id<>? LIMIT 1', [$assetId, $to, $from, $ignoreLoan ?? 0]);
    }
    public static function create(array $d, array $assetIds, int $requesterId, ?string $clientUuid = null): array|string {
        if ($clientUuid && ($dup = Database::one('SELECT id, reference FROM loan_requests WHERE client_uuid=?', [$clientUuid]))) { return $dup + ['duplicate' => true]; }
        if (strtotime($d['expected_return']) < strtotime($d['needed_from'])) { return 'Return date must be on or after the start date.'; }
        if (strtotime($d['needed_from']) < strtotime(gmdate('Y-m-d'))) { return 'Start date cannot be in the past.'; }
        if (!$assetIds) { return 'Choose at least one item.'; }
        return Database::transaction(function () use ($d, $assetIds, $requesterId, $clientUuid) {
            foreach ($assetIds as $aid) {
                $a = Database::one('SELECT a.*, c.loanable FROM assets a JOIN asset_categories c ON c.id=a.category_id WHERE a.id=? FOR UPDATE', [(int)$aid]);
                if (!$a || !$a['loanable']) { return 'One of the selected items cannot be borrowed.'; }
                if (in_array($a['status'], ['damaged', 'retired', 'disposed', 'under_maintenance'], true)) { return $a['name'] . ' is not available (' . label('ASSET_STATUSES', $a['status']) . ').'; }
                if (self::conflicts((int)$aid, $d['needed_from'], $d['expected_return'])) { return $a['name'] . ' is already reserved for those dates.'; }
            }
            $id = Database::insert('loan_requests', ['reference' => 'TMP-' . bin2hex(random_bytes(6)), 'client_uuid' => $clientUuid, 'requester_id' => $requesterId, 'reason' => $d['reason'], 'needed_from' => $d['needed_from'], 'expected_return' => $d['expected_return']]);
            $ref = 'LN-' . gmdate('Y') . '-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
            Database::update('loan_requests', ['reference' => $ref], 'id=?', [$id]);
            foreach ($assetIds as $aid) { Database::insert('loan_items', ['loan_id' => $id, 'asset_id' => (int)$aid]); }
            self::log($id, 'requested', $d['reason'], $requesterId); AuditService::log('loan.request', 'loan', (string)$id, $ref, $requesterId);
            NotificationService::notifyPermission('loans.approve', "Loan request $ref", $d['reason'], "/loans/$id", $requesterId);
            return ['id' => $id, 'reference' => $ref];
        });
    }
    public static function decide(int $id, bool $approve, string $note): ?string {
        return Database::transaction(function () use ($id, $approve, $note) {
            $l = Database::one('SELECT * FROM loan_requests WHERE id=? FOR UPDATE', [$id]);
            if (!$l || $l['status'] !== 'pending') { return 'Only pending requests can be decided.'; }
            if ((int)$l['requester_id'] === Auth::id() && !Auth::hasRole('super_admin')) { return 'You cannot approve your own request.'; }
            if ($approve) {
                foreach (Database::all('SELECT asset_id FROM loan_items WHERE loan_id=?', [$id]) as $it) {
                    $st = Database::val('SELECT status FROM assets WHERE id=? FOR UPDATE', [$it['asset_id']]);
                    if (in_array($st, ['damaged', 'retired', 'disposed', 'under_maintenance'], true) || self::conflicts((int)$it['asset_id'], $l['needed_from'], $l['expected_return'], $id)) { return 'An item is no longer available for these dates. Reject the request or ask the employee to re-submit.'; }
                }
            }
            $new = $approve ? 'approved' : 'rejected';
            Database::update('loan_requests', ['status' => $new, 'decision_note' => $note ?: null], 'id=?', [$id]);
            Database::insert('loan_approvals', ['loan_id' => $id, 'approver_id' => Auth::id(), 'decision' => $new, 'note' => $note ?: null]);
            self::log($id, $new, $note); AuditService::log('loan.' . $new, 'loan', (string)$id);
            NotificationService::notify((int)$l['requester_id'], 'Loan ' . $l['reference'] . ' ' . $new, $note, "/loans/$id"); return null;
        });
    }
    public static function checkout(int $id, array $conditions): ?string {
        return Database::transaction(function () use ($id, $conditions) {
            $l = Database::one('SELECT * FROM loan_requests WHERE id=? FOR UPDATE', [$id]);
            if (!$l || $l['status'] !== 'approved') { return 'Only approved requests can be checked out.'; }
            if (strtotime($l['needed_from']) > strtotime(gmdate('Y-m-d'))) { return 'This loan starts on ' . fmt_date($l['needed_from']) . '.'; }
            foreach (Database::all('SELECT asset_id FROM loan_items WHERE loan_id=?', [$id]) as $it) {
                $a = Database::one('SELECT * FROM assets WHERE id=? FOR UPDATE', [$it['asset_id']]);
                if ($a['status'] !== 'available') { return $a['name'] . ' is ' . label('ASSET_STATUSES', $a['status']) . ' and cannot be checked out.'; }
                $cond = $conditions[$it['asset_id']] ?? $a['asset_condition'];
                if (!isset(ASSET_CONDITIONS[$cond])) { $cond = $a['asset_condition']; }
                Database::update('assets', ['status' => 'on_loan', 'version' => $a['version'] + 1], 'id=?', [$a['id']]);
                Database::update('loan_items', ['condition_out' => $cond], 'loan_id=? AND asset_id=?', [$id, $a['id']]);
                AssetService::event((int)$a['id'], 'checked_out', (int)$l['requester_id'], 'Loan ' . $l['reference']);
            }
            Database::update('loan_requests', ['status' => 'checked_out', 'checked_out_at' => now_utc()], 'id=?', [$id]);
            self::log($id, 'checked_out', null); AuditService::log('loan.checkout', 'loan', (string)$id);
            NotificationService::notify((int)$l['requester_id'], 'Equipment checked out: ' . $l['reference'], 'Return by ' . fmt_date($l['expected_return']), "/loans/$id"); return null;
        });
    }
    /** $in[assetId] = ['condition'=>..., 'report'=>none|damaged|lost, 'note'=>...] */
    public static function returnItems(int $id, array $in): ?string {
        return Database::transaction(function () use ($id, $in) {
            $l = Database::one('SELECT * FROM loan_requests WHERE id=? FOR UPDATE', [$id]);
            if (!$l || !in_array($l['status'], ['checked_out', 'overdue'], true)) { return 'This loan is not checked out.'; }
            foreach (Database::all('SELECT asset_id FROM loan_items WHERE loan_id=?', [$id]) as $it) {
                $a = Database::one('SELECT * FROM assets WHERE id=? FOR UPDATE', [$it['asset_id']]);
                $x = $in[$it['asset_id']] ?? []; $cond = isset(ASSET_CONDITIONS[$x['condition'] ?? '']) ? $x['condition'] : $a['asset_condition'];
                $rep = in_array($x['report'] ?? 'none', ['none', 'damaged', 'lost'], true) ? ($x['report'] ?? 'none') : 'none';
                if ($rep === 'none' && $cond === 'broken') { $rep = 'damaged'; }
                $status = match ($rep) { 'lost' => 'retired', 'damaged' => 'damaged', default => 'available' };
                Database::update('assets', ['status' => $status, 'asset_condition' => $rep === 'lost' ? $a['asset_condition'] : $cond, 'version' => $a['version'] + 1], 'id=?', [$a['id']]);
                Database::update('loan_items', ['condition_in' => $cond, 'report' => $rep, 'report_note' => mb_substr($x['note'] ?? '', 0, 255) ?: null], 'loan_id=? AND asset_id=?', [$id, $a['id']]);
                AssetService::event((int)$a['id'], 'returned', (int)$l['requester_id'], 'Loan ' . $l['reference'] . ($rep !== 'none' ? " — reported $rep" : ''));
                if ($rep !== 'none') { NotificationService::notifyPermission('assets.edit', ucfirst($rep) . ' equipment: ' . $a['asset_tag'], $x['note'] ?? '', '/assets/' . $a['id']); }
            }
            Database::update('loan_requests', ['status' => 'returned', 'returned_at' => now_utc()], 'id=?', [$id]);
            self::log($id, 'returned', null); AuditService::log('loan.return', 'loan', (string)$id); return null;
        });
    }
    public static function cancel(int $id): ?string {
        $l = Database::one('SELECT * FROM loan_requests WHERE id=?', [$id]);
        if (!$l || !in_array($l['status'], ['pending', 'approved'], true)) { return 'Only pending or approved requests can be cancelled.'; }
        if ((int)$l['requester_id'] !== Auth::id() && !Auth::can('loans.approve')) { return 'You cannot cancel this request.'; }
        Database::update('loan_requests', ['status' => 'cancelled'], 'id=?', [$id]); self::log($id, 'cancelled', null); return null;
    }
}
