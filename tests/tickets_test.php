<?php
// Phase 3 helpdesk tests. Runs against the TEST database over HTTP (see bootstrap.php safety check).
require __DIR__ . '/bootstrap.php';
$users = seed_role_users($pdo);
// A second technician, so two people can race for the same ticket.
$hash = password_hash(PW, PASSWORD_BCRYPT); $tech2 = 'test.tech2@example.test';
$rid = (int)$pdo->query('SELECT id FROM roles WHERE slug="it_technician"')->fetchColumn();
$u2 = $pdo->query("SELECT id FROM users WHERE email='$tech2'")->fetchColumn();
if (!$u2) { $pdo->prepare('INSERT INTO users (uuid,full_name,email,password_hash) VALUES (UUID(),"Test Technician Two",?,?)')->execute([$tech2, $hash]); $u2 = (int)$pdo->lastInsertId(); }
$pdo->prepare('UPDATE users SET password_hash=?, status="active" WHERE id=?')->execute([$hash, $u2]);
$pdo->exec("DELETE FROM user_roles WHERE user_id=$u2"); $pdo->exec("INSERT INTO user_roles (user_id,role_id) VALUES ($u2,$rid)");
$pdo->exec('DELETE FROM tickets WHERE subject LIKE "Equipment problem: TLC%" OR subject LIKE "Equipment problem: TEST-LC%"'); $pdo->exec('DELETE FROM tickets WHERE subject LIKE "TEST-HD-%"'); $pdo->exec('DELETE FROM login_attempts');
$uid = fn(string $e) => (int)$pdo->query('SELECT id FROM users WHERE email=' . $pdo->quote($e))->fetchColumn();

$emp = new Client($BASE); $t1 = new Client($BASE); $t2 = new Client($BASE); $mgr = new Client($BASE); $adm = new Client($BASE); $aud = new Client($BASE);
ok($emp->login($users['employee']), 'employee login'); ok($t1->login($users['it_technician']), 'tech1 login'); ok($t2->login($tech2), 'tech2 login');
ok($mgr->login($users['it_manager']), 'manager login'); ok($adm->login($users['super_admin']), 'super admin login'); ok($aud->login($users['auditor']), 'auditor login');
$t1id = $uid($users['it_technician']); $t2id = $uid($tech2); $mgrid = $uid($users['it_manager']); $empid = $uid($users['employee']);
$row = fn(int $id) => $pdo->query("SELECT * FROM tickets WHERE id=$id")->fetch();
$cat = (int)$pdo->query('SELECT id FROM ticket_categories ORDER BY id LIMIT 1')->fetchColumn();
function mk(Client $c, PDO $pdo, string $subject, array $extra = []): int {
    $c->get('/tickets/new');
    $c->post('/tickets', ['subject' => "TEST-HD-$subject", 'description' => 'Test description for ' . $subject, 'category_id' => $GLOBALS['cat'], 'priority' => 'medium', 'client_uuid' => sprintf('%08x-1111-4111-8111-%012x', random_int(1, 2 ** 31), random_int(1, 2 ** 40))] + $extra);
    return (int)$pdo->query('SELECT id FROM tickets WHERE subject=' . $pdo->quote("TEST-HD-$subject") . ' ORDER BY id DESC LIMIT 1')->fetchColumn();
}
/** Fire several POSTs at the same instant, each from its own logged-in client. Returns HTTP codes. */
function parallel(array $jobs): array {
    $mh = curl_multi_init(); $hs = [];
    foreach ($jobs as $i => [$c, $path, $fields]) {
        $ch = curl_init($c->base . $path); $fields['_csrf'] = $c->csrf;
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $c->jar, CURLOPT_COOKIEJAR => $c->jar, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($fields), CURLOPT_TIMEOUT => 30]);
        curl_multi_add_handle($mh, $ch); $hs[$i] = $ch;
    }
    do { curl_multi_exec($mh, $run); curl_multi_select($mh, 0.05); } while ($run > 0);
    $out = []; foreach ($hs as $i => $ch) { $out[$i] = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_multi_remove_handle($mh, $ch); curl_close($ch); }
    return $out;
}

