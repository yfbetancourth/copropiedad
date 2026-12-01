-- Periodos de uso de cada conjunto, asignados por el Superadmin: prueba (30, 60 o 90 días), mensual, anual o sin
-- vencimiento. Al pasar access_until el conjunto queda suspendido solo (Tenant::isActive), sin tareas programadas.
--   tenants.plan         = plan vigente: trial (prueba), monthly, annual o unlimited (sin vencimiento).
--   tenants.access_until = último día de uso, inclusive, en la zona horaria de la aplicación; NULL = sin vencimiento.
--   tenant_plan_periods  = historial de cada asignación (quién, cuándo, desde y hasta), para auditoría.
-- Los conjuntos existentes quedan «sin vencimiento»: nada cambia para ellos hasta que se les asigne un periodo.
-- Compatible con MariaDB y MySQL 8. Aplicar una sola vez (las columnas nuevas no admiten IF NOT EXISTS en MySQL).

ALTER TABLE tenants
    ADD COLUMN plan ENUM('trial', 'monthly', 'annual', 'unlimited') NOT NULL DEFAULT 'unlimited' AFTER status,
    ADD COLUMN access_until DATE NULL AFTER plan,
    ADD KEY idx_tenants_access_until (access_until);

CREATE TABLE IF NOT EXISTS tenant_plan_periods (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id BIGINT UNSIGNED NOT NULL,
    plan ENUM('trial', 'monthly', 'annual', 'unlimited') NOT NULL,
    length_days SMALLINT UNSIGNED NULL,
    length_months TINYINT UNSIGNED NULL,
    starts_on DATE NOT NULL,
    ends_on DATE NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_tenant_plan_periods_tenant (tenant_id, created_at),
    KEY idx_tenant_plan_periods_creator (created_by),
    CONSTRAINT fk_tenant_plan_periods_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_tenant_plan_periods_creator FOREIGN KEY (created_by) REFERENCES admin_users (id) ON DELETE SET NULL,
    CONSTRAINT chk_tenant_plan_periods_range CHECK (ends_on IS NULL OR ends_on >= starts_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
