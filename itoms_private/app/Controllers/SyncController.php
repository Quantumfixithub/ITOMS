<?php
namespace ITOMS;
class SyncController extends Controller {
    public function dashboard(): void { $this->view('settings/sync', ['ops' => Database::all('SELECT * FROM sync_operations WHERE user_id=? ORDER BY id DESC LIMIT 20', [Auth::id()])]); }
    public function session(): void { $this->json(['ok' => true, 'csrf' => CSRF::token(), 'user' => ['id' => Auth::id(), 'name' => user()['full_name']]]); }
    public function bootstrap(): void { $this->json(['ok' => true] + SyncService::bootstrap()); }
    public function push(): void {
        CsrfMiddleware::handle();
        $b = json_decode(file_get_contents('php://input', false, null, 0, 262144) ?: '', true);
        if (!is_array($b) || !preg_match('/^[0-9a-f-]{36}$/i', (string)($b['device'] ?? '')) || !is_array($b['ops'] ?? null)) { $this->json(['ok' => false, 'error' => 'Bad request'], 400); }
        $dev = $b['device'];
        Database::exec('INSERT INTO sync_devices (device_uuid, user_id, label, last_sync_at) VALUES (?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE last_sync_at=UTC_TIMESTAMP()', [$dev, Auth::id(), mb_substr((string)($b['label'] ?? ''), 0, 120)]);
        $res = []; foreach (array_slice($b['ops'], 0, 25) as $op) { $res[] = SyncService::apply(is_array($op) ? $op : [], $dev); }
        $this->json(['ok' => true, 'results' => $res]);
    }
}
