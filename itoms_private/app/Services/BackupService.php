<?php
namespace ITOMS;
/**
 * Resumable database backup. A job is advanced in short steps (default 10 s budget), so a large database never
 * depends on one long PHP request. Backups live in storage/backups (private, denied by .htaccess, never served by a public route).
 * Format: one SQL statement per line, so restore can stream it. Ends with a completion marker used by verify().
 */
class BackupService {
    const MARKER = '-- ITOMS BACKUP COMPLETE';
    public static function dir(): string { $d = ITOMS_ROOT . '/storage/backups'; if (!is_dir($d)) { @mkdir($d, 0750, true); } return $d; }
    public static function start(): array {
        $id = bin2hex(random_bytes(6));
        $tables = array_map('current', Database::pdo()->query('SHOW FULL TABLES WHERE Table_type="BASE TABLE"')->fetchAll(\PDO::FETCH_NUM));
        $job = ['id' => $id, 'tables' => $tables, 'ti' => 0, 'offset' => 0, 'rows' => 0, 'stamp' => gmdate('Ymd-His')];
        file_put_contents(self::part($id), "-- ITOMS database backup " . gmdate('c') . " (ITOMS " . ITOMS_VERSION . ")\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET time_zone='+00:00';\n");
        self::save($job); return $job;
    }
    private static function part(string $id): string { return self::dir() . '/.job-' . preg_replace('/\W/', '', $id) . '.part'; }
    private static function jobFile(string $id): string { return self::dir() . '/.job-' . preg_replace('/\W/', '', $id) . '.json'; }
    private static function save(array $j): void { file_put_contents(self::jobFile($j['id']), json_encode($j)); }
    public static function load(string $id): ?array { $f = self::jobFile($id); return is_file($f) ? json_decode(file_get_contents($f), true) : null; }