// ---------- 1. Raising a ticket
$a = mk($emp, $pdo, 'A', ['impact' => 'high', 'urgency' => 'high', 'contact_method' => 'phone', 'building' => 'Block B', 'floor' => '2', 'room' => '204', 'office_location' => 'Head office', 'subcategory' => 'Wi-Fi drops']);
ok($a > 0, 'employee can raise a ticket');
$r = $row($a); eq($r['status'], 'new', 'new tickets start as New');
eq($r['requester_name'], 'Test Employee', 'requester name snapshot'); eq($r['requester_email'], $users['employee'], 'requester email snapshot');
eq([$r['impact'], $r['urgency'], $r['contact_method']], ['high', 'high', 'phone'], 'impact, urgency, contact saved');
eq([$r['building'], $r['floor'], $r['room'], $r['office_location'], $r['subcategory']], ['Block B', '2', '204', 'Head office', 'Wi-Fi drops'], 'location fields saved');
$bad = mk($emp, $pdo, 'BAD', ['impact' => 'catastrophic', 'urgency' => '<script>', 'contact_method' => 'pigeon']);
$r = $row($bad); eq([$r['impact'], $r['urgency'], $r['contact_method']], ['medium', 'medium', 'email'], 'invalid enum input falls back to defaults');
$page = $emp->get('/tickets/new')['body']; has($page, 'Test Employee', 'form shows requester details automatically'); has($page, 'name="building"', 'form has location fields');

// ---------- 2. Who can do what
foreach (['claim', 'resolve', 'worklog', 'release', 'close', 'reopen', 'major', 'manager', 'task', 'watch', 'link', 'duplicate'] as $act) { eq($emp->post("/tickets/$a/$act", ['reason' => 'x'])['code'], 403, "employee blocked from $act"); }
eq($aud->post("/tickets/$a/claim")['code'], 403, 'auditor cannot claim'); eq($aud->get('/tickets/workload')['code'], 403, 'auditor cannot open workload');
eq($t1->post("/tickets/$a/major", ['on' => 1])['code'], 403, 'technician cannot declare major incident'); eq($t1->post("/tickets/$a/close")['code'], 403, 'technician cannot close');
eq($t1->get('/tickets/workload')['code'], 403, 'technician cannot open workload'); eq($mgr->get('/tickets/workload')['code'], 200, 'manager can open workload');

// ---------- 3. Atomic claim: two technicians at the same instant, many rounds
$wins = 0; $bothFail = 0; $double = 0; $rounds = 8;
for ($i = 0; $i < $rounds; $i++) {
    $tid = mk($emp, $pdo, "RACE$i"); $t1->get("/tickets/$tid"); $t2->get("/tickets/$tid");
    parallel([[$t1, "/tickets/$tid/claim", []], [$t2, "/tickets/$tid/claim", []]]);
    $r = $row($tid); $n = (int)$pdo->query("SELECT COUNT(*) FROM ticket_assignments WHERE ticket_id=$tid AND assignment_type='claim'")->fetchColumn();
    if ($n === 1 && in_array((int)$r['assignee_id'], [$t1id, $t2id], true) && $r['status'] === 'assigned') { $wins++; } elseif ($n === 0) { $bothFail++; } else { $double++; }
    $h = (int)$pdo->query("SELECT COUNT(*) FROM ticket_history WHERE ticket_id=$tid AND action='claimed'")->fetchColumn(); if ($h !== 1) { $double++; }
}
eq($wins, $rounds, "exactly one technician wins the claim ($rounds simultaneous races)"); eq($double, 0, 'never two claims recorded'); eq($bothFail, 0, 'a claim never fails for both');
$tid = (int)$pdo->query('SELECT id FROM tickets WHERE subject="TEST-HD-RACE0"')->fetchColumn(); $holder = (int)$row($tid)['assignee_id']; $loser = $holder === $t1id ? $t2 : $t1;
has($loser->postFollow("/tickets/$tid/claim")['body'], 'Already claimed by', 'the second technician is told who has it');
$ver = (int)$row($tid)['version']; $loser->postFollow("/tickets/$tid/claim"); eq((int)$row($tid)['version'], $ver, 'a rejected claim changes nothing');
has($mgr->get("/tickets/$tid")['body'], 'Assignment history', 'assignment history is shown to staff');

