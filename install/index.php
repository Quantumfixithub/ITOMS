<?php
declare(strict_types=1);
// ITOMS installation wizard. Locks itself when finished (storage/installed.lock).
$root = is_dir(__DIR__ . '/../../app') ? dirname(__DIR__, 2) : (is_dir(__DIR__ . '/../itoms_private') ? dirname(__DIR__) . '/itoms_private' : null);
if (!$root) { exit('Application folder not found. See docs/INFINITYFREE_DEPLOYMENT.md'); }
define('ITOMS_ROOT', $root);
require ITOMS_ROOT . '/app/bootstrap.php';
require ITOMS_ROOT . '/database/seeds/BaseSeeder.php';
use ITOMS\{Database, Auth, Session};

header('X-Frame-Options: DENY'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: no-referrer');
$lock = ITOMS_ROOT . '/storage/installed.lock';
$self = $_SERVER['SCRIPT_NAME'];
$assetBase = rtrim(dirname(dirname($self)), '/') . '/static/css/app.css';
function page(string $title, string $body, int $step = 0): never {
    global $assetBase; $names = ['Welcome', 'Requirements', 'Database', 'Install', 'Administrator', 'Finish']; $nav = '';
    foreach ($names as $i => $n) { $nav .= '<li class="' . ($i < $step ? 'done' : ($i === $step ? 'cur' : '')) . '">' . ($i + 1) . '. ' . $n . '</li>'; }
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . ' · ITOMS setup</title><link rel="stylesheet" href="' . e($assetBase) . '"><style>.wiz{max-width:720px;margin:32px auto;padding:0 16px}.steps{display:flex;gap:6px;list-style:none;padding:0;flex-wrap:wrap;font-size:.8rem}.steps li{padding:4px 10px;border-radius:99px;background:var(--neutral-soft);color:var(--muted)}.steps .cur{background:var(--primary);color:#fff}.steps .done{background:var(--ok-soft);color:var(--ok)}table td:last-child{text-align:right}</style></head><body><div class="wiz"><div class="brand" style="color:var(--ink)"><span class="mark">I</span><span><b>ITOMS</b><small style="color:var(--muted)">Setup wizard</small></span></div><ol class="steps">' . $nav . '</ol><div class="card" style="margin-top:12px">' . $body . '</div></div></body></html>'; exit;
}
if (is_file($lock)) { http_response_code(403); page('Already installed', '<h1>ITOMS is already installed</h1><p>This wizard is disabled. To reinstall, an administrator with file access must delete <code>storage/installed.lock</code> (see docs/INSTALLATION.md → Recovery). Reinstalling does not erase data unless you choose to drop tables.</p><a class="btn primary" href="' . e(dirname($self, 2) === '/' ? '/' : dirname($self, 2) . '/') . '">Go to ITOMS</a>', 5); }

Session::start();
$csrf = ITOMS\CSRF::token(); $csrfField = '<input type="hidden" name="_csrf" value="' . e($csrf) . '">';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !ITOMS\CSRF::valid($_POST['_csrf'] ?? null)) { http_response_code(403); page('Expired', '<h1>Form expired</h1><p>Reload the page and try again.</p>', 0); }
$step = $_GET['step'] ?? 'welcome'; $w = &$_SESSION['wiz']; $w ??= [];
$err = static fn(string $m): string => '<p class="note">' . e($m) . '</p>';

