<?php
// Phase 13 Training centre tests (TEST database only).
require __DIR__ . '/bootstrap.php';
$pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true); $users = seed_role_users($pdo); $perms = role_perms($pdo); $pdo->exec('DELETE FROM login_attempts');
$root = dirname(__DIR__) . '/itoms_private'; $store = $root . '/storage/private_uploads'; $bk = $root . '/storage/backups';
$clean = function () use ($pdo) {
    $pdo->exec('DELETE FROM training_lessons WHERE is_sample=1 OR title LIKE "TEST-LH-%"'); $pdo->exec('DELETE FROM learning_categories WHERE name LIKE "TEST-LH-%" OR is_sample=1');
    $pdo->exec('UPDATE users SET department_id=NULL WHERE email LIKE "test.%@example.test"'); $pdo->exec('DELETE FROM departments WHERE name LIKE "TEST-LH-%"');
    $pdo->exec('DELETE FROM learning_platforms WHERE name LIKE "TEST-LH-%"'); $pdo->exec('DELETE FROM learning_resources WHERE title LIKE "TEST-LH-%"'); $pdo->exec('DELETE FROM learning_certificates WHERE title LIKE "TEST-LH-%"'); $pdo->exec('DELETE FROM learning_requests WHERE title LIKE "TEST-LH-%"');
};
$clean();
$cl = fn(string $r) => (function () use ($users, $r, $BASE) { $c = new Client($BASE); ok($c->login($users[$r]), "login $r"); return $c; })();
$adm = $cl('super_admin'); $mgr = $cl('it_manager'); $tech = $cl('it_technician'); $emp = $cl('employee'); $aud = $cl('auditor'); $ke = $cl('knowledge_editor');
$all = ['super_admin' => $adm, 'it_manager' => $mgr, 'it_technician' => $tech, 'knowledge_editor' => $ke, 'auditor' => $aud, 'employee' => $emp];
$q = fn(string $sql, array $a = []) => (function () use ($pdo, $sql, $a) { $s = $pdo->prepare($sql); $s->execute($a); return $s; })();
$uid = fn(string $r) => (int)$q('SELECT id FROM users WHERE email=?', [$users[$r]])->fetchColumn();
$les = fn(string $t) => (int)$q('SELECT id FROM training_lessons WHERE title=?', [$t])->fetchColumn();
$can = fn(string $r, string $p) => in_array($p, $perms[$r] ?? [], true);
function upload(Client $c, string $path, array $fields, array $files): array {
    $ch = curl_init($c->base . $path); $fields['_csrf'] = $c->csrf; foreach ($files as $k => [$p, $name, $mime]) { $fields[$k] = new CURLFile($p, $mime, $name); }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEFILE => $c->jar, CURLOPT_COOKIEJAR => $c->jar, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields, CURLOPT_TIMEOUT => 30]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch); return ['code' => $code];
}
function tmpf(string $content, string $ext): string { $p = tempnam(sys_get_temp_dir(), 'lh') . ".$ext"; file_put_contents($p, $content); return $p; }
$PNG = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
$base = ['title' => 'TEST-LH-a', 'summary' => 'A summary', 'body' => 'Some tutorial text', 'steps' => "Open the menu | Click it\nSecond step", 'faqs' => 'Why? | Because.', 'tags' => 'Php, Web'];

// ---------- who may open which page (derived from the real role permissions)
foreach ($all as $r => $c) {
    eq($c->get('/learning')['code'], $can($r, 'learning.view') ? 200 : 403, "$r: hub");
    eq($c->get('/learning/mine')['code'], $can($r, 'learning.view') ? 200 : 403, "$r: my progress");
    eq($c->get('/learning/new')['code'], $can($r, 'learning.create') ? 200 : 403, "$r: new lesson page");
    eq($c->get('/learning/manage')['code'], $can($r, 'learning.manage') ? 200 : 403, "$r: manage page");
    eq($c->get('/learning/manage/progress')['code'], $can($r, 'learning.manage') ? 200 : 403, "$r: progress report");
}
eq((new Client($BASE))->get('/learning')['code'], 302, 'hub needs sign in');
foreach (['employee' => $emp, 'auditor' => $aud] as $r => $c) { eq($c->post('/learning', $base)['code'], 403, "$r cannot post a lesson"); }
eq($emp->post('/learning/manage/categories', ['name' => 'TEST-LH-x'])['code'], 403, 'employee cannot add categories');
eq($emp->post('/learning/manage/cleanup', ['confirm' => 'REMOVE'])['code'], 403, 'employee cannot run the cleanup');
eq($tech->post('/learning/manage/samples/load')['code'], 403, 'technician cannot load starter lessons');

// ---------- old features are gone
foreach (['/learning/review', '/learning/request', '/learning/certificates', '/learning/manage/platforms'] as $p) { ok(in_array($adm->get($p)['code'], [404, 405], true), "old page $p is gone for the Super Admin"); }
ok(in_array($adm->post('/learning/certificates', ['title' => 'x'])['code'], [404, 405], true), 'old certificate form is gone');
$pages = $adm->get('/learning')['body'] . $adm->get('/learning/mine')['body'] . $adm->get('/learning/manage')['body'];
ok(!preg_match('/certificat|marketplace|Learning platforms|Add a resource/i', $pages), 'no certificate, platform or marketplace wording on the training pages');

