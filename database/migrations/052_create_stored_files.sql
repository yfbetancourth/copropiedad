-- Archivos subidos guardados en la base, para servidores sin disco persistente (Vercel), donde la carpeta del proyecto
-- es de solo lectura y /tmp no se comparte entre instancias. Solo se usa con STORAGE_DRIVER=database (o en Vercel);
-- en un servidor propio los archivos siguen en disco y esta tabla queda vacía. Lo maneja App\Core\FileStore.
--   area      = tipo de archivo: classifieds, payment-proofs, deposit-proofs, deposit-claims, property-gallery.
--   name      = nombre interno que guarda cada módulo en su propia tabla (p. ej. proof_storage_name), único por área.
--   content   = el archivo tal cual; MEDIUMBLOB admite hasta 16 MB (los módulos limitan a 5 MB o menos).
-- Idempotente: se puede aplicar más de una vez. Compatible con MariaDB y MySQL 8.

CREATE TABLE IF NOT EXISTS stored_files (
    tenant_id BIGINT UNSIGNED NOT NULL,
    area VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    name VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    mime_type VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    byte_size INT UNSIGNED NOT NULL,
    content MEDIUMBLOB NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id, area, name),
    CONSTRAINT fk_stored_files_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