function requirements(): array {
    $checks = [
        ['PHP 8.0 or newer', version_compare(PHP_VERSION, '8.0.0', '>='), PHP_VERSION, true],
        ['PDO MySQL extension', extension_loaded('pdo_mysql'), '', true], ['mbstring', extension_loaded('mbstring'), '', true], ['OpenSSL', extension_loaded('openssl'), '', true], ['JSON', extension_loaded('json'), '', true],
        ['cURL (service checks, SMTP)', extension_loaded('curl'), 'Monitoring manual checks need it', false], ['fileinfo (upload validation)', extension_loaded('fileinfo'), 'Falls back to basic checks', false], ['zip (file backups)', class_exists('ZipArchive'), 'Database backups still work', false], ['gzip (backups)', function_exists('gzopen'), '', true],
        ['Argon2id hashing', defined('PASSWORD_ARGON2ID'), 'Otherwise bcrypt (cost 12) is used', false],
    ];
    foreach (['config', 'storage', 'storage/logs', 'storage/backups', 'storage/private_uploads'] as $d) { $p = ITOMS_ROOT . '/' . $d; if (!is_dir($p)) { @mkdir($p, 0750, true); } $checks[] = [$d . '/ writable', is_dir($p) && is_writable($p), '', true]; }
    return $checks;
}
function pdoFor(array $c): PDO { return Database::connect(['host' => $c['host'], 'port' => (int)$c['port'], 'name' => $c['name'], 'user' => $c['user'], 'pass' => $c['pass']]); }

switch ($step) {
case 'welcome':
    page('Welcome', '<h1>Welcome to ITOMS</h1><p>This wizard checks your server, connects to your MySQL database, creates the tables, and sets up the first Super Admin. It takes about five minutes.</p><p>Before you start, have ready: your database host, name, username and password (from the InfinityFree control panel → MySQL Databases).</p><p class="muted">No default passwords exist. You will choose the administrator password yourself.</p><a class="btn primary" href="?step=requirements">Start</a>', 0);
case 'requirements':
    $rows = ''; $ok = true;
    foreach (requirements() as [$n, $pass, $note, $must]) { if (!$pass && $must) { $ok = false; } $rows .= '<tr><td>' . e($n) . ($note ? '<br><small>' . e($note) . '</small>' : '') . '</td><td>' . ($pass ? '<span class="badge b-ok">OK</span>' : ($must ? '<span class="badge b-bad">Missing</span>' : '<span class="badge b-warn">Optional</span>')) . '</td></tr>'; }
    page('Requirements', '<h1>Server requirements</h1><table>' . $rows . '</table><p>' . ($ok ? '<a class="btn primary" href="?step=database">Continue</a>' : '<span class="note">Fix the items marked Missing, then <a href="">re-check</a>.</span>') . '</p>', 1);
case 'database':
    $msg = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $c = ['host' => trim($_POST['host'] ?? ''), 'port' => (int)($_POST['port'] ?: 3306), 'name' => trim($_POST['name'] ?? ''), 'user' => trim($_POST['user'] ?? ''), 'pass' => (string)($_POST['pass'] ?? '')];
        try { $pdo = pdoFor($c); $pdo->query('SELECT 1'); $cnt = (int)$pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn(); $w['db'] = $c; $w['existing'] = $cnt; header('Location: ?step=install'); exit; }
        catch (Throwable $e) { $msg = $err('Connection failed: ' . preg_replace('/(password|pass)=\S+/i', '$1=***', $e->getMessage())); }
    }
    $d = $w['db'] ?? ['host' => 'localhost', 'port' => 3306, 'name' => '', 'user' => '', 'pass' => ''];
    page('Database', '<h1>Database connection</h1>' . $msg . '<form method="post" class="stack">' . $csrfField . f_input('Host', 'host', $d['host'], ['required' => 1, 'hint' => 'InfinityFree shows this as e.g. sql123.infinityfree.com. Use localhost for XAMPP.']) . f_input('Port', 'port', (string)$d['port']) . f_input('Database name', 'name', $d['name'], ['required' => 1, 'hint' => 'Create the empty database first. Suggested name on local setups: itoms_database.']) . f_input('Username', 'user', $d['user'], ['required' => 1]) . f_input('Password', 'pass', '', ['type' => 'password', 'attrs' => 'autocomplete="off"']) . '<button class="btn primary">Test connection</button></form>', 2);
