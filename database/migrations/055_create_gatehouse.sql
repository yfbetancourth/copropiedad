-- Módulo Portería: visitantes, paquetes y ocupación de los parqueaderos internos.
--   gate_visits    llegada y salida de cada visitante a un inmueble; se avisa a los residentes del inmueble.
--   gate_packages  paquetes recibidos en portería para un inmueble, hasta que se entregan.
--   parking_stays  cada estadía de un vehículo en un parqueadero de la conformación (inmuebles de categoría
--                  «Parqueadero»). Un parqueadero está ocupado mientras tenga una estadía sin left_at.
-- Los inmuebles se guardan por id y con su nombre del momento (unit_name, spot_name), sin llave foránea, igual que
-- la trazabilidad de vínculos: así reiniciar la conformación no choca con el historial de portería.
-- open_spot y open_plate solo tienen valor mientras la estadía está abierta: sus llaves únicas impiden dos vehículos
-- en el mismo parqueadero o el mismo vehículo en dos parqueaderos a la vez. spot_id es VARCHAR (no CHAR como en
-- property_units) porque MariaDB no admite columnas CHAR dentro de una columna generada.
-- También habilita el módulo «porteria» en los conjuntos existentes (el Superadmin puede deshabilitarlo).
-- Idempotente: se puede aplicar más de una vez. Compatible con MariaDB y MySQL 8.

CREATE TABLE IF NOT EXISTS gate_visits (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id BIGINT UNSIGNED NOT NULL,
    unit_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    unit_name VARCHAR(160) NOT NULL,
    visitor_name VARCHAR(120) NOT NULL,
    document_number VARCHAR(30) NOT NULL DEFAULT '',
    vehicle_plate VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NULL,
    notes VARCHAR(255) NOT NULL DEFAULT '',
    arrived_at DATETIME NOT NULL,
    left_at DATETIME NULL,
    registered_by BIGINT UNSIGNED NULL,
    closed_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_gate_visits_tenant_id (tenant_id, id),
    KEY idx_gate_visits_open (tenant_id, left_at, arrived_at),
    KEY idx_gate_visits_unit (tenant_id, unit_id, arrived_at),
    CONSTRAINT fk_gate_visits_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_gate_visits_registered_by FOREIGN KEY (registered_by) REFERENCES admin_users (id) ON DELETE SET NULL,
    CONSTRAINT fk_gate_visits_closed_by FOREIGN KEY (closed_by) REFERENCES admin_users (id) ON DELETE SET NULL,
    CONSTRAINT chk_gate_visits_dates CHECK (left_at IS NULL OR left_at >= arrived_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gate_packages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id BIGINT UNSIGNED NOT NULL,
    unit_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    unit_name VARCHAR(160) NOT NULL,
    carrier VARCHAR(80) NOT NULL DEFAULT '',
    description VARCHAR(160) NOT NULL,
    received_at DATETIME NOT NULL,
    received_by BIGINT UNSIGNED NULL,
    delivered_at DATETIME NULL,
    delivered_to VARCHAR(120) NULL,
    delivered_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_gate_packages_waiting (tenant_id, delivered_at, received_at),
    KEY idx_gate_packages_unit (tenant_id, unit_id, received_at),
    CONSTRAINT fk_gate_packages_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_gate_packages_received_by FOREIGN KEY (received_by) REFERENCES admin_users (id) ON DELETE SET NULL,
    CONSTRAINT fk_gate_packages_delivered_by FOREIGN KEY (delivered_by) REFERENCES admin_users (id) ON DELETE SET NULL,
    CONSTRAINT chk_gate_packages_delivery CHECK (
        (delivered_at IS NULL AND delivered_to IS NULL) OR (delivered_at IS NOT NULL AND delivered_to IS NOT NULL AND delivered_at >= received_at)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parking_stays (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id BIGINT UNSIGNED NOT NULL,
    spot_id VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    spot_name VARCHAR(160) NOT NULL,
    vehicle_plate VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    kind ENUM('resident', 'visitor') NOT NULL,
    unit_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    unit_name VARCHAR(160) NULL,
    visit_id BIGINT UNSIGNED NULL,
    entered_at DATETIME NOT NULL,
    left_at DATETIME NULL,
    registered_by BIGINT UNSIGNED NULL,
    closed_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    open_spot VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (CASE WHEN left_at IS NULL THEN spot_id END) STORED,
    open_plate VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (CASE WHEN left_at IS NULL THEN vehicle_plate END) STORED,
    PRIMARY KEY (id),
    UNIQUE KEY uq_parking_stays_open_spot (tenant_id, open_spot),
    UNIQUE KEY uq_parking_stays_open_plate (tenant_id, open_plate),
    KEY idx_parking_stays_spot (tenant_id, spot_id, entered_at),
    KEY idx_parking_stays_visit (tenant_id, visit_id),
    CONSTRAINT fk_parking_stays_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_parking_stays_visit FOREIGN KEY (tenant_id, visit_id) REFERENCES gate_visits (tenant_id, id),
    CONSTRAINT fk_parking_stays_registered_by FOREIGN KEY (registered_by) REFERENCES admin_users (id) ON DELETE SET NULL,
    CONSTRAINT fk_parking_stays_closed_by FOREIGN KEY (closed_by) REFERENCES admin_users (id) ON DELETE SET NULL,
    CONSTRAINT chk_parking_stays_dates CHECK (left_at IS NULL OR left_at >= entered_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO tenant_modules (tenant_id, module_key, enabled)
SELECT id, 'porteria', 1 FROM tenants;
