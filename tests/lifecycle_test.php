<?php
// Phase 4 asset lifecycle tests (TEST database only).
require __DIR__ . '/bootstrap.php';
$users = seed_role_users($pdo); $pdo->exec('DELETE FROM login_attempts');
$pdo->exec('DELETE FROM tickets WHERE subject LIKE "Equipment problem: TLC%" OR subject LIKE "Equipment problem: TEST-LC%"'); $pdo->exec('DELETE FROM assets WHERE name LIKE "TEST-LC-%" OR serial_number LIKE "LCSN-%"'); $pdo->exec('DELETE FROM software_licences WHERE name LIKE "TEST-LC-%"'); $pdo->exec('DELETE FROM asset_audits WHERE name LIKE "TEST-LC-%"');
$pdo->exec('DELETE FROM asset_locations WHERE name LIKE "TEST-LC-%"'); $pdo->exec('DELETE FROM tickets WHERE subject LIKE "Equipment problem: ITOMS-AST-%" AND requester_id IN (SELECT id FROM users WHERE email LIKE "test.%@example.test")');
$cl = fn(string $r) => (function () use ($users, $r, $BASE) { $c = new Client($BASE); ok($c->login($users[$r]), "login $r"); return $c; })();
$adm = $cl('super_admin'); $mgr = $cl('it_manager'); $tech = $cl('it_technician'); $emp = $cl('employee'); $aud = $cl('auditor'); $ke = $cl('knowledge_editor');
$uid = fn(string $r) => (int)$pdo->query('SELECT id FROM users WHERE email=' . $pdo->quote($users[$r]))->fetchColumn();
$empid = $uid('employee'); $keid = $uid('knowledge_editor');
$cat = (int)$pdo->query('SELECT id FROM asset_categories WHERE name="Laptops"')->fetchColumn(); ok($cat > 0, 'seed category Laptops exists');
$pdo->exec('INSERT INTO asset_locations (name) VALUES ("TEST-LC-Floor1"),("TEST-LC-Floor2"),("TEST-LC-Floor3")'); $L3 = (int)$pdo->query('SELECT id FROM asset_locations WHERE name="TEST-LC-Floor3"')->fetchColumn(); $L1 = (int)$pdo->query('SELECT id FROM asset_locations WHERE name="TEST-LC-Floor1"')->fetchColumn(); $L2 = (int)$pdo->query('SELECT id FROM asset_locations WHERE name="TEST-LC-Floor2"')->fetchColumn();
function mkAsset(PDO $pdo, string $n, int $cat, ?int $loc = null, string $status = 'available', array $x = []): int {
    $f = ['asset_tag' => 'TLC' . bin2hex(random_bytes(6)), 'name' => "TEST-LC-$n", 'category_id' => $cat, 'location_id' => $loc, 'status' => $status] + $x;
    $pdo->prepare('INSERT INTO assets (' . implode(',', array_keys($f)) . ') VALUES (' . implode(',', array_fill(0, count($f), '?')) . ')')->execute(array_values($f)); return (int)$pdo->lastInsertId();
}
function upload(Client $c, string $path, array $fields, array $files): array {
    $ch = curl_init($c->base . $path); $fields['_csrf'] = $c->csrf; foreach ($files as $k => [$p, $name, $mime]) { $fields[$k] = new CURLFile($p, $mime, $name); }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEFILE => $c->jar, CURLOPT_COOKIEJAR => $c->jar, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields, CURLOPT_TIMEOUT => 30]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE); curl_close($ch);
    return ['code' => $code, 'body' => substr($raw, $hs), 'loc' => preg_match('/^location:\s*(\S+)/im', substr($raw, 0, $hs), $m) ? $m[1] : null];
}
function csvfile(string $content, string $ext = 'csv'): string { $p = tempnam(sys_get_temp_dir(), 'lc') . ".$ext"; file_put_contents($p, $content); return $p; }
$flash = fn(Client $c, string $path) => $c->get($path)['body'];