case 'install':
    if (empty($w['db'])) { header('Location: ?step=database'); exit; }
    $msg = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $pdo = pdoFor($w['db']);
            if (($w['existing'] ?? 0) > 0 && ($_POST['confirm'] ?? '') !== 'yes') { throw new RuntimeException('Please tick the confirmation box.'); }
            $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(ITOMS_ROOT . '/database/schema.sql'));
            // Split on semicolon at line end; schema.sql contains no procedures or semicolons inside strings.
            foreach (array_filter(array_map('trim', preg_split('/;\s*\n/', $sql))) as $stmt) { if ($stmt !== '') { $pdo->exec($stmt); } }
            ITOMS\BaseSeeder::run($pdo);
            $pdo->prepare('REPLACE INTO settings (`key`,`value`) VALUES ("schema_version","1")')->execute();
            [$mok, $mmsg] = (new ITOMS\MigrationService($pdo))->applyAll(null);
            if (!$mok) { throw new RuntimeException(implode(' ', $mmsg)); }
            $w['installed_db'] = true; header('Location: ?step=admin'); exit;
        } catch (Throwable $e) { ITOMS\Logger::error('install: ' . $e->getMessage()); $msg = $err('Installation failed: ' . $e->getMessage()); }
    }
    $warn = ($w['existing'] ?? 0) > 0 ? '<p class="note">This database already contains ' . (int)$w['existing'] . ' tables. Existing ITOMS tables are kept (CREATE IF NOT EXISTS); no data is deleted.</p><label class="check"><input type="checkbox" name="confirm" value="yes"> I understand and want to continue</label>' : '';
    page('Install', '<h1>Create tables</h1>' . $msg . '<p>This creates 46 tables and loads reference data: roles, permissions, ticket and asset categories. <b>No demo or sample records are inserted.</b></p><form method="post" class="stack">' . $csrfField . $warn . '<button class="btn primary">Install database</button></form>', 3);
case 'admin':
    if (empty($w['installed_db'])) { header('Location: ?step=install'); exit; }
    $msg = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $v = ITOMS\Validator::make($_POST, ['org' => 'required|max:120', 'full_name' => 'required|max:150', 'email' => 'required|email|max:190', 'app_url' => 'max:190']);
        $pw = (string)($_POST['password'] ?? '');
        if ($v->fails()) { $msg = $err(implode(' ', $v->errors)); }
        elseif ($pw !== ($_POST['password2'] ?? '')) { $msg = $err('Passwords do not match.'); }
        elseif ($p = Auth::passwordProblem($pw)) { $msg = $err($p); }
        else {
            try {
                $pdo = pdoFor($w['db']); $pdo->beginTransaction();
                $pdo->prepare('REPLACE INTO settings (`key`,`value`) VALUES ("org_name",?)')->execute([$v->data['org']]);
                $pdo->prepare('INSERT IGNORE INTO departments (name, code) VALUES ("IT", "IT")')->execute();
                $exists = $pdo->prepare('SELECT id FROM users WHERE email=?'); $exists->execute([strtolower($v->data['email'])]);
                if (!$exists->fetchColumn()) {
                    $pdo->prepare('INSERT INTO users (uuid, full_name, email, password_hash, department_id) VALUES (?,?,?,?,(SELECT id FROM departments WHERE name="IT"))')->execute([uuid4(), $v->data['full_name'], strtolower($v->data['email']), Auth::hash($pw)]);
                    $uid = (int)$pdo->lastInsertId();
                    $pdo->prepare('INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE slug="super_admin"')->execute([$uid]);
                }
                $pdo->commit();
                $d = $w['db'];
                $local = "<?php\n// Generated by the ITOMS installer on " . gmdate('c') . ". Keep private. Never commit.\nreturn " . var_export([
                    'APP_ENV' => 'production', 'APP_DEBUG' => false, 'APP_KEY' => bin2hex(random_bytes(32)), 'APP_URL' => rtrim(trim($v->data['app_url'] ?? ''), '/'),
                    'FORCE_HTTPS' => !empty($_POST['force_https']), 'DB_HOST' => $d['host'], 'DB_PORT' => $d['port'], 'DB_NAME' => $d['name'], 'DB_USER' => $d['user'], 'DB_PASS' => $d['pass'],
                    'MAIL_ENABLED' => false, 'SMTP_HOST' => '', 'SMTP_PORT' => 587, 'SMTP_USER' => '', 'SMTP_PASS' => '', 'SMTP_SECURE' => 'tls', 'MAIL_FROM' => '', 'MAIL_FROM_NAME' => $v->data['org'],
                ], true) . ";\n";
                if (file_put_contents(ITOMS_ROOT . '/config/local.php', $local, LOCK_EX) === false) { throw new RuntimeException('Could not write config/local.php (check folder permissions).'); }
                @chmod(ITOMS_ROOT . '/config/local.php', 0640);
                $w['done_admin'] = strtolower($v->data['email']); header('Location: ?step=finish'); exit;
            } catch (Throwable $e) { if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); } ITOMS\Logger::error('install admin: ' . $e->getMessage()); $msg = $err('Could not finish: ' . $e->getMessage()); }
        }
    }
    $https = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $guess = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . rtrim(dirname($self, 2), '/');
    page('Administrator', '<h1>Settings and Super Admin</h1>' . $msg . '<form method="post" class="stack">' . $csrfField . f_input('Organisation name', 'org', $_POST['org'] ?? '', ['required' => 1]) . f_input('Site address', 'app_url', $_POST['app_url'] ?? $guess, ['hint' => 'Used in email links.']) . '<label class="check"><input type="checkbox" name="force_https" value="1"' . ($https ? ' checked' : '') . '> Redirect all traffic to HTTPS (enable once your SSL certificate works)</label><hr>' . f_input('Your full name', 'full_name', $_POST['full_name'] ?? '', ['required' => 1]) . f_input('Your email (used to sign in)', 'email', $_POST['email'] ?? '', ['type' => 'email', 'required' => 1]) . f_input('Password', 'password', '', ['type' => 'password', 'required' => 1, 'hint' => 'At least 10 characters with letters and numbers.', 'attrs' => 'autocomplete="new-password"']) . f_input('Repeat password', 'password2', '', ['type' => 'password', 'required' => 1, 'attrs' => 'autocomplete="new-password"']) . '<button class="btn primary">Create administrator</button></form>', 4);
