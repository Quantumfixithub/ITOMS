<?php
namespace ITOMS;
/**
 * Applies database/migrations/NNNN_name.sql in order. Works from a browser (InfinityFree has no CLI).
 * - Uses its own PDO so the installer and tests can use it before the app is fully booted.
 * - Each version is recorded in schema_migrations only after all of its statements succeeded.
 * - A version that is already recorded is never run again. A failed version is recorded as failed and can be retried;
 *   every migration statement is written to be idempotent, so a retry after a partial failure is safe.
 * - MySQL DDL is not transactional, so this does NOT pretend to roll back. Take a backup first (the screen says so).
 */
class MigrationService {
    public function __construct(private \PDO $pdo, private ?string $dir = null) { $this->dir ??= ITOMS_ROOT . '/database/migrations'; }

    public function ensureTable(): void {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (version INT UNSIGNED NOT NULL PRIMARY KEY, name VARCHAR(120) NOT NULL, status ENUM("ok","failed") NOT NULL, statements INT UNSIGNED NOT NULL DEFAULT 0, duration_ms INT UNSIGNED NOT NULL DEFAULT 0, error TEXT NULL, applied_by INT UNSIGNED NULL, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }
    private array $dupes = [];
    public function files(): array {
        $out = []; $this->dupes = [];
        foreach (glob($this->dir . '/[0-9][0-9][0-9][0-9]_*.sql') ?: [] as $f) {
            if (!preg_match('/^(\d{4})_(.+)\.sql$/', basename($f), $m)) { continue; }
            $v = (int)$m[1];
            if (isset($out[$v])) { $this->dupes[$v] ??= [basename($out[$v]['file'])]; $this->dupes[$v][] = basename($f); continue; }
            $out[$v] = ['version' => $v, 'name' => $m[2], 'file' => $f];
        }
        ksort($out); return $out;
    }
    /** Version numbers used by more than one file (a stale file left over from an older upload). Version => file names. */
    public function duplicates(): array { $this->files(); return $this->dupes; }
    /** schema_version in settings is the baseline marker; anything at or below it counts as applied. */
    public function baseline(): int {
        try { return (int)$this->pdo->query('SELECT `value` FROM settings WHERE `key`="schema_version"')->fetchColumn(); } catch (\Throwable) { return 0; }
    }
    public function status(): array {
        $this->ensureTable(); $base = $this->baseline();
        $rec = []; foreach ($this->pdo->query('SELECT * FROM schema_migrations')->fetchAll(\PDO::FETCH_ASSOC) as $r) { $rec[(int)$r['version']] = $r; }
        $rows = [];
        foreach ($this->files() as $v => $f) {
            $r = $rec[$v] ?? null;
            $state = $r ? $r['status'] : ($v <= $base && !$this->hasHigherRecord($rec, $v) ? 'baseline' : 'pending');
            $rows[] = $f + ['state' => $state, 'record' => $r];
        }
        return $rows;
    }
    /** A version below the baseline counts as already applied only when nothing after it was applied by this runner. Otherwise it was skipped. */
    private function hasHigherRecord(array $rec, int $v): bool { foreach ($rec as $rv => $_) { if ($rv > $v) { return true; } } return false; }
    public function current(): int { return $this->baseline(); }
    public function isOutdated(): bool { return $this->baseline() < ITOMS_SCHEMA_VERSION || $this->duplicates() || count($this->pending()) > 0; }
    public function pending(): array { return array_values(array_filter($this->status(), fn($r) => in_array($r['state'], ['pending', 'failed'], true))); }

    /** Runs one version. Returns [ok, message]. */
    public function apply(int $version, ?int $by = null): array {
        $files = $this->files(); if (!isset($files[$version])) { return [false, "Migration $version does not exist."]; }
        if (isset($this->dupes[$version])) { return [false, 'Two files use version ' . sprintf('%04d', $version) . ' (' . implode(' and ', $this->dupes[$version]) . '). Delete the stale one from database/migrations and try again.']; }
        $lock = (int)$this->pdo->query("SELECT GET_LOCK('itoms_migrate', 0)")->fetchColumn();
        if (!$lock) { return [false, 'Another migration is already running. Wait a minute and refresh.']; }
        try {
            $this->ensureTable();
            $done = $this->pdo->prepare('SELECT status FROM schema_migrations WHERE version=?'); $done->execute([$version]);
            if ($done->fetchColumn() === 'ok') { return [false, "Migration $version was already applied and will not run again."]; }
            $prev = array_keys(array_filter($this->files(), fn($f) => $f['version'] < $version));
            foreach ($prev as $pv) { // order matters: refuse to skip ahead
                $st = $this->stateOf($pv); if (!in_array($st, ['ok', 'baseline'], true)) { return [false, "Apply migration " . sprintf('%04d', $pv) . " first."]; }
            }
            $f = $files[$version]; $t0 = microtime(true); $n = 0;
            $sql = preg_replace('/^\s*--.*$/m', '', (string)file_get_contents($f['file']));
            try {
                foreach (array_filter(array_map('trim', preg_split('/;\s*\n/', $sql))) as $stmt) { $this->pdo->exec($stmt); $n++; }
                $hook = preg_replace('/\.sql$/', '.php', $f['file']);
                require_once ITOMS_ROOT . '/database/seeds/BaseSeeder.php';
                if (is_file($hook)) { $fn = require $hook; $fn($this->pdo); }
            } catch (\Throwable $e) {
                $msg = $e->getMessage(); Logger::error("migration $version failed at statement " . ($n + 1) . ': ' . $msg);
                $this->record($version, $f['name'], 'failed', $n, $t0, mb_substr($msg, 0, 2000), $by);
                return [false, 'Migration ' . sprintf('%04d', $version) . ' stopped at statement ' . ($n + 1) . ': ' . $msg . ' Nothing was marked as done. Fix the cause and run it again (it is safe to repeat).'];
            }
            $this->record($version, $f['name'], 'ok', $n, $t0, null, $by);
            $this->recomputeVersion();
            return [true, 'Migration ' . sprintf('%04d', $version) . " applied ($n statements)."];
        } finally { $this->pdo->query("SELECT RELEASE_LOCK('itoms_migrate')"); }
    }
    public function applyAll(?int $by = null): array {
        $msgs = [];
        foreach ($this->pending() as $m) { [$ok, $msg] = $this->apply($m['version'], $by); $msgs[] = $msg; if (!$ok) { return [false, $msgs]; } }
        return [true, $msgs];
    }
    /** schema_version = highest version N such that every version up to N is applied (or baseline). A gap stops it, so a skipped migration keeps the guard on. */
    public function recomputeVersion(): int {
        $v = 0;
        foreach ($this->files() as $n => $_) { if (in_array($this->stateOf($n), ['ok', 'baseline'], true)) { $v = $n; } else { break; } }
        $this->pdo->prepare('REPLACE INTO settings (`key`,`value`) VALUES ("schema_version", ?)')->execute([(string)$v]); return $v;
    }
    private function stateOf(int $v): string {
        $s = $this->pdo->prepare('SELECT status FROM schema_migrations WHERE version=?'); $s->execute([$v]); $st = $s->fetchColumn();
        if ($st) { return $st; }
        $rec = []; foreach ($this->pdo->query('SELECT version FROM schema_migrations')->fetchAll(\PDO::FETCH_COLUMN) as $rv) { $rec[(int)$rv] = 1; }
        return $v <= $this->baseline() && !$this->hasHigherRecord($rec, $v) ? 'baseline' : 'pending';
    }
    private function record(int $v, string $name, string $status, int $n, float $t0, ?string $err, ?int $by): void {
        $this->pdo->prepare('REPLACE INTO schema_migrations (version,name,status,statements,duration_ms,error,applied_by) VALUES (?,?,?,?,?,?,?)')->execute([$v, $name, $status, $n, (int)((microtime(true) - $t0) * 1000), $err, $by]);
    }
}
