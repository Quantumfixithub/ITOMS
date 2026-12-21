<?php
// Back arrow on inner pages (TEST database only).
require __DIR__ . '/bootstrap.php';
$users = seed_role_users($pdo); $pdo->exec('DELETE FROM login_attempts');
$adm = new Client($BASE); ok($adm->login($users['super_admin']), 'login admin'); $emp = new Client($BASE); ok($emp->login($users['employee']), 'login employee');
$link = function (string $html) { return preg_match('#<a class="backlink" href="([^"]*)" aria-label="([^"]*)">#', $html, $m) ? [html_entity_decode($m[1]), html_entity_decode($m[2])] : null; };
$tid = (int)$pdo->query('SELECT id FROM tickets ORDER BY id LIMIT 1')->fetchColumn(); $aid = (int)$pdo->query('SELECT id FROM assets ORDER BY id LIMIT 1')->fetchColumn();
$pdo->exec("INSERT INTO training_lessons (title,body,status,author_id) VALUES ('BACK-lesson','x','published',1)"); $lid = (int)$pdo->lastInsertId();
$cases = [["/tickets/$tid", '/tickets', 'Back to Helpdesk'], ['/tickets/new', '/tickets', 'Back to Helpdesk'], ["/assets/$aid", '/assets', 'Back to Assets'], ['/assets/new', '/assets', 'Back to Assets'], ["/learning/$lid", '/learning', 'Back to Training centre'],
    ["/learning/$lid/edit", "/learning/$lid", 'Back to previous page'], ['/learning/manage/progress', '/learning/manage', 'Back to Manage training'], ['/learning/manage', '/learning', 'Back to Training centre'], ['/admin/modules', '/admin/control', 'Back to Control Centre'],
    ['/reports/sla', '/reports', 'Back to Reports'], ['/notifications', '/', 'Back to Dashboard'], ['/admin/settings', '/admin/control', 'Back to Control Centre']];
foreach ($cases as [$path, $want, $label]) {
    $r = $adm->get($path); $l = $link($r['body']); ok($r['code'] === 200 && $l !== null, "back arrow on $path", "HTTP {$r['code']}");
    if ($l) { eq(preg_replace('#^' . preg_quote(parse_url($BASE, PHP_URL_PATH) ?: '', '#') . '#', '', $l[0]), $want, "$path goes up to $want"); eq($l[1], $label, "$path label"); $t = $adm->get($want === '/' ? '/' : $want); ok($t['code'] === 200, "target $want opens", "HTTP {$t['code']}"); }
}
foreach (['/', '/tickets', '/assets', '/learning', '/knowledge', '/loans', '/reports', '/catalogue', '/problems', '/changes'] as $p) { $r = $adm->get($p); ok($r['code'] === 200 && !str_contains($r['body'], 'class="backlink"'), "no back arrow on top-level $p"); }
$r = $emp->get("/learning/$lid"); ok(($link($r['body'])[0] ?? '') !== '', 'employee gets the arrow too'); eq(substr_count($r['body'], 'class="backlink"'), 1, 'only one arrow per page');
ok(!preg_match('#<p class="muted small"><a href#', $adm->get("/tickets/$tid")['body']), 'old text breadcrumb is gone');
$x = $adm->get("/tickets/$tid?x=%22%3E%3Cscript%3E"); ok(!str_contains($x['body'], '<script>'), 'query text never reaches the arrow');
$pdo->exec('DELETE FROM training_lessons WHERE title="BACK-lesson"');
exit(report('back arrow'));
