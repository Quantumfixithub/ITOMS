<?php
require __DIR__ . '/bootstrap.php';
// Start from a clean asset register (TEST database only; bootstrap.php enforces that).
$pdo->exec('SET FOREIGN_KEY_CHECKS=0'); foreach (['asset_assignments','asset_transfers','asset_maintenance','asset_disposals','loan_items','assets','asset_locations','asset_vendors'] as $t) { $pdo->exec("TRUNCATE TABLE $t"); } /* TRUNCATE restarts asset ids at 1 and skips foreign keys, so rows in other tables that pointed at the old assets would be picked up by new assets with the same id (this caused flaky lifecycle runs). Clean every dependent table the way the keys say. */
foreach ($pdo->query("SELECT k.table_name t, k.column_name c, r.delete_rule d FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r ON r.constraint_name=k.constraint_name AND r.constraint_schema=k.table_schema WHERE k.table_schema=DATABASE() AND k.referenced_table_name='assets'")->fetchAll(PDO::FETCH_ASSOC) as $fk) { $pdo->exec($fk['d'] === 'CASCADE' ? "DELETE FROM `{$fk['t']}` WHERE `{$fk['c']}` NOT IN (SELECT id FROM assets)" : "UPDATE `{$fk['t']}` SET `{$fk['c']}`=NULL WHERE `{$fk['c']}` IS NOT NULL AND `{$fk['c']}` NOT IN (SELECT id FROM assets)"); }
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
$pdo->exec("DELETE FROM tickets WHERE subject='Laptop battery drains'"); // ticket_* children cascade
$users = seed_role_users($pdo); $perms = role_perms($pdo);
$cli = []; foreach ($users as $slug => $email) { $cli[$slug] = new Client($BASE); ok($cli[$slug]->login($email), "login as $slug"); }
$can = fn(string $role, string $perm) => in_array($perm, $perms[$role] ?? [], true);

// ---------- 1. REGRESSION: the reported defect (Apache directory collision) ----------
$anon = new Client($BASE);
$r = $anon->get('/assets'); ok($r['code'] === 302 && str_contains((string)$r['loc'], '/login'), 'anonymous /assets redirects to login (not 301-to-directory or 403)', "code {$r['code']} loc {$r['loc']}");
$r = $anon->get('/assets/'); ok($r['code'] === 302, 'anonymous /assets/ (trailing slash) is routed to the app', "code {$r['code']}");
$r = $anon->get('/static/css/app.css'); eq($r['code'], 200, 'static file static/css/app.css is still served directly'); 
$r = $anon->get('/static/js/app.js'); eq($r['code'], 200, 'static file static/js/app.js is still served');
$r = $anon->get('/static/icons/favicon.svg'); eq($r['code'], 200, 'static file static/icons/favicon.svg is still served');
$r = $anon->get('/itoms_private/config/local.php'); ok(in_array($r['code'], [403, 404], true), 'private config is not web-readable', "code {$r['code']}");

// ---------- 2. Role matrix for every asset route ----------
$ids = ['probe' => 1]; // a real asset id is created below; first test pages that need no record
$routes = [ // [method, path, permission]
  ['GET', '/assets', 'assets.view'], ['GET', '/assets/new', 'assets.create'], ['GET', '/assets/export', 'assets.view'], ['GET', '/assets/reference', 'assets.edit'],
];
foreach ($cli as $slug => $c) {
    foreach ($routes as [$m, $p, $perm]) {
        $r = $c->get($p); $want = $can($slug, $perm) ? 200 : 403;
        eq($r['code'], $want, "$slug GET $p => $want");
    }
}
// Empty register: professional empty state, correct buttons per role
foreach (['super_admin', 'it_manager', 'it_technician', 'auditor'] as $slug) {
    $b = $cli[$slug]->get('/assets')['body'];
    has($b, 'No assets have been registered yet', "$slug sees the empty-register explanation");
    ok(str_contains($b, 'Register asset') === $can($slug, 'assets.create'), "$slug: Register asset button shown only when authorised");
    ok(!str_contains($b, 'Import Assets'), "$slug: no Import button yet (import ships in Phase 4, not a dead button)");
}

