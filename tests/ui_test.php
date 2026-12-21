<?php
// Phase 10: structure, accessibility and navigation checks on every renderable page, for every role (TEST database only).
require __DIR__ . '/bootstrap.php';
$users = seed_role_users($pdo); $pdo->exec('DELETE FROM login_attempts'); $routes = require dirname(__DIR__) . '/itoms_private/routes/web.php';
$skip = ['/login', '/forgot', '/logout', '/reset', '/attachments/{id}', '/admin/backups/{id}/download'];
$pages = []; foreach ($routes as [$m, $p, $h, $perm]) { if ($m === 'GET' && !str_contains($p, '{') && !in_array($p, $skip, true) && !str_starts_with($p, '/api/') && !str_contains($p, 'export') && !str_contains($p, 'download') && !str_contains($p, 'print')) { $pages[] = $p; } }
foreach (['activity', 'sla', 'changes', 'security'] as $n) { $pages[] = "/reports/$n"; }
$pdo->exec("DELETE FROM training_lessons WHERE title='UI-lesson'"); $pdo->exec("INSERT INTO training_lessons (title,summary,body,status,author_id,video_url) VALUES ('UI-lesson','sum','body text','published',1,'https://example.org/v')"); $uil = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO training_steps (lesson_id,position,title,body) VALUES ($uil,1,'Step one','do it')"); $pdo->exec("INSERT INTO training_faqs (lesson_id,position,question,answer) VALUES ($uil,1,'Q?','A.')"); $pages[] = "/learning/$uil"; $pages[] = "/learning/$uil/edit";
$pages = array_values(array_unique($pages)); $bad = [];
$flag = function (string $cat, string $role, string $path, string $why) use (&$bad) { $bad[$cat][] = "$role $path: $why"; };
$navLinks = [];
foreach ($users as $role => $email) {
    $c = new Client($BASE); ok($c->login($email), "login $role"); $seen = 0;
    foreach ($pages as $path) {
        $r = $c->get($path); if ($r['code'] !== 200 || !str_contains(substr($r['body'], 0, 200), '<!doctype')) { continue; } $seen++; // CSV and JSON endpoints are not pages
        $d = new DOMDocument(); @$d->loadHTML('<?xml encoding="utf-8"?>' . $r['body']); $x = new DOMXPath($d);
        if (!$x->query('//html[@lang]')->length) { $flag('lang', $role, $path, 'no html lang'); }
        if (!$x->query('//meta[@name="viewport"]')->length) { $flag('viewport', $role, $path, 'no viewport'); }
        $h1 = $x->query('//main//h1')->length ?: $x->query('//h1')->length; if ($h1 !== 1) { $flag('h1', $role, $path, "$h1 h1 elements"); }
        if (!$x->query('//a[@class="skip"]')->length) { $flag('skip', $role, $path, 'no skip link'); }
        $ids = []; foreach ($x->query('//*[@id]') as $n) { $ids[$n->getAttribute('id')] = ($ids[$n->getAttribute('id')] ?? 0) + 1; } foreach ($ids as $id => $k) { if ($k > 1) { $flag('dupid', $role, $path, "id $id x$k"); } }
        foreach ($x->query('//input[not(@type="hidden" or @type="submit" or @type="button" or @type="checkbox" or @type="radio")]|//select|//textarea') as $n) {
            $id = $n->getAttribute('id'); $ok = $n->getAttribute('aria-label') || $n->getAttribute('aria-labelledby') || $n->getAttribute('title') || ($id && $x->query('//label[@for="' . $id . '"]')->length) || $x->query('ancestor::label', $n)->length;
            if (!$ok) { $flag('label', $role, $path, 'field without a label: ' . ($n->getAttribute('name') ?: $n->nodeName)); }
        }
        foreach ($x->query('//input[@type="checkbox" or @type="radio"]') as $n) { $id = $n->getAttribute('id'); if (!($n->getAttribute('aria-label') || $n->getAttribute('title') || ($id && $x->query('//label[@for="' . $id . '"]')->length) || $x->query('ancestor::label', $n)->length)) { $flag('label', $role, $path, 'checkbox without a label: ' . $n->getAttribute('name')); } }
        foreach ($x->query('//button|//a[@href]') as $n) { if (trim($n->textContent) === '' && !$n->getAttribute('aria-label') && !$n->getAttribute('title') && !$x->query('.//img[@alt!=""]', $n)->length) { $flag('name', $role, $path, $n->nodeName . ' with no accessible name ' . $n->getAttribute('href')); } }
        foreach ($x->query('//img[not(@alt)]') as $n) { $flag('alt', $role, $path, 'img without alt'); }
        foreach ($x->query('//table[not(.//th)]') as $n) { $flag('th', $role, $path, 'table without header cells'); }
        foreach ($x->query('//form[translate(@method,"POST","post")="post"]') as $f) { if (!$x->query('.//input[@name="_csrf" or @name="csrf" or @name="_token"]', $f)->length) { $flag('csrf', $role, $path, 'POST form without a token: ' . $f->getAttribute('action')); } }
        foreach ($x->query('//*[@*[starts-with(name(),"on")]]') as $n) { $flag('inline', $role, $path, 'inline event handler on ' . $n->nodeName); }
        foreach ($x->query('//script[not(@src)]') as $n) { if (trim($n->textContent) !== '' && $n->getAttribute('type') !== 'application/json') { $flag('inline', $role, $path, 'inline script'); } }
        if ($path === '/') { foreach ($x->query('//nav[@aria-label="Main"]//a') as $a) { $navLinks[$role][] = $a->getAttribute('href'); } }
        if (in_array($path, ['/tickets', '/assets', '/knowledge', '/changes', '/problems', '/catalogue'], true)) { $cur = $x->query('//nav[@aria-label="Main"]//a[@aria-current="page"]'); if ($cur->length !== 1) { $flag('current', $role, $path, $cur->length . ' links marked current'); } }
    }
    ok($seen >= 10, "$role: $seen pages inspected");
}
foreach (['lang', 'viewport', 'h1', 'skip', 'dupid', 'label', 'name', 'alt', 'th', 'csrf', 'inline', 'current'] as $cat) { ok(!($bad[$cat] ?? []), "no '$cat' problems on any page for any role", implode(' | ', array_slice($bad[$cat] ?? [], 0, 6)) . (count($bad[$cat] ?? []) > 6 ? ' (+' . (count($bad[$cat]) - 6) . ' more)' : '')); }
// navigation shows only what each role may open, and everything it shows opens
foreach ($users as $role => $email) { $c = new Client($BASE); $c->login($email); $links = array_unique($navLinks[$role] ?? []); ok(count($links) >= 3, "$role sees a menu"); $broken = []; foreach ($links as $l) { $code = $c->get($l)['code']; if ($code !== 200) { $broken[] = "$l=$code"; } } ok(!$broken, "$role: every menu link opens", implode(', ', $broken)); }
$vis = fn($r) => array_map(fn($l) => rtrim($l, '/') ?: '/', $navLinks[$r] ?? []);
ok(!array_intersect(['/users', '/admin/control', '/admin/backups', '/audit'], $vis('employee')), 'employee menu has no administration links'); ok(!array_intersect(['/assets', '/changes', '/problems', '/onboarding', '/reports'], $vis('employee')), 'employee menu has no staff modules'); ok(in_array('/catalogue', $vis('employee'), true) && in_array('/knowledge', $vis('employee'), true), 'employee menu keeps catalogue and knowledge');
ok(in_array('/admin/control', $vis('super_admin'), true), 'super admin menu has the Control Centre'); ok(!in_array('/admin/control', $vis('it_manager'), true), 'manager menu has no Control Centre'); ok(!in_array('/onboarding', $vis('auditor'), true) && in_array('/changes', $vis('auditor'), true), 'auditor sees changes but not onboarding');
$adm = new Client($BASE); $adm->login($users['super_admin']); $html = $adm->get('/')['body']; preg_match_all('#<div class="navgroup">([^<]+)</div>\s*<a#', $html, $g); ok(array_slice($g[1], 0, 5) === ['Workspace', 'Service management', 'IT operations', 'Learning', 'Reporting'], 'menu groups appear in the agreed order', implode(',', $g[1]));
$adm->post('/admin/modules/learning', ['on' => '0']); $html = $adm->get('/')['body']; ok(str_contains($html, '<div class="navgroup">Learning</div>') && str_contains($html, '>Knowledge base<') && !str_contains($html, '>Training centre<'), 'a group keeps its remaining items when one module is off'); $adm->post('/admin/modules/knowledge', ['on' => '0']); $html = $adm->get('/')['body']; ok(!str_contains($html, '<div class="navgroup">Learning</div>'), 'an empty group disappears'); $adm->post('/admin/modules/knowledge', ['on' => '1']); $adm->post('/admin/modules/learning', ['on' => '1']);
exit(report('UI structure and accessibility'));
