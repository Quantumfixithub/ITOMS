<?php
namespace ITOMS;
class Permissions {
    private static array $cache = [];
    public static function forUser(int $userId): array {
        if (isset(self::$cache[$userId])) { return self::$cache[$userId]; }
        $roles = array_column(Database::all('SELECT r.slug FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=?', [$userId]), 'slug');
        if (in_array('super_admin', $roles, true)) { return self::$cache[$userId] = ['*']; }
        $p = array_column(Database::all('SELECT DISTINCT p.slug FROM user_roles ur JOIN role_permissions rp ON rp.role_id=ur.role_id JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=?', [$userId]), 'slug');
        return self::$cache[$userId] = $p;
    }
    public static function roles(int $userId): array {
        return Database::all('SELECT r.slug,r.name FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=?', [$userId]);
    }
    public static function allows(int $userId, string $perm): bool {
        $p = self::forUser($userId); return in_array('*', $p, true) || in_array($perm, $p, true);
    }
}