case 'finish':
    if (empty($w['done_admin'])) { header('Location: ?step=admin'); exit; }
    $report = [];
    try { Database::connect(); $report[] = ['Database connection', true]; $report[] = ['Database tables present (80 or more)', (int)Database::val('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()') >= 80]; $report[] = ['Super Admin exists', (bool)Database::val('SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE r.slug="super_admin"')]; $report[] = ['6 roles and permissions seeded', (int)Database::val('SELECT COUNT(*) FROM roles') === 6 && (int)Database::val('SELECT COUNT(*) FROM permissions') > 20]; }
    catch (Throwable $e) { $report[] = ['Database connection', false]; }
    $report[] = ['config/local.php written', is_file(ITOMS_ROOT . '/config/local.php')];
    $all = !in_array(false, array_column($report, 1), true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $all) { file_put_contents($lock, "Installed " . gmdate('c') . "\n"); @chmod($lock, 0440); $email = $w['done_admin']; $w = []; Session::regenerate(); page('Done', '<h1>Installation complete</h1><p>The wizard is now locked. Sign in as <b>' . e($email) . '</b> with the password you just chose.</p><p class="note">Recommended: delete the <code>install/</code> folder from your server.</p><a class="btn primary" href="' . e(dirname($self, 2) === '/' ? '/' : rtrim(dirname($self, 2), '/') . '/') . '">Open ITOMS</a>', 5); }
    $rows = ''; foreach ($report as [$n, $okk]) { $rows .= '<tr><td>' . e($n) . '</td><td><span class="badge ' . ($okk ? 'b-ok">OK' : 'b-bad">Failed') . '</span></td></tr>'; }
    page('Verify', '<h1>Verify and lock</h1><table>' . $rows . '</table><form method="post" style="margin-top:14px">' . $csrfField . '<button class="btn primary"' . ($all ? '' : ' disabled') . '>Lock installer and finish</button></form>', 5);
default: header('Location: ?step=welcome'); exit;
}
