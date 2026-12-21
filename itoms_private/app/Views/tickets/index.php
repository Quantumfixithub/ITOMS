<?php $title = 'Helpdesk'; ?>
<div class="pagehead"><div><h1>Helpdesk</h1><p class="muted"><?= can('tickets.view_all') ? 'Every ticket in the support queue' : 'Your tickets' ?></p></div><?php if (can('tickets.create')) { ?><a class="btn primary" href="<?= e(url('/tickets/new')) ?>"><?= icon('plus') ?>New ticket</a><?php } ?></div>
<?php if ($counts) { ?><nav class="tabs" aria-label="Queues"><?php foreach ($queues as $k => $l) { ?><a href="?queue=<?= e($k) ?>"<?= $queue === $k ? ' class="on" aria-current="page"' : '' ?>><?= e($l) ?> <span class="pill"><?= (int)($counts[$k] ?? 0) ?></span></a><?php } ?><?php if (can('tickets.assign')) { ?><a href="<?= e(url('/tickets/workload')) ?>">Workload</a><?php } ?></nav><?php } ?>
<?php ob_start(); ?>
<input type="hidden" name="queue" value="<?= e($queue) ?>">
<?= f_input('Search', 'q', $_GET['q'] ?? '', ['attrs' => 'placeholder="Subject, reference, text"']) ?>
<?= f_select('Status', 'status', ['active' => 'All open'] + TICKET_STATUSES, $_GET['status'] ?? '') ?>
<?= f_select('Priority', 'priority', TICKET_PRIORITIES, $_GET['priority'] ?? '') ?>
<?= f_select('Category', 'category', opts($cats), $_GET['category'] ?? '') ?>
<?php if (can('tickets.view_all')) { ?><?= f_select('Assignee', 'assignee', ['none' => 'Unassigned', 'me' => 'Assigned to me'] + opts($techs), $_GET['assignee'] ?? '') ?><?php } ?>
<?php $filterFields = ob_get_clean(); include __DIR__ . '/../partials/filters.php'; ?>
<?php if (!$rows) { ?><div class="empty"><h3>No tickets match</h3><p>Try clearing filters<?= can('tickets.create') ? ' or submit a new ticket' : '' ?>.</p></div><?php } else { ?>
<div class="card tablewrap"><table><thead><tr><th>Reference</th><th>Subject</th><th>Status</th><th>Priority</th><th>Category</th><?php if (can('tickets.view_all')) { ?><th>Requester</th><th>Assignee</th><th>SLA due</th><?php } ?><th>Opened</th></tr></thead><tbody>
<?php foreach ($rows as $t) { $late = in_array($t['status'], TICKET_ACTIVE) && $t['resolution_due_at'] && strtotime($t['resolution_due_at'] . ' UTC') < time(); ?>
<tr><td><a href="<?= e(url('/tickets/' . $t['id'])) ?>"><b><?= e($t['reference']) ?></b></a></td><td><?= e($t['subject']) ?><?= $t['major_incident'] ? ' ' . badge('Major incident', 'bad') : '' ?><?= $t['escalated'] ? ' ' . badge('Escalated', 'bad') : '' ?></td><td><?= badge(label('TICKET_STATUSES', $t['status']), status_tone($t['status'])) ?></td><td><?= badge(label('TICKET_PRIORITIES', $t['priority']), status_tone($t['priority'])) ?></td><td><?= e($t['category']) ?></td>
<?php if (can('tickets.view_all')) { ?><td><?= e($t['requester']) ?></td><td><?php if ($t['assignee']) { echo e($t['assignee']); } elseif (can('tickets.claim') && in_array($t['status'], ['new', 'open', 'reopened'])) { echo form_open('/tickets/' . $t['id'] . '/claim', 'class="inline"') . '<button class="btn sm">Claim</button></form>'; } else { echo '<span class="muted">Unassigned</span>'; } ?></td><td><?= $late ? badge('Overdue', 'bad') : e(fmt_dt($t['resolution_due_at'])) ?></td><?php } ?><td><?= e(time_ago($t['created_at'])) ?></td></tr><?php } ?></tbody></table></div>
<?= pager($pg) ?><?php } ?>
