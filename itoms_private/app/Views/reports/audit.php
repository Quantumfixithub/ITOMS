<?php $title = 'Audit log'; ?>
<div class="pagehead"><div><h1>Audit log</h1><p class="muted">Who did what, and from where. Read-only.</p></div></div>
<?php ob_start(); ?><?= f_input('Search', 'q', $_GET['q'] ?? '') ?><?php $filterFields = ob_get_clean(); include __DIR__ . '/../partials/filters.php'; ?>
<div class="card tablewrap"><table><thead><tr><th>Time</th><th>User</th><th>Action</th><th>Target</th><th>Detail</th><th>IP</th></tr></thead><tbody><?php foreach ($rows as $r) { ?><tr><td><?= e(fmt_dt($r['created_at'])) ?></td><td><?= e($r['full_name'] ?? '—') ?></td><td><code><?= e($r['action']) ?></code></td><td><?= e(trim($r['entity'] . ' ' . $r['entity_id'])) ?></td><td><?= e($r['detail']) ?></td><td><?= e($r['ip']) ?></td></tr><?php } ?></tbody></table></div><?= pager($pg) ?>