// ---------- 3. Lifecycle as IT manager ----------
$m = $cli['it_manager'];
$r = $m->postFollow('/assets/locations', ['name' => 'Head office']); has($r['body'], 'Location added', 'add location');
$r = $m->postFollow('/assets/locations', ['name' => 'Branch store']); has($r['body'], 'Location added', 'add second location');
$r = $m->postFollow('/assets/locations', ['name' => 'Head office']); has($r['body'], 'already exists', 'duplicate location rejected');
$r = $m->postFollow('/assets/vendors', ['name' => 'Acme Supplies', 'contact' => 'sales@acme.test']); has($r['body'], 'Vendor added', 'add vendor');
$loc1 = (int)$pdo->query('SELECT id FROM asset_locations WHERE name="Head office"')->fetchColumn(); $loc2 = (int)$pdo->query('SELECT id FROM asset_locations WHERE name="Branch store"')->fetchColumn(); $ven = (int)$pdo->query('SELECT id FROM asset_vendors LIMIT 1')->fetchColumn();
$cat = (int)$pdo->query('SELECT id FROM asset_categories WHERE name="Laptops"')->fetchColumn(); $dept = (int)$pdo->query('SELECT id FROM departments LIMIT 1')->fetchColumn();
$empId = (int)$pdo->query('SELECT id FROM users WHERE email="test.employee@example.test"')->fetchColumn();

