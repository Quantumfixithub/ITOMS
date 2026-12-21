<?php
namespace ITOMS;
use PDO;
/** Thin PDO wrapper. Every query is a prepared statement; the session time zone is pinned to UTC. */
class Database {
    private static ?PDO $pdo = null;
    public static function connect(?array $cfg = null): PDO {
        if (self::$pdo && $cfg === null) { return self::$pdo; }
        $c = $cfg ?? config('db');
        $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone='+00:00', NAMES utf8mb4",
        ]);
        if ($cfg === null) { self::$pdo = $pdo; }
        return $pdo;
    }
    public static function pdo(): PDO { return self::connect(); }
    /** Prepare + execute. On failure the statement text is attached to the exception so the log names the failing query. */
    private static function run(string $sql, array $p): \PDOStatement {
        try { $s = self::pdo()->prepare($sql); $s->execute($p); return $s; }
        catch (\PDOException $e) { throw new QueryException(preg_replace('/\s+/', ' ', mb_substr($sql, 0, 600)) . ' [' . count($p) . ' params]', $e); }
    }
    public static function all(string $sql, array $p = []): array { return self::run($sql, $p)->fetchAll(); }
    public static function one(string $sql, array $p = []): ?array { $r = self::run($sql, $p)->fetch(); return $r ?: null; }
    public static function val(string $sql, array $p = []) { $v = self::run($sql, $p)->fetchColumn(); return $v === false ? null : $v; }
    public static function exec(string $sql, array $p = []): int { return self::run($sql, $p)->rowCount(); }
    public static function insert(string $table, array $data): int {
        $cols = array_keys($data);
        $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
        self::exec($sql, array_values($data)); return (int)self::pdo()->lastInsertId();
    }
    public static function update(string $table, array $data, string $where, array $wp = []): int {
        $set = implode(',', array_map(fn($c) => "`$c`=?", array_keys($data)));
        return self::exec("UPDATE `$table` SET $set WHERE $where", array_merge(array_values($data), $wp));
    }
    public static function transaction(callable $fn) {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) { return $fn(); } // nested call: join the outer transaction (the outermost caller commits or rolls back)
        $pdo->beginTransaction();
        try { $r = $fn(); $pdo->commit(); return $r; } catch (\Throwable $e) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $e; }
    }
    public static function setting(string $key, $default = null) {
        static $cache = null;
        if ($cache === null) { try { $cache = array_column(self::all('SELECT `key`,`value` FROM settings'), 'value', 'key'); } catch (\Throwable) { $cache = []; } }
        return $cache[$key] ?? $default;
    }
}
