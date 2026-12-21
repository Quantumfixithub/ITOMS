<?php
declare(strict_types=1);
/**
 * ITOMS demo data. FICTIONAL ONLY: invented people on the reserved domain demo.invalid, invented equipment, invented problems.
 * For a throw-away demo or local development. Never run it on a real installation.
 *
 *   php itoms_private/database/demo/seed_demo.php --yes-this-is-a-demo
 *
 * Refuses to run when: not on the command line; the flag above is missing; the app is configured as production
 * (APP_ENV=production); or the database already holds tickets or assets (so it can never mix with real records).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (!in_array('--yes-this-is-a-demo', $argv, true)) { fwrite(STDERR, "Add --yes-this-is-a-demo to confirm this is a throw-away demo database.\n"); exit(2); }
define('ITOMS_ROOT', dirname(__DIR__, 2));
require ITOMS_ROOT . '/app/bootstrap.php';
use ITOMS\{LearningService, Database, Auth, TicketService, AssetService, ProblemService, ChangeService, ChecklistService, CatalogueService, KbSampleService, LearningSampleService};
if ((string)(config('env') ?? '') === 'production' || (string)(config('APP_ENV') ?? '') === 'production') { fwrite(STDERR, "Refusing: this installation is configured as production.\n"); exit(3); }
Database::connect();
if ((int)Database::val('SELECT COUNT(*) FROM tickets') > 0 || (int)Database::val('SELECT COUNT(*) FROM assets') > 0) { fwrite(STDERR, "Refusing: this database already has tickets or assets. Demo data only goes into an empty install.\n"); exit(4); }
const DEMO_PASSWORD = 'Demo-Passw0rd-2026';   // public, fictional, for the demo only
$say = fn(string $m) => print($m . "\n");

// --- people (reserved demo.invalid domain: mail can never be delivered anywhere real)
foreach (['IT', 'Finance', 'Operations', 'Human Resources', 'Sales'] as $d) { Database::exec('INSERT IGNORE INTO departments (name) VALUES (?)', [$d]); }
$dept = fn(string $n) => (int)Database::val('SELECT id FROM departments WHERE name=?', [$n]);
$people = [
    ['Amara Okafor', 'amara.okafor', 'it_manager', 'IT'], ['Tunde Bello', 'tunde.bello', 'it_technician', 'IT'], ['Ngozi Eze', 'ngozi.eze', 'it_technician', 'IT'],
    ['Kemi Adeyemi', 'kemi.adeyemi', 'knowledge_editor', 'IT'], ['Segun Lawal', 'segun.lawal', 'auditor', 'Finance'],
    ['Zainab Musa', 'zainab.musa', 'employee', 'Finance'], ['Chidi Nwosu', 'chidi.nwosu', 'employee', 'Operations'], ['Fatima Bello', 'fatima.bello', 'employee', 'Human Resources'],
    ['Emeka Obi', 'emeka.obi', 'employee', 'Sales'], ['Halima Yusuf', 'halima.yusuf', 'employee', 'Operations'],
];
$ids = [];
foreach ($people as [$name, $local, $role, $d]) {
    $email = "$local@demo.invalid"; Database::exec('INSERT INTO users (uuid, full_name, email, password_hash, department_id) VALUES (?,?,?,?,?)', [uuid4(), $name, $email, Auth::hash(DEMO_PASSWORD), $dept($d)]);
    $uid = (int)Database::pdo()->lastInsertId(); Database::exec('INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE slug=?', [$uid, $role]); $ids[$local] = $uid;
}
$mgr = $ids['amara.okafor']; $t1 = $ids['tunde.bello']; $t2 = $ids['ngozi.eze']; $say(count($ids) . ' demo people created');
// --- equipment
$cats = Database::all('SELECT id, name FROM asset_categories ORDER BY id'); $loc = (int)Database::val('SELECT id FROM asset_locations ORDER BY id LIMIT 1') ?: null; $assets = [];
$kit = [['Laptop', 'Aster Book 14', 'Aster'], ['Laptop', 'Aster Book 15', 'Aster'], ['Monitor', 'ViewMax 24', 'ViewMax'], ['Printer', 'PrintWell P200', 'PrintWell'], ['Router', 'NetBox R5', 'NetBox'], ['Phone', 'Talkie T3', 'Talkie']];
for ($i = 1; $i <= 18; $i++) { [$cn, $model, $make] = $kit[$i % count($kit)]; $cat = (int)(Database::val('SELECT id FROM asset_categories WHERE name LIKE ? ORDER BY id LIMIT 1', ["%$cn%"]) ?: $cats[0]['id']);
    $assets[] = AssetService::create(['name' => "$cn $i", 'category_id' => $cat, 'serial_number' => 'DEMO-SN-' . str_pad((string)$i, 4, '0', STR_PAD_LEFT), 'manufacturer' => $make, 'model' => $model, 'purchase_date' => gmdate('Y-m-d', time() - 86400 * (60 * $i)), 'purchase_cost' => (string)(150 + 40 * $i), 'warranty_expiry' => gmdate('Y-m-d', time() + 86400 * (200 - 30 * $i)), 'vendor_id' => '', 'location_id' => (string)$loc, 'department_id' => '', 'asset_condition' => 'good', 'notes' => 'Demo equipment (fictional).'], $mgr); }
$say(count($assets) . ' demo assets created');
// --- tickets, at different stages
$cat = (int)Database::val('SELECT id FROM ticket_categories ORDER BY id LIMIT 1'); $cats2 = array_column(Database::all('SELECT id FROM ticket_categories ORDER BY id LIMIT 6'), 'id'); $reqs = ['zainab.musa', 'chidi.nwosu', 'fatima.bello', 'emeka.obi', 'halima.yusuf'];
$subjects = ['Laptop will not start after update', 'Cannot print to the second-floor printer', 'Wi-Fi drops every few minutes in the meeting room', 'Need access to the finance shared folder', 'Email attachments will not open', 'Screen flickers on the docking station', 'Password expired while travelling', 'Request: install accounting software', 'VPN connects but no internal sites load', 'Keyboard keys stuck', 'Cannot join video calls, no microphone', 'Shared calendar not syncing', 'New starter needs a laptop and accounts', 'Printer shows paper jam but it is empty', 'Slow computer every morning', 'Scanner saves empty files', 'Locked out of the HR system', 'Phone cannot reach voicemail', 'Monitor has no signal', 'Spreadsheet macro stopped working'];
$tickets = [];
foreach ($subjects as $i => $s) { $who = $ids[$reqs[$i % count($reqs)]]; $t = TicketService::create(['subject' => $s, 'description' => "Demo ticket (fictional). $s. It started this week and is affecting daily work.", 'category_id' => $cats2[$i % count($cats2)], 'priority' => ['low', 'medium', 'medium', 'high'][$i % 4], 'asset_id' => $i % 3 === 0 ? (string)$assets[$i % count($assets)] : '', 'service_id' => '', 'kb_article_id' => ''], $who); $tickets[] = (int)$t['id']; }
foreach ($tickets as $i => $tid) {
    $tech = $i % 2 ? $t1 : $t2; if ($i >= 17) { continue; }                                                    // the last three stay unassigned and new
    TicketService::claim($tid, $tech); TicketService::comment($tid, 'Looking into this now.', false, $tech); TicketService::comment($tid, 'Internal note: check the last change log first.', true, $tech);
    if ($i % 4 === 1) { TicketService::resolve($tid, ['outcome' => array_key_first(TICKET_OUTCOMES), 'root_cause' => 'Outdated driver', 'solution' => 'Updated the driver and restarted the device.', 'verification' => 'Tested for ten minutes with the user.'], null, $tech); }
    if ($i % 8 === 1) { TicketService::close($tid, $tech); }
}
$say(count($tickets) . ' demo tickets created');
// --- problem, changes, requests, checklist
$p = ProblemService::create(['title' => 'Meeting-room Wi-Fi drops repeatedly', 'description' => 'Several tickets report drops on the second floor.', 'priority' => 'high', 'owner_id' => (string)$t1, 'root_cause' => 'Access point firmware bug.', 'workaround' => 'Move to the 5 GHz network.'], $t1); ProblemService::linkTicket((int)$p, Database::val('SELECT reference FROM tickets WHERE id=?', [$tickets[2]])); Database::update('problems', ['status' => 'known_error'], 'id=?', [$p]);
$c1 = ChangeService::save(null, ['title' => 'Upgrade access point firmware', 'change_type' => 'normal', 'risk' => 'medium', 'reason' => 'Fixes the dropout bug.', 'test_plan' => 'Upgrade one unit first and watch for a day.', 'rollback_plan' => 'Flash the previous firmware.', 'impact_text' => 'Wi-Fi unavailable for ten minutes.', 'window_start' => gmdate('Y-m-d H:i', time() + 86400 * 5), 'window_end' => gmdate('Y-m-d H:i', time() + 86400 * 5 + 7200), 'asset_tags' => '', 'problem_id' => (string)$p], $t1);
Database::update('changes', ['status' => 'submitted'], 'id=?', [$c1]);
ChangeService::save(null, ['title' => 'Replace printer toner supplier', 'change_type' => 'standard', 'risk' => 'low', 'asset_tags' => ''], $t2);
$item = (int)Database::val('SELECT id FROM catalogue_items ORDER BY id LIMIT 1'); if ($item) { $qs = CatalogueService::prompts(CatalogueService::find($item)); CatalogueService::request($item, array_fill(0, count($qs), 'Demo answer'), '', $ids['zainab.musa']); }
$tpl = (int)Database::val('SELECT id FROM checklist_templates WHERE kind="onboarding" ORDER BY id LIMIT 1'); if ($tpl) { ChecklistService::start($tpl, 'Ifeanyi Demo (new starter)', 0, gmdate('Y-m-d', time() + 86400 * 7), $mgr); }
$say('problem, changes, catalogue request and checklist created');
// --- shipped sample content
$k = KbSampleService::load($ids['kemi.adeyemi']); LearningSampleService::load($ids['kemi.adeyemi']);
foreach (Database::all('SELECT id FROM training_lessons ORDER BY sort_order') as $i => $row) { LearningService::setStatus((int)$row['id'], 'published', $ids['kemi.adeyemi']); }
foreach (['zainab.musa', 'chidi.nwosu', 'fatima.bello'] as $n => $who) { foreach (array_slice(array_column(Database::all('SELECT id FROM training_lessons ORDER BY sort_order'), 'id'), 0, 4 + $n * 3) as $j => $lid) { LearningService::touch($ids[$who], (int)$lid); if ($j % 2 === 0) { LearningService::setDone($ids[$who], (int)$lid, true); } } }
$say('sample knowledge articles and starter training lessons loaded');
$say("\nDone. Sign in as any demo user with the password " . DEMO_PASSWORD . "\n  Manager: amara.okafor@demo.invalid   Technician: tunde.bello@demo.invalid\n  Employee: zainab.musa@demo.invalid   Auditor: segun.lawal@demo.invalid   Knowledge editor: kemi.adeyemi@demo.invalid\n");
