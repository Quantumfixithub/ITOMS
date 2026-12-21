<?php
namespace ITOMS;
class CSRF {
    public static function token(): string {
        if (empty($_SESSION['_csrf'])) { $_SESSION['_csrf'] = bin2hex(random_bytes(32)); }
        return $_SESSION['_csrf'];
    }
    public static function valid(?string $t): bool { return $t !== null && !empty($_SESSION['_csrf']) && hash_equals($_SESSION['_csrf'], $t); }
}
