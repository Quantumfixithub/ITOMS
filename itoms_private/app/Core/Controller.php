<?php
namespace ITOMS;
abstract class Controller {
    protected function view(string $v, array $d = [], string $layout = 'app'): void { Response::view($v, $d, $layout); }
    protected function in(string $k, $d = '') { $v = $_POST[$k] ?? $_GET[$k] ?? $d; return is_string($v) ? trim($v) : $v; }
    protected function page(): int { return max(1, (int)($_GET['page'] ?? 1)); }
    /** Validate; on failure flash errors, keep input, return to form. */
    protected function validate(array $rules, string $backTo): array {
        $v = Validator::make($_POST, $rules);
        if ($v->fails()) { $_SESSION['_old'] = $_POST; flash('error', implode(' ', $v->errors)); Response::redirect($backTo); }
        unset($_SESSION['_old']); return $v->data;
    }
    protected function result(?string $err, string $okMsg, string $to): never {
        if ($err) { flash('error', $err); Response::back($to); }
        flash('success', $okMsg); Response::redirect($to);
    }
    protected function json(array $d, int $c = 200): never { Response::json($d, $c); }
}
