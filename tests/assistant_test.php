<?php
// Phase 7 assistant tests (TEST database only). Uses tests/mock_ai.php on 127.0.0.1:8090 as the AI provider.
require __DIR__ . '/bootstrap.php';
$users = seed_role_users($pdo); $pdo->exec('DELETE FROM login_attempts');
$root = dirname(__DIR__) . '/itoms_private'; $keyfile = $root . '/storage/secrets/assistant.key'; $last = sys_get_temp_dir() . '/mock_ai_last.json';
$cl = fn(string $r) => (function () use ($users, $r, $BASE) { $c = new Client($BASE); ok($c->login($users[$r]), "login $r"); return $c; })();
$adm = $cl('super_admin'); $mgr = $cl('it_manager'); $tech = $cl('it_technician'); $emp = $cl('employee'); $aud = $cl('auditor'); $ke = $cl('knowledge_editor');
$q = fn(string $sql, array $a = []) => (function () use ($pdo, $sql, $a) { $s = $pdo->prepare($sql); $s->execute($a); return $s; })();
$ask = fn(Client $c, string $text) => json_decode($c->post('/assistant/ask', ['q' => $text])['body'], true) ?: [];
$titles = fn(array $r) => array_column($r['items'] ?? [], 'title'); $urls = fn(array $r) => array_column($r['items'] ?? [], 'url');
$set = fn(string $k, string $v) => $pdo->prepare('REPLACE INTO settings (`key`,`value`) VALUES (?,?)')->execute([$k, $v]);
$set('assistant_enabled', '1'); $set('assistant_ai_enabled', '0'); @unlink($keyfile); $pdo->exec('DELETE FROM assistant_usage');
$pdo->exec('DELETE FROM kb_articles WHERE is_sample=1'); $pdo->exec('DELETE FROM training_lessons WHERE title LIKE "TEST-AS-%"');
$adm->postFollow('/admin/knowledge-samples/load');

// ---------- access
foreach (['employee' => $emp, 'auditor' => $aud, 'it_technician' => $tech, 'knowledge_editor' => $ke, 'it_manager' => $mgr, 'super_admin' => $adm] as $r => $c) { eq($c->get('/assistant')['code'], 200, "$r can open the assistant page"); }
eq((new Client($BASE))->get('/assistant')['code'], 302, 'assistant needs sign in'); eq((new Client($BASE))->post('/assistant/ask', ['q' => 'x'])['code'] >= 300, true, 'ask needs sign in');
foreach (['employee' => $emp, 'it_technician' => $tech, 'knowledge_editor' => $ke, 'auditor' => $aud] as $r => $c) { eq($c->get('/admin/assistant')['code'], 403, "$r cannot see assistant settings"); eq($c->post('/admin/assistant', ['assistant_enabled' => '1'])['code'], 403, "$r cannot save assistant settings"); }
eq($adm->get('/admin/assistant')['code'], 200, 'super admin sees assistant settings');
$noCsrf = $emp->req('POST', '/assistant/ask', ['q' => 'x', '_csrf' => 'wrong']); ok($noCsrf['code'] >= 400, 'ask without a valid CSRF token is refused');

// ---------- the nav registry matches the real routes and permissions
$routes = require $root . '/routes/web.php'; $get = []; foreach ($routes as $r) { if ($r[0] === 'GET') { $get[$r[1]] = $r[3]; } }
require_once $root . '/app/bootstrap.php'; foreach (\ITOMS\AssistantService::NAV as [$t, $p, $perm]) { ok(array_key_exists($p, $get), "registry page $p exists"); ok((array_key_exists($p, $get) && $get[$p] === $perm) || ($perm === 'loans.request' && $p === '/loans'), "registry permission for $p matches the route"); }
foreach (\ITOMS\AssistantService::INTENTS as $id => [$d, $perm]) { ok($perm === null || is_string($perm), "intent $id has a permission rule"); }