// ---------- permissions
foreach (['assets/import', 'assets/import/template', 'assets/audits', 'licences/new'] as $p) {
    foreach (['employee' => $emp, 'auditor' => $aud] as $r => $c) { eq($c->get("/$p")['code'], 403, "$r blocked from /$p"); }
}
eq($tech->get('/assets/import')['code'], 403, 'technician cannot import'); eq($tech->get('/licences/new')['code'], 403, 'technician cannot add licences'); eq($tech->get('/assets/audits')['code'], 200, 'technician can run audits');
eq($mgr->get('/assets/import')['code'], 200, 'manager can import'); eq($mgr->get('/licences/new')['code'], 200, 'manager can add licences'); eq($emp->get('/licences')['code'], 403, 'employee cannot see licences'); eq($aud->get('/licences')['code'], 200, 'auditor can view licences');
eq($aud->post('/assets/bulk', ['ids' => [1]])['code'], 403, 'auditor cannot bulk edit'); eq($emp->get('/my-equipment')['code'], 200, 'employee can open My equipment');

// ---------- CSV import: dry run, then commit
has($mgr->get('/assets/import/template')['body'], 'serial_number', 'template has the header');
$pdo->exec('INSERT INTO assets (asset_tag,name,category_id,serial_number) VALUES ("TLC-EXIST","TEST-LC-existing",' . $cat . ',"LCSN-EXISTING")');
$csv = "name,category,serial_number,manufacturer,purchase_date,purchase_cost,warranty_expiry,location,condition,secret_extra\n"
 . "TEST-LC-imp1,Laptops,LCSN-001,Acme,2025-01-15,900.50,2028-01-15,TEST-LC-Floor1,good,x\n"
 . "TEST-LC-imp2,Laptops,LCSN-002,,,,,,fair,\n"
 . "TEST-LC-bad-cat,Hovercraft,LCSN-003,,,,,,,\n"
 . "TEST-LC-dup-file,Laptops,LCSN-001,,,,,,,\n"
 . "TEST-LC-dup-db,Laptops,LCSN-EXISTING,,,,,,,\n"
 . "TEST-LC-bad-date,Laptops,LCSN-004,,15/01/2025,,,,,\n"
 . "TEST-LC-bad-cost,Laptops,LCSN-005,,,abc,,,,\n"
 . "TEST-LC-bad-loc,Laptops,LCSN-006,,,,,Nowhere,,\n"
 . "TEST-LC-bad-cond,Laptops,LCSN-007,,,,,,shiny,\n"
 . "=HYPERLINK(\"http://evil\"),Laptops,LCSN-008,,,,,,,\n";
$before = (int)$pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn();
$r = upload($mgr, '/assets/import/preview', [], ['csv' => [csvfile($csv), 'a.csv', 'text/csv']]); eq($r['code'], 302, 'preview accepted'); $pg = $mgr->get('/assets/import')['body'];
has($pg, '3</b> row', 'three rows are ready'); has($pg, '7</b> with problems', 'seven rows have problems'); has($pg, 'Unknown category', 'unknown category reported'); has($pg, 'repeats line 2', 'duplicate serial inside the file reported'); has($pg, 'already exists', 'duplicate serial in the database reported');
has($pg, 'YYYY-MM-DD', 'bad date reported'); has($pg, 'positive number', 'bad cost reported'); has($pg, 'Unknown location', 'unknown location reported'); has($pg, 'condition must be', 'bad condition reported'); has($pg, 'secret_extra', 'unknown columns are listed as ignored');
eq((int)$pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn(), $before, 'dry run writes nothing');
preg_match('/name="token" value="([^"]+)"/', $pg, $m); $tok = $m[1] ?? '';
eq($emp->post('/assets/import/commit', ['token' => $tok])['code'], 403, 'employee cannot commit'); $x = $tech->post('/assets/import/commit', ['token' => $tok]); eq($x['code'], 403, 'technician cannot commit');
$bad = $mgr->postFollow('/assets/import/commit', ['token' => 'wrong']); has($bad['body'], 'expired', 'wrong token refused'); eq((int)$pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn(), $before, 'wrong token imports nothing');
$ok = $mgr->postFollow('/assets/import/commit', ['token' => $tok]); has($ok['body'], '3 assets imported', 'commit imports the valid rows'); eq((int)$pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn(), $before + 3, 'exactly three assets added');
$imp = $pdo->query('SELECT * FROM assets WHERE serial_number="LCSN-001"')->fetch(); eq([$imp['purchase_cost'], $imp['location_id'] === null, str_starts_with($imp['asset_tag'], 'ITOMS-AST-')], ['900.50', false, true], 'imported row is mapped and tagged'); eq((int)$pdo->query("SELECT COUNT(*) FROM asset_assignments WHERE asset_id={$imp['id']} AND event='created'")->fetchColumn(), 1, 'import records a created event');
has($mgr->postFollow('/assets/import/commit', ['token' => $tok])['body'], 'expired', 'the same preview cannot be committed twice'); eq((int)$pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn(), $before + 3, 'second commit added nothing');
$ex = $mgr->get('/assets/export')['body']; has($ex, "'=HYPERLINK", 'exported formula cells are neutralised'); ok(!preg_match('/(^|,)"?=HYPERLINK/m', $ex), 'no raw formula in the export');
$tabasset = mkAsset($pdo, 'tabtest', $cat);
$pdo->exec("UPDATE assets SET name=CONCAT(CHAR(9),'TEST-LC-tab') WHERE id=$tabasset"); has($mgr->get('/assets/export')['body'], "'\tTEST-LC-tab", 'leading tab character is prefixed in CSV export');
foreach ([['x.txt', "name,category\na,Laptops\n"], ['empty.csv', ''], ['nohead.csv', "foo,bar\n1,2\n"], ['onlyhead.csv', "name,category\n"]] as [$n, $c]) { $r = upload($mgr, '/assets/import/preview', [], ['csv' => [csvfile($c, pathinfo($n, PATHINFO_EXTENSION)), $n, 'text/csv']]); $pgx = $mgr->get('/assets/import')['body']; ok(!str_contains($pgx, 'Import 1 asset') && !str_contains($pgx, 'ready,'), "bad file $n rejected"); }
$big = "name,category\n" . str_repeat("TEST-LC-big,Laptops\n", 70000); $r = upload($mgr, '/assets/import/preview', [], ['csv' => [csvfile($big), 'big.csv', 'text/csv']]); has($mgr->get('/assets/import')['body'], 'larger than 1 MB', 'oversize file rejected');
$many = "name,category\n" . str_repeat("TEST-LC-many,Laptops\n", 501); upload($mgr, '/assets/import/preview', [], ['csv' => [csvfile($many), 'many.csv', 'text/csv']]); has($mgr->get('/assets/import')['body'], 'Split the file', 'more than 500 rows rejected');

