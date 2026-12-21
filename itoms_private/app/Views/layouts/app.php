<?php
$u = user(); $path = '/' . trim(substr(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), strlen(base_path())), '/');
$groups = [
  'Workspace' => [['Dashboard', '/', 'home', null], ['My equipment', '/my-equipment', 'box', null], ['Service catalogue', '/catalogue', 'list', 'catalogue.view']],
  'Service management' => [['Helpdesk', '/tickets', 'ticket', 'tickets.view'], ['Problems', '/problems', 'bug', 'problems.view'], ['Changes', '/changes', 'branch', 'changes.view'], ['Onboarding', '/onboarding', 'users', 'onboarding.view']],
  'IT operations' => [['Assets', '/assets', 'box', 'assets.view'], ['Equipment loans', '/loans', 'swap', 'loans.any'], ['Service status', '/monitoring', 'pulse', 'monitoring.view']],
  'Learning' => [['Knowledge base', '/knowledge', 'book', 'knowledge.view'], ['Training centre', '/learning', 'cap', 'learning.view']],
  'Reporting' => [['Reports', '/reports', 'chart', 'reports.view']],
];
$admin = [['Control Centre', '/admin/control', 'cog', 'controlcentre.manage'], ['Users', '/users', 'users', 'users.manage'], ['Roles & departments', '/roles', 'shield', 'users.manage'], ['Audit log', '/audit', 'shield', 'audit.view'], ['Backups', '/admin/backups', 'db', 'backups.manage'], ['System settings', '/admin/settings', 'cog', 'settings.manage'], ['Workflows', '/admin/workflows', 'cog', 'workflows.view'], ['Assistant settings', '/admin/assistant', 'cog', 'settings.manage']];
$unread = NotificationService::unread((int)$u['id']);
$active = fn($p) => ($p === '/' ? $path === '/' : ($path === $p || str_starts_with($path, $p . '/'))) ? ' class="on" aria-current="page"' : '';
$allow = fn($perm) => $perm === 'loans.any' ? (can('loans.request') || can('loans.view_all')) : (!$perm || can($perm));
?><!doctype html>
<html lang="en" data-theme="<?= e($u['theme']) ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e(($title ?? 'ITOMS')) ?> · ITOMS</title>
<meta name="theme-color" content="#0f1f3d"><meta name="csrf" content="<?= e(CSRF::token()) ?>"><meta name="base" content="<?= e(base_path()) ?>"><meta name="uid" content="<?= (int)$u['id'] ?>">
<link rel="manifest" href="<?= e(url('/manifest.json')) ?>"><link rel="icon" href="<?= e(asset('icons/favicon.svg')) ?>" type="image/svg+xml"><link rel="apple-touch-icon" href="<?= e(asset('icons/icon-192.png')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>"><?php $bc = \ITOMS\Database::setting('brand_color', ''); if (preg_match('/^#[0-9a-fA-F]{6}$/', (string)$bc)) { ?><style>:root{--primary:<?= e($bc) ?>}</style><?php } ?>
<script src="<?= e(asset('js/theme.js')) ?>"></script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<aside class="side" id="side">
  <a class="brand" href="<?= e(url('/')) ?>"><span class="mark">I</span><span><b>ITOMS</b><small>IT Operations</small></span></a>
  <nav aria-label="Main">
    <?php foreach ($groups as $gname => $items) { $vis = array_filter($items, fn($n) => \ITOMS\ModuleService::pathEnabled($n[1]) && $allow($n[3])); if (!$vis) { continue; } ?><div class="navgroup"><?= e($gname) ?></div>
    <?php foreach ($vis as [$l, $p, $i]) { ?><a href="<?= e(url($p)) ?>"<?= $active($p) ?>><?= icon($i) ?><?= e($l) ?></a><?php } } ?>
    <?php $adm = array_filter($admin, fn($a) => can($a[3]) && \ITOMS\ModuleService::pathEnabled($a[1])); if ($adm) { ?><div class="navgroup">Administration</div>
    <?php foreach ($adm as [$l, $p, $i]) { ?><a href="<?= e(url($p)) ?>"<?= $active($p) ?>><?= icon($i) ?><?= e($l) ?></a><?php } } ?>
    <div class="navgroup">Offline</div><a href="<?= e(url('/admin/sync')) ?>"<?= $active('/admin/sync') ?>><?= icon('sync') ?>Sync centre<span class="pill" id="syncCount" hidden>0</span></a>
  </nav>
  <div class="sidefoot"><span id="netDot" class="dot ok"></span><span id="netText">Online</span></div>
