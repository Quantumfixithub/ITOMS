<?php
namespace ITOMS;
/** File logger. Messages are scrubbed of anything that looks like a credential. */
class Logger {
    public static function error(string $m): void { self::write('ERROR', $m); }
    public static function info(string $m): void { self::write('INFO', $m); }
    /** Log a throwable in full and return a short reference the user can quote to IT (shown on the error page). */
    public static function exception(\Throwable $e): string {
        $ref = 'ERR-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $uid = null; try { $uid = Auth::id(); } catch (\Throwable) {}
        $line = "$ref user=" . ($uid ?? '-') . ' ' . ($_SERVER['REQUEST_METHOD'] ?? 'CLI') . ' ' . substr(preg_replace('/[?&](token|key)=[^&]*/i', '$1=[redacted]', $_SERVER['REQUEST_URI'] ?? '-'), 0, 200)
            . ' | ' . get_class($e) . ': ' . $e->getMessage();
        if ($e instanceof QueryException) { $line .= ' | SQL: ' . $e->sql; }
        $line .= ' | at ' . basename($e->getFile()) . ':' . $e->getLine();
        $frames = []; foreach (array_slice($e->getTrace(), 0, 8) as $f) { $frames[] = (isset($f['class']) ? basename(str_replace('\\', '/', $f['class'])) . '::' : '') . ($f['function'] ?? '?') . ':' . ($f['line'] ?? '?'); }
        self::write('ERROR', $line . ' | trace ' . implode(' < ', $frames));
        return $ref;
    }
    private static function write(string $lvl, string $m): void {
        $m = preg_replace('/(pass(word)?|secret|token|key)=\S+/i', '$1=[redacted]', $m);
        $dir = ITOMS_ROOT . '/storage/logs';
        if (!is_dir($dir) || !is_writable($dir)) { error_log('ITOMS ' . $lvl . ' (storage/logs not writable) ' . $m); return; } // never lose an error silently
        @file_put_contents($dir . '/app-' . gmdate('Y-m') . '.log', '[' . gmdate('c') . "] $lvl $m\n", FILE_APPEND | LOCK_EX);
    }
}
