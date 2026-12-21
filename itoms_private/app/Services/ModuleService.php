<?php
namespace ITOMS;
/** Module registry. A turned-off module disappears from the menu and its pages answer 404. Data is never touched. */
class ModuleService {
    /** Path prefix => module. First match wins; paths not listed belong to the always-on core. */
    const MAP = [['/admin/knowledge-samples', 'knowledge'], ['/knowledge', 'knowledge'], ['/learning', 'learning'], ['/admin/assistant', 'assistant'], ['/assistant', 'assistant'],
        ['/my-equipment', 'assets'], ['/assets', 'assets'], ['/licences', 'licences'], ['/loans', 'loans'], ['/monitoring', 'monitoring'], ['/reports', 'reports'],
        ['/problems', 'problems'], ['/changes', 'changes'], ['/admin/catalogue', 'catalogue'], ['/catalogue', 'catalogue'], ['/onboarding', 'onboarding']];
    private static ?array $cache = null;
    private static function all(): array {
        if (self::$cache === null) { try { self::$cache = array_column(Database::all('SELECT * FROM modules'), null, 'slug'); } catch (\Throwable) { self::$cache = []; } } return self::$cache;
    }
    public static function reset(): void { self::$cache = null; }
    public static function enabled(string $slug): bool { $m = self::all()[$slug] ?? null; return $m === null ? true : ((int)$m['enabled'] === 1 || (int)$m['is_core'] === 1); }
    public static function forPath(string $path): ?string { foreach (self::MAP as [$p, $m]) { if ($path === $p || str_starts_with($path, $p . '/')) { return $m; } } return null; }
    public static function pathEnabled(string $path): bool { $m = self::forPath($path); return $m === null || self::enabled($m); }
    public static function list(): array { return Database::all('SELECT * FROM modules ORDER BY sort_order'); }
    /** @return string|null error */
    public static function toggle(string $slug, bool $on): ?string {
        $all = self::all(); $m = $all[$slug] ?? null; if (!$m) { return 'Unknown module.'; }
        if ((int)$m['is_core']) { return 'The Helpdesk is core and cannot be turned off.'; }
        if ($on) { foreach (array_filter(explode(',', (string)$m['depends_on'])) as $d) { if (!self::enabled($d)) { return $all[$d]['name'] . ' must be on first.'; } } }
        else { foreach ($all as $o) { if ((int)$o['enabled'] && in_array($slug, array_filter(explode(',', (string)$o['depends_on'])), true)) { return $o['name'] . ' needs ' . $m['name'] . '. Turn that off first.'; } } }
        Database::exec('UPDATE modules SET enabled=? WHERE slug=?', [$on ? 1 : 0, $slug]); self::reset(); AuditService::log($on ? 'module.enable' : 'module.disable', 'module', $slug); return null;
    }
}
