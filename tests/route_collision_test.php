<?php
// Guard: a physical folder or file in the web root with the same name as an application URL makes Apache answer
// (301 / 403 / raw file) before PHP runs. That is exactly what broke /assets. This test fails if it ever happens again.
require __DIR__ . '/bootstrap.php';
$web = dirname(__DIR__); $routes = array_merge(require "$web/itoms_private/routes/web.php", require "$web/itoms_private/routes/api.php");
$segments = [];
$getPages = []; foreach ($routes as [$m, $path]) { $seg = explode('/', trim($path, '/'))[0]; if ($seg !== '' && $seg[0] !== '{') { $segments[$seg] = true; if ($m === 'GET' && $path === "/$seg") { $getPages[$seg] = true; } } }
foreach (array_keys($segments) as $seg) {
    ok(!file_exists("$web/$seg"), "no physical file/folder '$seg' shadows the /$seg route", "found $web/$seg");
    if (!isset($getPages[$seg])) { continue; } // prefixes without a page of their own (e.g. /admin) legitimately 404
    $r = (new Client($BASE))->get("/$seg"); ok(!in_array($r['code'], [403, 404, 500], true) || $seg === 'api', "GET /$seg is handled by the app (got {$r['code']})", "code {$r['code']}");
}
foreach (['static/css/app.css', 'static/js/app.js', 'static/js/offline.js', 'static/icons/icon-192.png', 'manifest.json', 'service-worker.js', 'offline.html'] as $f) { ok(is_file("$web/$f"), "shell file exists: $f"); }
// Every file the service worker precaches must exist.
preg_match("/const SHELL = \[(.*?)\];/s", file_get_contents("$web/service-worker.js"), $m); preg_match_all("/'([^']+)'/", $m[1], $files);
foreach ($files[1] as $f) { ok(is_file("$web/$f"), "service worker precache entry exists: $f"); }
$man = json_decode(file_get_contents("$web/manifest.json"), true); foreach ($man['icons'] as $i) { ok(is_file("$web/" . $i['src']), "manifest icon exists: {$i['src']}"); }
exit(report('route collision / shell'));
