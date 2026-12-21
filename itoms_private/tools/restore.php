<?php
// Usage: php tools/restore.php storage/backups/itoms-db-XXXX.sql.gz [--yes]
// Streams a backup (one SQL statement per line) into the configured database. DESTRUCTIVE: drops and recreates tables.
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
define('ITOMS_ROOT', dirname(__DIR__)); require ITOMS_ROOT . '/app/bootstrap.php';
if (($o = getenv('RESTORE_DB_NAME')) !== false && $o !== '') { $GLOBALS['itoms_config']['db']['name'] = $o; } // optional: restore into a different database (used by the test-suite)
$file = $argv[1] ?? null; if (!$file || !is_file($file)) { exit("Usage: php tools/restore.php <backup.sql.gz> [--yes]\n"); }
if (!in_array('--yes', $argv, true)) { echo "This REPLACES all data in database '" . config('db.name') . "'. Type RESTORE to continue: "; if (trim(fgets(STDIN)) !== 'RESTORE') { exit("Aborted.\n"); } }
$pdo = ITOMS\Database::pdo(); $gz = gzopen($file, 'rb'); $n = 0; $complete = false;
while (($line = gzgets($gz)) !== false) {
    $line = trim($line); if ($line === '') { continue; }
    if ($line === '-- ITOMS BACKUP COMPLETE') { $complete = true; continue; }
    if (str_starts_with($line, '--')) { continue; }
    $pdo->exec($line); $n++;
}
gzclose($gz);
echo $complete ? "Restored $n statements. Backup was complete.\n" : "WARNING: executed $n statements but the completion marker was missing — the backup may be truncated.\n";
exit($complete ? 0 : 2);
