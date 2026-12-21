<?php
// Phase 5 knowledge base tests (TEST database only).
require __DIR__ . '/bootstrap.php';
$users = seed_role_users($pdo); $pdo->exec('DELETE FROM login_attempts');
$pdo->exec('DELETE FROM kb_articles WHERE is_sample=1 OR title LIKE "TEST-KB-%"'); $pdo->exec('DELETE FROM kb_search_log WHERE term LIKE "zzqq%"');
$pdo->exec('DELETE FROM settings WHERE `key`="last_kb_alerts"');
$cl = fn(string $r) => (function () use ($users, $r, $BASE) { $c = new Client($BASE); ok($c->login($users[$r]), "login $r"); return $c; })();
$adm = $cl('super_admin'); $mgr = $cl('it_manager'); $tech = $cl('it_technician'); $emp = $cl('employee'); $aud = $cl('auditor'); $ke = $cl('knowledge_editor');
function upload(Client $c, string $path, array $fields, array $files): array {
    $ch = curl_init($c->base . $path); $fields['_csrf'] = $c->csrf; foreach ($files as $k => [$p, $name, $mime]) { $fields[$k] = new CURLFile($p, $mime, $name); }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEFILE => $c->jar, CURLOPT_COOKIEJAR => $c->jar, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields, CURLOPT_TIMEOUT => 30]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch); return ['code' => $code];
}
function tmpfile_(string $content, string $ext): string { $p = tempnam(sys_get_temp_dir(), 'kb') . ".$ext"; file_put_contents($p, $content); return $p; }
$q = fn(string $sql, array $a = []) => (function () use ($pdo, $sql, $a) { $s = $pdo->prepare($sql); $s->execute($a); return $s; })();

// ---------- sample content: permissions
eq($adm->get('/admin/knowledge-samples')['code'], 200, 'super admin sees the samples page');
foreach (['employee' => $emp, 'it_technician' => $tech, 'knowledge_editor' => $ke, 'auditor' => $aud] as $r => $c) {
    eq($c->get('/admin/knowledge-samples')['code'], 403, "$r blocked from the samples page"); eq($c->post('/admin/knowledge-samples/load')['code'], 403, "$r cannot load samples"); eq($c->post('/admin/knowledge-samples/remove')['code'], 403, "$r cannot remove samples");
}
// ---------- load, idempotent
require_once __DIR__ . '/../itoms_private/database/seeds/kb/00_helper.php';
$expected = 0; $keys = []; $itOnly = 0; foreach (glob(__DIR__ . '/../itoms_private/database/seeds/kb/[0-9]*.php') as $f) { foreach ((require $f) as $a) { $expected++; $keys[] = $a['key']; if (($a['visibility'] ?? '') === 'it_staff') { $itOnly++; } } }
ok($expected >= 95 && $expected <= 110, "about 100 sample articles are shipped ($expected)"); eq(count(array_unique($keys)), $expected, 'sample keys are unique');
$adm->postFollow('/admin/knowledge-samples/load');
eq((int)$q('SELECT COUNT(*) FROM kb_articles WHERE is_sample=1')->fetchColumn(), $expected, 'all samples loaded');
eq((int)$q('SELECT COUNT(*) FROM kb_articles WHERE is_sample=1 AND status="published"')->fetchColumn(), $expected, 'samples are published');
eq((int)$q('SELECT COUNT(*) FROM kb_versions v JOIN kb_articles a ON a.id=v.article_id WHERE a.is_sample=1')->fetchColumn(), $expected, 'each sample has a version row');
eq((int)$q('SELECT COUNT(*) FROM kb_articles WHERE is_sample=1 AND visibility="it_staff"')->fetchColumn(), $itOnly, 'IT-staff-only samples keep their visibility');
$r2 = $adm->postFollow('/admin/knowledge-samples/load'); has($r2['body'], 'already there', 'second load reports skipped');
eq((int)$q('SELECT COUNT(*) FROM kb_articles WHERE is_sample=1')->fetchColumn(), $expected, 'second load adds nothing');
eq((int)$q('SELECT COUNT(*) FROM kb_articles WHERE is_sample=1 AND (solution IS NULL OR solution="" OR review_due_at IS NULL)')->fetchColumn(), 0, 'every sample has a solution and a review date');
$cats = (int)$q('SELECT COUNT(DISTINCT category_id) FROM kb_articles WHERE is_sample=1')->fetchColumn(); ok($cats >= 9, "samples span $cats categories");