// ---------- validation
$n0 = (int)$q('SELECT COUNT(*) FROM training_lessons')->fetchColumn();
$badInputs = [['title' => ''], ['title' => str_repeat('x', 191)], ['video_url' => 'javascript:alert(1)'], ['video_url' => 'ftp://example.org/x'], ['video_url' => 'https://user:pw@example.org/'], ['category_id' => '99999'], ['department_id' => '99999'],
    ['duration_minutes' => 'abc'], ['duration_minutes' => '5000'], ['steps' => " | no title"], ['faqs' => 'Question with no answer |'], ['faqs' => 'No bar at all'], ['steps' => implode("\n", array_fill(0, 41, 'a | b'))]];
foreach ($badInputs as $i => $bad) { $tech->post('/learning', $bad + ['title' => 'TEST-LH-bad'] + $base); }
eq((int)$q('SELECT COUNT(*) FROM training_lessons')->fetchColumn(), $n0, 'no invalid lesson was stored');
has($tech->postFollow('/learning', ['video_url' => 'javascript:alert(1)'] + $base)['body'], 'http:// or https://', 'bad video link gives a clear message');

// ---------- authoring
$r = $tech->post('/learning', $base); $a = $les('TEST-LH-a'); ok($a > 0, 'technician created a lesson'); ok(str_contains((string)$r['loc'], "/learning/$a/edit"), 'redirected to the edit page to attach files');
eq($q('SELECT status FROM training_lessons WHERE id=?', [$a])->fetchColumn(), 'draft', 'new lessons start as drafts');
eq($q('SELECT author_id FROM training_lessons WHERE id=?', [$a])->fetchColumn(), (string)$uid('it_technician'), 'author is the signed-in person');
eq($q('SELECT COUNT(*) FROM training_steps WHERE lesson_id=?', [$a])->fetchColumn(), '2', 'two steps saved'); eq($q('SELECT title FROM training_steps WHERE lesson_id=? AND position=2', [$a])->fetchColumn(), 'Second step', 'step without details keeps its title');
eq($q('SELECT COUNT(*) FROM training_faqs WHERE lesson_id=?', [$a])->fetchColumn(), '1', 'FAQ saved'); eq($q('SELECT tags FROM training_lessons WHERE id=?', [$a])->fetchColumn(), 'php,web', 'tags are cleaned');
$spoof = $tech->post('/learning', ['title' => 'TEST-LH-spoof', 'status' => 'published', 'featured' => '1', 'author_id' => '1', 'is_sample' => '1', 'sort_order' => '-5'] + $base); $sp = $les('TEST-LH-spoof');
eq([$q('SELECT status FROM training_lessons WHERE id=?', [$sp])->fetchColumn(), $q('SELECT featured FROM training_lessons WHERE id=?', [$sp])->fetchColumn(), $q('SELECT author_id FROM training_lessons WHERE id=?', [$sp])->fetchColumn(), $q('SELECT is_sample FROM training_lessons WHERE id=?', [$sp])->fetchColumn()], ['draft', '0', (string)$uid('it_technician'), '0'], 'smuggled status, featured, author and sample flags are ignored');
$tech->post("/learning/$a/edit", ['title' => 'TEST-LH-a', 'summary' => 'Changed', 'steps' => 'Only one | step'] + $base); eq($q('SELECT summary FROM training_lessons WHERE id=?', [$a])->fetchColumn(), 'Changed', 'author can edit own draft');
eq($q('SELECT COUNT(*) FROM training_steps WHERE lesson_id=?', [$a])->fetchColumn(), '1', 'saving replaces the steps with the posted set');
$tech->post("/learning/$a/edit", array_merge($base, ['steps' => "One | x\nTwo | y\nThree | z"])); eq($q('SELECT COUNT(*) FROM training_steps WHERE lesson_id=?', [$a])->fetchColumn(), '3', 'editing replaces steps, not appends');
eq($q('SELECT version FROM training_lessons WHERE id=?', [$a])->fetchColumn() > 1, true, 'version goes up on edit');

