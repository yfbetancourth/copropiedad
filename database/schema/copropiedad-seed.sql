-- Datos mínimos de una base nueva, después de copropiedad-schema.sql: el rol global Superadmin (consola de la
-- plataforma) con sus permisos, tal como lo dejan las migraciones. Los roles de cada conjunto se crean al crear el
-- conjunto (TenantService::create / bin/create-conjunto.php). Idempotente.

INSERT INTO admin_roles (tenant_id, name, description, is_system, kind)
SELECT NULL, 'Superadmin', 'Administrador de la plataforma', 1, 'staff'
WHERE NOT EXISTS (SELECT 1 FROM admin_roles WHERE tenant_id IS NULL AND name = 'Superadmin');

INSERT INTO admin_role_permissions (role_id, module_key, permission_level)
SELECT roles.id, modules.module_key, 'total'
FROM admin_roles AS roles
CROSS JOIN (
    SELECT 'panel' AS module_key
    UNION ALL SELECT 'cartera.cobros'
    UNION ALL SELECT 'clasificados'
    UNION ALL SELECT 'comunidad.residentes'
    UNION ALL SELECT 'configuracion.caracterizacion'
    UNION ALL SELECT 'configuracion.conformacion'
    UNION ALL SELECT 'configuracion.correo'
    UNION ALL SELECT 'configuracion.equipo'
    UNION ALL SELECT 'configuracion.financiera'
    UNION ALL SELECT 'configuracion.pagos'
    UNION ALL SELECT 'configuracion.parametrizacion'
    UNION ALL SELECT 'configuracion.roles'
    UNION ALL SELECT 'contacto'
    UNION ALL SELECT 'inmuebles.asignaciones'
    UNION ALL SELECT 'mensajes'
    UNION ALL SELECT 'privacidad'
    UNION ALL SELECT 'usuario.portal'
    UNION ALL SELECT 'zonas.comunes'
) AS modules
WHERE roles.tenant_id IS NULL AND roles.name = 'Superadmin'
ON DUPLICATE KEY UPDATE permission_level = VALUES(permission_level);
