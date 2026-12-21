<?php use ITOMS\WorkflowService as W; $title = $w ? 'Edit workflow' : 'New workflow';
$o = $_SESSION['_old'] ?? null; unset($_SESSION['_old']);
$conds = $w ? (json_decode((string)$w['conditions'], true) ?: []) : []; $acts = $w ? (json_decode((string)$w['actions'], true) ?: []) : [];
if ($o) { $conds = []; foreach ((array)($o['cond_field'] ?? []) as $i => $f) { $conds[] = ['field' => $f, 'op' => $o['cond_op'][$i] ?? 'eq', 'value' => $o['cond_value'][$i] ?? '']; } $acts = []; foreach ((array)($o['act_type'] ?? []) as $i => $a) { $acts[] = ['type' => $a, 'perm' => $o['act_arg'][$i] ?? '', 'priority' => $o['act_arg'][$i] ?? '', 'message' => $o['act_msg'][$i] ?? '']; } }
$v = fn(string $k, $d = '') => $o[$k] ?? ($w[$k] ?? $d);
$allFields = ['priority' => 'Priority', 'status' => 'Status', 'category_id' => 'Category (id)', 'subject' => 'Subject', 'assignee' => 'Assignee', 'department' => 'Requester department', 'name' => 'Asset name'];
$argOpts = ['Notify who' => W::NOTIFY_PERMS, 'Set priority' => TICKET_PRIORITIES]; ?>
<div class="pagehead"><div><h1><?= e($title) ?></h1><p class="muted">Pick when it runs, optionally narrow it with conditions, then choose what it does. In messages you can use {reference}, {subject}, {priority}, {status} for tickets and {asset}, {date} for assets.</p></div></div>
<div class="card formcard"><?= form_open($w ? '/admin/workflows/' . $w['id'] : '/admin/workflows') ?>
<div class="formgrid"><?= f_input('Name', 'name', $v('name'), ['required' => true, 'attrs' => 'maxlength="120"']) ?><?= f_input('Description', 'description', $v('description'), ['attrs' => 'maxlength="300"']) ?>
<?php $tr = []; foreach (W::TRIGGERS as $k => $t) { $tr[$k] = $t[0]; } ?><?= f_select('When this happens', 'trigger_type', $tr, $v('trigger_type'), ['required' => true]) ?>
<?= f_select('How often (scheduled only)', 'schedule', ['hourly' => 'Every hour', 'daily' => 'Every day', 'weekly' => 'Every week'], $v('schedule'), ['blank' => 'Not used']) ?><?= f_input('Lead time (hours for tickets, days for assets)', 'threshold', $v('threshold'), ['type' => 'number', 'attrs' => 'min="1" max="365"', 'hint' => 'Used by "within N hours/days" triggers only.']) ?></div>
<h2>Only when (optional)</h2><p class="muted small">All conditions must be true. Fields that do not apply to the trigger are refused. Category: <?= e(implode(', ', array_map(fn($c) => $c['name'] . '=' . $c['id'], $cats))) ?>. For Assignee enter "none" (unassigned) or "any".</p>
<?php for ($i = 0; $i < W::MAX_CONDITIONS; $i++) { $c = $conds[$i] ?? ['field' => '', 'op' => 'eq', 'value' => '']; ?><div class="inline" style="gap:8px;margin-bottom:6px">
<select name="cond_field[]" aria-label="Condition <?= $i + 1 ?> field"><option value="">— none —</option><?php foreach ($allFields as $k => $l) { ?><option value="<?= e($k) ?>"<?= $c['field'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php } ?></select>
<select name="cond_op[]" aria-label="Condition <?= $i + 1 ?> operator"><?php foreach (W::OPS as $k => $l) { ?><option value="<?= e($k) ?>"<?= $c['op'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php } ?></select>
<input name="cond_value[]" value="<?= e((string)$c['value']) ?>" maxlength="100" aria-label="Condition <?= $i + 1 ?> value" placeholder="value"></div><?php } ?>
<h2>Then do (at least one, in order)</h2>
<?php for ($i = 0; $i < W::MAX_ACTIONS; $i++) { $a = $acts[$i] ?? ['type' => '', 'perm' => '', 'priority' => '', 'message' => '']; $arg = $a['perm'] ?? ($a['priority'] ?? ''); if ($arg === '') { $arg = $a['priority'] ?? ''; } ?><div class="inline" style="gap:8px;margin-bottom:6px;flex-wrap:wrap">
<select name="act_type[]" aria-label="Action <?= $i + 1 ?>"><option value="">— none —</option><?php foreach (W::ACTIONS as $k => $d) { ?><option value="<?= e($k) ?>"<?= ($a['type'] ?? '') === $k ? ' selected' : '' ?>><?= e($d[0]) ?></option><?php } ?></select>
<select name="act_arg[]" aria-label="Action <?= $i + 1 ?> option"><option value="">— option —</option><?php foreach ($argOpts as $g => $list) { ?><optgroup label="<?= e($g) ?>"><?php foreach ($list as $k => $l) { ?><option value="<?= e($k) ?>"<?= $arg === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php } ?></optgroup><?php } ?></select>
<input name="act_msg[]" value="<?= e((string)($a['message'] ?? '')) ?>" maxlength="250" aria-label="Action <?= $i + 1 ?> message" placeholder="message (for notify and note actions)" style="min-width:min(380px,80vw)"></div><?php } ?>
<p><button class="btn primary">Save workflow</button> <a class="btn" href="<?= e(url('/admin/workflows')) ?>">Cancel</a></p></form></div>
