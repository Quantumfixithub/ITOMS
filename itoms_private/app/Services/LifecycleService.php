<?php
namespace ITOMS;
/** Asset lifecycle: import, bulk edit, acknowledgement, loss reports, schedules, documents, audits, licences, alerts. */
class LifecycleService {
    public const IMPORT_COLS = ['name', 'category', 'serial_number', 'manufacturer', 'model', 'purchase_date', 'purchase_cost', 'warranty_expiry', 'location', 'department', 'vendor', 'condition', 'notes'];
    public const IMPORT_MAX = 500;

    // ---------- depreciation (straight line) ----------
    public static function bookValue(array $a): ?array {
        $cost = $a['purchase_cost']; $life = (int)($a['useful_life_months'] ?? 0);
        if ($cost === null || $cost === '' || !$a['purchase_date'] || $life < 1) { return null; }
        $cost = (float)$cost; $salv = min($cost, (float)($a['salvage_value'] ?? 0));
        $start = new \DateTimeImmutable($a['purchase_date']); $now = new \DateTimeImmutable('today');
        $months = $now < $start ? 0 : (int)$start->diff($now)->y * 12 + (int)$start->diff($now)->m;
        $months = min($months, $life);
        $dep = ($cost - $salv) * $months / $life;
        return ['cost' => $cost, 'salvage' => $salv, 'months' => $months, 'life' => $life, 'depreciated' => round($dep, 2), 'book' => round($cost - $dep, 2), 'fully' => $months >= $life, 'end' => $start->modify("+$life months")->format('Y-m-d')];
    }