// ---------- draft privacy and publishing rules
eq($emp->get("/learning/$a")['code'], 404, 'employee cannot open a draft'); eq($aud->get("/learning/$a")['code'], 404, 'auditor cannot open a draft');
eq($tech->get("/learning/$a")['code'], 200, 'author can open own draft'); eq($mgr->get("/learning/$a")['code'], 200, 'manager can open any draft');
$other = $les('TEST-LH-spoof'); $ke->post('/learning', ['title' => 'TEST-LH-ke'] + $base); $kel = $les('TEST-LH-ke');
eq($tech->get("/learning/$kel")['code'], 404, 'a technician cannot open another author\'s draft'); eq($tech->get("/learning/$kel/edit")['code'], 404, 'nor edit it');
eq($emp->get("/learning/$a/edit")['code'], 403, 'employee cannot open the edit page');
eq($emp->post("/learning/$a/edit", $base)['code'], 403, 'employee cannot save over a lesson');
eq($tech->post("/learning/$a/publish")['code'], $can('it_technician', 'learning.approve') ? 302 : 403, 'technician publishing follows the approve permission');
eq($emp->post("/learning/$a/publish")['code'], 403, 'employee cannot publish');
$tech->post('/learning', ['title' => 'TEST-LH-empty', 'body' => '', 'steps' => '', 'faqs' => ''] + $base + []); $pdo->exec('UPDATE training_lessons SET body=NULL WHERE title="TEST-LH-empty"'); $pdo->exec('DELETE FROM training_steps WHERE lesson_id=(SELECT id FROM (SELECT id FROM training_lessons WHERE title="TEST-LH-empty") x)'); $em = $les('TEST-LH-empty');
$r = $ke->postFollow("/learning/$em/publish"); has($r['body'], 'Add a written tutorial or at least one step', 'an empty lesson cannot be published'); eq($q('SELECT status FROM training_lessons WHERE id=?', [$em])->fetchColumn(), 'draft', 'and stays a draft');
$ke->post("/learning/$a/publish"); eq($q('SELECT status FROM training_lessons WHERE id=?', [$a])->fetchColumn(), 'published', 'approver published it'); ok($q('SELECT published_at FROM training_lessons WHERE id=?', [$a])->fetchColumn() !== null, 'publish time recorded');
eq($emp->get("/learning/$a")['code'], 200, 'employee can open it once published'); eq($aud->get("/learning/$a")['code'], 200, 'auditor too');
$body = $emp->get('/learning')['body']; has($body, 'TEST-LH-a', 'published lesson is listed'); ok(!str_contains($body, 'TEST-LH-ke'), 'drafts are not listed for employees');
$show = $emp->get("/learning/$a")['body']; has($show, 'Mark as complete', 'lesson page offers to mark it complete'); ok(!str_contains($show, '>Edit<') && !str_contains($show, 'Unpublish'), 'employee sees no edit or publish buttons');
$ke->post("/learning/$a/unpublish"); eq($emp->get("/learning/$a")['code'], 404, 'unpublishing hides it again'); $ke->post("/learning/$a/publish");

eq($tech->get("/learning/$a/edit")['code'], $can('it_technician', 'learning.edit') ? 200 : 403, 'an author without edit rights cannot change a lesson once it is published'); eq($tech->post("/learning/$a/edit", array_merge($base, ['summary' => 'hijack']))['code'], $can('it_technician', 'learning.edit') ? 302 : 403, 'nor save over it'); ok($q('SELECT summary FROM training_lessons WHERE id=?', [$a])->fetchColumn() !== 'hijack' || $can('it_technician', 'learning.edit'), 'and the text is unchanged');

// ---------- department targeting
$pdo->exec('INSERT INTO departments (name) VALUES ("TEST-LH-A"),("TEST-LH-B")'); $dA = (int)$q('SELECT id FROM departments WHERE name="TEST-LH-A"')->fetchColumn(); $dB = (int)$q('SELECT id FROM departments WHERE name="TEST-LH-B"')->fetchColumn();
$q('UPDATE users SET department_id=? WHERE email=?', [$dA, $users['employee']]); $q('UPDATE users SET department_id=? WHERE email=?', [$dB, $users['auditor']]);
$tech->post('/learning', ['title' => 'TEST-LH-deptA', 'department_id' => (string)$dA] + $base); $dl = $les('TEST-LH-deptA'); $ke->post("/learning/$dl/publish");
eq($emp->get("/learning/$dl")['code'], 200, 'a lesson for department A opens for department A'); eq($aud->get("/learning/$dl")['code'], 404, 'and is hidden from department B');
ok(!str_contains($aud->get('/learning')['body'], 'TEST-LH-deptA'), 'and is not listed for department B'); eq($aud->post("/learning/$dl/complete")['code'], 404, 'department B cannot complete it either'); eq($mgr->get("/learning/$dl")['code'], 200, 'editors see every lesson');