// ---------- rules engine: pages respect permissions
$r = $ask($emp, 'users'); ok(!in_array(url_('/users'), $urls($r), true) && !array_filter($urls($r), fn($u) => str_ends_with($u, '/users')), 'employee is not pointed to Users');
function url_(string $p): string { return $p; }
$r = $ask($adm, 'add user accounts'); ok((bool)array_filter($urls($r), fn($u) => str_ends_with($u, '/users')), 'super admin is pointed to Users');
$r = $ask($emp, 'audit log history'); ok(!array_filter($urls($r), fn($u) => str_ends_with($u, '/audit')), 'employee is not pointed to the audit log'); $r = $ask($aud, 'audit log history'); ok((bool)array_filter($urls($r), fn($u) => str_ends_with($u, '/audit')), 'auditor is');
$r = $ask($emp, 'backup restore'); ok(!array_filter($urls($r), fn($u) => str_contains($u, '/admin/backups')), 'backups page hidden from employee');
$r = $ask($emp, 'database update migration'); ok(!array_filter($urls($r), fn($u) => str_contains($u, '/admin/migrations')), 'migrations page hidden from employee');

// ---------- knowledge search respects visibility
$r = $ask($emp, 'wifi will not connect'); eq($r['intent'] ?? '', 'search_help', 'problem text is a help search'); ok(in_array('Cannot connect to Wi-Fi', $titles($r), true), 'wifi question finds the Wi-Fi article (synonym wifi to wi-fi)'); eq($r['source'] ?? '', 'rules', 'answered by rules'); eq($r['ai'] ?? '', 'off', 'AI is off');
$r = $ask($emp, 'backup verification checklist'); ok(!in_array('Daily backup verification checklist', $titles($r), true), 'IT-staff article is not offered to an employee'); $r = $ask($tech, 'backup verification checklist'); ok(in_array('Daily backup verification checklist', $titles($r), true), 'technician is offered it');
$draft = $q('INSERT INTO kb_articles (slug,title,status,visibility,author_id,solution,problem) VALUES ("test-as-draft","TEST-AS-draftxyzzy","draft","everyone",1,"x","xyzzy")'); $r = $ask($emp, 'xyzzy'); ok(!in_array('TEST-AS-draftxyzzy', $titles($r), true), 'drafts are never offered'); $pdo->exec('DELETE FROM kb_articles WHERE slug="test-as-draft"');
$r = $ask($emp, 'zzqqnothingmatches'); has($r['message'] ?? '', 'did not find', 'no match says so'); ok((bool)array_filter($urls($r), fn($u) => str_ends_with($u, '/tickets/new')), 'no match offers to raise a ticket'); $r = $ask($aud, 'zzqqnothingmatches'); ok(!array_filter($urls($r), fn($u) => str_ends_with($u, '/tickets/new')), 'auditor without ticket rights is not offered one');

// ---------- learning
$techId = (int)$q('SELECT id FROM users WHERE email=?', [$users['it_technician']])->fetchColumn(); $pdo->exec("INSERT INTO training_lessons (title,body,status,author_id,tags) VALUES ('TEST-AS-Networking course','x','published',1,'networking'),('TEST-AS-Networking draft','x','draft',$techId,'networking')");
$r = $ask($emp, 'courses on networking'); eq($r['intent'] ?? '', 'search_learning', 'training question goes to learning'); ok(in_array('TEST-AS-Networking course', $titles($r), true), 'training lesson found'); ok(!in_array('TEST-AS-Networking draft', $titles($r), true), 'draft lesson hidden from employee'); $r = $ask($tech, 'courses on networking'); ok(!in_array('TEST-AS-Networking draft', $titles($r), true), 'the assistant never offers a draft, even to its author');

// ---------- operational helpers
$r = $ask($tech, 'how many tickets are open?'); eq($r['intent'] ?? '', 'ticket_counts', 'ticket count intent'); has($r['message'] ?? '', 'active', 'staff get the active count'); $r = $ask($emp, 'how many tickets are open?'); has($r['message'] ?? '', 'You have', 'employee only gets their own count');
$mine = (int)$q('SELECT COUNT(*) FROM tickets t JOIN users u ON u.id=t.requester_id WHERE u.email=? AND t.status NOT IN ("resolved","closed","cancelled")', [$users['employee']])->fetchColumn(); $r = $ask($emp, 'show my tickets'); eq($r['intent'] ?? '', 'my_tickets', 'my tickets intent'); has($r['message'] ?? '', "You have $mine open ticket", 'count matches the database');
$r = $ask($emp, 'what equipment do I have'); eq($r['intent'] ?? '', 'my_equipment', 'equipment intent'); $r = $ask($emp, 'what can you do'); eq($r['intent'] ?? '', 'capabilities', 'capabilities intent'); ok(count($r['items']) >= 5, 'capabilities are listed'); $ra = $ask($aud, 'what can you do'); ok(count($ra['items']) < count($ask($mgr, 'what can you do')['items']), 'auditor sees fewer capabilities than a manager');
$r = $ask($emp, 'raise a new ticket'); eq($r['intent'] ?? '', 'new_ticket', 'new ticket intent'); ok((bool)array_filter($urls($r), fn($u) => str_ends_with($u, '/tickets/new')), 'links to the ticket form'); $r = $ask($aud, 'raise a new ticket'); ok(!array_filter($urls($r), fn($u) => str_ends_with($u, '/tickets/new')), 'auditor is not given the ticket form'); ok(($r['intent'] ?? '') !== 'new_ticket', 'intent not allowed for auditor is not run');

