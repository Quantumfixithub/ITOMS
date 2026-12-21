<?php
namespace ITOMS;
class UserController extends Controller {
    private function refs(): array { return ['roles' => Database::all('SELECT id,name,slug FROM roles ORDER BY id'), 'depts' => Database::all('SELECT id,name FROM departments ORDER BY name')]; }
    public function index(): void {
        $w = ['1=1']; $p = []; if ($this->in('q') !== '') { $w[] = '(u.full_name LIKE ? OR u.email LIKE ?)'; $l = '%' . addcslashes($this->in('q'), '%_') . '%'; array_push($p, $l, $l); }
        if (in_array($this->in('status'), ['active', 'suspended'], true)) { $w[] = 'u.status=?'; $p[] = $this->in('status'); }
        $where = implode(' AND ', $w); $pg = paginate((int)Database::val("SELECT COUNT(*) FROM users u WHERE $where", $p), $this->page());
        $rows = Database::all("SELECT u.*, d.name department, (SELECT GROUP_CONCAT(r.name SEPARATOR ', ') FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id) roles FROM users u LEFT JOIN departments d ON d.id=u.department_id WHERE $where ORDER BY u.full_name LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p);
        $this->view('users/index', ['rows' => $rows, 'pg' => $pg]);
    }
    public function create(): void { $this->view('users/form', ['u' => null, 'mine' => []] + $this->refs()); }
    private function roleIds(): array { $ids = array_map('intval', (array)($_POST['roles'] ?? [])); return $ids ? array_column(Database::all('SELECT id FROM roles WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids), 'id') : []; }
    public function store(): void {
        $d = $this->validate(['full_name' => 'required|max:150', 'email' => 'required|email|max:190', 'job_title' => 'max:120', 'phone' => 'max:40'], '/users/new');
        $pw = (string)($_POST['password'] ?? ''); if ($e = Auth::passwordProblem($pw)) { $_SESSION['_old'] = $_POST; flash('error', $e); Response::redirect('/users/new'); }
        if (Database::val('SELECT 1 FROM users WHERE email=?', [strtolower($d['email'])])) { $_SESSION['_old'] = $_POST; flash('error', 'That email is already in use.'); Response::redirect('/users/new'); }
        $roles = $this->roleIds(); if (!$roles) { $_SESSION['_old'] = $_POST; flash('error', 'Assign at least one role.'); Response::redirect('/users/new'); }
        if (!Auth::hasRole('super_admin') && Database::val('SELECT 1 FROM roles WHERE slug="super_admin" AND id IN (' . implode(',', $roles) . ')')) { flash('error', 'Only a Super Admin can create Super Admins.'); Response::redirect('/users/new'); }
        $id = Database::transaction(function () use ($d, $pw, $roles) {
            $id = Database::insert('users', ['uuid' => uuid4(), 'full_name' => $d['full_name'], 'email' => strtolower($d['email']), 'password_hash' => Auth::hash($pw), 'department_id' => (int)($_POST['department_id'] ?? 0) ?: null, 'job_title' => $d['job_title'] ?: null, 'phone' => $d['phone'] ?: null]);
            foreach ($roles as $r) { Database::insert('user_roles', ['user_id' => $id, 'role_id' => $r]); } return $id;
        });
        AuditService::log('user.create', 'user', (string)$id, $d['email']); flash('success', 'User created. Share the temporary password through a secure channel.'); Response::redirect('/users');
    }
    public function edit(string $id): void {
        $u = User::findOrFail((int)$id); $this->view('users/form', ['u' => $u, 'mine' => array_column(Database::all('SELECT role_id FROM user_roles WHERE user_id=?', [$u['id']]), 'role_id'),
            'activity' => Database::all('SELECT action, entity, entity_id, detail, ip, created_at FROM audit_logs WHERE user_id=? ORDER BY id DESC LIMIT 25', [$u['id']]),
            'sessions' => Database::all('SELECT ip, user_agent, created_at, revoked_at FROM user_sessions WHERE user_id=? ORDER BY created_at DESC LIMIT 5', [$u['id']])] + $this->refs());
    }
    private function superAdmins(): int { return (int)Database::val('SELECT COUNT(DISTINCT u.id) FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE r.slug="super_admin" AND u.status="active"'); }
    public function update(string $id): void {
        $u = User::findOrFail((int)$id); $d = $this->validate(['full_name' => 'required|max:150', 'email' => 'required|email|max:190', 'job_title' => 'max:120', 'phone' => 'max:40'], "/users/$id");
        if (Database::val('SELECT 1 FROM users WHERE email=? AND id<>?', [strtolower($d['email']), $u['id']])) { flash('error', 'That email is already in use.'); Response::redirect("/users/$id"); }
        $roles = $this->roleIds(); if (!$roles) { flash('error', 'Assign at least one role.'); Response::redirect("/users/$id"); }
        $wasSuper = Permissions::allows((int)$u['id'], '*'); $isSuper = (bool)Database::val('SELECT 1 FROM roles WHERE slug="super_admin" AND id IN (' . implode(',', $roles) . ')');
        if (($wasSuper !== $isSuper) && !Auth::hasRole('super_admin')) { flash('error', 'Only a Super Admin can change Super Admin membership.'); Response::redirect("/users/$id"); }
        if ($wasSuper && !$isSuper && $this->superAdmins() <= 1) { flash('error', 'The system must keep at least one active Super Admin.'); Response::redirect("/users/$id"); }
        if (($pw = (string)($_POST['password'] ?? '')) !== '' && ($e = Auth::passwordProblem($pw))) { flash('error', $e); Response::redirect("/users/$id"); }
        Database::transaction(function () use ($u, $d, $roles) {
            $upd = ['full_name' => $d['full_name'], 'email' => strtolower($d['email']), 'job_title' => $d['job_title'] ?: null, 'phone' => $d['phone'] ?: null, 'department_id' => (int)($_POST['department_id'] ?? 0) ?: null];
            if (($pw = (string)($_POST['password'] ?? '')) !== '') { $upd['password_hash'] = Auth::hash($pw); Database::update('user_sessions', ['revoked_at' => now_utc()], 'user_id=? AND revoked_at IS NULL', [$u['id']]); }
            Database::update('users', $upd, 'id=?', [$u['id']]);
            Database::exec('DELETE FROM user_roles WHERE user_id=?', [$u['id']]); foreach ($roles as $r) { Database::insert('user_roles', ['user_id' => $u['id'], 'role_id' => $r]); }
        });
        AuditService::log('user.update', 'user', $id); flash('success', 'User saved.'); Response::redirect('/users');
    }
    public function toggle(string $id): void {
        $u = User::findOrFail((int)$id); if ((int)$u['id'] === Auth::id()) { flash('error', 'You cannot suspend your own account.'); Response::redirect('/users'); }
        if ($u['status'] === 'active' && Permissions::allows((int)$u['id'], '*') && $this->superAdmins() <= 1) { flash('error', 'Cannot suspend the last Super Admin.'); Response::redirect('/users'); }
        $new = $u['status'] === 'active' ? 'suspended' : 'active'; Database::update('users', ['status' => $new], 'id=?', [$u['id']]);
        if ($new === 'suspended') { Database::update('user_sessions', ['revoked_at' => now_utc()], 'user_id=? AND revoked_at IS NULL', [$u['id']]); }
        AuditService::log('user.' . $new, 'user', $id); flash('success', 'User ' . $new . '.'); Response::redirect('/users');
    }
    public function roles(): void {
        $perms = Database::all('SELECT * FROM permissions ORDER BY module, slug'); $roles = Database::all('SELECT * FROM roles ORDER BY id');
        $map = []; foreach (Database::all('SELECT role_id, permission_id FROM role_permissions') as $r) { $map[$r['role_id']][$r['permission_id']] = true; }
        $this->view('users/roles', ['perms' => $perms, 'roles' => $roles, 'map' => $map, 'depts' => Database::all('SELECT d.*, (SELECT COUNT(*) FROM users u WHERE u.department_id=d.id) n FROM departments d ORDER BY name')]);
    }
    public function saveRoles(): void {
        if (!Auth::hasRole('super_admin')) { Response::abort(403, 'Only a Super Admin can change role permissions.'); }
        Database::transaction(function () {
            foreach (Database::all('SELECT id, slug FROM roles WHERE slug<>"super_admin"') as $r) {
                Database::exec('DELETE FROM role_permissions WHERE role_id=?', [$r['id']]);
                foreach ((array)($_POST['p'][$r['id']] ?? []) as $pid => $_) { Database::exec('INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT ?, id FROM permissions WHERE id=?', [$r['id'], (int)$pid]); }
            }
        });
        AuditService::log('roles.update', 'role'); flash('success', 'Role permissions saved.'); Response::redirect('/roles');
    }
    public function storeDepartment(): void {
        $d = $this->validate(['name' => 'required|max:120', 'code' => 'max:20'], '/roles');
        Database::exec('INSERT IGNORE INTO departments (name, code) VALUES (?,?)', [$d['name'], $d['code'] ?: null]); flash('success', 'Department saved.'); Response::redirect('/roles');
    }
}