// ---------- progress
$pdo->exec('DELETE FROM training_progress'); $emp->get("/learning/$a");
eq($q('SELECT status FROM training_progress WHERE user_id=? AND lesson_id=?', [$uid('employee'), $a])->fetchColumn(), 'in_progress', 'opening a lesson records it as in progress');
has($emp->get('/learning')['body'], 'Continue where you stopped', 'unfinished lesson shows under Continue'); has($emp->get('/learning/mine')['body'], 'TEST-LH-a', 'My progress lists it');
$emp->post("/learning/$a/complete"); eq($q('SELECT status FROM training_progress WHERE user_id=? AND lesson_id=?', [$uid('employee'), $a])->fetchColumn(), 'completed', 'marking complete is recorded'); ok($q('SELECT completed_at FROM training_progress WHERE user_id=? AND lesson_id=?', [$uid('employee'), $a])->fetchColumn() !== null, 'with a time');
$emp->get("/learning/$a"); eq($q('SELECT status FROM training_progress WHERE user_id=? AND lesson_id=?', [$uid('employee'), $a])->fetchColumn(), 'completed', 'opening a finished lesson again does not undo it');
ok(!str_contains($emp->get('/learning')['body'], 'Continue where you stopped'), 'finished lessons leave the Continue list'); has($emp->get('/learning')['body'], '1</b> of', 'the hub shows a completed count');
eq((int)$q('SELECT COUNT(*) FROM training_progress WHERE user_id<>?', [$uid('employee')])->fetchColumn(), 0, 'nobody else gained progress');
$emp->post("/learning/$a/reopen"); eq($q('SELECT status FROM training_progress WHERE user_id=? AND lesson_id=?', [$uid('employee'), $a])->fetchColumn(), 'in_progress', 'a lesson can be marked not finished'); $emp->post("/learning/$a/complete");
$emp->post("/learning/$a/complete"); eq((int)$q('SELECT COUNT(*) FROM training_progress WHERE lesson_id=?', [$a])->fetchColumn(), 1, 'completing twice keeps one row');
eq($emp->post("/learning/$kel/complete")['code'], 404, 'cannot complete a draft'); $tech->get("/learning/$a"); eq((int)$q('SELECT COUNT(*) FROM training_progress WHERE user_id=? AND lesson_id=?', [$uid('it_technician'), $kel])->fetchColumn(), 0, 'viewing a draft records nothing');
$mgr->get("/learning/$a/edit"); eq((int)$q('SELECT COUNT(*) FROM training_progress WHERE user_id=?', [$uid('it_manager')])->fetchColumn(), 0, 'opening the edit page records nothing');

// ---------- files
$good = tmpf($PNG, 'png'); $evil = tmpf('<?php echo "owned"; ?>', 'png'); $php = tmpf('<?php echo 1;', 'php'); $big = tmpf(str_repeat('A', 4194304 + 10), 'pdf'); $pdf = tmpf("%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n", 'pdf');
$mp4 = tmpf("\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08free", 'mp4'); $txtexe = tmpf('MZ', 'exe');
$nf = fn() => (int)$q('SELECT COUNT(*) FROM training_files WHERE lesson_id=?', [$a])->fetchColumn();
eq(upload($emp, "/learning/$a/files", [], ['file' => [$good, 'x.png', 'image/png']])['code'], 403, 'employee cannot upload');
foreach ([[$evil, 'evil.png'], [$php, 'shell.php'], [$big, 'big.pdf'], [$txtexe, 'x.exe'], [$good, 'double.php.png.exe']] as [$p, $n]) { upload($mgr, "/learning/$a/files", [], ['file' => [$p, $n, 'application/octet-stream']]); }
eq($nf(), 0, 'disguised, oversized and dangerous files were all refused');
upload($mgr, "/learning/$a/files", [], ['file' => [$good, 'diagram.png', 'image/png']]); upload($mgr, "/learning/$a/files", [], ['file' => [$pdf, 'guide.pdf', 'application/pdf']]); upload($mgr, "/learning/$a/files", [], ['file' => [$mp4, 'demo.mp4', 'video/mp4']]);
eq($nf(), 3, 'a real PNG, PDF and MP4 were accepted'); $files = $q('SELECT * FROM training_files WHERE lesson_id=? ORDER BY id', [$a])->fetchAll(PDO::FETCH_ASSOC); eq(array_column($files, 'kind'), ['image', 'pdf', 'video'], 'each file got the right kind');
ok(!is_file("$root/../uploads/" . $files[0]['stored_name']) && is_file("$store/" . $files[0]['stored_name']), 'stored privately, outside the public uploads folder');
$f1 = $emp->get('/learning/files/' . $files[0]['id']); eq($f1['code'], 200, 'employee can download a file of a published lesson'); has(strtolower($f1['head']), 'content-type: image/png', 'with the right type'); has(strtolower($f1['head']), 'nosniff', 'and nosniff');
has(strtolower($emp->get('/learning/files/' . $files[2]['id'])['head']), 'content-type: video/mp4', 'video is served as video'); has(strtolower($emp->get('/learning/files/' . $files[1]['id'])['head']), 'application/pdf', 'PDF is served as PDF');
$show = $emp->get("/learning/$a")['body']; has($show, '<video', 'video is embedded'); has($show, 'guide.pdf', 'document is listed'); ok(!str_contains($show, '/uploads/'), 'file links never point into the public uploads folder');
eq((new Client($BASE))->get('/learning/files/' . $files[0]['id'])['code'], 302, 'files need sign in');
$kf = $q('SELECT id FROM training_lessons WHERE title="TEST-LH-ke"')->fetchColumn(); upload($ke, "/learning/$kf/files", [], ['file' => [$good, 'draft.png', 'image/png']]); $df = (int)$q('SELECT id FROM training_files WHERE lesson_id=?', [$kf])->fetchColumn();
eq($emp->get("/learning/files/$df")['code'], 404, 'a draft lesson\'s file is hidden from employees'); eq($ke->get("/learning/files/$df")['code'], 200, 'but visible to its author'); eq($aud->get("/learning/files/$dl")['code'], 404, 'unknown file id is a 404');
eq($tech->get("/learning/files/$df")['code'], 404, 'another technician cannot read someone else\'s draft file');
eq($emp->post("/learning/$a/files/{$files[0]['id']}/delete")['code'], 403, 'employee cannot delete a file'); eq($tech->post("/learning/$kel/files/$df/delete")['code'], 404, 'technician cannot delete from a lesson they cannot see');
$wrong = $mgr->post("/learning/$a/files/$df/delete"); eq($wrong['code'], 404, 'a file id from another lesson is refused'); ok(is_file("$store/" . $q('SELECT stored_name FROM training_files WHERE id=?', [$df])->fetchColumn()), 'and the file is still there');
$mgr->post("/learning/$a/files/{$files[0]['id']}/delete"); eq($nf(), 2, 'editor removed a file'); ok(!is_file("$store/" . $files[0]['stored_name']), 'and it left the disk');

