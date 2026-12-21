<?php
namespace ITOMS;
class AuditService {
    public static function log(string $action, ?string $entity = null, ?string $entityId = null, ?string $detail = null, ?int $userId = null): void {
        try {
            Database::insert('audit_logs', [
                'user_id' => $userId ?? Auth::id(), 'action' => $action, 'entity' => $entity, 'entity_id' => $entityId,
                'detail' => $detail !== null ? mb_substr($detail, 0, 500) : null, 'ip' => client_ip(),
            ]);
        } catch (\Throwable $e) { Logger::error('audit failed: ' . $e->getMessage()); }
    }
}
