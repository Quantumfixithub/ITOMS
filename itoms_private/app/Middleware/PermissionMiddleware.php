<?php
namespace ITOMS;
class PermissionMiddleware { public static function handle(string $perm): void {
    if (!Auth::can($perm)) { AuditService::log('access.denied', null, null, $perm); Response::abort(403, 'You do not have permission to do that.'); }
} }
