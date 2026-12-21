<?php $title = $l ? 'Edit licence' : 'Add licence'; $v = fn($k, $d = '') => old($k, $l[$k] ?? $d); ?>
<div class="pagehead"><h1><?= $l ? 'Edit ' . e($l['name']) : 'Add licence' ?></h1></div>
<div class="card formcard"><?= form_open($l ? '/licences/' . $l['id'] . '/edit' : '/licences') ?><div class="formgrid">
<?= f_input('Software', 'name', $v('name'), ['required' => 1, 'class' => 'span2', 'attrs' => 'maxlength="160"']) ?><?= f_input('Vendor', 'vendor', $v('vendor'), ['attrs' => 'maxlength="120"']) ?><?= f_select('Licence type', 'licence_type', LICENCE_TYPES, $v('licence_type', 'per_user'), ['no_blank' => 1]) ?>
<?= f_input('Seats', 'seats_total', $v('seats_total', '1'), ['type' => 'number', 'required' => 1, 'attrs' => 'min="1"']) ?><?= f_input('Cost', 'cost', $v('cost'), ['type' => 'number', 'attrs' => 'step="0.01" min="0"']) ?>
<?= f_input('Purchased', 'purchase_date', $v('purchase_date'), ['type' => 'date']) ?><?= f_input('Renews / expires', 'renewal_date', $v('renewal_date'), ['type' => 'date']) ?>
<?= f_input('Reference or order number', 'reference', $v('reference'), ['class' => 'span2', 'attrs' => 'maxlength="120"', 'hint' => 'Do not paste licence keys here.']) ?><?= f_text('Notes', 'notes', $v('notes'), ['rows' => 3, 'class' => 'span2']) ?></div>
<p><button class="btn primary">Save</button> <a class="btn ghost" href="<?= e(url($l ? '/licences/' . $l['id'] : '/licences')) ?>">Cancel</a></p></form></div>
