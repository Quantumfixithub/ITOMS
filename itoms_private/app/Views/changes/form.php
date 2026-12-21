<?php $title = $c ? 'Edit change' : 'Raise a change'; $v = fn($k, $d = '') => old($k, $c[$k] ?? $d); $w = fn($k) => $v($k) ? substr(str_replace(' ', 'T', (string)$v($k)), 0, 16) : ''; ?>
<div class="pagehead"><h1><?= $c ? 'Edit ' . e($c['reference']) : 'Raise a change' ?></h1><p class="muted">Times are in UTC. Standard changes that are low risk are approved automatically when submitted. Everything else needs a second person to approve it.</p></div>
<div class="card formcard"><?= form_open($c ? '/changes/' . $c['id'] . '/edit' : '/changes') ?><div class="formgrid">
<?= f_input('Title', 'title', $v('title'), ['required' => 1, 'class' => 'span2', 'attrs' => 'maxlength="190"']) ?>
<?= f_select('Type', 'change_type', CHANGE_TYPES, $v('change_type', 'normal'), ['no_blank' => 1]) ?><?= f_select('Risk', 'risk', CHANGE_RISKS, $v('risk', 'medium'), ['no_blank' => 1]) ?>
<?= f_text('What will change', 'description', $v('description'), ['rows' => 3, 'class' => 'span2']) ?>
<?= f_text('Why it is needed', 'reason', $v('reason'), ['rows' => 3, 'class' => 'span2']) ?>
<?= f_text('Who or what is affected', 'impact_text', $v('impact_text'), ['rows' => 3, 'class' => 'span2', 'hint' => 'Required for high risk.']) ?>
<?= f_text('How you will test it', 'test_plan', $v('test_plan'), ['rows' => 3, 'class' => 'span2']) ?>
<?= f_text('How you will roll it back', 'rollback_plan', $v('rollback_plan'), ['rows' => 3, 'class' => 'span2']) ?>
<?= f_input('Window start (UTC)', 'window_start', $w('window_start'), ['type' => 'datetime-local']) ?><?= f_input('Window end (UTC)', 'window_end', $w('window_end'), ['type' => 'datetime-local']) ?>
<?= f_select('Owner', 'owner_id', $users, $v('owner_id'), ['blank' => 'The requester']) ?><?= f_input('Asset tags affected', 'asset_tags', old('asset_tags', $tags), ['hint' => 'Separate tags with spaces or commas. Used to catch clashes between changes.', 'attrs' => 'maxlength="600"']) ?>
<?= f_input('Related problem ID', 'problem_id', $v('problem_id', $_GET['problem_id'] ?? ''), ['type' => 'number', 'attrs' => 'min="1"']) ?><?= f_input('Related ticket ID', 'ticket_id', $v('ticket_id'), ['type' => 'number', 'attrs' => 'min="1"']) ?></div>
<p><button class="btn primary">Save draft</button> <a class="btn ghost" href="<?= e(url($c ? '/changes/' . $c['id'] : '/changes')) ?>">Cancel</a></p></form></div>
