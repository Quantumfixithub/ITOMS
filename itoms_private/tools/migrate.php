<?php
// Usage: php tools/migrate.php   — applies database/migrations/NNNN_*.sql newer than settings.schema_version.
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
define('ITOMS_ROOT', dirname(__DIR__)); require ITOMS_ROOT . '/app/bootstrap.php';
$pdo = ITOMS\Database::pdo(); $cur = (int)ITOMS\Database::setting('schema_version', 1); $done = 0;
$files = glob(ITOMS_ROOT . '/database/migrations/[0-9][0-9][0-9][0-9]_*.sql'); sort($files);
foreach ($files as $f) { $n = (int)basename($f); if ($n <= $cur) { continue; } $pdo->exec(file_get_contents($f)); $pdo->prepare('REPLACE INTO settings (`key`,`value`) VALUES ("schema_version",?)')->execute([(string)$n]); echo "Applied $n\n"; $done++; }
echo $done ? "Done.\n" : "Database is up to date (schema version $cur).\n";
