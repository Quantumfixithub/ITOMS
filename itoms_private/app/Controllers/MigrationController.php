<?php
namespace ITOMS;
class MigrationController extends Controller {
    private function svc(): MigrationService { return new MigrationService(Database::pdo()); }
    public function index(): void { $s = $this->svc(); $this->view('admin/migrations', ['rows' => $s->status(), 'dupes' => $s->duplicates(), 'current' => $s->current(), 'target' => ITOMS_SCHEMA_VERSION]); }
    public function run(): void {
        $s = $this->svc(); $v = (int)($_POST['version'] ?? 0);
        [$ok, $msg] = $v > 0 ? $s->apply($v, Auth::id()) : (function () use ($s) { [$ok, $m] = $s->applyAll(Auth::id()); return [$ok, implode(' ', $m) ?: 'Nothing to apply.']; })();
        if ($ok) { AuditService::log('migration.apply', 'schema', (string)$v, $msg); }
        flash($ok ? 'success' : 'error', $msg); Response::redirect('/admin/migrations');
    }
}
