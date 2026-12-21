<?php
namespace ITOMS;
class Response {
    public static function json(array $data, int $code = 200): never {
        http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit;
    }
    public static function redirect(string $path): never {
        $loc = preg_match('#^https?://#', $path) ? url('/') : url($path);
        header('Location: ' . $loc); exit;
    }
    public static function back(string $fallback = '/'): never {
        $ref = $_SERVER['HTTP_REFERER'] ?? ''; $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($ref && parse_url($ref, PHP_URL_HOST) === preg_replace('/:\d+$/', '', $host)) { header('Location: ' . $ref); exit; }
        self::redirect($fallback);
    }
    public static function abort(int $code, string $msg = ''): never {
        // Apache (mod_php) turns unknown status codes such as 419 into 500, so an expired form is sent as 403 while keeping its own page.
        http_response_code($code === 419 ? 403 : $code);
        if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')) { self::json(['ok' => false, 'error' => $msg ?: 'Error'], $code === 419 ? 403 : $code); }
        $view = in_array($code, [403, 404, 419, 503]) ? $code : 500; $message = $msg;
        include ITOMS_ROOT . "/app/Views/errors/$view.php"; exit;
    }
    public static function view(string $view, array $data = [], string $layout = 'app'): void {
        extract($data, EXTR_SKIP);
        ob_start(); include ITOMS_ROOT . '/app/Views/' . $view . '.php'; $content = ob_get_clean();
        if ($layout === 'none') { echo $content; return; }
        include ITOMS_ROOT . "/app/Views/layouts/$layout.php";
    }
    public static function csv(string $filename, array $header, array $rows): never {
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="' . preg_replace('/[^\w.-]/', '_', $filename) . '"');
        $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, $header);
        foreach ($rows as $r) { fputcsv($o, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, $r)); }
        fclose($o); exit;
    }
}
