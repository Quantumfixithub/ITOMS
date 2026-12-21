<!doctype html><html lang="en" data-theme="light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Sign in · ITOMS</title><meta name="theme-color" content="#0f1f3d"><link rel="manifest" href="<?= e(url('/manifest.json')) ?>"><link rel="icon" href="<?= e(asset('icons/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>"><meta name="base" content="<?= e(base_path()) ?>"><script src="<?= e(asset('js/theme.js')) ?>"></script></head>
<body class="authpage"><div class="authwrap">
<section class="authside"><a class="brand" href="#"><span class="mark">I</span><span><b>ITOMS</b><small>IT Operations Management</small></span></a>
<h2>One place for tickets, equipment, knowledge and uptime.</h2>
<ul><li>Report an issue and follow it to resolution</li><li>See what equipment you can borrow</li><li>Find fixes before you raise a ticket</li></ul></section>
<section class="authmain"><div class="toasts static"><?php foreach (Session::pullFlash() as [$t, $m]) { ?><div class="toast t-<?= e($t) ?>"><?= e($m) ?></div><?php } ?></div><?= $content ?></section></div>
<script src="<?= e(asset('js/offline.js')) ?>"></script><script src="<?= e(asset('js/app.js')) ?>"></script></body></html>