// ---------- employee view and visibility
$pubId = (int)$q('SELECT id FROM kb_articles WHERE sample_key="net-wifi-no-connect"')->fetchColumn(); $itId = (int)$q('SELECT id FROM kb_articles WHERE sample_key="srv-backup-check"')->fetchColumn();
ok($pubId > 0 && $itId > 0, 'fixture articles exist');
$vc = (int)$q('SELECT view_count FROM kb_articles WHERE id=?', [$pubId])->fetchColumn(); $pg = $emp->get("/knowledge/$pubId"); eq($pg['code'], 200, 'employee opens a public sample'); has($pg['body'], 'Sample article supplied with ITOMS', 'sample notice is shown'); has($pg['body'], 'Cannot connect to Wi-Fi', 'article content renders');
eq((int)$q('SELECT view_count FROM kb_articles WHERE id=?', [$pubId])->fetchColumn(), $vc + 1, 'viewing increments view_count');
eq($emp->get("/knowledge/$itId")['code'], 404, 'employee cannot open an IT-staff article'); eq($tech->get("/knowledge/$itId")['code'], 200, 'technician can open it');
$idx = $emp->get('/knowledge')['body']; has($idx, 'Sample', 'index marks samples'); ok(!str_contains($idx, 'Daily backup verification checklist'), 'IT-staff article hidden from employee index');
$sj = json_decode($emp->get('/knowledge/suggest?q=wi-fi')['body'], true); ok(is_array($sj) && count($sj['items']) > 0, 'suggest returns matches for employee');
$sb = json_decode($emp->get('/knowledge/suggest?q=backup')['body'], true); ok(!in_array('Daily backup verification checklist', array_column($sb['items'] ?? [], 'title'), true), 'suggest hides IT-staff titles from employee');
$st = json_decode($tech->get('/knowledge/suggest?q=backup')['body'], true); ok(in_array('Daily backup verification checklist', array_column($st['items'] ?? [], 'title'), true), 'suggest shows IT-staff titles to technician');
eq(json_decode($emp->get('/knowledge/suggest?q=a')['body'], true), ['items' => []], 'suggest ignores one-character queries');
eq((new Client($BASE))->get('/knowledge/suggest?q=wifi')['code'], 302, 'suggest needs sign in');

// ---------- search log
$emp->get('/knowledge?q=zzqqnothing'); $row = $q('SELECT result_count FROM kb_search_log WHERE term="zzqqnothing"')->fetch(); ok($row !== false && (int)$row['result_count'] === 0, 'zero-result search is logged');
$before = (int)$q('SELECT COUNT(*) FROM kb_search_log')->fetchColumn(); $emp->get('/knowledge?q=zz'); eq((int)$q('SELECT COUNT(*) FROM kb_search_log')->fetchColumn(), $before, 'two-letter searches are not logged');

// ---------- featuring
$ids = array_column($q('SELECT id FROM kb_articles WHERE is_sample=1 AND visibility="everyone" ORDER BY id LIMIT 7')->fetchAll(), 'id');
eq($emp->post("/knowledge/{$ids[0]}/feature", ['on' => '1'])['code'], 403, 'employee cannot feature'); eq($tech->post("/knowledge/{$ids[0]}/feature", ['on' => '1'])['code'], 403, 'technician cannot feature');
for ($i = 0; $i < 6; $i++) { $ke->postFollow("/knowledge/{$ids[$i]}/feature", ['on' => '1']); }
eq((int)$q('SELECT COUNT(*) FROM kb_articles WHERE featured=1')->fetchColumn(), 6, 'six articles can be featured');
has($ke->postFollow("/knowledge/{$ids[6]}/feature", ['on' => '1'])['body'], 'Six articles are already featured', 'seventh is refused with a message'); eq((int)$q('SELECT COUNT(*) FROM kb_articles WHERE featured=1')->fetchColumn(), 6, 'still six featured');
has($emp->get('/knowledge')['body'], 'Featured', 'featured section shows for employees');
$ke->postFollow("/knowledge/{$ids[0]}/feature", ['on' => '0']); eq((int)$q('SELECT COUNT(*) FROM kb_articles WHERE featured=1')->fetchColumn(), 5, 'un-featuring works');
$draft = $ke->post('/knowledge', ['title' => 'TEST-KB-draft', 'visibility' => 'everyone', 'solution' => 'x', 'tags' => '']); $draftId = (int)$q('SELECT id FROM kb_articles WHERE title="TEST-KB-draft"')->fetchColumn(); ok($draftId > 0, 'draft created');
has($ke->postFollow("/knowledge/$draftId/feature", ['on' => '1'])['body'], 'Only published', 'draft cannot be featured');

