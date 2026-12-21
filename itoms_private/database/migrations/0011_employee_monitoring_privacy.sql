-- Employees must not see internal service status or incident information.
-- Idempotent: safe to retry.
DELETE rp
FROM role_permissions rp
JOIN roles r ON r.id = rp.role_id
JOIN permissions p ON p.id = rp.permission_id
WHERE r.slug = 'employee' AND p.slug = 'monitoring.view';
