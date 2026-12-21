<?php $title = 'Ticket ' . $t['reference']; ?>
<div class="printdoc" style="max-width:820px;margin:0 auto;padding:24px;font-family:system-ui,sans-serif">
<p class="noprint"><button class="btn" data-print>Print</button> <a href="<?= e(url('/tickets/' . $t['id'])) ?>">Back to ticket</a></p>
<h1 style="margin:0"><?= e($t['reference']) ?>: <?= e($t['subject']) ?></h1>
<p><?= e(label('TICKET_STATUSES', $t['status'])) ?> · Priority <?= e(label('TICKET_PRIORITIES', $t['priority'])) ?> · Opened <?= e(fmt_dt($t['created_at'])) ?><?= $t['major_incident'] ? ' · MAJOR INCIDENT' : '' ?></p>
<table style="width:100%;border-collapse:collapse" border="1" cellpadding="6">
<tr><th align="left">Requester</th><td><?= e($t['requester_name'] ?: $t['requester']) ?><?= $staff ? ' · ' . e($t['requester_email']) . ($t['requester_department'] ? ' · ' . e($t['requester_department']) : '') : '' ?></td></tr>
<tr><th align="left">Assigned to</th><td><?= e($t['assignee'] ?: 'Unassigned') ?></td></tr>
<tr><th align="left">Category</th><td><?= e($t['category']) ?><?= $t['subcategory'] ? ' / ' . e($t['subcategory']) : '' ?></td></tr>
<tr><th align="left">Location</th><td><?= e(implode(', ', array_filter([$t['office_location'], $t['building'], $t['floor'] ? 'Floor ' . $t['floor'] : '', $t['room']])) ?: 'Not given') ?></td></tr>
<?php if ($t['asset_tag']) { ?><tr><th align="left">Asset</th><td><?= e($t['asset_tag']) ?> <?= e($t['asset_name']) ?></td></tr><?php } ?>
<?php if ($staff) { ?><tr><th align="left">Time logged</th><td><?= floor($minutes / 60) ?>h <?= $minutes % 60 ?>m</td></tr><?php } ?></table>
<h2>Description</h2><p><?= nl2br(e($t['description'])) ?></p>
<?php if ($logs) { ?><h2>Work reports</h2><?php foreach ($logs as $w) { ?><p><b><?= e(fmt_dt($w['created_at'])) ?> · <?= e($w['full_name']) ?> · <?= e(label('WORK_TYPES', $w['work_type'])) ?><?= $staff && $w['minutes_spent'] ? ' · ' . (int)$w['minutes_spent'] . ' min' : '' ?></b><br><?= nl2br(e($w['description'])) ?></p><?php } } ?>
<?php if ($t['solution']) { ?><h2>Resolution</h2><p><b>Outcome:</b> <?= e(label('TICKET_OUTCOMES', $t['outcome'])) ?><br><?php if ($staff && $t['root_cause']) { ?><b>Root cause:</b> <?= nl2br(e($t['root_cause'])) ?><br><?php } ?><b>Solution:</b> <?= nl2br(e($t['solution'])) ?><br><b>Verified by:</b> <?= nl2br(e($t['verification'])) ?></p><?php } ?>
<h2>Conversation</h2><?php foreach ($comments as $c) { ?><p><b><?= e($c['full_name']) ?><?= $c['is_internal'] ? ' (internal)' : '' ?>, <?= e(fmt_dt($c['created_at'])) ?></b><br><?= nl2br(e($c['body'])) ?></p><?php } if (!$comments) { ?><p>No replies.</p><?php } ?>
<p style="color:#666;font-size:.85rem">Printed <?= e(fmt_dt(now_utc())) ?></p></div>