// ---------- bulk edit
$b1 = mkAsset($pdo, 'bulk1', $cat); $b2 = mkAsset($pdo, 'bulk2', $cat); $bd = mkAsset($pdo, 'bulkdisposed', $cat, null, 'disposed');
has($mgr->postFollow('/assets/bulk', ['location_id' => $L1])['body'], 'Tick at least one', 'bulk needs a selection'); has($mgr->postFollow('/assets/bulk', ['ids' => [$b1]])['body'], 'at least one thing', 'bulk needs a change');
has($mgr->postFollow('/assets/bulk', ['ids' => [$b1], 'location_id' => 999999])['body'], 'Unknown location', 'bulk rejects unknown location'); has($mgr->postFollow('/assets/bulk', ['ids' => [$b1], 'asset_condition' => 'shiny'])['body'], 'Unknown condition', 'bulk rejects bad condition');
$mgr->postFollow('/assets/bulk', ['ids' => [$b1, $b2, $bd], 'location_id' => $L2, 'asset_condition' => 'fair']);
eq($pdo->query("SELECT location_id, asset_condition FROM assets WHERE id=$b1")->fetch(PDO::FETCH_NUM), [$L2, 'fair'], 'bulk edit changes location and condition'); eq($pdo->query("SELECT location_id FROM assets WHERE id=$bd")->fetchColumn(), null, 'disposed assets are skipped by bulk edit');
eq((int)$pdo->query("SELECT COUNT(*) FROM assets WHERE id IN ($b1,$b2) AND version=2")->fetchColumn(), 2, 'bulk edit bumps versions'); ok((int)$pdo->query("SELECT COUNT(*) FROM asset_assignments WHERE asset_id=$b1 AND detail LIKE 'Bulk edit%'")->fetchColumn() === 1, 'bulk edit is in the asset history');
has($mgr->get('/assets')['body'], 'name="ids[]"', 'assets list shows selection boxes to importers'); ok(!str_contains($tech->get('/assets')['body'], 'name="ids[]"'), 'but not to technicians');

