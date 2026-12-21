<?php $title = 'Reports'; ?>
<div class="pagehead"><div><h1>Reports</h1><p class="muted">View on screen, print, or export CSV.</p></div></div>
<div class="grid3"><?php foreach ($defs as $k => $d) { if (!can($d[5])) { continue; } ?><a class="card" href="<?= e(url('/reports/' . $k)) ?>" style="color:inherit"><h2><?= e($d[0]) ?></h2><p class="muted"><?= e($d[1]) ?></p></a><?php } ?></div>
