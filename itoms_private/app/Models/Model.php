<?php
namespace ITOMS;
abstract class Model {
    protected static string $table;
    public static function find(int $id): ?array { return Database::one('SELECT * FROM `' . static::$table . '` WHERE id=?', [$id]); }
    public static function count(string $where = '1', array $p = []): int { return (int)Database::val('SELECT COUNT(*) FROM `' . static::$table . '` WHERE ' . $where, $p); }
    public static function where(string $where, array $p = [], string $order = 'id DESC', int $limit = 500): array {
        return Database::all('SELECT * FROM `' . static::$table . '` WHERE ' . $where . ' ORDER BY ' . $order . ' LIMIT ' . (int)$limit, $p);
    }
    public static function findOrFail(int $id): array { $r = static::find($id); if (!$r) { Response::abort(404, 'Record not found.'); } return $r; }
}