// ---------- review dates and the overdue banner
$rid = $ids[1]; $q('UPDATE kb_articles SET review_due_at=DATE_SUB(UTC_DATE(), INTERVAL 3 DAY) WHERE id=?', [$rid]);
has($emp->get("/knowledge/$rid")['body'], 'overdue for review', 'overdue banner shown'); ok(!str_contains($emp->get("/knowledge/$rid")['body'], 'Mark as reviewed'), 'employee gets no review button');
eq($emp->post("/knowledge/$rid/review")['code'], 403, 'employee cannot mark reviewed');
$rtitle = (string)$q('SELECT title FROM kb_articles WHERE id=?', [$rid])->fetchColumn(); has(htmlspecialchars_decode($ke->get('/knowledge?review=due')['body']), $rtitle, 'review=due filter lists the overdue article'); has($ke->get('/knowledge')['body'], 'Needs review', 'publishers see the Needs review filter'); ok(!str_contains($emp->get('/knowledge')['body'], 'Needs review'), 'employees do not see the review filter');
$ke->postFollow("/knowledge/$rid/review"); $a = $q('SELECT review_due_at, reviewed_at FROM kb_articles WHERE id=?', [$rid])->fetch(); ok($a['reviewed_at'] !== null && strtotime($a['review_due_at']) > time() + 86400 * 100, 'review sets the next due date months ahead');
ok(!str_contains($emp->get("/knowledge/$rid")['body'], 'overdue for review'), 'banner clears after review');
$q('UPDATE kb_articles SET expires_at=DATE_SUB(UTC_DATE(), INTERVAL 1 DAY) WHERE id=?', [$rid]); has($emp->get("/knowledge/$rid")['body'], 'overdue for review', 'expired article shows the banner'); $q('UPDATE kb_articles SET expires_at=NULL WHERE id=?', [$rid]);
// alerts once per day
$q('DELETE FROM notifications WHERE title LIKE "% knowledge article% need review"'); $q('DELETE FROM settings WHERE `key`="last_kb_alerts"'); $q('UPDATE kb_articles SET review_due_at=DATE_SUB(UTC_DATE(), INTERVAL 1 DAY) WHERE id=?', [$rid]);
$ke->get('/knowledge'); $n1 = (int)$q('SELECT COUNT(*) FROM notifications WHERE title LIKE "% knowledge article% need review"')->fetchColumn(); ok($n1 >= 1, 'review alert sent to publishers'); $ke->get('/knowledge'); $adm->get('/knowledge');
eq((int)$q('SELECT COUNT(*) FROM notifications WHERE title LIKE "% knowledge article% need review"')->fetchColumn(), $n1, 'review alert is sent once per day');
eq((int)$q('SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE n.title LIKE "% knowledge article% need review" AND u.email=?', [$users['employee']])->fetchColumn(), 0, 'employees are not alerted');
$q('UPDATE kb_articles SET review_due_at=DATE_ADD(UTC_DATE(), INTERVAL 150 DAY) WHERE id=?', [$rid]);

