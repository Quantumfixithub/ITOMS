<?php
// Baseline crawl: every GET route x every role. Detects 5xx (broken routes / SQL errors) and permission mismatches.
// Writes tests/output/route_role_matrix.md for the audit documents.
require __DIR__ . '/bootstrap.php';
$users = seed_role_users($pdo); $perms = role_perms($pdo);
$routes = require dirname(__DIR__) . '/itoms_private/routes/web.php';
// --- minimal fixtures in the TEST database so {id} routes have something to open ---
$cat = (int)$pdo->query('SELECT id FROM asset_categories WHERE name="Laptops"')->fetchColumn(); $uid1 = (int)$pdo->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
$pdo->exec("DELETE FROM loan_requests WHERE reason='Crawl loan'"); $pdo->exec("DELETE FROM assets WHERE serial_number='CRAWL-1'"); /* loan_items cascade */ $pdo->prepare('INSERT INTO assets (asset_tag,name,category_id,serial_number,status) VALUES (?,?,?,?,?)')->execute(['CRAWL-TMP', 'Crawl laptop', $cat, 'CRAWL-1', 'available']); $aid = (int)$pdo->lastInsertId(); $pdo->exec("UPDATE assets SET asset_tag='ITOMS-AST-" . str_pad((string)$aid, 6, '0', STR_PAD_LEFT) . "' WHERE id=$aid");
$pdo->exec("DELETE FROM kb_articles WHERE slug='crawl-article'"); $pdo->prepare('INSERT INTO kb_articles (title,slug,visibility,status,author_id,solution) VALUES (?,?,?,?,?,?)')->execute(['Crawl article', 'crawl-article', 'everyone', 'published', $uid1, 'Do the thing.']); $kid = (int)$pdo->lastInsertId();
$tid = (int)($pdo->query('SELECT id FROM tickets ORDER BY id DESC LIMIT 1')->fetchColumn() ?: 0);
$emp = new Client($BASE); $emp->login($users['employee']); $emp->get('/loans/new'); $emp->post('/loans', ['reason' => 'Crawl loan', 'needed_from' => gmdate('Y-m-d'), 'expected_return' => gmdate('Y-m-d', time() + 86400 * 3), 'asset_ids' => [$aid]]);
$lid = (int)($pdo->query('SELECT id FROM loan_requests ORDER BY id DESC LIMIT 1')->fetchColumn() ?: 0); $sid = (int)($pdo->query('SELECT id FROM monitored_services ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
preg_match_all("/^\s+'(\w+)' => \['/m", file_get_contents(dirname(__DIR__) . '/itoms_private/app/Controllers/ReportController.php'), $rm); $reports = $rm[1];
/* fixtures for the lifecycle pages (removed and recreated on every run) */
$pdo->exec("DELETE FROM asset_audits WHERE name='CRAWL-audit'"); $pdo->exec("DELETE FROM software_licences WHERE name='CRAWL-licence'");
$pdo->exec("INSERT INTO asset_audits (name) VALUES ('CRAWL-audit')"); $auid = (int)$pdo->lastInsertId(); $pdo->exec("INSERT INTO asset_audit_items (audit_id, asset_id) VALUES ($auid, $aid)");
$pdo->exec("INSERT INTO software_licences (name, seats_total) VALUES ('CRAWL-licence', 3)"); $licid = (int)$pdo->lastInsertId();
$sf = $root . '/storage/private_uploads'; @mkdir($sf, 0775, true); file_put_contents("$sf/crawlfixture.dat", 'crawl'); $pdo->exec("DELETE FROM asset_documents WHERE stored_name='crawlfixture.dat'");
$pdo->exec("INSERT INTO asset_documents (asset_id,title,kind,original_name,stored_name,mime_type,size_bytes) VALUES ($aid,'Crawl doc','other','crawl.txt','crawlfixture.dat','text/plain',5)"); $docid = (int)$pdo->lastInsertId();
file_put_contents("$sf/crawlkb.dat", 'crawl'); $pdo->exec("DELETE FROM kb_attachments WHERE stored_name='crawlkb.dat'");
$pdo->exec("INSERT INTO kb_attachments (article_id,original_name,stored_name,mime_type,size_bytes) VALUES ($kid,'crawl.txt','crawlkb.dat','text/plain',5)"); $kbaid = (int)$pdo->lastInsertId();
$pdo->exec("DELETE FROM training_lessons WHERE title='CRAWL-learning'"); $pdo->exec("INSERT INTO training_lessons (title,body,status,author_id) VALUES ('CRAWL-learning','crawl body','published',$uid1)"); $lrid = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO training_files (lesson_id,kind,original_name,stored_name,mime_type,size_bytes) VALUES ($lrid,'pdf','crawl.txt','crawlfixture.dat','text/plain',5)"); $lfid = (int)$pdo->lastInsertId();
$pdo->exec("DELETE FROM problems WHERE title='CRAWL-problem'"); $pdo->exec("INSERT INTO problems (reference,title,created_by) VALUES ('PRB-CRAWL','CRAWL-problem',$uid1)"); $prid = (int)$pdo->lastInsertId();
$pdo->exec("DELETE FROM changes WHERE title='CRAWL-change'"); $pdo->exec("INSERT INTO changes (reference,title,requester_id) VALUES ('CHG-CRAWL','CRAWL-change',$uid1)"); $chid = (int)$pdo->lastInsertId();
$ciid = (int)$pdo->query('SELECT id FROM catalogue_items ORDER BY id LIMIT 1')->fetchColumn(); $tpid = (int)$pdo->query('SELECT id FROM checklist_templates ORDER BY id LIMIT 1')->fetchColumn();
$pdo->exec("DELETE FROM checklist_runs WHERE person_name='CRAWL-run'"); $pdo->exec("INSERT INTO checklist_runs (kind,template_name,person_name) VALUES ('onboarding','Crawl','CRAWL-run')"); $runid = (int)$pdo->lastInsertId();
$pdo->exec("DELETE FROM workflows WHERE name='CRAWL fixture'"); $pdo->exec("INSERT INTO workflows (name,trigger_type,actions,enabled) VALUES ('CRAWL fixture','ticket_created','[{\"type\":\"notify_permission\",\"perm\":\"tickets.assign\",\"message\":\"x\"}]',0)"); $wfid = (int)$pdo->lastInsertId();
$resolve = function (string $path) use ($wfid, $prid, $chid, $ciid, $tpid, $runid, $lrid, $lfid, $aid, $kid, $tid, $lid, $sid, $uid1, $auid, $licid, $docid, $kbaid) {
    if (str_starts_with($path, '/problems/')) { return str_replace('{id}', (string)$prid, $path); } if (str_starts_with($path, '/changes/')) { return str_replace('{id}', (string)$chid, $path); }
    if (str_starts_with($path, '/catalogue/') || str_starts_with($path, '/admin/catalogue/')) { return str_replace('{id}', (string)$ciid, $path); }
    if (str_starts_with($path, '/onboarding/templates/')) { return str_replace('{id}', (string)$tpid, $path); } if (str_starts_with($path, '/onboarding/')) { return str_replace('{id}', (string)$runid, $path); }
    if (str_starts_with($path, '/admin/workflows/{id}')) { return str_replace('{id}', (string)$wfid, $path); }
    if (str_starts_with($path, '/learning/files/')) { return str_replace('{id}', (string)$lfid, $path); }
    if (str_starts_with($path, '/learning/') && str_contains($path, '{id}')) { return str_replace('{id}', (string)$lrid, $path); }
    if (str_starts_with($path, '/knowledge/attachments/')) { return str_replace('{id}', (string)$kbaid, $path); }
    if (str_starts_with($path, '/assets/audits/')) { return str_replace('{id}', (string)$auid, $path); } if (str_starts_with($path, '/assets/documents/')) { return str_replace('{id}', (string)$docid, $path); } if (str_starts_with($path, '/licences/')) { return str_replace('{id}', (string)$licid, $path); }
    if (str_starts_with($path, '/assets/')) { return str_replace('{id}', (string)$aid, $path); } if (str_starts_with($path, '/knowledge/')) { return str_replace('{id}', (string)$kid, $path); }
    if (str_starts_with($path, '/tickets/')) { return str_replace('{id}', (string)$tid, $path); } if (str_starts_with($path, '/loans/')) { return str_replace('{id}', (string)$lid, $path); }
    if (str_starts_with($path, '/monitoring/')) { return str_replace('{id}', (string)$sid, $path); } if (str_starts_with($path, '/users/')) { return str_replace('{id}', (string)$uid1, $path); }
    return str_replace('{id}', '1', $path);
};
$skip = ['/login', '/forgot', '/logout', '/attachments/{id}', '/admin/backups/{id}/download', '/reset'];
$getRoutes = array_values(array_filter($routes, fn($r) => $r[0] === 'GET' && !in_array($r[1], $skip, true) && !str_starts_with($r[1], '/api/')));
$cl = []; foreach ($users as $slug => $email) { $cl[$slug] = new Client($BASE); ok($cl[$slug]->login($email), "crawl login $slug"); }
$matrix = []; $roles = array_keys($users);
foreach ($getRoutes as [$m, $path, $handler, $perm]) {
    $paths = $path === '/reports/{name}' ? array_map(fn($n) => "/reports/$n", $reports) : [$resolve($path)];
    foreach ($paths as $p) {
        $needs = $path === '/reports/{name}' ? (in_array($p, ['/reports/activity', '/reports/security', '/reports/admin_actions'], true) ? 'audit.view' : 'reports.view') : $perm;
        foreach ($roles as $slug) {
            $r = $cl[$slug]->get($p); $code = $r['code']; $want = ($needs === null || in_array($needs, $perms[$slug] ?? [], true)) ? 200 : 403;
            $ok = [$want];
            if ($path === '/loans' || $path === '/loans/{id}') { $want = (in_array('loans.request', $perms[$slug]) || in_array('loans.view_all', $perms[$slug])) ? 200 : 403; $ok = $path === '/loans' ? [$want] : [$want, 404]; } // record pages are owner-scoped: 404, not 403, so ids cannot be probed
            if ($path === '/loans/{id}/receipt') { $ok = [200, 302, 404, 403]; }                          // redirects when there is nothing to receipt yet
            if ($path === '/tickets/{id}' || $path === '/tickets/{id}/print') { $ok = [200, 404]; }                                          // requester-only for roles without tickets.view_all
            if ($path === '/assistant/conversations/{id}') { $ok = [200, 404]; }                                                  // owner-only: a person sees only their own conversations
            if ($path === '/changes/{id}/edit') { $ok = [200, 403]; }                                     // requester, owner or change manager only
            if ($path === '/learning/{id}/edit') { $ok = [200, 403]; }                                    // authors and editors only
            if ($path === '/knowledge/{id}/edit') { $ok = [200, 403]; }                                   // authors and publishers only
            if ($path === '/knowledge/{id}' || $path === '/knowledge/attachments/{id}') { $ok = [200, 404]; }
            $matrix[$p][$slug] = $code;
            ok($code < 500, "no server error: $slug GET $p", "HTTP $code"); ok(in_array($code, $ok, true) && ($code !== 403 || $want === 403 || in_array(403, $ok, true)), "$slug GET $p expected " . implode('/', $ok), "got $code");
        }
    }
}
@mkdir(__DIR__ . '/output'); $md = "| Route | " . implode(' | ', $roles) . " |\n|---|" . str_repeat('---|', count($roles)) . "\n"; foreach ($matrix as $p => $row) { $md .= "| `$p` | " . implode(' | ', array_map(fn($s) => $row[$s], $roles)) . " |\n"; }
file_put_contents(__DIR__ . '/output/route_role_matrix.md', $md); echo count($matrix) . " routes x " . count($roles) . " roles crawled\n";
exit(report('route x role crawl'));
