<?php
namespace ITOMS;
class MonitoringController extends Controller {
    public function index(): void {
        $svcs = Database::all('SELECT s.*, (SELECT COUNT(*) FROM incidents i WHERE i.service_id=s.id AND i.status<>"resolved") open_incidents FROM monitored_services s ORDER BY s.name');
        foreach ($svcs as &$s) { $s['uptime'] = MonitoringService::uptime((int)$s['id'], 30); } unset($s);
        $inc = Database::all('SELECT i.*, s.name service FROM incidents i JOIN monitored_services s ON s.id=i.service_id ORDER BY i.status="resolved", i.started_at DESC LIMIT 10');
        $this->view('monitoring/index', ['svcs' => $svcs, 'incidents' => $inc]);
    }
    public function store(): void {
        $d = $this->validate(['name' => 'required|max:150', 'kind' => 'required|in:website,cloud,api,other', 'url' => 'required|max:500|url', 'expected_status' => 'required|int', 'timeout_seconds' => 'required|int', 'degraded_ms' => 'int'], '/monitoring');
        $g = UrlGuard::validate($d['url']); if (!$g['ok']) { $_SESSION['_old'] = $_POST; flash('error', 'Cannot monitor that address: ' . $g['error']); Response::redirect('/monitoring'); }
        $d['expected_status'] = max(100, min(599, (int)$d['expected_status'])); $d['timeout_seconds'] = max(2, min(15, (int)$d['timeout_seconds'])); $d['degraded_ms'] = max(200, min(30000, (int)($d['degraded_ms'] ?: 2000)));
        $id = Database::insert('monitored_services', $d + ['created_by' => Auth::id()]); AuditService::log('service.create', 'service', (string)$id, $d['name']);
        flash('success', 'Service added. Run a check to record its first result.'); Response::redirect("/monitoring/$id");
    }
    public function show(string $id): void {
        $s = Service::findOrFail((int)$id);
        $this->view('monitoring/show', ['s' => $s, 'u7' => MonitoringService::uptime((int)$id, 7), 'u30' => MonitoringService::uptime((int)$id, 30), 'u90' => MonitoringService::uptime((int)$id, 90),
            'checks' => Database::all('SELECT * FROM uptime_checks WHERE service_id=? ORDER BY id DESC LIMIT 40', [$id]),
            'series' => array_reverse(Database::all('SELECT checked_at, state, response_ms FROM uptime_checks WHERE service_id=? ORDER BY id DESC LIMIT 60', [$id])),
            'incidents' => Database::all('SELECT * FROM incidents WHERE service_id=? ORDER BY id DESC LIMIT 15', [$id]),
            'updates' => Database::all('SELECT u.*, x.full_name FROM incident_updates u LEFT JOIN users x ON x.id=u.user_id WHERE u.incident_id IN (SELECT id FROM incidents WHERE service_id=?) ORDER BY u.id DESC LIMIT 40', [$id]),
            'newToken' => $_SESSION['_new_token'][$id] ?? null]);
        unset($_SESSION['_new_token'][$id]);
    }
    public function check(string $id): void {
        $s = Service::findOrFail((int)$id);
        $r = MonitoringService::check($s, 'manual'); AuditService::log('service.check', 'service', (string)$id, $r['state']);
        flash($r['state'] === 'down' ? 'error' : 'success', 'Manual check: ' . label('SERVICE_STATES', $r['state']) . ($r['http_status'] ? ' (HTTP ' . $r['http_status'] . ')' : '') . ($r['response_ms'] !== null ? ', ' . $r['response_ms'] . ' ms' : '') . ($r['error'] ? ' — ' . $r['error'] : ''));
        Response::redirect("/monitoring/$id");
    }
    public function toggle(string $id): void {
        $s = Service::findOrFail((int)$id); Database::update('monitored_services', ['enabled' => $s['enabled'] ? 0 : 1, 'current_state' => $s['enabled'] ? 'unknown' : $s['current_state']], 'id=?', [$id]);
        flash('success', $s['enabled'] ? 'Monitoring disabled.' : 'Monitoring enabled.'); Response::redirect("/monitoring/$id");
    }
    public function delete(string $id): void { $s = Service::findOrFail((int)$id); Database::exec('DELETE FROM monitored_services WHERE id=?', [$id]); AuditService::log('service.delete', 'service', $id, $s['name']); flash('success', 'Service removed.'); Response::redirect('/monitoring'); }
    public function token(string $id): void { Service::findOrFail((int)$id); $_SESSION['_new_token'][$id] = MonitoringService::newToken((int)$id); AuditService::log('service.token', 'service', $id); Response::redirect("/monitoring/$id"); }
    public function incidentUpdate(string $id): void {
        $i = Database::one('SELECT * FROM incidents WHERE id=?', [(int)$id]); if (!$i) { Response::abort(404); }
        $st = (string)($_POST['status'] ?? ''); $msg = trim((string)($_POST['message'] ?? ''));
        if (!in_array($st, ['investigating', 'identified', 'monitoring', 'resolved'], true) || $msg === '') { flash('error', 'Choose a status and write an update.'); Response::redirect('/monitoring/' . $i['service_id']); }
        Database::insert('incident_updates', ['incident_id' => $i['id'], 'status' => $st, 'message' => mb_substr($msg, 0, 2000), 'user_id' => Auth::id()]);
        Database::update('incidents', ['status' => $st, 'resolved_at' => $st === 'resolved' ? now_utc() : null], 'id=?', [$i['id']]);
        flash('success', 'Incident updated.'); Response::redirect('/monitoring/' . $i['service_id']);
    }
    /** POST /api/monitoring/ingest — bearer token per service. Records a result produced elsewhere (VPS, uptime robot, GitHub Action). */
    public function ingest(): void {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($h === '' && function_exists('getallheaders')) { foreach (getallheaders() as $k => $v) { if (strcasecmp($k, 'Authorization') === 0) { $h = $v; } elseif (strcasecmp($k, 'X-ITOMS-Token') === 0) { $_SERVER['HTTP_X_ITOMS_TOKEN'] = $v; } } } // some hosts strip Authorization; X-ITOMS-Token is the documented fallback
        $tok = preg_match('/^Bearer\s+([0-9a-f]{48})$/i', $h, $m) ? $m[1] : ($_SERVER['HTTP_X_ITOMS_TOKEN'] ?? '');
        $s = preg_match('/^[0-9a-f]{48}$/i', $tok) ? Database::one('SELECT * FROM monitored_services WHERE ingest_token_hash=? AND enabled=1', [hash('sha256', strtolower($tok))]) : null;
        if (!$s) { usleep(300000); $this->json(['ok' => false, 'error' => 'Unauthorized'], 401); }
        $last = Database::val('SELECT MAX(checked_at) FROM uptime_checks WHERE service_id=? AND source="external"', [$s['id']]);
        if ($last && time() - strtotime($last . ' UTC') < 20) { $this->json(['ok' => false, 'error' => 'Rate limited: at most one result per 20 seconds.'], 429); }
        $b = json_decode(file_get_contents('php://input', false, null, 0, 4096) ?: '', true);
        if (!is_array($b)) { $this->json(['ok' => false, 'error' => 'JSON body required'], 400); }
        $http = isset($b['http_status']) ? (int)$b['http_status'] : null; $ms = isset($b['response_ms']) ? max(0, min(600000, (int)$b['response_ms'])) : null;
        $state = $b['state'] ?? null;
        if (!in_array($state, ['operational', 'degraded', 'down'], true)) { $this->json(['ok' => false, 'error' => 'state must be operational, degraded or down'], 422); }
        $at = null; if (!empty($b['checked_at']) && ($ts = strtotime((string)$b['checked_at'])) && $ts <= time() + 60 && $ts > time() - 86400) { $at = gmdate('Y-m-d H:i:s', $ts); }
        $r = MonitoringService::record($s, $state, $http, $ms, isset($b['error']) ? mb_substr(strip_tags((string)$b['error']), 0, 255) : null, 'external', null, $at);
        $this->json(['ok' => true, 'recorded' => $r['state']]);
    }
}