// ---------- attachments
$good = tmpfile_("plain text help\n", 'txt'); $php = tmpfile_('<?php echo 1;', 'php'); $fake = tmpfile_('<?php echo 1;', 'pdf');
eq(upload($emp, "/knowledge/$pubId/attach", [], ['file' => [$good, 'notes.txt', 'text/plain']])['code'], 403, 'employee cannot attach');
upload($ke, "/knowledge/$pubId/attach", [], ['file' => [$good, 'notes.txt', 'text/plain']]); $att = $q('SELECT * FROM kb_attachments WHERE article_id=?', [$pubId])->fetch(); ok($att !== false && $att['original_name'] === 'notes.txt', 'editor can attach a text file');
$before = (int)$q('SELECT COUNT(*) FROM kb_attachments')->fetchColumn(); upload($ke, "/knowledge/$pubId/attach", [], ['file' => [$php, 'evil.php', 'text/plain']]); upload($ke, "/knowledge/$pubId/attach", [], ['file' => [$fake, 'fake.pdf', 'application/pdf']]);
eq((int)$q('SELECT COUNT(*) FROM kb_attachments')->fetchColumn(), $before, '.php and a fake .pdf are rejected');
if ($att) {
    $d = $emp->get("/knowledge/attachments/{$att['id']}"); eq($d['code'], 200, 'employee can download an attachment on a public article'); has($d['body'], 'plain text help', 'attachment content is served');
    ok($att['stored_name'] !== 'notes.txt', 'stored under a random name');
    eq((new Client($BASE))->get("/knowledge/attachments/{$att['id']}")['code'], 302, 'attachments need sign in');
    $q('UPDATE kb_articles SET visibility="it_staff" WHERE id=?', [$pubId]); eq($emp->get("/knowledge/attachments/{$att['id']}")['code'], 404, 'employee cannot download once the article is IT-staff only'); eq($tech->get("/knowledge/attachments/{$att['id']}")['code'], 200, 'technician still can'); $q('UPDATE kb_articles SET visibility="everyone" WHERE id=?', [$pubId]);
}
eq($emp->get('/knowledge/attachments/999999')['code'], 404, 'unknown attachment is 404');

// ---------- output escaping
$ke->post('/knowledge', ['title' => 'TEST-KB-<script>alert(1)</script>', 'visibility' => 'everyone', 'problem' => '<img src=x onerror=alert(1)>', 'solution' => '1. <b>bold</b> `<i>`', 'tags' => '<script>']); $xid = (int)$q('SELECT id FROM kb_articles WHERE title LIKE "TEST-KB-<script>%"')->fetchColumn(); ok($xid > 0, 'article with markup in fields saved');
$body = $ke->get("/knowledge/$xid")['body']; ok(!str_contains($body, '<script>alert(1)</script>') && !str_contains($body, '<img src=x'), 'markup in fields is escaped on show'); has($body, '&lt;script&gt;', 'escaped title is visible as text');
$ke->get('/knowledge?q=' . urlencode('"><script>alert(2)</script>')); ok(!str_contains($ke->get('/knowledge?q=' . urlencode('"><script>alert(2)</script>'))['body'], '<script>alert(2)</script>'), 'search term is escaped on the index');

// ---------- remove only untouched samples
$fb = $ids[2]; $emp->postFollow("/knowledge/$fb/feedback", ['helpful' => '1']); $q('UPDATE kb_articles SET version=2 WHERE id=?', [$ids[3]]); // edited sample
$rm = $adm->postFollow('/admin/knowledge-samples/remove'); has($rm['body'], 'kept because they were edited, rated or featured', 'removal reports kept articles');
$left = array_column($q('SELECT id FROM kb_articles WHERE is_sample=1')->fetchAll(), 'id'); ok(in_array($fb, $left) && in_array($ids[3], $left) && in_array($ids[4], $left), 'rated, edited and featured samples are kept');
ok(count($left) <= 8, 'untouched samples were removed (' . count($left) . ' left)'); eq((int)$q('SELECT COUNT(*) FROM kb_articles WHERE title LIKE "TEST-KB-%"')->fetchColumn(), 2, 'non-sample articles are untouched');
$adm->postFollow('/admin/knowledge-samples/load'); eq((int)$q('SELECT COUNT(*) FROM kb_articles WHERE is_sample=1')->fetchColumn(), $expected, 'samples can be loaded again after removal');
// clean up
$pdo->exec('UPDATE kb_articles SET featured=0'); $pdo->exec('DELETE FROM kb_articles WHERE is_sample=1 OR title LIKE "TEST-KB-%"');
exit(report('knowledge'));