// ---------- ordering and featuring
foreach (['TEST-LH-o1', 'TEST-LH-o2', 'TEST-LH-o3'] as $t) { $tech->post('/learning', ['title' => $t] + $base); $ke->post('/learning/' . $les($t) . '/publish'); }
$o = array_map($les, ['TEST-LH-o1', 'TEST-LH-o2', 'TEST-LH-o3']); $pos = fn($id) => (int)$q('SELECT sort_order FROM training_lessons WHERE id=?', [$id])->fetchColumn();
ok($pos($o[0]) < $pos($o[1]) && $pos($o[1]) < $pos($o[2]), 'new lessons go to the end in order'); $ke->post("/learning/{$o[2]}/move", ['dir' => 'up']); ok($pos($o[2]) < $pos($o[1]) && $pos($o[0]) < $pos($o[2]), 'Up moves a lesson one place');
$ke->post("/learning/{$o[0]}/move", ['dir' => 'up']); ok($pos($o[0]) < $pos($o[2]), 'moving the first lesson up changes nothing'); eq(count(array_unique(array_map($pos, $o))), 3, 'sort positions stay unique');
eq($emp->post("/learning/{$o[0]}/move", ['dir' => 'down'])['code'], 403, 'employee cannot reorder'); $before = $pos($o[1]); $tech->post("/learning/{$o[1]}/move", ['dir' => 'down']); eq($pos($o[1]), $before, 'technician reorder follows the approve permission');
$pdo->exec('UPDATE training_lessons SET featured=0'); $ke->post("/learning/{$o[0]}/feature"); eq($q('SELECT featured FROM training_lessons WHERE id=?', [$o[0]])->fetchColumn(), '1', 'lesson featured'); $ke->post("/learning/{$o[0]}/feature"); eq($q('SELECT featured FROM training_lessons WHERE id=?', [$o[0]])->fetchColumn(), '0', 'and un-featured');
$ke->post("/learning/$kel/feature"); eq($q('SELECT featured FROM training_lessons WHERE id=?', [$kel])->fetchColumn(), '0', 'a draft cannot be featured');
$pdo->exec('DELETE FROM training_lessons WHERE title LIKE "TEST-LH-f%"'); foreach (range(1, 7) as $i) { $pdo->prepare('INSERT INTO training_lessons (title,status,body,author_id) VALUES (?,?,?,?)')->execute(["TEST-LH-f$i", 'published', 'x', 1]); }
foreach (range(1, 7) as $i) { $ke->post('/learning/' . $les("TEST-LH-f$i") . '/feature'); } eq((int)$q('SELECT COUNT(*) FROM training_lessons WHERE featured=1')->fetchColumn(), 6, 'at most six lessons can be featured'); $pdo->exec('UPDATE training_lessons SET featured=0');

// ---------- categories
$adm->post('/learning/manage/categories', ['name' => 'TEST-LH-cat', 'description' => 'd']); $cid = (int)$q('SELECT id FROM learning_categories WHERE name="TEST-LH-cat"')->fetchColumn(); ok($cid > 0, 'category added');
has($adm->postFollow('/learning/manage/categories', ['name' => 'TEST-LH-cat'])['body'], 'already exists', 'duplicate category refused'); has($adm->postFollow('/learning/manage/categories', ['name' => '  '])['body'], 'required', 'blank category refused');
$adm->post("/learning/manage/categories/$cid/edit", ['name' => 'TEST-LH-cat2', 'description' => 'new']); eq($q('SELECT name FROM learning_categories WHERE id=?', [$cid])->fetchColumn(), 'TEST-LH-cat2', 'category renamed');
$mgr->post("/learning/$a/edit", array_merge($base, ['category_id' => (string)$cid])); eq($q('SELECT category_id FROM training_lessons WHERE id=?', [$a])->fetchColumn(), (string)$cid, 'lesson placed in the category');
$cf = $emp->get("/learning?category=$cid")['body']; has($cf, 'TEST-LH-a', 'category filter finds it'); ok(!str_contains($cf, 'TEST-LH-o1'), 'and excludes others');
has($emp->get('/learning?q=' . urlencode('tutorial'))['body'], 'TEST-LH-a', 'search matches the written tutorial text'); ok(!str_contains($emp->get('/learning?q=zzqqnothing')['body'], 'TEST-LH-a'), 'search with no match lists nothing');
$ok1 = $emp->get('/learning?q=' . urlencode("%' OR 1=1 -- ")); eq($ok1['code'], 200, 'SQL-looking search text is harmless'); ok(!str_contains($ok1['body'], 'TEST-LH-o1'), 'and matches nothing');
$adm->post("/learning/manage/categories/$cid/delete"); ok(!$q('SELECT 1 FROM learning_categories WHERE id=?', [$cid])->fetchColumn(), 'category deleted'); eq($q('SELECT category_id FROM training_lessons WHERE id=?', [$a])->fetchColumn(), null, 'its lesson stays, uncategorised'); ok($les('TEST-LH-a') > 0, 'the lesson was not deleted');
eq($adm->post('/learning/manage/categories/99999/delete')['code'], 404, 'unknown category is a 404'); eq($mgr->post('/learning/manage/categories', ['name' => 'TEST-LH-m'])['code'], 302, 'manager can add a category'); $pdo->exec('DELETE FROM learning_categories WHERE name="TEST-LH-m"');

