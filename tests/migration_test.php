<?php
// Migration runner safety: skipped versions, stale duplicate files, order. Uses a temp folder of fake migrations (TEST database only).
define('ITOMS_ROOT', dirname(__DIR__) . '/itoms_private'); require ITOMS_ROOT . '/app/bootstrap.php';
require __DIR__ . '/bootstrap.php';
require_once ITOMS_ROOT . '/database/seeds/BaseSeeder.php';
$svc = fn(string $dir) => new ITOMS\MigrationService($pdo, $dir);
$dir = sys_get_temp_dir() . '/itoms_mig_' . bin2hex(random_bytes(4)); mkdir($dir);
$mk = fn(string $n, string $sql) => file_put_contents("$dir/$n", $sql);
$baseOrig = (string)$pdo->query('SELECT `value` FROM settings WHERE `key`="schema_version"')->fetchColumn();
$setBase = fn(int $v) => $pdo->prepare('UPDATE settings SET `value`=? WHERE `key`="schema_version"')->execute([(string)$v]);
$wipe = function () use ($pdo) { $pdo->exec('DELETE FROM schema_migrations WHERE version >= 9001'); $pdo->exec('DROP TABLE IF EXISTS zz_mig_probe'); };
$wipe();
$mk('9001_first.sql', "CREATE TABLE IF NOT EXISTS zz_mig_probe (id INT PRIMARY KEY);\n"); $mk('9002_second.sql', "INSERT IGNORE INTO zz_mig_probe (id) VALUES (2);\n"); $mk('9003_third.sql', "INSERT IGNORE INTO zz_mig_probe (id) VALUES (3);\n");
$st = fn(array $rows) => array_column($rows, 'state', 'version');

// 1. baseline with no records: everything counts as applied
$setBase(9003); $s = $svc($dir); eq($st($s->status()), [9001 => 'baseline', 9002 => 'baseline', 9003 => 'baseline'], 'with no records and a high baseline, all are baseline'); eq($s->pending(), [], 'nothing pending');

// 2. a skipped version below the baseline is pending, not hidden
$pdo->exec('CREATE TABLE IF NOT EXISTS zz_mig_probe (id INT PRIMARY KEY)'); $pdo->exec("INSERT INTO schema_migrations (version,name,status,statements) VALUES (9001,'first','ok',1),(9003,'third','ok',1)");
$s = $svc($dir); eq($st($s->status()), [9001 => 'ok', 9002 => 'pending', 9003 => 'ok'], 'a version skipped below applied ones shows as pending');
eq(array_column($s->pending(), 'version'), [9002], 'and is the only pending one'); ok($s->isOutdated(), 'the site counts as outdated so the guard stops normal use');

// 3. it can be applied, then not again
[$ok, $msg] = $s->apply(9002); ok($ok, 'skipped version applies: ' . $msg); eq($st($svc($dir)->status())[9002], 'ok', 'and is recorded');
eq((int)$pdo->query('SELECT COUNT(*) FROM zz_mig_probe WHERE id=2')->fetchColumn(), 1, 'its statement ran'); [$ok2] = $s->apply(9002); ok(!$ok2, 'a recorded version is never run twice');
eq(count($svc($dir)->pending()), 0, 'nothing left pending');

// 4. order: cannot run a later version while an earlier one is waiting
$wipe(); $setBase(1); $s = $svc($dir); eq($st($s->status()), [9001 => 'pending', 9002 => 'pending', 9003 => 'pending'], 'low baseline means all pending'); [$okB, $msgB] = $s->apply(9003); ok(!$okB && str_contains($msgB, '9001'), 'cannot skip ahead: ' . $msgB);
eq((int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='zz_mig_probe'")->fetchColumn(), 0, 'and nothing was created');

// 5. two files with the same version are refused, with both names in the message
$mk('9002_stale_copy.sql', "INSERT IGNORE INTO zz_mig_probe (id) VALUES (99);\n"); $s = $svc($dir); ok(count($s->duplicates()) === 1 && isset($s->duplicates()[9002]), 'duplicate version detected'); ok($s->isOutdated(), 'duplicates keep the guard on');
$s->apply(9001); [$okD, $msgD] = $s->apply(9002); ok(!$okD && str_contains($msgD, '9002_second.sql') && str_contains($msgD, '9002_stale_copy.sql'), 'apply refuses and names both files: ' . $msgD);
eq((int)$pdo->query('SELECT COUNT(*) FROM zz_mig_probe WHERE id=99')->fetchColumn(), 0, 'the stale file did not run'); unlink("$dir/9002_stale_copy.sql"); [$okE] = $svc($dir)->apply(9002); ok($okE, 'once the stale file is gone it applies');
eq($svc($dir)->duplicates(), [], 'no duplicates left');

// 6. the real migrations folder: no duplicate numbers, and a contiguous sequence
$real = new ITOMS\MigrationService($pdo); eq($real->duplicates(), [], 'real migrations folder has no duplicate version numbers'); $vs = array_keys($real->files()); eq($vs, range(min($vs), max($vs)), 'real migration numbers have no gaps');
eq(max($vs), ITOMS_SCHEMA_VERSION, 'highest migration matches ITOMS_SCHEMA_VERSION');
ok(!$real->isOutdated(), 'the test database is fully up to date');

$wipe(); $setBase((int)$baseOrig); foreach (glob("$dir/*") as $f) { unlink($f); } rmdir($dir);
exit(report('migration runner'));
