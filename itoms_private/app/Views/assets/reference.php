<?php $title = 'Locations and vendors'; ?>
<div class="pagehead"><div><h1>Locations and vendors</h1><p class="muted">Reference lists used when registering and transferring assets.</p></div></div>
<div class="split"><section class="card"><h2>Locations</h2>
<?php if (!$locations) { ?><p class="muted">No locations yet.</p><?php } else { ?><ul class="list"><?php foreach ($locations as $l) { ?><li><span><?= e($l['name']) ?></span><span class="muted small"><?= (int)$l['n'] ?> asset<?= $l['n'] == 1 ? '' : 's' ?></span></li><?php } ?></ul><?php } ?>
<?= form_open('/assets/locations', 'class="stack"') ?><?= f_input('New location', 'name', '', ['required' => 1, 'attrs' => 'maxlength="120" placeholder="e.g. Head office, Floor 2, Server room"']) ?><button class="btn primary">Add location</button></form></section>
<section class="card"><h2>Vendors</h2>
<?php if (!$vendorRows) { ?><p class="muted">No vendors yet.</p><?php } else { ?><ul class="list"><?php foreach ($vendorRows as $v) { ?><li><span><?= e($v['name']) ?><?= $v['contact'] ? ' <small class="muted">' . e($v['contact']) . '</small>' : '' ?></span><span class="muted small"><?= (int)$v['n'] ?> asset<?= $v['n'] == 1 ? '' : 's' ?></span></li><?php } ?></ul><?php } ?>
<?= form_open('/assets/vendors', 'class="stack"') ?><?= f_input('New vendor', 'name', '', ['required' => 1, 'attrs' => 'maxlength="150"']) ?><?= f_input('Contact (email or phone)', 'contact', '', ['attrs' => 'maxlength="190"']) ?><button class="btn primary">Add vendor</button></form></section></div>