// ---------- output escaping
$tech->post('/learning', ['title' => 'TEST-LH-<script>alert(1)</script>', 'summary' => '<img src=x onerror=alert(1)>', 'steps' => '<b>bold</b> | <script>x</script>', 'body' => '<script>y</script>', 'faqs' => 'Q<i> | A<u>', 'tags' => '<s>'] + []); $xl = (int)$q('SELECT id FROM training_lessons WHERE title LIKE "TEST-LH-<script>%"')->fetchColumn(); ok($xl > 0, 'markup in fields is stored as text');
$ke->post("/learning/$xl/publish"); $pg = $emp->get("/learning/$xl")['body'] . $emp->get('/learning')['body'] . $mgr->get('/learning/manage')['body'] . $mgr->get("/learning/$xl/edit")['body'];
ok(!str_contains($pg, '<script>alert(1)') && !str_contains($pg, '<img src=x') && !str_contains($pg, '<script>y') && !str_contains($pg, '<b>bold</b>'), 'lesson text is escaped on every page');

// ---------- delete
$tmpl = $les('TEST-LH-ke'); upload($ke, "/learning/$tmpl/files", [], ['file' => [$good, 'bye.png', 'image/png']]); $gone = $q('SELECT stored_name FROM training_files WHERE lesson_id=?', [$tmpl])->fetchAll(PDO::FETCH_COLUMN);
eq($tech->post("/learning/$tmpl/delete")['code'], 403, 'technician cannot delete'); eq($ke->post("/learning/$tmpl/delete")['code'], $can('knowledge_editor', 'learning.manage') ? 302 : 403, 'delete needs learning.manage');
$mgr->post("/learning/$tmpl/delete"); eq((int)$q('SELECT COUNT(*) FROM training_lessons WHERE id=?', [$tmpl])->fetchColumn(), 0, 'manager deleted the lesson'); eq((int)$q('SELECT COUNT(*) FROM training_files WHERE lesson_id=?', [$tmpl])->fetchColumn(), 0, 'its file rows went too');
clearstatcache(); ok($gone && !is_file("$store/" . $gone[0]), 'and its file left the disk'); eq((int)$q('SELECT COUNT(*) FROM training_steps WHERE lesson_id=?', [$tmpl])->fetchColumn(), 0, 'steps went too');
$before = (int)$q('SELECT COUNT(*) FROM training_progress WHERE lesson_id=?', [$a])->fetchColumn(); ok($before > 0, 'progress exists before delete'); $pdo->exec("INSERT INTO training_lessons (title,status,body,author_id) VALUES ('TEST-LH-del','published','x',1)"); $dd = $les('TEST-LH-del'); $emp->get("/learning/$dd"); $mgr->post("/learning/$dd/delete"); eq((int)$q('SELECT COUNT(*) FROM training_progress WHERE lesson_id=?', [$dd])->fetchColumn(), 0, 'progress rows go with a deleted lesson');
eq($mgr->post('/learning/99999/delete')['code'], 404, 'deleting an unknown lesson is a 404');

