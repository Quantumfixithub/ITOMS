<?php
namespace ITOMS;
/** Reference data every installation needs (roles, permissions, categories). Contains NO users and NO demo records. */
class BaseSeeder {
    public static function run(\PDO $pdo): void {
        $cfg = require ITOMS_ROOT . '/config/permissions.php';
        $ins = fn(string $sql, array $p) => $pdo->prepare($sql)->execute($p);
        foreach ($cfg['permissions'] as $slug => [$label, $module]) { $ins('INSERT IGNORE INTO permissions (slug,label,module) VALUES (?,?,?)', [$slug, $label, $module]); }
        foreach ($cfg['roles'] as $slug => [$name, $desc, $perms]) {
            $ins('INSERT IGNORE INTO roles (slug,name,description,is_system) VALUES (?,?,?,1)', [$slug, $name, $desc]);
            $rid = (int)$pdo->query('SELECT id FROM roles WHERE slug=' . $pdo->quote($slug))->fetchColumn();
            if ($perms === '*') { continue; } // super admin is implicit
            foreach ($perms as $p) { $ins('INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT ?, id FROM permissions WHERE slug=?', [$rid, $p]); }
        }
        self::seedReference($pdo, $ins);
    }
    /** Adds only the named permissions (and grants them to the default roles that list them). Used by migrations so existing role edits are never overwritten. */
    public static function syncPermissions(\PDO $pdo, array $slugs): void {
        $cfg = require ITOMS_ROOT . '/config/permissions.php';
        foreach ($slugs as $slug) {
            if (!isset($cfg['permissions'][$slug])) { throw new \RuntimeException("Unknown permission $slug"); }
            [$label, $module] = $cfg['permissions'][$slug];
            $pdo->prepare('INSERT IGNORE INTO permissions (slug,label,module) VALUES (?,?,?)')->execute([$slug, $label, $module]);
            foreach ($cfg['roles'] as $rslug => [$n, $d, $perms]) {
                if ($perms === '*' || !in_array($slug, $perms, true)) { continue; }
                $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r, permissions p WHERE r.slug=? AND p.slug=?')->execute([$rslug, $slug]);
            }
        }
    }
    private static function seedReference(\PDO $pdo, callable $ins): void {
        foreach (['Hardware', 'Software', 'Network', 'Internet', 'Email', 'Account Access', 'Cybersecurity', 'Printer', 'Server', 'Website', 'Other'] as $c) { $ins('INSERT IGNORE INTO ticket_categories (name) VALUES (?)', [$c]); }
        foreach ([['low', 'Low', 480, 4320, 1], ['medium', 'Medium', 240, 2880, 2], ['high', 'High', 60, 1440, 3], ['critical', 'Critical', 15, 240, 4]] as $p) { $ins('INSERT IGNORE INTO ticket_priorities (slug,name,response_minutes,resolution_minutes,rank_order) VALUES (?,?,?,?,?)', $p); }
        $loanable = ['Laptops', 'Projectors', 'Monitors', 'External hard drives', 'Mobile devices', 'Keyboards', 'Mice', 'Networking accessories'];
        foreach (['Desktop computers', 'Laptops', 'Monitors', 'Printers', 'Scanners', 'Routers', 'Switches', 'Servers', 'UPS devices', 'External hard drives', 'Keyboards', 'Mice', 'Projectors', 'Mobile devices', 'Networking accessories', 'Other IT equipment'] as $c) { $ins('INSERT IGNORE INTO asset_categories (name, loanable) VALUES (?,?)', [$c, in_array($c, $loanable) ? 1 : 0]); }
        foreach (['Troubleshooting', 'How-to guides', 'Network & Wi-Fi', 'Email & accounts', 'Security'] as $c) { if (!$pdo->query('SELECT 1 FROM kb_categories WHERE name=' . $pdo->quote($c))->fetchColumn()) { $ins('INSERT INTO kb_categories (name) VALUES (?)', [$c]); } }
        foreach (['org_name' => 'My Organisation', 'loan_max_days' => '14'] as $k => $v) { $ins('INSERT IGNORE INTO settings (`key`,`value`) VALUES (?,?)', [$k, $v]); }
    }
}