// ---------- acknowledgement
$k1 = mkAsset($pdo, 'ack1', $cat); $mgr->postFollow("/assets/$k1/assign", ['user_id' => $empid, 'reason' => 'New starter']);
eq($pdo->query("SELECT status FROM asset_acknowledgements WHERE asset_id=$k1")->fetchColumn(), 'pending', 'assigning asks the holder to confirm'); ok((int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$empid AND link LIKE '%my-equipment'")->fetchColumn() > 0, 'holder is notified and the link works for employees');
$mine = $emp->get('/my-equipment')['body']; has($mine, 'TEST-LC-ack1', 'employee sees the assigned item'); has($mine, 'I have it', 'with a confirm button'); ok(!str_contains($ke->get('/my-equipment')['body'], 'TEST-LC-ack1'), "another employee does not see it");
eq($ke->post("/my-equipment/$k1/acknowledge", ['decision' => 'accept'])['code'], 404, 'someone else cannot confirm for the holder'); has($emp->postFollow("/my-equipment/$k1/acknowledge", ['decision' => 'decline', 'note' => ''])['body'], 'Tell IT what is wrong', 'dispute needs a note');
$emp->postFollow("/my-equipment/$k1/acknowledge", ['decision' => 'accept']); eq($pdo->query("SELECT status FROM asset_acknowledgements WHERE asset_id=$k1")->fetchColumn(), 'acknowledged', 'holder confirms receipt'); has($mgr->get("/assets/$k1")['body'], 'Confirmed', 'manager sees the confirmation');
has($emp->postFollow("/my-equipment/$k1/acknowledge", ['decision' => 'accept'])['body'], 'nothing waiting', 'cannot confirm twice');
$mgr->post("/assets/$k1/assign", ['user_id' => '']); $mgr->post("/assets/$k1/assign", ['user_id' => $keid]); eq((int)$pdo->query("SELECT COUNT(*) FROM asset_acknowledgements WHERE asset_id=$k1 AND status='pending'")->fetchColumn(), 1, 're-assigning leaves a single pending request');
$ke->postFollow("/my-equipment/$k1/acknowledge", ['decision' => 'decline', 'note' => 'This is not my laptop']); eq($pdo->query("SELECT status FROM asset_acknowledgements WHERE asset_id=$k1 AND user_id=$keid")->fetchColumn(), 'declined', 'dispute recorded'); ok((int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE title LIKE 'Assignment disputed%'")->fetchColumn() > 0, 'staff are told about a dispute');
$ke->postFollow("/my-equipment/$k1/report", ['details' => 'Screen cracked']); $tk = $pdo->query("SELECT * FROM tickets WHERE asset_id=$k1 ORDER BY id DESC LIMIT 1")->fetch(); eq([$tk['requester_id'] ?? 0, $tk['priority'] ?? ''], [$keid, 'high'], 'employee can raise a ticket from their own equipment');
eq($emp->post("/my-equipment/$k1/report", ['details' => 'Not mine to report'])['code'], 404, 'cannot report equipment held by someone else');

// ---------- lost / stolen
$l1 = mkAsset($pdo, 'lost1', $cat, $L1); $mgr->post("/assets/$l1/assign", ['user_id' => $empid]);
eq($emp->post("/assets/$l1/lost", ['kind' => 'lost', 'details' => 'x'])['code'], 403, 'employee cannot use the staff loss report'); has($mgr->postFollow("/assets/$l1/lost", ['kind' => 'lost', 'details' => 'x'])['body'], 'Describe what happened', 'loss report needs details'); has($mgr->postFollow("/assets/$l1/lost", ['kind' => 'eaten', 'details' => 'The dog ate it'])['body'], 'lost or stolen', 'unknown kind rejected');
$mgr->postFollow("/assets/$l1/lost", ['kind' => 'stolen', 'details' => 'Taken from the car on Monday night']); $r = $pdo->query("SELECT status, assigned_user_id, loss_reported_at FROM assets WHERE id=$l1")->fetch(); eq([$r['status'], $r['assigned_user_id'], $r['loss_reported_at'] !== null], ['stolen', null, true], 'stolen asset is released from its holder');
eq($pdo->query("SELECT status FROM asset_acknowledgements WHERE asset_id=$l1")->fetchColumn(), 'superseded', 'pending confirmation is withdrawn'); has($mgr->postFollow("/assets/$l1/lost", ['kind' => 'lost', 'details' => 'Already reported'])['body'], 'cannot be reported', 'cannot report twice');
has($mgr->get('/assets?status=stolen')['body'], 'TEST-LC-lost1', 'stolen filter lists it');
has($mgr->postFollow("/assets/$l1/found", ['note' => 'Recovered by police'])['body'], 'returned to stock', 'found returns it to stock'); eq($pdo->query("SELECT status FROM assets WHERE id=$l1")->fetchColumn(), 'available', 'status is Available again');
has($mgr->postFollow("/assets/$l1/found", [])['body'], 'not marked lost', 'cannot mark found twice'); $ol = mkAsset($pdo, 'onloan', $cat, null, 'on_loan'); has($mgr->postFollow("/assets/$ol/lost", ['kind' => 'lost', 'details' => 'On loan item'])['body'], 'return', 'on-loan items must be returned first');
eq($tech->post("/assets/$l1/lost", ['kind' => 'lost', 'details' => 'Technician can report loss'])['code'], 302, 'technician can report a loss');

// ---------- maintenance schedules
$s1 = mkAsset($pdo, 'sched', $cat); has($mgr->postFollow("/assets/$s1/schedule", ['title' => 'Clean', 'interval_days' => 0, 'next_due' => '2030-01-01'])['body'], 'between 1 and 3650', 'interval bounds'); has($mgr->postFollow("/assets/$s1/schedule", ['title' => '', 'interval_days' => 30, 'next_due' => '2030-01-01'])['body'], 'Give the schedule a title', 'title required'); has($mgr->postFollow("/assets/$s1/schedule", ['title' => 'Clean', 'interval_days' => 30, 'next_due' => 'tomorrow'])['body'], 'not valid', 'date validated');
$mgr->postFollow("/assets/$s1/schedule", ['title' => 'Clean fans', 'interval_days' => 30, 'next_due' => gmdate('Y-m-d', time() - 86400)]); $sid = (int)$pdo->query("SELECT id FROM asset_maintenance_schedules WHERE asset_id=$s1")->fetchColumn(); ok($sid > 0, 'schedule created');
has($aud->get('/assets/maintenance-due')['body'], 'Clean fans', 'due list shows it to readers'); has($aud->get('/assets/maintenance-due')['body'], 'Overdue', 'and flags it overdue'); eq($aud->post("/assets/$s1/schedule", ['title' => 'x', 'interval_days' => 1, 'next_due' => '2030-01-01'])['code'], 403, 'auditor cannot add schedules');
eq($emp->get('/assets/maintenance-due')['code'], 403, 'employee cannot see maintenance list'); $mgr->post("/assets/$s1/schedule/$sid/done"); $r = $pdo->query("SELECT last_done, next_due FROM asset_maintenance_schedules WHERE id=$sid")->fetch(); eq([$r['last_done'], $r['next_due']], [gmdate('Y-m-d'), gmdate('Y-m-d', time() + 30 * 86400)], 'completing moves the next date forward');
eq((int)$pdo->query("SELECT COUNT(*) FROM asset_maintenance WHERE asset_id=$s1 AND description='Scheduled: Clean fans'")->fetchColumn(), 1, 'completing writes a maintenance record'); $other = mkAsset($pdo, 'sched2', $cat); has($mgr->postFollow("/assets/$other/schedule/$sid/done")['body'], 'Schedule not found', 'schedule id from another asset is rejected');
$mgr->post("/assets/$s1/schedule/$sid/stop"); eq((int)$pdo->query("SELECT active FROM asset_maintenance_schedules WHERE id=$sid")->fetchColumn(), 0, 'schedule can be stopped');

// ---------- documents
$d1 = mkAsset($pdo, 'docs', $cat); $f = csvfile("Invoice 123\nTotal 900\n", 'txt');
$r = upload($mgr, "/assets/$d1/documents", ['title' => 'Invoice', 'kind' => 'invoice'], ['file' => [$f, 'invoice.txt', 'text/plain']]); eq($r['code'], 302, 'document upload accepted'); $doc = $pdo->query("SELECT * FROM asset_documents WHERE asset_id=$d1")->fetch(); ok((bool)$doc, 'document recorded');
$dl = $aud->get('/assets/documents/' . $doc['id']); eq($dl['code'], 200, 'readers can download'); has($dl['body'], 'Invoice 123', 'with the right content'); eq($emp->get('/assets/documents/' . $doc['id'])['code'], 403, 'employees cannot download');
ok(!is_file(dirname(__DIR__) . '/uploads/' . $doc['stored_name']), 'stored outside the public uploads folder'); $ex = csvfile('MZ fake', 'exe'); $n = (int)$pdo->query("SELECT COUNT(*) FROM asset_documents WHERE asset_id=$d1")->fetchColumn();
upload($mgr, "/assets/$d1/documents", ['title' => 'Bad', 'kind' => 'other'], ['file' => [$ex, 'run.exe', 'application/octet-stream']]); eq((int)$pdo->query("SELECT COUNT(*) FROM asset_documents WHERE asset_id=$d1")->fetchColumn(), $n, 'executable upload rejected');
$fake = csvfile("MZ not a pdf", 'pdf'); upload($mgr, "/assets/$d1/documents", ['title' => 'Fake', 'kind' => 'other'], ['file' => [$fake, 'fake.pdf', 'application/pdf']]); eq((int)$pdo->query("SELECT COUNT(*) FROM asset_documents WHERE asset_id=$d1")->fetchColumn(), $n, 'file whose content does not match its extension rejected');
eq($emp->post("/assets/$d1/documents", ['title' => 'x', 'kind' => 'other'])['code'], 403, 'employee cannot upload');

// ---------- depreciation
$dep = mkAsset($pdo, 'dep', $cat, null, 'available', ['purchase_cost' => 1200, 'purchase_date' => gmdate('Y-m-d', strtotime('-12 months -2 days')), 'useful_life_months' => 36, 'salvage_value' => 0]);
$pg = $mgr->get("/assets/$dep")['body']; has($pg, 'Book value', 'depreciation shown'); has($pg, '800.00', 'book value is 800 after 12 of 36 months'); has($pg, '400.00', 'depreciated amount is 400');
$full = mkAsset($pdo, 'depfull', $cat, null, 'available', ['purchase_cost' => 500, 'purchase_date' => '2015-01-01', 'useful_life_months' => 12, 'salvage_value' => 50]); $pg = $mgr->get("/assets/$full")['body']; has($pg, 'Fully depreciated', 'fully depreciated flagged'); has($pg, '50.00', 'book value stops at salvage');
ok(!str_contains($mgr->get("/assets/$d1")['body'], 'Book value'), 'no value card without cost, date and life');
$mgr->postFollow("/assets/$d1/edit", ['name' => 'TEST-LC-docs', 'category_id' => $cat, 'asset_condition' => 'good', 'version' => $pdo->query("SELECT version FROM assets WHERE id=$d1")->fetchColumn(), 'useful_life_months' => 24, 'purchase_cost' => 240, 'purchase_date' => gmdate('Y-m-d', strtotime('-6 months -2 days')), 'salvage_value' => 0]); has($mgr->get("/assets/$d1")['body'], '180.00', 'edit form saves depreciation inputs');

// ---------- audits
$a1 = mkAsset($pdo, 'aud1', $cat, $L3); $a2 = mkAsset($pdo, 'aud2', $cat, $L3); $a3 = mkAsset($pdo, 'aud3', $cat, $L3); $a4 = mkAsset($pdo, 'audgone', $cat, $L3, 'stolen'); $a5 = mkAsset($pdo, 'audother', $cat, $L2);
has($tech->postFollow('/assets/audits', ['name' => 'TEST-LC-empty', 'location_id' => 999999])['body'], 'nothing to verify', 'audit of an empty location is refused'); has($tech->postFollow('/assets/audits', ['name' => '', 'location_id' => $L1])['body'], 'Name the audit', 'audit needs a name');
$tech->postFollow('/assets/audits', ['name' => 'TEST-LC-Audit', 'location_id' => $L3]); $au = (int)$pdo->query('SELECT id FROM asset_audits WHERE name="TEST-LC-Audit"')->fetchColumn(); ok($au > 0, 'audit started');
eq((int)$pdo->query("SELECT COUNT(*) FROM asset_audit_items WHERE audit_id=$au")->fetchColumn(), 3, 'audit covers the three active assets at that location only'); eq((int)$pdo->query("SELECT COUNT(*) FROM asset_audit_items WHERE audit_id=$au AND asset_id IN ($a4,$a5)")->fetchColumn(), 0, 'stolen and other-location assets are excluded');
$item = fn(int $a) => (int)$pdo->query("SELECT id FROM asset_audit_items WHERE audit_id=$au AND asset_id=$a")->fetchColumn();
$tech->post("/assets/audits/$au/verify", ['item_id' => $item($a1), 'result' => 'found']); eq($pdo->query("SELECT result FROM asset_audit_items WHERE id=" . $item($a1))->fetchColumn(), 'found', 'item marked found'); ok($pdo->query("SELECT last_verified_at FROM assets WHERE id=$a1")->fetchColumn() !== null, 'found updates the asset last verified date');
has($tech->postFollow("/assets/audits/$au/verify", ['item_id' => $item($a2), 'result' => 'missing', 'note' => ''])['body'], 'Add a short note', 'missing needs a note'); $tech->post("/assets/audits/$au/verify", ['item_id' => $item($a2), 'result' => 'missing', 'note' => 'Not at desk']); eq($pdo->query("SELECT result FROM asset_audit_items WHERE id=" . $item($a2))->fetchColumn(), 'missing', 'item marked missing');
has($tech->postFollow("/assets/audits/$au/verify", ['item_id' => $item($a3), 'result' => 'banana'])['body'], 'Choose a result', 'unknown result rejected');
$other = new Client($BASE); $pdo->exec('INSERT INTO asset_audits (name) VALUES ("TEST-LC-Audit2")'); $au2 = (int)$pdo->lastInsertId(); $pdo->exec("INSERT INTO asset_audit_items (audit_id, asset_id) VALUES ($au2, $a5)"); $foreign = (int)$pdo->query("SELECT id FROM asset_audit_items WHERE audit_id=$au2")->fetchColumn();
has($tech->postFollow("/assets/audits/$au/verify", ['item_id' => $foreign, 'result' => 'found'])['body'], 'not found in this audit', 'cannot verify an item that belongs to another audit'); eq($pdo->query("SELECT result FROM asset_audit_items WHERE id=$foreign")->fetchColumn(), 'pending', 'and the other audit is untouched');
has($tech->get("/assets/audits/$au?show=issues")['body'], 'TEST-LC-aud2', 'issues view lists the missing item'); $csvr = $tech->get("/assets/audits/$au/report"); eq($csvr['code'], 200, 'audit report downloads'); has($csvr['body'], 'Not at desk', 'report has the notes'); has($csvr['body'], 'pending', 'report keeps unchecked items as pending');
eq($aud->get("/assets/audits/$au")['code'], 403, 'auditor role cannot open audits'); $nm = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE title LIKE 'Audit closed%'")->fetchColumn(); $tech->post("/assets/audits/$au/close"); eq($pdo->query("SELECT status FROM asset_audits WHERE id=$au")->fetchColumn(), 'closed', 'audit closes'); ok((int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE title LIKE 'Audit closed%'")->fetchColumn() > $nm, 'managers are told about missing assets');
has($tech->postFollow("/assets/audits/$au/verify", ['item_id' => $item($a3), 'result' => 'found'])['body'], 'closed', 'a closed audit cannot be changed'); has($tech->postFollow("/assets/audits/$au/close")['body'], 'Already closed', 'closing twice refused'); eq($tech->get('/assets/audits/999999')['code'], 404, 'unknown audit is a 404');

// ---------- licences
has($mgr->postFollow('/licences', ['name' => '', 'licence_type' => 'per_user', 'seats_total' => 1])['body'], 'Name is required', 'licence needs a name'); has($mgr->postFollow('/licences', ['name' => 'TEST-LC-X', 'licence_type' => 'per_user', 'seats_total' => 0])['body'], 'at least 1', 'seats at least 1'); has($mgr->postFollow('/licences', ['name' => 'TEST-LC-X', 'licence_type' => 'magic', 'seats_total' => 1])['body'], 'licence type', 'unknown type rejected');
has($mgr->postFollow('/licences', ['name' => 'TEST-LC-X', 'licence_type' => 'per_user', 'seats_total' => 1, 'renewal_date' => '31/12/2030'])['body'], 'not a valid date', 'bad renewal date rejected');
$mgr->postFollow('/licences', ['name' => 'TEST-LC-<b>Office</b>', 'vendor' => 'Acme', 'licence_type' => 'per_user', 'seats_total' => 2, 'renewal_date' => gmdate('Y-m-d', time() + 10 * 86400), 'cost' => '120.00']); $lic = (int)$pdo->query('SELECT id FROM software_licences WHERE name LIKE "TEST-LC-%Office%"')->fetchColumn(); ok($lic > 0, 'licence created');
$pg = $mgr->get("/licences/$lic")['body']; ok(!str_contains($pg, '<b>Office</b>'), 'licence name is escaped'); has($mgr->get('/licences')['body'], 'Soon', 'renewal inside 30 days is flagged');
$mgr->post("/licences/$lic/assign", ['user_id' => $empid]); has($mgr->postFollow("/licences/$lic/assign", ['user_id' => $empid])['body'], 'Already assigned', 'same person cannot take two seats'); has($mgr->postFollow("/licences/$lic/assign", ['user_id' => $empid, 'asset_id' => $a1])['body'], 'not both', 'person and device together refused'); has($mgr->postFollow("/licences/$lic/assign", [])['body'], 'Choose a person', 'empty assignment refused');
$mgr->post("/licences/$lic/assign", ['asset_id' => $a1]); has($mgr->postFollow("/licences/$lic/assign", ['user_id' => $keid])['body'], 'seats are in use', 'cannot exceed the seat count'); eq(LifecycleCount($pdo, $lic), 2, 'two seats used');
has($mgr->postFollow("/licences/$lic/edit", ['name' => 'TEST-LC-Office', 'licence_type' => 'per_user', 'seats_total' => 1])['body'], 'already assigned', 'seats cannot drop below those in use');
$aid = (int)$pdo->query("SELECT id FROM software_licence_assignments WHERE licence_id=$lic AND user_id=$empid")->fetchColumn(); $mgr->post("/licences/$lic/unassign/$aid"); eq(LifecycleCount($pdo, $lic), 1, 'freeing a seat works'); $mgr->post("/licences/$lic/assign", ['user_id' => $keid]); eq(LifecycleCount($pdo, $lic), 2, 'and the seat can be reused');
$lic2 = (int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM software_licences')->fetchColumn(); $mgr->postFollow('/licences', ['name' => 'TEST-LC-Other', 'licence_type' => 'site', 'seats_total' => 5]); $lic2 = (int)$pdo->query('SELECT id FROM software_licences WHERE name="TEST-LC-Other"')->fetchColumn();
eq($mgr->post("/licences/$lic2/unassign/$aid")['code'], 302, 'unassign with another licence id is harmless'); eq(LifecycleCount($pdo, $lic), 2, 'assignment of a different licence untouched'); $mgr->post("/licences/$lic2/status", ['status' => 'expired']); has($mgr->postFollow("/licences/$lic2/assign", ['user_id' => $empid])['body'], 'expired', 'expired licences take no new seats'); eq($mgr->post("/licences/$lic2/status", ['status' => 'bogus'])['code'], 422, 'bad status rejected');
eq($tech->post("/licences/$lic/assign", ['user_id' => $empid])['code'], 403, 'technician cannot assign seats'); eq($tech->get("/licences/$lic")['code'], 200, 'technician can view'); eq($mgr->get('/licences/999999')['code'], 404, 'unknown licence is a 404');

// ---------- alerts (lazy, once a day)
$pdo->exec('UPDATE settings SET `value`="2000-01-01" WHERE `key`="last_asset_alerts"'); $pdo->exec("INSERT INTO asset_maintenance_schedules (asset_id,title,interval_days,next_due) VALUES ($s1,'Alert test',30,UTC_DATE())");
$mid = $uid('it_manager'); $c0 = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$mid AND (title LIKE '%maintenance task%' OR title LIKE '%licence%renewing%')")->fetchColumn(); $mgr->get('/assets'); $c1 = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$mid AND (title LIKE '%maintenance task%' OR title LIKE '%licence%renewing%')")->fetchColumn();
ok($c1 > $c0, 'due work and renewals raise notifications'); $mgr->get('/assets'); $mgr->get('/licences'); eq((int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$mid AND (title LIKE '%maintenance task%' OR title LIKE '%licence%renewing%')")->fetchColumn(), $c1, 'alerts run once per day, not on every page view');
eq((int)$pdo->query('SELECT `value` FROM settings WHERE `key`="schema_version"')->fetchColumn(), max(array_map(fn($f) => (int)basename($f), glob(__DIR__ . '/../itoms_private/database/migrations/[0-9][0-9][0-9][0-9]_*.sql'))), 'schema version equals the highest migration file');
function LifecycleCount(PDO $pdo, int $l): int { return (int)$pdo->query("SELECT COUNT(*) FROM software_licence_assignments WHERE licence_id=$l")->fetchColumn(); }
$pdo->exec('DELETE FROM tickets WHERE subject LIKE "Equipment problem: TLC%" OR subject LIKE "Equipment problem: TEST-LC%"');
exit(report('asset lifecycle'));
