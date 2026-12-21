<?php $title = 'Loan receipt ' . $l['reference']; ?>
<div class="receipt"><h1>Equipment loan receipt</h1><p><b><?= e($l['reference']) ?></b> · <?= e(Database::setting('org_name', 'ITOMS')) ?></p>
<p>Borrower: <b><?= e($l['requester']) ?></b><br>Checked out: <?= e(fmt_dt($l['checked_out_at'])) ?><br>Return by: <b><?= e(fmt_date($l['expected_return'])) ?></b><?= $l['returned_at'] ? '<br>Returned: ' . e(fmt_dt($l['returned_at'])) : '' ?></p>
<table><thead><tr><th>Asset tag</th><th>Item</th><th>Serial</th><th>Condition out</th><th>Condition in</th></tr></thead><tbody><?php foreach ($items as $i) { ?><tr><td><?= e($i['asset_tag']) ?></td><td><?= e($i['name']) ?></td><td><?= e($i['serial_number']) ?></td><td><?= e($i['condition_out'] ?: '—') ?></td><td><?= e($i['condition_in'] ?: '—') ?></td></tr><?php } ?></tbody></table>
<p>I confirm I received the equipment above in the stated condition and will return it by the date shown.</p><p style="margin-top:48px">Borrower signature: ____________________ &nbsp; Technician: ____________________</p>
<p class="noprint"><button class="btn" data-print>Print</button></p></div>
