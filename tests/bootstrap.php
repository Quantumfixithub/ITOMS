<?php
// Minimal HTTP test kit for ITOMS (no Composer, no PHPUnit: runs on any PHP CLI).
// SAFETY: refuses to run unless the configured database name contains "test". Never point this at production.
$root = dirname(__DIR__) . '/itoms_private';
$local = is_file("$root/config/local.php") ? require "$root/config/local.php" : [];
if (!str_contains(strtolower((string)($local['DB_NAME'] ?? '')), 'test')) { fwrite(STDERR, "REFUSING: DB_NAME must contain 'test'.\n"); exit(2); }
$pdo = new PDO("mysql:host={$local['DB_HOST']};port={$local['DB_PORT']};dbname={$local['DB_NAME']};charset=utf8mb4", $local['DB_USER'], $local['DB_PASS'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$BASE = rtrim(getenv('ITOMS_TEST_URL') ?: 'http://127.0.0.1:8081', '/');
const PW = 'TestPass12345';
$GLOBALS['t_pass'] = 0; $GLOBALS['t_fail'] = []; $GLOBALS['t_log'] = [];

function ok(bool $cond, string $name, string $detail = ''): void {
    if ($cond) { $GLOBALS['t_pass']++; $GLOBALS['t_log'][] = "PASS  $name"; } else { $GLOBALS['t_fail'][] = "$name $detail"; $GLOBALS['t_log'][] = "FAIL  $name $detail"; }
}
function eq($a, $b, string $name): void { ok($a === $b, $name, 'expected ' . var_export($b, true) . ' got ' . var_export($a, true)); }
function has(string $hay, string $needle, string $name): void { ok(str_contains($hay, $needle), $name, "missing text: $needle"); }
function report(string $suite): int {
    $f = $GLOBALS['t_fail']; echo "\n== $suite: " . $GLOBALS['t_pass'] . " passed, " . count($f) . " failed ==\n";
    foreach ($f as $x) { echo "  FAIL $x\n"; } return $f ? 1 : 0;
}
final class Client {
    public string $jar; public string $csrf = '';
    public function __construct(public string $base) { $this->jar = tempnam(sys_get_temp_dir(), 'itj'); }
    public function req(string $method, string $path, array $fields = [], bool $follow = false): array {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_TIMEOUT => 30]);
        if ($method === 'POST') { if (!isset($fields['_csrf'])) { $fields['_csrf'] = $this->csrf; } curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields)); }
        $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE); curl_close($ch);
        $head = substr((string)$raw, 0, $hs); $body = substr((string)$raw, $hs);
        if (preg_match('/<meta name="csrf" content="([^"]+)"/', $body, $m) || preg_match('/name="_csrf" value="([^"]+)"/', $body, $m)) { $this->csrf = html_entity_decode($m[1]); }
        $loc = preg_match('/^location:\s*(\S+)/im', $head, $m) ? $m[1] : null;
        return ['code' => $code, 'body' => $body, 'loc' => $loc, 'head' => $head];
    }
    public function get(string $p, bool $follow = false): array { return $this->req('GET', $p, [], $follow); }
    public function post(string $p, array $f = []): array { return $this->req('POST', $p, $f); }
    /** POST then GET the redirect target, so flash messages in the resulting page can be asserted. */
    public function postFollow(string $p, array $f = []): array {
        $r = $this->post($p, $f); if ($r['loc']) { $path = parse_url($r['loc'], PHP_URL_PATH) . (($q = parse_url($r['loc'], PHP_URL_QUERY)) ? "?$q" : ''); $r2 = $this->get($path); $r2['first'] = $r['code']; $r2['path'] = $path; return $r2; } return $r + ['path' => null];
    }
    public function login(string $email): bool {
        $r = $this->get('/login'); $r = $this->post('/login', ['email' => $email, 'password' => PW]); return $r['code'] === 302 && !str_contains((string)$r['loc'], '/login');
    }
}
/** Create one user per role in the TEST database (idempotent). Returns slug => email. */
function seed_role_users(PDO $pdo): array {
    $hash = password_hash(PW, PASSWORD_BCRYPT); $out = [];
    $dept = (int)$pdo->query('SELECT id FROM departments ORDER BY id LIMIT 1')->fetchColumn();
    foreach ($pdo->query('SELECT id, slug, name FROM roles')->fetchAll() as $r) {
        $email = "test.{$r['slug']}@example.test"; $out[$r['slug']] = $email;
        $u = $pdo->prepare('SELECT id FROM users WHERE email=?'); $u->execute([$email]); $id = $u->fetchColumn();
        if (!$id) { $pdo->prepare('INSERT INTO users (uuid,full_name,email,password_hash,department_id) VALUES (?,?,?,?,?)')->execute([sprintf('%08x-0000-4000-8000-%012x', random_int(0, PHP_INT_MAX >> 40), random_int(0, PHP_INT_MAX >> 20)), 'Test ' . $r['name'], $email, $hash, $dept ?: null]); $id = $pdo->lastInsertId(); }
        else { $pdo->prepare('UPDATE users SET password_hash=?, status="active" WHERE id=?')->execute([$hash, $id]); }
        $pdo->prepare('DELETE FROM user_roles WHERE user_id=?')->execute([$id]); $pdo->prepare('INSERT INTO user_roles (user_id,role_id) VALUES (?,?)')->execute([$id, $r['id']]);
    }
    $pdo->exec('DELETE FROM login_attempts'); return $out;
}
/** Role -> permission slugs, derived from the REAL role_permissions table (what the app enforces), not from config. */
function role_perms(PDO $pdo): array {
    $m = []; foreach ($pdo->query('SELECT r.slug, p.slug perm FROM roles r LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id') as $x) { $m[$x['slug']][] = $x['perm']; }
    $all = array_column($pdo->query('SELECT slug FROM permissions')->fetchAll(), 'slug'); $m['super_admin'] = $all; return $m;
}