    /** Advance a job. Returns progress; when done=true the backup row exists. */
    public static function step(string $id, int $budget = 10, int $batch = 250): array {
        $job = self::load($id); if (!$job) { return ['error' => 'Backup job not found.']; }
        $t0 = microtime(true); $pdo = Database::pdo(); $out = fopen(self::part($id), 'ab');
        while ($job['ti'] < count($job['tables']) && microtime(true) - $t0 < $budget) {
            $tbl = $job['tables'][$job['ti']]; $q = '`' . str_replace('`', '``', $tbl) . '`';
            if ($job['offset'] === 0) {
                $create = $pdo->query("SHOW CREATE TABLE $q")->fetch(\PDO::FETCH_NUM)[1];
                fwrite($out, "DROP TABLE IF EXISTS $q;\n" . str_replace("\n", ' ', $create) . ";\n");
            }
            $pk = $pdo->query("SHOW KEYS FROM $q WHERE Key_name='PRIMARY'")->fetchAll();
            $order = $pk ? ' ORDER BY ' . implode(',', array_map(fn($k) => '`' . $k['Column_name'] . '`', $pk)) : '';
            $rows = $pdo->query("SELECT * FROM $q$order LIMIT $batch OFFSET {$job['offset']}")->fetchAll(\PDO::FETCH_ASSOC);
            if ($rows) {
                $cols = '`' . implode('`,`', array_keys($rows[0])) . '`'; $vals = [];
                foreach ($rows as $r) { $vals[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')'; }
                fwrite($out, "INSERT INTO $q ($cols) VALUES " . implode(',', $vals) . ";\n");
                $job['offset'] += count($rows); $job['rows'] += count($rows);
            }
            if (count($rows) < $batch) { $job['ti']++; $job['offset'] = 0; }
        }
        fclose($out); self::save($job);
        $total = max(1, count($job['tables']));
        if ($job['ti'] < count($job['tables'])) { return ['done' => false, 'id' => $id, 'pct' => (int)floor($job['ti'] / $total * 100), 'table' => $job['tables'][$job['ti']], 'rows' => $job['rows']]; }
        return self::finish($job);
    }
    private static function finish(array $job): array {
        $part = self::part($job['id']); file_put_contents($part, "SET FOREIGN_KEY_CHECKS=1;\n" . self::MARKER . "\n", FILE_APPEND);
        $name = 'itoms-db-' . $job['stamp'] . '-' . substr($job['id'], 0, 6) . '.sql.gz';
        $gz = gzopen(self::dir() . '/' . $name, 'wb9'); $in = fopen($part, 'rb');
        while (!feof($in)) { gzwrite($gz, fread($in, 1048576)); } fclose($in); gzclose($gz);
        @unlink($part); @unlink(self::jobFile($job['id']));
        $path = self::dir() . '/' . $name;
        $bid = Database::insert('system_backups', ['filename' => $name, 'kind' => 'database', 'size_bytes' => filesize($path), 'sha256' => hash_file('sha256', $path), 'created_by' => Auth::id()]);
        AuditService::log('backup.create', 'backup', (string)$bid, $name);
        return ['done' => true, 'pct' => 100, 'backup_id' => $bid, 'file' => $name, 'rows' => $job['rows']];
    }
    /** Zip of uploaded files (private attachments). Needs the zip extension; returns null if unavailable or nothing to save. */
    public static function filesBackup(): ?int {
        if (!class_exists('ZipArchive')) { return null; }
        $src = ITOMS_ROOT . '/storage/private_uploads'; $files = array_filter(glob($src . '/*') ?: [], fn($f) => is_file($f) && basename($f) !== '.gitkeep');
        if (!$files) { return null; }
        $name = 'itoms-files-' . gmdate('Ymd-His') . '.zip'; $path = self::dir() . '/' . $name;
        $z = new \ZipArchive(); if ($z->open($path, \ZipArchive::CREATE) !== true) { return null; }
        foreach ($files as $f) { $z->addFile($f, basename($f)); } $z->close();
        $id = Database::insert('system_backups', ['filename' => $name, 'kind' => 'files', 'size_bytes' => filesize($path), 'sha256' => hash_file('sha256', $path), 'created_by' => Auth::id()]);
        AuditService::log('backup.create', 'backup', (string)$id, $name); return $id;
    }
    public static function path(array $b): string { return self::dir() . '/' . basename($b['filename']); }
    /** Re-read the file: checksum, gzip integrity, completion marker, table count. */
    public static function verify(array $b): array {
        $p = self::path($b); if (!is_file($p)) { return [false, 'File is missing from storage.']; }
        if (hash_file('sha256', $p) !== $b['sha256']) { return [false, 'Checksum mismatch: file changed since it was created.']; }
        if ($b['kind'] === 'files') {
            $z = new \ZipArchive(); if ($z->open($p, \ZipArchive::CHECKCONS) !== true) { return [false, 'Zip archive is damaged.']; }
            $n = $z->numFiles; $z->close(); Database::update('system_backups', ['verified_at' => now_utc()], 'id=?', [$b['id']]); return [true, "Archive OK ($n files)."];
        }
        $gz = @gzopen($p, 'rb'); if (!$gz) { return [false, 'Not a valid gzip file.']; }
        $tables = 0; $last = '';
        while (($line = gzgets($gz)) !== false) { if (str_starts_with($line, 'CREATE TABLE')) { $tables++; } if (trim($line) !== '') { $last = trim($line); } }
        $ok = gzeof($gz); gzclose($gz);
        if (!$ok || $last !== self::MARKER) { return [false, 'Backup is incomplete (completion marker missing).']; }
        Database::update('system_backups', ['verified_at' => now_utc()], 'id=?', [$b['id']]);
        return [true, "Checksum, compression and completion marker OK ($tables tables)."];
    }
    public static function delete(array $b): void { @unlink(self::path($b)); Database::exec('DELETE FROM system_backups WHERE id=?', [$b['id']]); AuditService::log('backup.delete', 'backup', (string)$b['id'], $b['filename']); }
}