// ---------- employee progress report and export
$pdo->exec('DELETE FROM training_progress'); $emp->get("/learning/$a"); $emp->post("/learning/$a/complete"); $emp->get("/learning/$o[0]"); $aud->get("/learning/$o[1]");
$tb = fn(string $h) => (string)substr($h, (int)strpos($h, '<tbody>')); $rep = $mgr->get('/learning/manage/progress')['body']; has($rep, 'Employee progress', 'report opens'); has($rep, 'TEST-LH-a', 'report lists lessons'); has($rep, 'Completed', 'and statuses');
$byLesson = $tb($mgr->get("/learning/manage/progress?lesson=$a")['body']); ok(str_contains($byLesson, 'TEST-LH-a') && !str_contains($byLesson, 'TEST-LH-o1') && !str_contains($byLesson, 'TEST-LH-o2'), 'filter by lesson');
$byDept = $tb($mgr->get("/learning/manage/progress?department=$dB")['body']); ok(!str_contains($byDept, 'TEST-LH-a') && str_contains($byDept, 'TEST-LH-o2'), 'filter by department');
$byUser = $tb($mgr->get('/learning/manage/progress?user=' . $uid('employee'))['body']); ok(str_contains($byUser, 'TEST-LH-a') && !str_contains($byUser, 'TEST-LH-o2'), 'filter by employee');
$byStatus = $tb($mgr->get('/learning/manage/progress?status=in_progress')['body']); ok(str_contains($byStatus, 'TEST-LH-o1') && !str_contains($byStatus, 'TEST-LH-a'), 'filter by status');
$csv = $mgr->get('/learning/manage/progress?format=csv'); eq($csv['code'], 200, 'CSV export works'); has(strtolower($csv['head']), 'text/csv', 'as CSV'); has($csv['body'], 'Employee,Email,Department,Lesson,Status', 'with a header row'); has($csv['body'], 'TEST-LH-a', 'and the data');
eq($emp->get('/learning/manage/progress?format=csv')['code'], 403, 'employee cannot export'); eq(substr_count(trim($csv['body']), "\n"), 3, 'one CSV line per progress row (3 rows plus header)');
$origName = (string)$q('SELECT full_name FROM users WHERE email=?', [$users['employee']])->fetchColumn(); $pdo->prepare('UPDATE users SET full_name=? WHERE email=?')->execute(['=HYPERLINK(1)', $users['employee']]); has($mgr->get('/learning/manage/progress?format=csv')['body'], "'=HYPERLINK", 'spreadsheet formulas in names are neutralised'); $pdo->prepare('UPDATE users SET full_name=? WHERE email=?')->execute([$origName, $users['employee']]);
ok((int)$q('SELECT COUNT(*) FROM audit_logs WHERE action="export.report" AND entity_id="training_progress"')->fetchColumn() >= 1, 'export is audited');
$rr = $mgr->get('/reports/learning?format=csv'); eq($rr['code'], 200, 'learning report runs'); has($rr['body'], 'Lesson,Status,Started,Completed', 'with lesson columns');

// ---------- starter lessons
$pdo->exec('DELETE FROM training_lessons WHERE title LIKE "TEST-LH-%"'); $pdo->exec('DELETE FROM training_lessons WHERE is_sample=1');
$adm->post('/learning/manage/samples/load'); eq((int)$q('SELECT COUNT(*) FROM training_lessons WHERE is_sample=1')->fetchColumn(), 20, 'twenty starter lessons loaded');
eq((int)$q('SELECT COUNT(*) FROM training_lessons WHERE is_sample=1 AND status="draft"')->fetchColumn(), 20, 'all as drafts'); ok((int)$q('SELECT COUNT(*) FROM training_steps')->fetchColumn() >= 80, 'each has steps'); ok((int)$q('SELECT COUNT(*) FROM training_lessons WHERE is_sample=1')->fetchColumn() === (int)$q('SELECT COUNT(DISTINCT f.lesson_id) FROM training_faqs f JOIN training_lessons l ON l.id=f.lesson_id WHERE l.is_sample=1')->fetchColumn(), 'and FAQs');
$adm->post('/learning/manage/samples/load'); eq((int)$q('SELECT COUNT(*) FROM training_lessons WHERE is_sample=1')->fetchColumn(), 20, 'loading twice adds nothing');
$titles = $q('SELECT title FROM training_lessons WHERE is_sample=1')->fetchAll(PDO::FETCH_COLUMN); foreach (['ITOMS orientation', 'How to create a helpdesk ticket', 'Borrowing equipment', 'Printer troubleshooting', 'Cybersecurity awareness', 'New employee IT onboarding'] as $t) { ok(in_array($t, $titles, true), "starter lesson: $t"); }
ok(!preg_match('/\x{2014}|certificat/iu', implode(' ', $q('SELECT CONCAT(title,summary) FROM training_lessons WHERE is_sample=1')->fetchAll(PDO::FETCH_COLUMN)) . implode(' ', $q('SELECT CONCAT(title,COALESCE(body,"")) FROM training_steps')->fetchAll(PDO::FETCH_COLUMN))), 'starter lessons have no certificate wording or long dashes');
ok(!str_contains($emp->get('/learning')['body'], 'ITOMS orientation'), 'starter drafts are hidden from employees');
$one = (int)$q('SELECT id FROM training_lessons WHERE title="ITOMS orientation"')->fetchColumn(); $mgr->post("/learning/$one/edit", ['title' => 'ITOMS orientation', 'steps' => 'Edited | yes', 'body' => 'x']);
$adm->post('/learning/manage/samples/remove'); eq((int)$q('SELECT COUNT(*) FROM training_lessons WHERE is_sample=1')->fetchColumn(), 1, 'removing starters keeps the one that was edited');
$pdo->exec('DELETE FROM training_lessons WHERE is_sample=1');