// ---------- 4. Claim then status transitions
eq($t1->post("/tickets/$a/claim")['code'], 302, 'claim by tech1 accepted'); $r = $row($a); eq([(int)$r['assignee_id'], $r['status']], [$t1id, 'assigned'], 'claim assigns and sets Assigned');
has($t1->postFollow("/tickets/$a/update", ['status' => 'resolved', 'version' => $r['version']])['body'], 'Resolve, Close or Reopen', 'Resolved cannot be set from the update form');
has($t1->postFollow("/tickets/$a/update", ['status' => 'closed', 'version' => $row($a)['version']])['body'], 'Resolve, Close or Reopen', 'Closed cannot be set from the update form');
has($t1->postFollow("/tickets/$a/update", ['status' => 'new', 'version' => $row($a)['version']])['body'], 'cannot move from', 'Assigned cannot go back to New');
eq($row($a)['status'], 'assigned', 'rejected moves leave the status alone');
$t1->postFollow("/tickets/$a/update", ['status' => 'in_progress', 'version' => $row($a)['version']]); eq($row($a)['status'], 'in_progress', 'assignee can start work');
$t1->postFollow("/tickets/$a/update", ['status' => 'pending_vendor', 'reason' => 'Waiting for ISP callback', 'version' => $row($a)['version']]); $r = $row($a); eq([$r['status'], $r['pending_reason']], ['pending_vendor', 'Waiting for ISP callback'], 'pending state keeps its reason');
$t1->postFollow("/tickets/$a/update", ['status' => 'in_progress', 'version' => $row($a)['version']]); eq($row($a)['pending_reason'], null, 'leaving a pending state clears the reason');
has($t1->postFollow("/tickets/$a/update", ['status' => 'cancelled', 'version' => $row($a)['version']])['body'], 'Say why', 'cancelling needs a reason');
has($t1->postFollow("/tickets/$a/update", ['status' => 'in_progress', 'version' => 1])['body'], 'changed by someone else', 'stale version is rejected');
$free = mk($emp, $pdo, 'FREE'); has($t1->postFollow("/tickets/$free/update", ['status' => 'in_progress', 'version' => $row($free)['version']])['body'], 'Assign or claim', 'cannot start work on an unassigned ticket');
$own = mk($emp, $pdo, 'OWN'); $t1->post("/tickets/$own/claim"); has($t2->postFollow("/tickets/$own/update", ['status' => 'in_progress', 'version' => $row($own)['version']])['body'], 'Only the assigned technician or a manager', 'another technician cannot start work on it'); eq($row($own)['status'], 'assigned', 'and the status did not change');
// ---------- 5. Work reports
has($t2->postFollow("/tickets/$a/worklog", ['work_type' => 'repair', 'description' => 'Not my ticket', 'minutes_spent' => 5])['body'], 'Only the assigned technician', 'another technician cannot log work on it');
$wl = sprintf('%08x-2222-4222-8222-%012x', random_int(1, 2 ** 31), random_int(1, 2 ** 40));
$t1->postFollow("/tickets/$a/worklog", ['work_type' => 'site_visit', 'description' => 'Checked the access point on floor 2', 'minutes_spent' => 45, 'next_step' => 'Replace patch lead', 'estimated_completion' => '2031-03-04T15:30', 'visible_to_requester' => 1, 'client_uuid' => $wl]);
$t1->postFollow("/tickets/$a/worklog", ['work_type' => 'diagnosis', 'description' => 'Secret internal finding about the switch', 'minutes_spent' => 20]);
$t1->postFollow("/tickets/$a/worklog", ['work_type' => 'site_visit', 'description' => 'Checked the access point on floor 2', 'minutes_spent' => 45, 'client_uuid' => $wl]); // duplicate retry
eq((int)$pdo->query("SELECT COUNT(*) FROM ticket_work_logs WHERE ticket_id=$a")->fetchColumn(), 2, 'work report retry with the same id is stored once');
eq((int)$pdo->query("SELECT SUM(minutes_spent) FROM ticket_work_logs WHERE ticket_id=$a")->fetchColumn(), 65, 'time adds up');
eq($row($a)['estimated_completion'], '2031-03-04 15:30:00', 'estimated completion saved on the ticket');
has($mgr->get("/tickets/$a")['body'], '1h 5m', 'staff see total time logged');
$ep = $emp->get("/tickets/$a")['body']; has($ep, 'Checked the access point', 'requester sees the shared update'); ok(!str_contains($ep, 'Secret internal finding'), 'requester never sees unshared work reports'); ok(!str_contains($ep, 'Time logged'), 'requester does not see time logged'); has($ep, 'Expected by', 'requester sees expected completion');
has($t1->postFollow("/tickets/$a/worklog", ['work_type' => 'repair', 'description' => 'x', 'minutes_spent' => 5])['body'], 'Describe what was done', 'too-short work report rejected');
has($t1->postFollow("/tickets/$a/worklog", ['work_type' => 'repair', 'description' => 'Valid text here', 'minutes_spent' => 99999])['body'], 'between 0 and 1440', 'absurd minutes rejected');
has($t1->postFollow("/tickets/$a/worklog", ['work_type' => 'nonsense', 'description' => 'Valid text here', 'minutes_spent' => 5])['body'], 'Choose a work type', 'unknown work type rejected');
has($t1->postFollow("/tickets/$a/worklog", ['work_type' => 'repair', 'description' => 'Valid text here', 'minutes_spent' => 5, 'estimated_completion' => 'not a date'])['body'], 'not a valid date', 'invalid completion date rejected');

