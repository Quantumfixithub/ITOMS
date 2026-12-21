<?php
$GLOBALS['t_pass'] = 0; $GLOBALS['t_fail'] = [];
function okc(bool $c, string $n, string $d = ''): void { if ($c) { $GLOBALS['t_pass']++; } else { $GLOBALS['t_fail'][] = "$n $d"; } }
if (!str_contains(strtolower((string)config('db.name')), 'test')) { fwrite(STDERR, "REFUSING: not a test database\n"); exit(2); }
$_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['REQUEST_URI'] = '/assets?token=SECRET123&q=a';
$logDir = ITOMS_ROOT . '/storage/logs'; foreach (glob("$logDir/app-*.log") ?: [] as $f) { @unlink($f); }
try { \ITOMS\Database::all('SELECT a.id, a.no_such_column FROM assets a WHERE a.id=?', [1]); okc(false, 'bad query throws'); }
catch (\Throwable $e) { okc($e instanceof \ITOMS\QueryException, 'failed SQL raises QueryException', get_class($e)); $ref = \ITOMS\Logger::exception($e); }
okc((bool)preg_match('/^ERR-\d{8}-[0-9A-F]{6}$/', $ref ?? ''), 'error reference has the expected format', (string)($ref ?? ''));
$log = (string)@file_get_contents(glob("$logDir/app-*.log")[0] ?? '/nonexistent');
okc(str_contains($log, $ref), 'log line contains the reference'); okc(str_contains($log, 'no_such_column'), 'log names the unknown column (SQLSTATE detail)'); okc(str_contains($log, 'SELECT a.id, a.no_such_column FROM assets'), 'log contains the failing SQL text'); okc(str_contains($log, '[1 params]') && !str_contains($log, "'1'"), 'log records parameter COUNT, not values');
okc(!str_contains($log, 'SECRET123') && str_contains($log, 'token=[redacted]'), 'token in the URL is redacted in the log'); okc(str_contains($log, 'GET /assets'), 'log records method and path');
okc((int)\ITOMS\Database::val('SELECT COUNT(*) FROM assets WHERE id=?', [-1]) === 0, 'normal queries still work through the wrapper');
echo "\n== error logging: {$GLOBALS['t_pass']} passed, " . count($GLOBALS['t_fail']) . " failed ==\n"; foreach ($GLOBALS['t_fail'] as $f) { echo "  FAIL $f\n"; } exit($GLOBALS['t_fail'] ? 1 : 0);