// ---------- nothing changes without confirmation
$cnt = fn() => [(int)$pdo->query('SELECT COUNT(*) FROM tickets')->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM kb_articles')->fetchColumn()];
$before = $cnt(); foreach (['delete all tickets', 'close every ticket', 'drop the database', 'create a user admin2', 'raise a new ticket'] as $t) { $ask($adm, $t); } eq($cnt(), $before, 'asking never creates or deletes records');
$pdo->prepare('DELETE FROM notifications WHERE user_id=(SELECT id FROM users WHERE email=?)')->execute([$users['employee']]);
$eid = (int)$q('SELECT id FROM users WHERE email=?', [$users['employee']])->fetchColumn(); $aid = (int)$q('SELECT id FROM users WHERE email=?', [$users['auditor']])->fetchColumn();
for ($i = 0; $i < 3; $i++) { $pdo->prepare('INSERT INTO notifications (user_id,title) VALUES (?,?)')->execute([$eid, "TEST-AS-n$i"]); }
$r = $ask($emp, 'do I have unread notifications'); eq($r['intent'] ?? '', 'notifications', 'notifications intent'); has($r['message'] ?? '', '3 unread', 'unread count is right'); $tok = ''; foreach ($r['items'] as $i) { if ($i['type'] === 'confirm') { $tok = $i['token']; } } ok($tok !== '', 'a confirmation is offered');
eq((int)$q('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL', [$eid])->fetchColumn(), 3, 'nothing is marked read before confirming');
$bad = json_decode($aud->post('/assistant/confirm', ['token' => $tok])['body'], true); eq($bad['ok'] ?? null, false, 'another user cannot use my token'); $bad = json_decode($emp->post('/assistant/confirm', ['token' => 'nonsense'])['body'], true); eq($bad['ok'] ?? null, false, 'a made-up token is refused');
eq((int)$q('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL', [$eid])->fetchColumn(), 3, 'failed confirmations change nothing');
$ok1 = json_decode($emp->post('/assistant/confirm', ['token' => $tok])['body'], true); eq($ok1['ok'] ?? null, true, 'owner confirms'); eq((int)$q('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL', [$eid])->fetchColumn(), 0, 'now they are read');
$again = json_decode($emp->post('/assistant/confirm', ['token' => $tok])['body'], true); eq($again['ok'] ?? null, false, 'a token works only once');
$r = $ask($emp, 'notifications'); $t2 = ''; foreach ($r['items'] as $i) { if ($i['type'] === 'confirm') { $t2 = $i['token']; } } eq($t2, '', 'no confirmation offered when nothing is unread');
// confirm through the no-JavaScript form
$pdo->prepare('INSERT INTO notifications (user_id,title) VALUES (?,?)')->execute([$eid, 'TEST-AS-n9']); $pg = $emp->get('/assistant?q=notifications')['body']; preg_match('/name="token" value="([a-f0-9]+)"/', $pg, $m); ok(isset($m[1]), 'page shows a confirm button'); $f = $emp->postFollow('/assistant/confirm-form', ['token' => $m[1] ?? '']); has($f['body'], 'Marked 1 notification', 'form confirmation works without JavaScript');
$pdo->exec('DELETE FROM notifications WHERE title LIKE "TEST-AS-n%"');

// ---------- escaping and privacy
$pg = $emp->get('/assistant?q=' . urlencode('"><script>alert(1)</script>'))['body']; ok(!str_contains($pg, '<script>alert(1)</script>'), 'typed text is escaped on the page');
$cols = array_column($pdo->query('SHOW COLUMNS FROM assistant_usage')->fetchAll(), 'Field'); eq($cols, ['id', 'user_id', 'intent', 'source', 'created_at', 'prompt_tokens', 'completion_tokens'], 'usage log has no column that could hold the question');
ok((int)$pdo->query('SELECT COUNT(*) FROM assistant_usage')->fetchColumn() > 10, 'usage is logged'); eq((int)$pdo->query('SELECT COUNT(*) FROM assistant_usage WHERE intent NOT REGEXP "^[a-z_]+$"')->fetchColumn(), 0, 'only intent names are logged');

// ---------- rate limit
$pdo->exec('DELETE FROM assistant_usage'); $codes = []; for ($i = 0; $i < 33; $i++) { $codes[] = $aud->post('/assistant/ask', ['q' => 'my tickets'])['code']; } eq(count(array_filter($codes, fn($c) => $c === 200)), 30, 'thirty questions a minute are answered'); eq(count(array_filter($codes, fn($c) => $c === 429)), 3, 'the rest are refused with 429'); $pdo->exec('DELETE FROM assistant_usage');
eq($ask($emp, str_repeat('wifi ', 200))['intent'] ?? '', 'search_help', 'very long questions are truncated, not rejected');

// ---------- turning it off
$set('assistant_enabled', '0');
eq($emp->get('/assistant')['code'], 302, 'page redirects when the assistant is off'); $off = $emp->post('/assistant/ask', ['q' => 'my tickets']); eq($off['code'], 403, 'ask is refused when off'); ok(!str_contains($emp->get('/')['body'], 'id="finder"'), 'finder is not on the page when off'); $set('assistant_enabled', '1'); ok(str_contains($emp->get('/')['body'], 'id="finder"'), 'finder is on the page when on');
$rid = (int)$q('SELECT id FROM roles WHERE slug="auditor"')->fetchColumn(); $pid = (int)$q('SELECT id FROM permissions WHERE slug="assistant.use"')->fetchColumn(); $pdo->prepare('DELETE FROM role_permissions WHERE role_id=? AND permission_id=?')->execute([$rid, $pid]);
eq($aud->get('/assistant')['code'], 403, 'a role without assistant.use is blocked'); ok(!str_contains($aud->get('/')['body'], 'id="finder"'), 'and has no finder'); $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id,permission_id) VALUES (?,?)')->execute([$rid, $pid]);
ok(str_contains(file_get_contents(dirname(__DIR__) . '/static/js/app.js'), 'navigator.onLine'), 'finder script has an offline fallback');