// ---------- 6. Tasks, watchers, links, major incident, manager
$t1->postFollow("/tickets/$a/task", ['title' => 'Order patch lead', 'assigned_to' => $t1id]); $task = (int)$pdo->query("SELECT id FROM ticket_tasks WHERE ticket_id=$a")->fetchColumn(); ok($task > 0, 'task added');
$t1->post("/tickets/$a/task/$task/toggle"); eq((int)$pdo->query("SELECT is_done FROM ticket_tasks WHERE id=$task")->fetchColumn(), 1, 'task ticked'); eq((int)$pdo->query("SELECT done_by FROM ticket_tasks WHERE id=$task")->fetchColumn(), $t1id, 'task records who finished it');
eq($t1->post("/tickets/$free/task/$task/toggle")['code'], 302, 'task id from another ticket is rejected, not applied'); eq((int)$pdo->query("SELECT is_done FROM ticket_tasks WHERE id=$task")->fetchColumn(), 1, 'cross-ticket task toggle changed nothing');
$t2->post("/tickets/$a/watch", ['on' => 1]); eq((int)$pdo->query("SELECT COUNT(*) FROM ticket_watchers WHERE ticket_id=$a AND user_id=$t2id")->fetchColumn(), 1, 'technician can watch');
$before = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$t2id")->fetchColumn(); $t1->post("/tickets/$a/comment", ['body' => 'Watcher test note', 'internal' => 1, '_csrf' => $t1->csrf]); ok((int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$t2id")->fetchColumn() > $before, 'watchers are notified of activity');
$t2->post("/tickets/$a/watch", ['on' => 0]); eq((int)$pdo->query("SELECT COUNT(*) FROM ticket_watchers WHERE ticket_id=$a")->fetchColumn(), 0, 'watching can be stopped');
$ref = $row($free)['reference']; $t1->postFollow("/tickets/$a/link", ['reference' => $ref, 'link_type' => 'related']); eq((int)$pdo->query("SELECT COUNT(*) FROM ticket_links WHERE ticket_id=$a")->fetchColumn(), 1, 'tickets can be linked');
has($t1->postFollow("/tickets/$a/link", ['reference' => $ref, 'link_type' => 'related'])['body'], 'already linked', 'linking twice is refused'); has($t1->postFollow("/tickets/$a/link", ['reference' => 'TKT-0-0', 'link_type' => 'related'])['body'], 'No ticket has reference', 'unknown reference is refused');
$mgr->postFollow("/tickets/$a/major", ['on' => 1]); $r = $row($a); eq([(int)$r['major_incident'], $r['priority']], [1, 'critical'], 'manager declares a major incident (priority goes critical)');
ok((int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$t2id AND title LIKE 'MAJOR INCIDENT%'")->fetchColumn() > 0, 'major incident notifies technicians');
has($mgr->get('/tickets?queue=major')['body'], $row($a)['reference'], 'major incident queue lists it'); $mgr->post("/tickets/$a/major", ['on' => 0]); eq((int)$row($a)['major_incident'], 0, 'major incident can be cleared');
$mgr->postFollow("/tickets/$a/manager", ['manager_id' => $mgrid]); eq((int)$row($a)['assigned_manager_id'], $mgrid, 'manager in charge saved'); has($mgr->postFollow("/tickets/$a/manager", ['manager_id' => $empid])['body'], 'not a manager', 'an employee cannot be the manager');

// ---------- 7. Reassign / release
has($mgr->postFollow("/tickets/$a/assign", ['assignee_id' => $t2id])['body'], 'Give a reason', 'moving a ticket between technicians needs a reason');
$mgr->postFollow("/tickets/$a/assign", ['assignee_id' => $t2id, 'reason' => 'Shift change']); eq((int)$row($a)['assignee_id'], $t2id, 'manager reassigns');
$ar = $pdo->query("SELECT * FROM ticket_assignments WHERE ticket_id=$a AND assignment_type='reassign'")->fetch(); eq([(int)$ar['previous_assignee_id'], (int)$ar['new_assignee_id'], (int)$ar['assigned_by'], $ar['reason']], [$t1id, $t2id, $mgrid, 'Shift change'], 'assignment history records previous, new, who and why');
has($mgr->postFollow("/tickets/$a/assign", ['assignee_id' => $empid, 'reason' => 'x'])['body'], 'cannot work tickets', 'tickets cannot be assigned to an employee');
has($t1->postFollow("/tickets/$a/release", ['reason' => 'x'])['body'], 'Only the assigned', 'a technician cannot release someone else\'s ticket');
has($t2->postFollow("/tickets/$a/release", ['reason' => ''])['body'], 'Say why', 'release needs a reason'); $t2->postFollow("/tickets/$a/release", ['reason' => 'Out sick']);
$r = $row($a); eq([$r['assignee_id'], $r['status']], [null, 'open'], 'released ticket goes back to the queue');
has($t1->get('/tickets?queue=unassigned')['body'], $r['reference'], 'released ticket shows in the unassigned queue'); has($t1->postFollow("/tickets/$a/claim")['body'], 'You claimed', 'it can be claimed again');

// ---------- 8. Resolution is structured and mandatory
$t1->post("/tickets/$a/claim"); if ((int)$row($a)['assignee_id'] !== $t1id) { $mgr->post("/tickets/$a/assign", ['assignee_id' => $t1id, 'reason' => 'test']); }
$v = fn() => (int)$row($a)['version']; $full = ['outcome' => 'fixed', 'root_cause' => 'Loose patch lead', 'solution' => 'Replaced the patch lead and tested the port.', 'verification' => 'Pinged the gateway for 5 minutes with no loss.'];
foreach (['outcome' => 'Choose an outcome', 'solution' => 'Describe the solution', 'verification' => 'Say how you confirmed', 'root_cause' => 'Record the root cause'] as $miss => $msg) {
    $in = $full; $in[$miss] = ''; has($t1->postFollow("/tickets/$a/resolve", $in + ['version' => $v()])['body'], $msg, "resolve refuses a missing $miss"); eq($row($a)['status'] === 'resolved', false, "ticket not resolved without $miss");
}
$in = $full; $in['outcome'] = 'bogus'; has($t1->postFollow("/tickets/$a/resolve", $in)['body'], 'Choose an outcome', 'unknown outcome refused');
$in = $full; $in['solution'] = 'short'; has($t1->postFollow("/tickets/$a/resolve", $in)['body'], 'Describe the solution', 'one-word solution refused');
has($t1->postFollow("/tickets/$free/resolve", $full)['body'], 'Claim or assign', 'unassigned ticket cannot be resolved'); has($t2->postFollow("/tickets/$a/resolve", $full)['body'], 'Only the assigned', 'a different technician cannot resolve it');
has($t1->postFollow("/tickets/$a/resolve", $full + ['version' => 1])['body'], 'changed by someone else', 'resolve checks the version');
$t1->postFollow("/tickets/$a/resolve", $full + ['version' => $v()]); $r = $row($a);
eq([$r['status'], $r['outcome'], $r['root_cause'], (int)$r['resolved_by']], ['resolved', 'fixed', 'Loose patch lead', $t1id], 'structured resolution saved'); ok($r['resolved_at'] !== null, 'resolved_at set'); eq($r['resolution_notes'], $full['solution'], 'legacy resolution_notes mirrors the solution');
$ep = $emp->get("/tickets/$a")['body']; has($ep, 'IT marked this as resolved', 'requester is asked to confirm'); has($ep, 'Replaced the patch lead', 'requester sees the solution'); ok(!str_contains($ep, 'Loose patch lead'), 'requester does not see the root cause');
has($mgr->get("/tickets/$a")['body'], 'Loose patch lead', 'staff see the root cause');
has($t1->postFollow("/tickets/$a/worklog", ['work_type' => 'repair', 'description' => 'More work after resolve', 'minutes_spent' => 5])['body'], 'cannot be added', 'no work on a resolved ticket');
has($t1->postFollow("/tickets/$a/resolve", $full)['body'], 'cannot be resolved', 'a resolved ticket cannot be resolved again');

// ---------- 9. Requester confirms or reopens
has($t1->postFollow("/tickets/$a/confirm", ['decision' => 'accept'])['body'], 'Only the requester', 'staff cannot confirm on the requester\'s behalf');
has($emp->postFollow("/tickets/$a/confirm", ['decision' => 'reopen', 'comment' => ''])['body'], 'what is still wrong', 'reopening needs a reason'); eq($row($a)['status'], 'resolved', 'rejected reopen leaves it resolved');
$emp->postFollow("/tickets/$a/confirm", ['decision' => 'reopen', 'comment' => 'Wi-Fi dropped again this morning']); $r = $row($a);
eq([$r['status'], $r['reopen_reason'], $r['resolved_at']], ['reopened', 'Wi-Fi dropped again this morning', null], 'requester reopens with a reason'); has($t1->get("/tickets/$a")['body'], 'Wi-Fi dropped again', 'technician sees the reopen reason');
ok((int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$t1id AND title LIKE 'Ticket reopened%'")->fetchColumn() > 0, 'assignee is told it was reopened');
$t1->postFollow("/tickets/$a/resolve", ['outcome' => 'fixed', 'root_cause' => 'Faulty access point', 'solution' => 'Swapped the access point for a spare.', 'verification' => 'Connected a laptop for ten minutes.', 'version' => $v()]); eq($row($a)['status'], 'resolved', 'a reopened ticket can be resolved again');
$emp->postFollow("/tickets/$a/confirm", ['decision' => 'accept', 'rating' => 5, 'comment' => 'Thanks']); $r = $row($a); eq($r['status'], 'closed', 'requester accepts and the ticket closes'); ok($r['closed_at'] !== null, 'closed_at set');
eq((int)$pdo->query("SELECT rating FROM ticket_feedback WHERE ticket_id=$a")->fetchColumn(), 5, 'feedback stored');
has($emp->postFollow("/tickets/$a/comment", ['body' => 'late reply'])['body'], 'closed', 'no replies on a closed ticket');

// ---------- 10. Close and staff reopen
$b = mk($emp, $pdo, 'B'); $t1->post("/tickets/$b/claim"); $t1->post("/tickets/$b/resolve", ['outcome' => 'no_fault_found', 'solution' => 'Could not reproduce after testing.', 'verification' => 'Tested for an hour.']); eq($row($b)['status'], 'resolved', 'no-fault outcome resolves without a root cause');
eq($t1->post("/tickets/$b/close")['code'], 403, 'technician cannot close'); $mgr->postFollow("/tickets/$b/close"); eq($row($b)['status'], 'closed', 'manager closes a resolved ticket'); has($mgr->postFollow("/tickets/$b/close")['body'], 'Only resolved', 'closing twice refused');
eq($t1->post("/tickets/$b/reopen", ['reason' => 'because'])['code'], 403, 'technician cannot reopen closed tickets');
has($mgr->postFollow("/tickets/$b/reopen", ['reason' => ''])['body'], 'Say why', 'staff reopen needs a reason'); $mgr->postFollow("/tickets/$b/reopen", ['reason' => 'Problem returned on Monday']); eq($row($b)['status'], 'reopened', 'manager reopens a closed ticket');
$c = mk($emp, $pdo, 'C'); $t1->post("/tickets/$c/claim"); $t1->postFollow("/tickets/$c/update", ['status' => 'cancelled', 'reason' => 'Raised by mistake', 'version' => $row($c)['version']]); eq($row($c)['status'], 'cancelled', 'cancel with a reason'); has($mgr->postFollow("/tickets/$c/assign", ['assignee_id' => $t2id, 'reason' => 'x'])['body'], 'cannot be assigned', 'cancelled tickets cannot be assigned');

// ---------- 11. Duplicates
$d1 = mk($emp, $pdo, 'D1'); $d2 = mk($emp, $pdo, 'D2'); $t1->post("/tickets/$d2/claim");
$t1->postFollow("/tickets/$d2/duplicate", ['reference' => $row($d1)['reference']]); $r = $row($d2); eq([$r['status'], $r['outcome'], (int)$r['duplicate_of_id']], ['resolved', 'duplicate', $d1], 'duplicate is resolved and points at the original');
has($t1->postFollow("/tickets/$d1/duplicate", ['reference' => $row($d1)['reference']])['body'], 'cannot duplicate itself', 'a ticket cannot duplicate itself');

// ---------- 12. Queues and visibility
has($t1->get('/tickets?queue=unassigned')['body'], $row($free)['reference'], 'unassigned queue lists open work'); has($t1->get('/tickets?queue=mine')['body'], $row($b)['reference'], 'my tickets queue lists my work');
ok(!str_contains($t2->get('/tickets?queue=mine')['body'], $row($d2)['reference']), 'my tickets queue does not list other people\'s work');
ok(!str_contains($emp->get('/tickets?queue=unassigned')['body'], 'queue=unassigned'), 'employee queue parameter ignored (no queue tabs)'); ok(!str_contains($emp->get('/tickets')['body'], 'Awaiting confirmation'), 'employees do not get staff queue tabs');
has($mgr->get('/tickets/workload')['body'], 'Test Technician Two', 'workload lists technicians'); has($mgr->get('/tickets?queue=overdue')['body'], 'Helpdesk', 'overdue queue renders');
$other = new Client($BASE); $pdo->prepare('UPDATE users SET status="active" WHERE id=?')->execute([$empid]); $emp2 = $pdo->query("SELECT id FROM users WHERE email='test.knowledge_editor@example.test'")->fetchColumn(); $ke = new Client($BASE); $ke->login('test.knowledge_editor@example.test');
eq($ke->get("/tickets/$a")['code'], 404, 'another employee cannot open my ticket'); eq($ke->get("/tickets/$a/print")['code'], 404, 'nor print it'); eq($ke->post("/tickets/$a/comment", ['body' => 'hi'])['code'], 404, 'nor comment on it');

// ---------- 13. Print report
$p = $mgr->get("/tickets/$a/print"); eq($p['code'], 200, 'staff print report'); has($p['body'], $row($a)['reference'], 'print shows reference'); has($p['body'], 'Swapped the access point', 'print shows the solution'); has($p['body'], 'Faulty access point', 'print shows root cause to staff');
$pe = $emp->get("/tickets/$a/print"); eq($pe['code'], 200, 'requester can print their own ticket'); ok(!str_contains($pe['body'], 'Watcher test note') && !str_contains($pe['body'], 'Secret internal finding') && !str_contains($pe['body'], 'Faulty access point'), 'requester print hides internal notes, work and root cause');

// ---------- 14. XSS and injection
$x = mk($emp, $pdo, 'XSS', ['subcategory' => '<img src=x onerror=alert(1)>', 'room' => '"><script>alert(1)</script>']); $pg = $t1->get("/tickets/$x")['body']; ok(!str_contains($pg, '<img src=x') && !str_contains($pg, '"><script>alert(1)'), 'ticket fields are escaped on the page'); ok(!str_contains($t1->get("/tickets/$x/print")['body'], '<script>alert(1)'), 'and on the print report');
eq($mgr->get("/tickets?q=" . urlencode("' OR 1=1 --"))['code'], 200, 'search is injection safe');

// ---------- 15. Migration runner and guard
eq($adm->get('/admin/migrations')['code'], 200, 'super admin sees the migration screen'); has($adm->get('/admin/migrations')['body'], 'helpdesk', 'screen lists 0002'); has($adm->get('/admin/migrations')['body'], 'up to date', 'and says the database is up to date');
foreach (['it_manager' => $mgr, 'it_technician' => $t1, 'employee' => $emp, 'auditor' => $aud] as $role => $cl) { eq($cl->get('/admin/migrations')['code'], 403, "$role cannot open the migration screen"); eq($cl->post('/admin/migrations/run')['code'], 403, "$role cannot run migrations"); }
$msg = $adm->postFollow('/admin/migrations/run', ['version' => 2])['body']; has($msg, 'already applied', 'a migration that ran is refused a second time');
eq((int)$pdo->query('SELECT COUNT(*) FROM schema_migrations WHERE version=2 AND status="ok"')->fetchColumn(), 1, 'exactly one record for 0002');
$pdo->exec('UPDATE settings SET `value`="1" WHERE `key`="schema_version"'); $pdo->exec('DELETE FROM schema_migrations WHERE version=2');
$g = $adm->get('/tickets'); eq([$g['code'], str_contains((string)$g['loc'], '/admin/migrations')], [302, true], 'outdated schema sends the super admin to the migration screen');
$g = $emp->get('/tickets'); eq($g['code'], 503, 'outdated schema shows everyone else a maintenance notice'); has($g['body'], 'being updated', 'with a plain message'); eq($emp->get('/login')['code'] === 200 || $emp->get('/login')['code'] === 302, true, 'sign-in still reachable while updating');
has($adm->postFollow('/admin/migrations/run', [])['body'], 'applied', 'super admin runs the waiting update'); $top = max(array_map(fn($f) => (int)basename($f), glob(dirname(__DIR__) . '/itoms_private/database/migrations/[0-9][0-9][0-9][0-9]_*.sql')));
eq((int)$pdo->query('SELECT `value` FROM settings WHERE `key`="schema_version"')->fetchColumn(), $top, 'schema version returns to the highest applied migration');
eq((int)$pdo->query('SELECT COUNT(*) FROM tickets WHERE subject LIKE "TEST-HD-%" AND requester_name IS NULL')->fetchColumn(), 0, 're-applying 0002 kept existing ticket data'); eq($emp->get('/tickets')['code'], 200, 'service restored after the update');

exit(report('helpdesk'));