</aside>
<div class="shell">
  <header class="top">
    <button class="iconbtn menu" id="menuBtn" aria-label="Open menu"><?= icon('menu') ?></button>
    <div class="offlinebar" id="offlineBar" hidden role="status">OFFLINE — changes you make are saved on this device and sent when you reconnect.</div>
    <div class="spacer"></div>
    <a class="iconbtn" href="<?= e(url('/notifications')) ?>" aria-label="Notifications"><?= icon('bell') ?><?php if ($unread) { ?><span class="badgecount"><?= $unread > 99 ? '99+' : $unread ?></span><?php } ?></a>
    <?php if (\ITOMS\AssistantService::enabled()) { ?><button class="iconbtn" id="finderBtn" aria-label="Quick finder and assistant (Ctrl+K)" title="Quick finder (Ctrl+K)"><?= icon('search') ?></button><?php } ?>
    <button class="iconbtn" id="themeBtn" aria-label="Toggle dark mode"><?= icon('moon') ?></button>
    <div class="usermenu"><a href="<?= e(url('/settings')) ?>" class="who"><span class="avatar"><?= e(mb_strtoupper(mb_substr($u['full_name'], 0, 1))) ?></span><span><b><?= e($u['full_name']) ?></b><small><?= e($u['roles'][0]['name'] ?? '') ?></small></span></a>
      <form method="post" action="<?= e(url('/logout')) ?>"><?= csrf_field() ?><button class="iconbtn" aria-label="Sign out" title="Sign out"><?= icon('out') ?></button></form></div>
  </header>
  <main id="main">
    <div class="toasts" id="toasts"><?php foreach (Session::pullFlash() as [$t, $m]) { ?><div class="toast t-<?= e($t) ?>" role="status"><?= e($m) ?></div><?php } ?></div>
    <?= back_link() ?>
    <?= $content ?>
  </main>
</div>
<?php if (\ITOMS\AssistantService::enabled()) { ?><dialog id="finder" aria-label="Quick finder"><form method="dialog" id="finderForm"><input id="finderInput" type="search" autocomplete="off" maxlength="300" placeholder="Find a page, or ask a question" aria-label="Find a page or ask a question" style="width:100%"></form><ul class="list" id="finderList" aria-live="polite"></ul><p class="muted small" id="finderNote"></p><p class="small"><a href="<?= e(url('/assistant')) ?>">Open the full assistant page</a></p></dialog><?php } ?>
<?php if (\ITOMS\Auth::id() && \ITOMS\AssistantService::enabled() && !preg_match('#/assistant(/|$)#', (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH))) { ?>
<button type="button" id="aiFab" class="aifab" aria-expanded="false" aria-controls="chat" aria-label="Open the IT assistant"><?= icon('chat') ?><span>Ask IT</span></button>
<div id="aiPanel" class="aipanel" hidden><div class="aihead"><b>IT assistant</b><span><a href="<?= e(url('/assistant')) ?>" class="linkbtn">Full page</a><button type="button" class="linkbtn" id="aiClose" aria-label="Close the assistant">Close</button></span></div>
<section id="chat" class="chat" data-float="1" aria-label="Assistant chat"><aside class="chatside"><button type="button" class="btn sm newchat">New conversation</button><h2 class="small">Earlier conversations</h2><ul class="convlist list"></ul><p class="chatstatus muted small"></p></aside>
<div class="chatmain"><div class="chatlog" role="log" aria-live="polite"></div><form class="chatform"><label for="chatq" class="sr">Your message</label><textarea id="chatq" rows="2" maxlength="600" placeholder="Ask a question. Enter sends."></textarea><button class="btn primary send">Send</button></form>
<p class="muted small">Answers can be wrong. Check the linked source. The assistant cannot change records.</p></div></section></div>
<script src="<?= e(asset('js/assistant.js')) ?>" defer></script>
<?php } ?>
<script src="<?= e(asset('js/charts.js')) ?>"></script><script src="<?= e(asset('js/app.js')) ?>"></script><script src="<?= e(asset('js/offline.js')) ?>"></script>
</body></html>