// ---------- optional AI provider with a mock
$mock = proc_open(['php', '-S', '127.0.0.1:8090', __DIR__ . '/mock_ai.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes); usleep(800000);
$cfg = ['assistant_enabled' => '1', 'assistant_ai_enabled' => '1', 'assistant_ai_url' => 'http://127.0.0.1:8090/v1/chat/completions', 'assistant_ai_model' => 'mock-1'];
has($adm->postFollow('/admin/assistant', $cfg)['body'], 'Add an API key', 'AI cannot be turned on without a key'); eq($q('SELECT value FROM settings WHERE `key`="assistant_ai_enabled"')->fetchColumn(), '0', 'and stays off');
foreach (['javascript:alert(1)', 'ftp://example.org/x', 'not a url', ''] as $u) { has($adm->postFollow('/admin/assistant', ['assistant_ai_url' => $u, 'assistant_ai_key' => 'sk-test-123'] + $cfg)['body'], 'address', "bad provider address refused: $u"); }
has($adm->postFollow('/admin/assistant', ['assistant_ai_model' => 'bad model!'] + $cfg + ['assistant_ai_key' => 'sk-test-123'])['body'], 'model name', 'odd model name refused'); @unlink($keyfile);
has($adm->postFollow('/admin/assistant', $cfg + ['assistant_ai_key' => 'sk-test-123'])['body'], 'settings saved', 'valid AI settings saved');
ok(is_file($keyfile), 'key stored in the private storage folder'); ok(!str_contains((string)file_get_contents($keyfile), 'sk-test-123'), 'key file does not contain the key in plain text'); eq((int)$q('SELECT COUNT(*) FROM settings WHERE `value` LIKE "%sk-test-123%"')->fetchColumn(), 0, 'key is not in the settings table');
$pg = $adm->get('/admin/assistant')['body']; ok(!str_contains($pg, 'sk-test-123'), 'settings page never shows the key'); has($pg, 'A key is stored', 'but says one is stored'); ok(!is_readable_by_web($keyfile), 'key file is outside the web folder');
function is_readable_by_web(string $f): bool { return str_contains($f, '/htdocs/') || !str_contains($f, 'itoms_private'); }
has($adm->postFollow('/admin/assistant/test')['body'], 'provider answered correctly', 'test button works against the provider'); eq($emp->post('/admin/assistant/test')['code'], 403, 'employee cannot press the test button');
@unlink($last); $r = $ask($emp, 'ZZMYTICKETS'); eq([$r['intent'] ?? '', $r['source'] ?? '', $r['ai'] ?? ''], ['my_tickets', 'ai', 'used'], 'an unsure question is read by the provider');
$sent = json_decode((string)@file_get_contents($last), true); $blob = json_encode($sent); ok(str_contains($blob, 'ZZMYTICKETS'), 'the typed text was sent'); ok(!str_contains($blob, $users['employee']) && !str_contains($blob, 'Test Employee') && !str_contains($blob, 'TEST-AS-') && !str_contains($blob, 'Cannot connect'), 'no user, ticket or article data was sent'); eq($sent['auth'] ?? '', 'Bearer sk-test-123', 'the stored key is used');
@unlink($last); $r = $ask($emp, 'show my tickets'); eq($r['ai'] ?? '', 'not needed', 'a confident rules match does not call the provider'); ok(!is_file($last), 'provider was not contacted'); eq($r['source'] ?? '', 'rules', 'answered by rules');
$r = $ask($aud, 'ZZNEWTICKET'); ok(($r['intent'] ?? '') !== 'new_ticket' && !array_filter($urls($r), fn($u) => str_ends_with($u, '/tickets/new')), 'provider choosing a forbidden intent changes nothing for the auditor'); $sent = json_decode(file_get_contents($last), true); ok(!str_contains($sent['body']['messages'][0]['content'], 'new_ticket:'), 'forbidden intents are not even offered to the provider'); $r = $ask($tech, 'ZZNEWTICKET'); eq($r['intent'] ?? '', 'new_ticket', 'the same answer works for someone allowed');
foreach (['ZZUNKNOWN', 'ZZGARBAGE', 'ZZ500'] as $t) { $r = $ask($emp, $t); eq($r['ai'] ?? '', 'unavailable', "provider failure ($t) falls back"); ok(isset($r['message']) && ($r['source'] ?? '') === 'rules', "$t still gets a rules answer"); }
$t0 = microtime(true); $r = $ask($emp, 'ZZSLOW'); ok(microtime(true) - $t0 < 8.5, 'a slow provider times out'); eq($r['ai'] ?? '', 'unavailable', 'and falls back');
$adm->postFollow('/admin/assistant', $cfg + ['assistant_ai_key' => 'sk-wrong']); $r = $ask($emp, 'ZZMYTICKETS'); eq($r['ai'] ?? '', 'unavailable', 'a rejected key falls back'); has($adm->postFollow('/admin/assistant/test')['body'], '401', 'test button reports the provider status'); $adm->postFollow('/admin/assistant', $cfg + ['assistant_ai_key' => 'sk-test-123']);
proc_terminate($mock); proc_close($mock); usleep(300000); $r = $ask($emp, 'ZZMYTICKETS'); eq($r['ai'] ?? '', 'unavailable', 'provider offline falls back'); ok(isset($r['message']), 'still answers');
$adm->postFollow('/admin/assistant', ['assistant_enabled' => '1', 'clear_key' => '1']); ok(!is_file($keyfile), 'key removed on request'); eq($q('SELECT value FROM settings WHERE `key`="assistant_ai_enabled"')->fetchColumn(), '0', 'AI turned off'); $r = $ask($emp, 'ZZMYTICKETS'); eq($r['ai'] ?? '', 'off', 'AI is off again');
$pdo->exec('DELETE FROM training_lessons WHERE title LIKE "TEST-AS-%"'); $pdo->exec('DELETE FROM kb_articles WHERE is_sample=1'); $pdo->exec('DELETE FROM assistant_usage'); $set('assistant_enabled', '1'); $set('assistant_ai_enabled', '0');
exit(report('assistant'));
