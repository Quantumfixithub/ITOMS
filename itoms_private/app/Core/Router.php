<?php
namespace ITOMS;
class Router {
    private array $routes = [];
    public function load(string $file): void { foreach (require $file as $r) { $this->routes[] = $r; } }
    public function dispatch(string $method, string $uri): void {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $base = base_path(); if ($base !== '' && str_starts_with($path, $base)) { $path = substr($path, strlen($base)); }
        $path = '/' . trim($path, '/'); if ($path === '/index.php') { $path = '/'; }
        $api = str_starts_with($path, '/api/');
        $allowed = false;
        foreach ($this->routes as [$m, $pattern, $handler, $perm]) {
            $re = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
            if (!preg_match($re, $path, $mt)) { continue; }
            $allowed = true;
            if ($m !== $method) { continue; }
            $params = array_filter($mt, 'is_string', ARRAY_FILTER_USE_KEY);
            if ($perm !== 'guest' && $perm !== 'token') { AuthMiddleware::handle($api); }
            if ($perm === 'guest' && Auth::user() && $path !== '/logout') { Response::redirect('/'); }
            if ($perm !== null && $perm !== 'guest' && $perm !== 'token') { PermissionMiddleware::handle($perm); }
            if (!$api && $perm !== 'guest' && $perm !== 'token') { MaintenanceService::runDaily(); }
            if ($perm !== 'guest' && $perm !== 'token' && !ModuleService::pathEnabled($path)) { Response::abort(404, 'This module is turned off.'); }
            if ($method === 'POST' && $perm !== 'token') { CsrfMiddleware::handle(); }
            [$cls, $fn] = explode('@', $handler); $cls = "ITOMS\\$cls";
            (new $cls())->$fn(...array_values($params)); return;
        }
        Response::abort($allowed ? 405 : 404, $allowed ? 'Method not allowed.' : 'Page not found.');
    }
}