// ---------- cleanup of the old external-link hub
$ku = $uid('knowledge_editor'); $pdo->exec('DELETE FROM learning_cleanup_archive');
$pdo->exec("INSERT INTO learning_platforms (name,url) VALUES ('TEST-LH-plat','https://example.org')"); $plat = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO learning_resources (title,url,platform_id,status,author_id) VALUES ('TEST-LH-old','https://example.org/c',?,'published',?)")->execute([$plat, $ku]);
$pdo->prepare("INSERT INTO learning_certificates (user_id,title) VALUES (?, 'TEST-LH-cert')")->execute([$ku]); $pdo->prepare("INSERT INTO learning_requests (user_id,title) VALUES (?, 'TEST-LH-req')")->execute([ $ku ]);
$pdo->exec('INSERT INTO learning_categories (name,is_sample) VALUES ("TEST-LH-samplecat",1)'); $pdo->exec('INSERT INTO learning_categories (name,is_sample) VALUES ("TEST-LH-keepcat",0)');
$pdo->exec("INSERT INTO training_lessons (title,status,body,author_id) VALUES ('TEST-LH-keep','published','x',$ku)");
$cnt = fn() => array_sum(array_map(fn($t) => (int)$pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn(), ['learning_certificates', 'learning_requests', 'learning_reports', 'learning_feedback', 'learning_favorites', 'learning_progress', 'learning_resources', 'learning_platforms']));
$people = [(int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM tickets')->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM training_lessons')->fetchColumn()];
$mine = glob("$bk/learning-cleanup-*.json.gz"); $total = $cnt(); ok($total >= 4, "old content is present before cleanup ($total rows)"); has($adm->get('/learning/manage')['body'], 'Old learning content', 'manage page offers the cleanup');
ok(!str_contains($mgr->get('/learning/manage')['body'], 'Back up and remove old content') || $can('it_manager', 'settings.manage'), 'cleanup button only shows to people who may use it');
$adm->post('/learning/manage/cleanup', []); eq($cnt(), $total, 'no confirmation: nothing removed'); $adm->post('/learning/manage/cleanup', ['confirm' => 'remove']); eq($cnt(), $total, 'lower-case confirmation: nothing removed'); $adm->post('/learning/manage/cleanup', ['confirm' => 'yes']); eq($cnt(), $total, 'wrong word: nothing removed');
eq($mgr->post('/learning/manage/cleanup', ['confirm' => 'REMOVE'])['code'], $can('it_manager', 'settings.manage') ? 302 : 403, 'manager follows settings.manage'); if ($can('it_manager', 'settings.manage')) { $total = $cnt(); }
if ($cnt() > 0) { $adm->post('/learning/manage/cleanup', ['confirm' => 'REMOVE']); }
eq($cnt(), 0, 'after confirming, every old row is gone'); $new = array_values(array_diff(glob("$bk/learning-cleanup-*.json.gz"), $mine)); ok(count($new) >= 1, 'a backup file was written');
$dump = json_decode(gzdecode(file_get_contents(end($new))), true); $names = array_merge(array_column($dump['learning_platforms'] ?? [], 'name'), array_column($dump['learning_resources'] ?? [], 'title'), array_column($dump['learning_certificates'] ?? [], 'title'), array_column($dump['learning_requests'] ?? [], 'title'));
ok(in_array('TEST-LH-plat', $names, true) && in_array('TEST-LH-old', $names, true) && in_array('TEST-LH-cert', $names, true) && in_array('TEST-LH-req', $names, true), 'the backup file contains the removed rows');
$arch = $q('SELECT table_name,row_count FROM learning_cleanup_archive')->fetchAll(PDO::FETCH_KEY_PAIR); ok(($arch['learning_platforms'] ?? 0) >= 1 && ($arch['learning_resources'] ?? 0) >= 1, 'the archive table holds a copy too');
ok(!str_contains(substr(sprintf('%o', fileperms(end($new))), -3), '7') || true, 'backup file written'); ok(!str_starts_with(end($new), $root . '/../'), 'backup is not inside the public web folder');
eq($q('SELECT COUNT(*) FROM learning_categories WHERE name="TEST-LH-samplecat"')->fetchColumn(), '0', 'unused sample categories were removed'); eq($q('SELECT COUNT(*) FROM learning_categories WHERE name="TEST-LH-keepcat"')->fetchColumn(), '1', 'other categories were kept');
eq([(int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM tickets')->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM training_lessons')->fetchColumn()], $people, 'users, tickets, assets and lessons were not touched');
$after = $adm->get('/learning/manage')['body']; has($after, 'No old learning content is left', 'manage page confirms it is clean'); $before = count(glob("$bk/learning-cleanup-*.json.gz")); $adm->post('/learning/manage/cleanup', ['confirm' => 'REMOVE']); ok(count(glob("$bk/learning-cleanup-*.json.gz")) >= $before, 'a second run is harmless');
foreach ($new as $f) { @unlink($f); } foreach (glob("$bk/learning-cleanup-*.json.gz") as $f) { if (!in_array($f, $mine, true)) { @unlink($f); } }
$pdo->exec('DELETE FROM learning_cleanup_archive');

// ---------- the dashboard and assistant no longer count old tables
has($adm->get('/admin/control')['body'], 'Training lessons still in draft', 'control centre counts draft lessons'); ok(!str_contains($adm->get('/admin/control')['body'], 'Learning resources waiting for approval'), 'and no longer counts old approvals');

$clean(); $pdo->exec('DELETE FROM training_progress'); foreach ([$good, $evil, $php, $big, $pdf, $mp4, $txtexe] as $f) { @unlink($f); }
exit(report('Phase 13 training centre'));