    // ---------- CSV import ----------
    /** Parse and validate. Returns ['rows' => [...valid normalised...], 'report' => [[line, status, message, name]...], 'error' => ?string]. Nothing is written. */
    public static function importPreview(array $file): array {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) { return ['error' => 'Choose a CSV file to upload.']; }
        if ($file['size'] > 1048576) { return ['error' => 'The file is larger than 1 MB. Split it into smaller files.']; }
        if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'csv') { return ['error' => 'Only .csv files are accepted.']; }
        $fh = fopen($file['tmp_name'], 'r'); $bom = fread($fh, 3); if ($bom !== "\xEF\xBB\xBF") { rewind($fh); }
        $head = fgetcsv($fh, 0, ',', '"', '\\'); if (!$head) { return ['error' => 'The file is empty.']; }
        $head = array_map(fn($h) => strtolower(trim(str_replace([' ', '-'], '_', (string)$h))), $head);
        $head = array_map(fn($h) => ['asset_condition' => 'condition', 'serial' => 'serial_number'][$h] ?? $h, $head);
        foreach (['name', 'category'] as $req) { if (!in_array($req, $head, true)) { return ['error' => "The header row must include a \"$req\" column. Download the template to see the layout."]; } }
        $unknown = array_diff($head, self::IMPORT_COLS); // ignored, but tell the user
        $cats = array_column(Database::all('SELECT id, LOWER(name) n FROM asset_categories'), 'id', 'n'); $locs = array_column(Database::all('SELECT id, LOWER(name) n FROM asset_locations'), 'id', 'n');
        $deps = array_column(Database::all('SELECT id, LOWER(name) n FROM departments'), 'id', 'n'); $vens = array_column(Database::all('SELECT id, LOWER(name) n FROM asset_vendors'), 'id', 'n');
        $seen = []; $rows = []; $report = []; $line = 1;
        while (($r = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
            $line++; if ($r === [null] || !array_filter($r, fn($x) => trim((string)$x) !== '')) { continue; }
            if (count($rows) + count(array_filter($report, fn($x) => $x[1] === 'error')) >= self::IMPORT_MAX) { return ['error' => 'More than ' . self::IMPORT_MAX . ' rows. Split the file.']; }
            $d = []; foreach ($head as $i => $h) { $d[$h] = trim((string)($r[$i] ?? '')); } foreach (self::IMPORT_COLS as $c) { $d[$c] ??= ''; }
            $err = [];
            if ($d['name'] === '' || mb_strlen($d['name']) > 160) { $err[] = 'Name is required (max 160).'; }
            $cid = $cats[strtolower($d['category'])] ?? null; if (!$cid) { $err[] = 'Unknown category "' . mb_substr($d['category'], 0, 40) . '".'; }
            $lid = $d['location'] === '' ? null : ($locs[strtolower($d['location'])] ?? false); if ($lid === false) { $err[] = 'Unknown location "' . mb_substr($d['location'], 0, 40) . '". Add it first under Locations and vendors.'; }
            $did = $d['department'] === '' ? null : ($deps[strtolower($d['department'])] ?? false); if ($did === false) { $err[] = 'Unknown department.'; }
            $vid = $d['vendor'] === '' ? null : ($vens[strtolower($d['vendor'])] ?? false); if ($vid === false) { $err[] = 'Unknown vendor.'; }
            foreach (['purchase_date', 'warranty_expiry'] as $k) { if ($d[$k] !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d[$k]) || !strtotime($d[$k]))) { $err[] = "$k must be YYYY-MM-DD."; } }
            if ($d['purchase_cost'] !== '' && (!is_numeric($d['purchase_cost']) || (float)$d['purchase_cost'] < 0)) { $err[] = 'purchase_cost must be a positive number.'; }
            $cond = strtolower($d['condition'] ?: 'good'); if (!isset(ASSET_CONDITIONS[$cond])) { $err[] = 'condition must be one of ' . implode(', ', array_keys(ASSET_CONDITIONS)) . '.'; }
            foreach (['serial_number' => 120, 'manufacturer' => 120, 'model' => 120, 'notes' => 2000] as $k => $m) { if (mb_strlen($d[$k]) > $m) { $err[] = "$k is too long."; } }
            if ($d['serial_number'] !== '') {
                $sk = strtolower($d['serial_number']);
                if (isset($seen[$sk])) { $err[] = 'Serial number repeats line ' . $seen[$sk] . '.'; }
                elseif (Database::val('SELECT 1 FROM assets WHERE serial_number=?', [$d['serial_number']])) { $err[] = 'An asset with this serial number already exists.'; }
                else { $seen[$sk] = $line; }
            }
            if ($err) { $report[] = [$line, 'error', implode(' ', $err), $d['name']]; continue; }
            $rows[] = ['name' => $d['name'], 'category_id' => $cid, 'serial_number' => $d['serial_number'], 'manufacturer' => $d['manufacturer'], 'model' => $d['model'], 'purchase_date' => $d['purchase_date'], 'purchase_cost' => $d['purchase_cost'],
                'warranty_expiry' => $d['warranty_expiry'], 'location_id' => $lid, 'department_id' => $did, 'vendor_id' => $vid, 'asset_condition' => $cond, 'notes' => $d['notes'], '_line' => $line];
            $report[] = [$line, 'ok', 'Ready to import.', $d['name']];
        }
        fclose($fh);
        if (!$report) { return ['error' => 'No data rows found under the header.']; }
        return ['rows' => $rows, 'report' => $report, 'ignored' => array_values($unknown), 'error' => null];
    }
    /** Writes validated rows. Serial numbers are re-checked inside the transaction in case someone registered the same one meanwhile. Returns [imported, skipped[]]. */
    public static function importCommit(array $rows): array {
        $n = 0; $skipped = [];
        Database::transaction(function () use ($rows, &$n, &$skipped) {
            foreach ($rows as $r) {
                if ($r['serial_number'] !== '' && Database::val('SELECT 1 FROM assets WHERE serial_number=?', [$r['serial_number']])) { $skipped[] = "Line {$r['_line']}: serial number now exists."; continue; }
                AssetService::create($r); $n++;
            }
            AuditService::log('assets.import', 'asset', null, "$n imported, " . count($skipped) . ' skipped');
        });
        return [$n, $skipped];
    }
    public static function importTemplate(): never {
        Response::csv('asset-import-template.csv', self::IMPORT_COLS, [['Example laptop (delete this row)', 'Laptops', 'SN-EXAMPLE-1', 'ExampleCorp', 'Model X', '2025-01-31', '850.00', '2028-01-31', '', '', '', 'good', 'Replace with your own data']]);
    }

    // ---------- bulk edit ----------
    public static function bulkEdit(array $ids, array $changes): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); if (!$ids) { return [0, 'Tick at least one asset.']; } if (count($ids) > 200) { return [0, 'Choose 200 assets or fewer at a time.']; }
        $set = [];
        if (!empty($changes['location_id'])) { if (!Database::val('SELECT 1 FROM asset_locations WHERE id=?', [(int)$changes['location_id']])) { return [0, 'Unknown location.']; } $set['location_id'] = (int)$changes['location_id']; }
        if (!empty($changes['department_id'])) { if (!Database::val('SELECT 1 FROM departments WHERE id=?', [(int)$changes['department_id']])) { return [0, 'Unknown department.']; } $set['department_id'] = (int)$changes['department_id']; }
        if (!empty($changes['asset_condition'])) { if (!isset(ASSET_CONDITIONS[$changes['asset_condition']])) { return [0, 'Unknown condition.']; } $set['asset_condition'] = $changes['asset_condition']; }
        if (!$set) { return [0, 'Choose at least one thing to change.']; }
        $n = 0;
        Database::transaction(function () use ($ids, $set, &$n) {
            foreach ($ids as $id) {
                $a = Database::one('SELECT * FROM assets WHERE id=? FOR UPDATE', [$id]); if (!$a || in_array($a['status'], ['disposed'], true)) { continue; }
                Database::update('assets', $set + ['version' => $a['version'] + 1], 'id=?', [$id]);
                AssetService::event($id, 'status_change', null, 'Bulk edit: ' . implode(', ', array_map(fn($k) => str_replace('_id', '', $k), array_keys($set)))); $n++;
            }
            AuditService::log('assets.bulk_edit', 'asset', null, "$n assets: " . implode(',', array_keys($set)));
        });
        return [$n, null];
    }

    // ---------- acknowledgement ----------
    public static function requestAck(int $assetId, int $userId): void {
        Database::exec('UPDATE asset_acknowledgements SET status="superseded" WHERE asset_id=? AND status="pending"', [$assetId]);
        Database::insert('asset_acknowledgements', ['asset_id' => $assetId, 'user_id' => $userId]);
    }
    public static function respondAck(int $assetId, bool $accept, string $note): ?string {
        $ack = Database::one('SELECT * FROM asset_acknowledgements WHERE asset_id=? AND user_id=? AND status="pending" ORDER BY id DESC LIMIT 1', [$assetId, Auth::id()]);
        if (!$ack) { return 'There is nothing waiting for your confirmation on this item.'; }
        if (!$accept && mb_strlen(trim($note)) < 3) { return 'Tell IT what is wrong so they can sort it out.'; }
        Database::update('asset_acknowledgements', ['status' => $accept ? 'acknowledged' : 'declined', 'note' => mb_substr(trim($note), 0, 255) ?: null, 'responded_at' => now_utc()], 'id=?', [$ack['id']]);
        $a = Database::one('SELECT asset_tag, name FROM assets WHERE id=?', [$assetId]);
        AssetService::event($assetId, 'status_change', Auth::id(), ($accept ? 'Holder confirmed receipt' : 'Holder disputed assignment: ') . ($accept ? '' : mb_substr($note, 0, 150)));
        if (!$accept) { NotificationService::notifyPermission('assets.transfer', 'Assignment disputed: ' . $a['asset_tag'], mb_substr($note, 0, 200), '/assets/' . $assetId); }
        return null;
    }

    // ---------- lost / stolen ----------
    public static function reportLoss(int $id, string $kind, string $details): ?string {
        if (!in_array($kind, ['lost', 'stolen'], true)) { return 'Choose lost or stolen.'; } if (mb_strlen(trim($details)) < 5) { return 'Describe what happened (where and when it was last seen).'; }
        return Database::transaction(function () use ($id, $kind, $details) {
            $a = Database::one('SELECT * FROM assets WHERE id=? FOR UPDATE', [$id]); if (!$a) { return 'Asset not found.'; }
            if (in_array($a['status'], ['on_loan', 'disposed', 'lost', 'stolen'], true)) { return 'An asset that is ' . strtolower(label('ASSET_STATUSES', $a['status'])) . ' cannot be reported ' . $kind . '. ' . ($a['status'] === 'on_loan' ? 'Record its return first.' : ''); }
            Database::update('assets', ['status' => $kind, 'assigned_user_id' => null, 'loss_reported_at' => now_utc(), 'version' => $a['version'] + 1], 'id=?', [$id]);
            Database::exec('UPDATE asset_acknowledgements SET status="superseded" WHERE asset_id=? AND status="pending"', [$id]);
            AssetService::event($id, 'status_change', (int)$a['assigned_user_id'] ?: null, 'Reported ' . $kind . ': ' . mb_substr(trim($details), 0, 200));
            AuditService::log('asset.' . $kind, 'asset', (string)$id, $a['asset_tag']);
            NotificationService::notifyPermission('assets.dispose', ucfirst($kind) . ' asset: ' . $a['asset_tag'], $a['name'], "/assets/$id");
            return null;
        });
    }
    public static function markFound(int $id, string $note): ?string {
        $a = Database::one('SELECT * FROM assets WHERE id=?', [$id]); if (!$a || !in_array($a['status'], ['lost', 'stolen'], true)) { return 'This asset is not marked lost or stolen.'; }
        Database::update('assets', ['status' => 'available', 'loss_reported_at' => null, 'version' => $a['version'] + 1], 'id=?', [$id]);
        AssetService::event($id, 'status_change', null, 'Found and returned to stock. ' . mb_substr(trim($note), 0, 150)); AuditService::log('asset.found', 'asset', (string)$id); return null;
    }

    // ---------- maintenance schedules ----------
    public static function addSchedule(int $assetId, string $title, int $every, string $firstDue): ?string {
        $title = trim($title); if ($title === '' || mb_strlen($title) > 160) { return 'Give the schedule a title.'; } if ($every < 1 || $every > 3650) { return 'Interval must be between 1 and 3650 days.'; }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $firstDue) || !strtotime($firstDue)) { return 'First due date is not valid.'; }
        Database::insert('asset_maintenance_schedules', ['asset_id' => $assetId, 'title' => $title, 'interval_days' => $every, 'next_due' => $firstDue, 'created_by' => Auth::id()]);
        AssetService::event($assetId, 'status_change', null, 'Maintenance schedule added: ' . mb_substr($title, 0, 100)); return null;
    }
    public static function completeSchedule(int $assetId, int $schedId): ?string {
        $s = Database::one('SELECT * FROM asset_maintenance_schedules WHERE id=? AND asset_id=? AND active=1', [$schedId, $assetId]); if (!$s) { return 'Schedule not found.'; }
        $today = gmdate('Y-m-d');
        $err = AssetService::maintenance($assetId, ['kind' => 'maintenance', 'description' => 'Scheduled: ' . $s['title'], 'cost' => '', 'performed_on' => $today, 'performed_by' => '', 'outcome' => 'log']);
        if ($err) { return $err; }
        Database::update('asset_maintenance_schedules', ['last_done' => $today, 'next_due' => gmdate('Y-m-d', strtotime("$today +{$s['interval_days']} days"))], 'id=?', [$schedId]); return null;
    }
    public static function stopSchedule(int $assetId, int $schedId): void { Database::update('asset_maintenance_schedules', ['active' => 0], 'id=? AND asset_id=?', [$schedId, $assetId]); }

    // ---------- documents ----------
    public static function addDocument(int $assetId, string $title, string $kind, array $file): ?string {
        if (!in_array($kind, ['invoice', 'warranty', 'manual', 'photo', 'other'], true)) { return 'Choose a document type.'; }
        $title = trim($title); if ($title === '' || mb_strlen($title) > 160) { return 'Give the document a title.'; }
        $r = Uploads::store($file); if (is_string($r)) { return $r; }
        Database::insert('asset_documents', ['asset_id' => $assetId, 'title' => $title, 'kind' => $kind, 'original_name' => $r['original'], 'stored_name' => $r['stored'], 'mime_type' => $r['mime'], 'size_bytes' => $r['size'], 'uploaded_by' => Auth::id()]);
        AssetService::event($assetId, 'status_change', null, 'Document added: ' . mb_substr($title, 0, 100)); return null;
    }

    // ---------- verification audits ----------
    public static function startAudit(string $name, ?int $locationId): array|string {
        $name = trim($name); if ($name === '' || mb_strlen($name) > 160) { return 'Name the audit (for example "Head office Q1").'; }
        return Database::transaction(function () use ($name, $locationId) {
            $aid = Database::insert('asset_audits', ['name' => $name, 'location_id' => $locationId ?: null, 'started_by' => Auth::id()]);
            $n = Database::exec('INSERT INTO asset_audit_items (audit_id, asset_id, expected_location_id) SELECT ?, id, location_id FROM assets WHERE status NOT IN ("disposed","retired","lost","stolen") ' . ($locationId ? 'AND location_id=?' : ''), $locationId ? [$aid, $locationId] : [$aid]);
            if ($n === 0) { throw new \RuntimeException('NOASSETS'); }
            AuditService::log('asset_audit.start', 'asset_audit', (string)$aid, "$n assets"); return ['id' => $aid, 'count' => $n];
        });
    }
    public static function verifyItem(int $auditId, int $itemId, string $result, string $note): ?string {
        if (!in_array($result, ['found', 'missing', 'wrong_location'], true)) { return 'Choose a result.'; }
        $au = Database::one('SELECT * FROM asset_audits WHERE id=?', [$auditId]); if (!$au) { return 'Audit not found.'; } if ($au['status'] !== 'open') { return 'This audit is closed.'; }
        $it = Database::one('SELECT * FROM asset_audit_items WHERE id=? AND audit_id=?', [$itemId, $auditId]); if (!$it) { return 'Item not found in this audit.'; }
        if ($result !== 'found' && mb_strlen(trim($note)) < 3) { return 'Add a short note for missing or misplaced items.'; }
        Database::update('asset_audit_items', ['result' => $result, 'note' => mb_substr(trim($note), 0, 255) ?: null, 'verified_by' => Auth::id(), 'verified_at' => now_utc()], 'id=?', [$itemId]);
        if ($result === 'found') { Database::update('assets', ['last_verified_at' => now_utc(), 'last_verified_by' => Auth::id()], 'id=?', [$it['asset_id']]); }
        return null;
    }
    public static function closeAudit(int $auditId): ?string {
        $au = Database::one('SELECT * FROM asset_audits WHERE id=?', [$auditId]); if (!$au) { return 'Audit not found.'; } if ($au['status'] !== 'open') { return 'Already closed.'; }
        Database::update('asset_audits', ['status' => 'closed', 'closed_by' => Auth::id(), 'closed_at' => now_utc()], 'id=?', [$auditId]);
        $m = (int)Database::val('SELECT COUNT(*) FROM asset_audit_items WHERE audit_id=? AND result="missing"', [$auditId]);
        AuditService::log('asset_audit.close', 'asset_audit', (string)$auditId, "$m missing");
        if ($m) { NotificationService::notifyPermission('assets.dispose', "Audit closed with $m missing asset" . ($m === 1 ? '' : 's'), $au['name'], "/assets/audits/$auditId"); } return null;
    }

    // ---------- licences ----------
    public static function seatsUsed(int $licenceId): int { return (int)Database::val('SELECT COUNT(*) FROM software_licence_assignments WHERE licence_id=?', [$licenceId]); }
    public static function saveLicence(?int $id, array $d): int|string {
        $name = trim((string)$d['name']); if ($name === '' || mb_strlen($name) > 160) { return 'Name is required.'; }
        $seats = (int)$d['seats_total']; if ($seats < 1 || $seats > 1000000) { return 'Seats must be at least 1.'; }
        if (!isset(LICENCE_TYPES[$d['licence_type']])) { return 'Choose a licence type.'; }
        foreach (['purchase_date', 'renewal_date'] as $k) { if (($d[$k] ?? '') !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d[$k]) || !strtotime($d[$k]))) { return "$k is not a valid date."; } }
        if (($d['cost'] ?? '') !== '' && (!is_numeric($d['cost']) || $d['cost'] < 0)) { return 'Cost must be a positive number.'; }
        $row = ['name' => $name, 'vendor' => trim((string)$d['vendor']) ?: null, 'licence_type' => $d['licence_type'], 'seats_total' => $seats, 'purchase_date' => $d['purchase_date'] ?: null, 'renewal_date' => $d['renewal_date'] ?: null, 'cost' => $d['cost'] !== '' ? $d['cost'] : null, 'reference' => mb_substr(trim((string)$d['reference']), 0, 120) ?: null, 'notes' => mb_substr(trim((string)$d['notes']), 0, 2000) ?: null];
        if ($id) { if ($seats < self::seatsUsed($id)) { return 'Seats cannot be lower than the ' . self::seatsUsed($id) . ' already assigned.'; } Database::update('software_licences', $row, 'id=?', [$id]); AuditService::log('licence.update', 'licence', (string)$id); return $id; }
        $id = Database::insert('software_licences', $row + ['created_by' => Auth::id()]); AuditService::log('licence.create', 'licence', (string)$id, $name); return $id;
    }
    public static function assignLicence(int $licenceId, ?int $userId, ?int $assetId): ?string {
        return Database::transaction(function () use ($licenceId, $userId, $assetId) {
            $l = Database::one('SELECT * FROM software_licences WHERE id=? FOR UPDATE', [$licenceId]); if (!$l) { return 'Licence not found.'; }
            if ($l['status'] !== 'active') { return 'This licence is ' . $l['status'] . '.'; }
            if (!$userId && !$assetId) { return 'Choose a person or a device.'; } if ($userId && $assetId) { return 'Choose either a person or a device, not both.'; }
            if ($userId && !Database::val('SELECT 1 FROM users WHERE id=? AND status="active"', [$userId])) { return 'Choose an active user.'; }
            if ($assetId && !Database::val('SELECT 1 FROM assets WHERE id=?', [$assetId])) { return 'Unknown asset.'; }
            if (Database::val('SELECT 1 FROM software_licence_assignments WHERE licence_id=? AND ' . ($userId ? 'user_id=?' : 'asset_id=?'), [$licenceId, $userId ?: $assetId])) { return 'Already assigned to them.'; }
            if (self::seatsUsed($licenceId) >= (int)$l['seats_total']) { return 'All ' . $l['seats_total'] . ' seats are in use. Buy more seats or free one first.'; }
            Database::insert('software_licence_assignments', ['licence_id' => $licenceId, 'user_id' => $userId, 'asset_id' => $assetId, 'assigned_by' => Auth::id()]);
            AuditService::log('licence.assign', 'licence', (string)$licenceId, $userId ? "user $userId" : "asset $assetId"); return null;
        });
    }

    // ---------- alerts (no cron: run lazily, once per UTC day) ----------
    public static function dailyAlerts(): void {
        $today = gmdate('Y-m-d'); if (Database::setting('last_asset_alerts', '') === $today) { return; }
        if (Database::exec('INSERT INTO settings (`key`,`value`) VALUES ("last_asset_alerts", ?) ON DUPLICATE KEY UPDATE `value`=IF(`value`=VALUES(`value`), `value`, VALUES(`value`))', [$today]) === 0) { return; }
        $due = (int)Database::val('SELECT COUNT(*) FROM asset_maintenance_schedules WHERE active=1 AND next_due<=DATE_ADD(UTC_DATE(), INTERVAL 7 DAY)');
        if ($due) { NotificationService::notifyPermission('assets.edit', "$due asset maintenance task" . ($due === 1 ? '' : 's') . ' due within a week', 'Open the maintenance list to see them.', '/assets/maintenance-due'); }
        $lic = (int)Database::val('SELECT COUNT(*) FROM software_licences WHERE status="active" AND renewal_date IS NOT NULL AND renewal_date<=DATE_ADD(UTC_DATE(), INTERVAL 30 DAY)');
        if ($lic) { NotificationService::notifyPermission('assets.software', "$lic software licence" . ($lic === 1 ? '' : 's') . ' renewing within 30 days', 'Review renewals before they lapse.', '/licences'); }
        $war = (int)Database::val('SELECT COUNT(*) FROM assets WHERE status NOT IN ("disposed","retired") AND warranty_expiry IS NOT NULL AND warranty_expiry BETWEEN UTC_DATE() AND DATE_ADD(UTC_DATE(), INTERVAL 30 DAY)');
        if ($war) { NotificationService::notifyPermission('assets.edit', "$war asset warrant" . ($war === 1 ? 'y expires' : 'ies expire') . ' within 30 days', 'Renew or plan replacements.', '/assets?warranty=soon'); }
    }
}
