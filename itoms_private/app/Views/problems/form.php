<?php $title = $p ? 'Edit problem' : 'Record a problem'; $v = fn($k, $d = '') => old($k, $p[$k] ?? $d); ?>
<div class="pagehead"><h1><?= $p ? 'Edit ' . e($p['reference']) : 'Record a problem' ?></h1></div>
<div class="card formcard"><?= form_open($p ? '/problems/' . $p['id'] . '/edit' : '/problems') ?><?php if ($p) { ?><input type="hidden" name="version" value="<?= (int)$p['version'] ?>"><?php } ?><div class="formgrid">
<?= f_input('Title', 'title', $v('title'), ['required' => 1, 'class' => 'span2', 'attrs' => 'maxlength="190"']) ?>
<?= f_text('What keeps happening', 'description', $v('description'), ['rows' => 4, 'class' => 'span2']) ?>
<?= f_select('Priority', 'priority', TICKET_PRIORITIES, $v('priority', 'medium'), ['no_blank' => 1]) ?><?= f_select('Owner', 'owner_id', $users, $v('owner_id'), ['blank' => 'Nobody yet']) ?>
<?= f_text('Root cause', 'root_cause', $v('root_cause'), ['rows' => 3, 'class' => 'span2', 'hint' => 'Required before it can become a known error.']) ?>
<?= f_text('Workaround', 'workaround', $v('workaround'), ['rows' => 3, 'class' => 'span2', 'hint' => 'What to do until it is fixed. Required for a known error.']) ?>
<?= f_text('Permanent fix', 'resolution', $v('resolution'), ['rows' => 3, 'class' => 'span2', 'hint' => 'Required before it can be marked resolved.']) ?></div>
<p><button class="btn primary">Save</button> <a class="btn ghost" href="<?= e(url($p ? '/problems/' . $p['id'] : '/problems')) ?>">Cancel</a></p></form></div>