$m->get('/assets/new');
$r = $m->postFollow('/assets', ['name' => 'Dell Latitude 5540', 'category_id' => $cat, 'asset_condition' => 'new', 'serial_number' => 'SN-TEST-0001', 'manufacturer' => 'Dell', 'model' => 'Latitude 5540', 'purchase_date' => '2026-01-10', 'purchase_cost' => '950.50', 'warranty_expiry' => '2029-01-10', 'vendor_id' => $ven, 'location_id' => $loc1, 'department_id' => $dept, 'notes' => 'Test asset']);
has($r['body'], 'Asset registered', 'register asset'); preg_match('#/assets/(\d+)#', (string)$r['path'], $mm); $id = (int)($mm[1] ?? 0); ok($id > 0, 'redirected to new asset page', (string)$r['path']);
$row = $pdo->query("SELECT * FROM assets WHERE id=$id")->fetch(); eq($row['asset_tag'], 'ITOMS-AST-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT), 'asset tag generated'); eq($row['status'], 'available', 'new asset is available');
$r = $m->postFollow('/assets', ['name' => 'Duplicate', 'category_id' => $cat, 'asset_condition' => 'good', 'serial_number' => 'SN-TEST-0001']); has($r['body'], 'serial number already exists', 'duplicate serial rejected');
$r = $m->postFollow('/assets', ['name' => '', 'category_id' => $cat, 'asset_condition' => 'good']); has($r['body'], 'Name is required', 'validation: name required');
$r = $m->get("/assets/$id"); eq($r['code'], 200, 'asset detail opens'); has($r['body'], 'Dell Latitude 5540', 'detail shows name'); has($r['body'], 'Head office', 'detail shows location');
// edit (optimistic lock)
$r = $m->get("/assets/$id/edit"); eq($r['code'], 200, 'edit form opens');
$ver = (int)$pdo->query("SELECT version FROM assets WHERE id=$id")->fetchColumn();
$r = $m->postFollow("/assets/$id/edit", ['version' => $ver, 'name' => 'Dell Latitude 5540 (edited)', 'category_id' => $cat, 'asset_condition' => 'good', 'serial_number' => 'SN-TEST-0001']); has($r['body'], 'Asset updated', 'edit asset');
$r = $m->postFollow("/assets/$id/edit", ['version' => $ver, 'name' => 'stale write', 'category_id' => $cat, 'asset_condition' => 'good']); has($r['body'], 'changed by someone else', 'stale edit rejected (version conflict)');
// assign / release
$r = $m->postFollow("/assets/$id/assign", ['user_id' => $empId, 'reason' => 'New starter']); has($r['body'], 'Asset assigned', 'assign to employee'); eq((string)$pdo->query("SELECT status FROM assets WHERE id=$id")->fetchColumn(), 'assigned', 'status assigned');
$r = $m->postFollow("/assets/$id/assign", ['user_id' => $empId]); has($r['body'], 'Only available assets can be assigned', 'cannot double-assign');
ok((int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$empId AND title LIKE 'Equipment assigned%'")->fetchColumn() >= 1, 'assignee notified');
$r = $m->postFollow("/assets/$id/assign", ['user_id' => '']); has($r['body'], 'Asset released', 'release'); eq((string)$pdo->query("SELECT status FROM assets WHERE id=$id")->fetchColumn(), 'available', 'status available after release');
// transfer
$r = $m->postFollow("/assets/$id/transfer", ['location_id' => $loc2, 'department_id' => '', 'reason' => 'Moved to branch']); has($r['body'], 'Transfer recorded', 'transfer');
eq((int)$pdo->query("SELECT location_id FROM assets WHERE id=$id")->fetchColumn(), $loc2, 'location changed'); eq((int)$pdo->query("SELECT COUNT(*) FROM asset_transfers WHERE asset_id=$id AND to_location_id=$loc2")->fetchColumn(), 1, 'transfer row recorded');
// maintenance
$r = $m->postFollow("/assets/$id/maintenance", ['kind' => 'repair', 'description' => 'Replaced battery', 'performed_on' => '2026-12-17', 'performed_by' => 'Tech A', 'cost' => '45.00', 'outcome' => 'start']); has($r['body'], 'Maintenance recorded', 'record maintenance'); eq((string)$pdo->query("SELECT status FROM assets WHERE id=$id")->fetchColumn(), 'under_maintenance', 'status under_maintenance');
$r = $m->postFollow("/assets/$id/assign", ['user_id' => $empId]); has($r['body'], 'Only available assets can be assigned', 'cannot assign while under maintenance');
$r = $m->postFollow("/assets/$id/maintenance", ['kind' => 'repair', 'description' => 'Battery test passed', 'performed_on' => '2026-12-18', 'outcome' => 'done']); eq((string)$pdo->query("SELECT status FROM assets WHERE id=$id")->fetchColumn(), 'available', 'work finished returns to service');
// link to ticket (technician creates ticket referencing the asset), shows on asset page for staff
$tech = $cli['it_technician']; $tcat = (int)$pdo->query('SELECT id FROM ticket_categories LIMIT 1')->fetchColumn(); $tech->get('/tickets/new');
$r = $tech->postFollow('/tickets', ['subject' => 'Laptop battery drains', 'description' => 'Battery lasts 20 minutes.', 'category_id' => $tcat, 'priority' => 'medium', 'asset_id' => $id]);
has($r['body'], 'submitted', 'technician files a ticket against the asset'); eq((int)$pdo->query("SELECT COUNT(*) FROM tickets WHERE asset_id=$id")->fetchColumn(), 1, 'ticket linked to asset in DB');
has($m->get("/assets/$id")['body'], 'Linked tickets', 'asset page lists linked ticket');
// label + export
$r = $m->get("/assets/$id/label"); eq($r['code'], 200, 'QR label page opens'); has($r['body'], 'ITOMS-AST-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT), 'label shows tag'); has($r['body'], 'qrcode.js', 'label loads QR script');
$r = $m->get('/assets/export'); eq($r['code'], 200, 'export opens'); has($r['head'], 'text/csv', 'export is CSV'); has($r['body'], 'ITOMS-AST-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT), 'export contains the asset'); has($r['body'], 'Dell', 'export contains manufacturer');
$r = $m->get('/assets?q=Latitude'); has($r['body'], 'Dell Latitude', 'search finds asset'); $r = $m->get('/assets?q=zzzznothing'); has($r['body'], 'No assets match your filters', 'filtered-empty message differs from empty register');
$r = $m->get('/assets?status=available&category=' . $cat . '&location=' . $loc2); has($r['body'], 'Dell Latitude', 'combined filters work');
// history
$h = $m->get("/assets/$id")['body']; foreach (['Created', 'Assigned', 'Unassigned', 'Status Change'] as $ev) { has($h, $ev, "history shows $ev"); }
// dispose (needs typed confirmation)
$r = $m->postFollow("/assets/$id/dispose", ['method' => 'recycled', 'reason' => 'End of life', 'disposed_on' => '2026-12-18', 'confirm' => 'nope']); has($r['body'], 'Type DISPOSE', 'dispose needs typed confirmation'); eq((string)$pdo->query("SELECT status FROM assets WHERE id=$id")->fetchColumn(), 'available', 'not disposed without confirmation');
$r = $m->postFollow("/assets/$id/dispose", ['method' => 'recycled', 'reason' => 'End of life', 'disposed_on' => '2026-12-18', 'confirm' => 'DISPOSE']); has($r['body'], 'Asset disposed', 'dispose'); eq((string)$pdo->query("SELECT status FROM assets WHERE id=$id")->fetchColumn(), 'disposed', 'status disposed');
$ver = (int)$pdo->query("SELECT version FROM assets WHERE id=$id")->fetchColumn(); $r = $m->postFollow("/assets/$id/edit", ['version' => $ver, 'name' => 'x', 'category_id' => $cat, 'asset_condition' => 'good']); has($r['body'], 'Disposed assets cannot be edited', 'disposed asset cannot be edited');
has($m->get("/assets/$id")['body'], 'Disposal', 'disposal record shown');
ok((int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action IN ('asset.create','asset.update','asset.assign','asset.transfer','asset.maintenance','asset.dispose')")->fetchColumn() >= 6, 'every lifecycle step wrote an audit log entry');

// ---------- 4. Per-role access to record-level routes (second asset, still live) ----------
$m->get('/assets/new'); $r = $m->postFollow('/assets', ['name' => 'HP LaserJet', 'category_id' => (int)$pdo->query('SELECT id FROM asset_categories WHERE name="Printers"')->fetchColumn(), 'asset_condition' => 'good']); preg_match('#/assets/(\d+)#', (string)$r['path'], $mm); $id2 = (int)$mm[1];
$ver2 = (int)$pdo->query("SELECT version FROM assets WHERE id=$id2")->fetchColumn();
$recordRoutes = [['GET', "/assets/$id2", 'assets.view'], ['GET', "/assets/$id2/label", 'assets.view'], ['GET', "/assets/$id2/edit", 'assets.edit']];
$posts = [["/assets/$id2/assign", ['user_id' => $empId], 'assets.transfer'], ["/assets/$id2/transfer", ['location_id' => $loc1], 'assets.transfer'], ["/assets/$id2/maintenance", ['kind' => 'maintenance', 'description' => 'x', 'performed_on' => '2026-12-18', 'outcome' => 'log'], 'assets.edit'], ["/assets/$id2/dispose", ['method' => 'recycled', 'reason' => 'x', 'disposed_on' => '2026-12-18', 'confirm' => 'NO'], 'assets.dispose'], ['/assets', ['name' => 'Role probe', 'category_id' => $cat, 'asset_condition' => 'good'], 'assets.create'], ['/assets/locations', ['name' => 'Probe loc'], 'assets.edit']];
foreach ($cli as $slug => $c) {
    $c->get('/settings');
    foreach ($recordRoutes as [$mth, $p, $perm]) { eq($c->get($p)['code'], $can($slug, $perm) ? 200 : 403, "$slug GET $p"); }
    foreach ($posts as [$p, $f, $perm]) { $r = $c->post($p, $f); $denied = $r['code'] === 403; ok($denied === !$can($slug, $perm), "$slug POST $p " . ($can($slug, $perm) ? 'allowed' : 'denied (403)'), "code {$r['code']}"); }
}
// CSRF: a POST without a token must be rejected even for an authorised role
$r = $m->req('POST', "/assets/$id2/transfer", ['location_id' => $loc1, '_csrf' => 'bad']); eq($r['code'], 403, 'POST with bad CSRF token => 403 (expired-form page, not a 500)'); has($r['body'], 'form expired', 'CSRF failure shows the expired-form page');
// IDs that do not exist
eq($m->get('/assets/999999')['code'], 404, 'unknown asset => 404'); eq($m->get('/assets/abc')['code'], 404, 'non-numeric asset id => 404');
// Pagination does not break
$r = $m->get('/assets?page=9999'); eq($r['code'], 200, 'out-of-range page is clamped, not an error');
// SQL injection / odd input in filters does not error
foreach (["' OR 1=1 --", '%', '\\', str_repeat('a', 5000)] as $q) { eq($m->get('/assets?q=' . urlencode($q))['code'], 200, 'odd search input is safe: ' . substr($q, 0, 12)); }
exit(report('assets'));
