<?php
namespace ITOMS;
class AssetService {
    public static function create(array $d, ?int $actor = null): int {
        $actor ??= Auth::id();
        return Database::transaction(function () use ($d, $actor) {
            $id = Database::insert('assets', [
                'asset_tag' => 'TMP' . bin2hex(random_bytes(8)), 'name' => $d['name'], 'category_id' => $d['category_id'], 'serial_number' => $d['serial_number'] ?: null,
                'manufacturer' => $d['manufacturer'] ?: null, 'model' => $d['model'] ?: null, 'purchase_date' => $d['purchase_date'] ?: null,
                'purchase_cost' => $d['purchase_cost'] !== '' && $d['purchase_cost'] !== null ? $d['purchase_cost'] : null, 'warranty_expiry' => $d['warranty_expiry'] ?: null,
                'vendor_id' => $d['vendor_id'] ?: null, 'location_id' => $d['location_id'] ?: null, 'department_id' => $d['department_id'] ?: null,
                'asset_condition' => $d['asset_condition'] ?: 'good', 'notes' => $d['notes'] ?: null, 'created_by' => $actor,
                'useful_life_months' => ($d['useful_life_months'] ?? '') !== '' ? (int)$d['useful_life_months'] : null, 'salvage_value' => ($d['salvage_value'] ?? '') !== '' ? $d['salvage_value'] : null,
            ]);
            $tag = 'ITOMS-AST-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
            Database::update('assets', ['asset_tag' => $tag], 'id=?', [$id]);
            self::event($id, 'created', null, 'Registered as ' . $tag, $actor);
            AuditService::log('asset.create', 'asset', (string)$id, $tag, $actor);
            return $id;
        });
    }
    public static function event(int $assetId, string $event, ?int $userId, ?string $detail, ?int $actor = null): void {
        Database::insert('asset_assignments', ['asset_id' => $assetId, 'user_id' => $userId, 'event' => $event, 'detail' => $detail, 'actor_id' => $actor ?? Auth::id()]);
    }
    public static function update(int $id, array $d, int $expectedVersion): ?string {
        $a = Database::one('SELECT * FROM assets WHERE id=?', [$id]); if (!$a) { return 'Asset not found.'; }
        if ((int)$a['version'] !== $expectedVersion) { return 'This asset was changed by someone else. Reload and try again.'; }
        if (in_array($a['status'], ['disposed'], true)) { return 'Disposed assets cannot be edited.'; }
        $f = [];
        foreach (['name', 'category_id', 'serial_number', 'manufacturer', 'model', 'purchase_date', 'purchase_cost', 'warranty_expiry', 'vendor_id', 'location_id', 'department_id', 'asset_condition', 'notes', 'useful_life_months', 'salvage_value'] as $k) {
            if (array_key_exists($k, $d)) { $f[$k] = $d[$k] === '' ? null : $d[$k]; }
        }
        $f['version'] = $expectedVersion + 1;
        $n = Database::exec('UPDATE assets SET ' . implode(',', array_map(fn($c) => "`$c`=?", array_keys($f))) . ' WHERE id=? AND version=?', array_merge(array_values($f), [$id, $expectedVersion]));
        if (!$n) { return 'Conflict while saving. Reload and try again.'; }
        if (($d['asset_condition'] ?? $a['asset_condition']) !== $a['asset_condition']) { self::event($id, 'status_change', null, 'Condition: ' . $a['asset_condition'] . ' → ' . $d['asset_condition']); }
        AuditService::log('asset.update', 'asset', (string)$id); return null;
    }
    /** Assign to an employee, or release (userId=null). Row lock prevents conflicting assignment/checkout. */
    public static function assign(int $id, ?int $userId, ?string $reason = null): ?string {
        return Database::transaction(function () use ($id, $userId, $reason) {
            $a = Database::one('SELECT * FROM assets WHERE id=? FOR UPDATE', [$id]); if (!$a) { return 'Asset not found.'; }
            if ($userId === null) {
                if ($a['status'] !== 'assigned') { return 'Asset is not currently assigned.'; }
                Database::update('assets', ['assigned_user_id' => null, 'status' => 'available', 'version' => $a['version'] + 1], 'id=?', [$id]);
                Database::exec('UPDATE asset_acknowledgements SET status="superseded" WHERE asset_id=? AND status="pending"', [$id]);
                self::event($id, 'unassigned', (int)$a['assigned_user_id'], $reason); return null;
            }
            if ($a['status'] !== 'available') { return 'Only available assets can be assigned (current status: ' . label('ASSET_STATUSES', $a['status']) . ').'; }
            if (!Database::val('SELECT 1 FROM users WHERE id=? AND status="active"', [$userId])) { return 'Choose an active employee.'; }
            Database::update('assets', ['assigned_user_id' => $userId, 'status' => 'assigned', 'version' => $a['version'] + 1], 'id=?', [$id]);
            Database::insert('asset_transfers', ['asset_id' => $id, 'from_user_id' => $a['assigned_user_id'], 'to_user_id' => $userId, 'reason' => $reason, 'actor_id' => Auth::id()]);
            self::event($id, 'assigned', $userId, $reason); AuditService::log('asset.assign', 'asset', (string)$id, (string)$userId);
            LifecycleService::requestAck($id, $userId);
            NotificationService::notify($userId, 'Equipment assigned to you', $a['name'] . ' (' . $a['asset_tag'] . '). Please confirm you have it.', '/my-equipment');
            return null;
        });
    }
    public static function transfer(int $id, array $d): ?string {
        return Database::transaction(function () use ($id, $d) {
            $a = Database::one('SELECT * FROM assets WHERE id=? FOR UPDATE', [$id]); if (!$a) { return 'Asset not found.'; }
            if (in_array($a['status'], ['on_loan', 'disposed', 'retired'], true)) { return 'Assets that are ' . label('ASSET_STATUSES', $a['status']) . ' cannot be transferred.'; }
            $to = ['location_id' => $d['location_id'] ?: $a['location_id'], 'department_id' => $d['department_id'] ?: $a['department_id']];
            Database::insert('asset_transfers', ['asset_id' => $id, 'from_location_id' => $a['location_id'], 'to_location_id' => $to['location_id'], 'from_department_id' => $a['department_id'], 'to_department_id' => $to['department_id'], 'reason' => $d['reason'] ?: null, 'actor_id' => Auth::id()]);
            Database::update('assets', $to + ['version' => $a['version'] + 1], 'id=?', [$id]);
            self::event($id, 'status_change', null, 'Transferred. ' . ($d['reason'] ?? '')); AuditService::log('asset.transfer', 'asset', (string)$id); return null;
        });
    }
    public static function maintenance(int $id, array $d): ?string {
        return Database::transaction(function () use ($id, $d) {
            $a = Database::one('SELECT * FROM assets WHERE id=? FOR UPDATE', [$id]); if (!$a) { return 'Asset not found.'; }
            if (in_array($a['status'], ['on_loan', 'disposed'], true)) { return 'Cannot record maintenance while the asset is ' . label('ASSET_STATUSES', $a['status']) . '.'; }
            Database::insert('asset_maintenance', ['asset_id' => $id, 'kind' => $d['kind'], 'description' => $d['description'], 'cost' => $d['cost'] !== '' ? $d['cost'] : null, 'performed_on' => $d['performed_on'], 'performed_by' => $d['performed_by'] ?: null, 'recorded_by' => Auth::id()]);
            $new = match ($d['outcome']) { 'start' => 'under_maintenance', 'done' => ($a['assigned_user_id'] ? 'assigned' : 'available'), 'damaged' => 'damaged', default => $a['status'] };
            if ($new !== $a['status']) { Database::update('assets', ['status' => $new, 'version' => $a['version'] + 1], 'id=?', [$id]); self::event($id, 'status_change', null, label('ASSET_STATUSES', $a['status']) . ' → ' . label('ASSET_STATUSES', $new)); }
            self::event($id, 'status_change', null, ucfirst($d['kind']) . ': ' . mb_substr($d['description'], 0, 120));
            AuditService::log('asset.maintenance', 'asset', (string)$id); return null;
        });
    }
    public static function dispose(int $id, array $d): ?string {
        return Database::transaction(function () use ($id, $d) {
            $a = Database::one('SELECT * FROM assets WHERE id=? FOR UPDATE', [$id]); if (!$a) { return 'Asset not found.'; }
            if ($a['status'] === 'on_loan') { return 'Asset is on loan. Record its return first.'; }
            if ($a['status'] === 'disposed') { return 'Already disposed.'; }
            if (Database::val('SELECT 1 FROM loan_items li JOIN loan_requests lr ON lr.id=li.loan_id WHERE li.asset_id=? AND lr.status IN ("pending","approved","checked_out","overdue")', [$id])) { return 'Asset is part of an open loan request.'; }
            Database::insert('asset_disposals', ['asset_id' => $id, 'method' => $d['method'], 'reason' => $d['reason'], 'proceeds' => $d['proceeds'] !== '' ? $d['proceeds'] : null, 'disposed_on' => $d['disposed_on'], 'actor_id' => Auth::id()]);
            Database::update('assets', ['status' => 'disposed', 'assigned_user_id' => null, 'version' => $a['version'] + 1], 'id=?', [$id]);
            self::event($id, 'status_change', null, 'Disposed (' . $d['method'] . '): ' . $d['reason']); AuditService::log('asset.dispose', 'asset', (string)$id, $d['method']); return null;
        });
    }
}
