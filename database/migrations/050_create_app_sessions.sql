-- Sesiones de PHP guardadas en la base, para servidores sin disco compartido (p. ej. Vercel), donde cada petición
-- puede atenderla una instancia distinta y una sesión en archivo se perdería. Solo se usa con SESSION_DRIVER=database;
-- en un servidor propio las sesiones siguen en archivos y esta tabla queda vacía.
--   id            = identificador de la sesión (el de la cookie), tal como lo genera PHP.
--   payload       = datos de la sesión en el formato interno de PHP; opaco para la aplicación, no son datos de negocio.
--   last_activity = última escritura (segundos Unix), para la limpieza de sesiones vencidas.
-- Idempotente: se puede aplicar más de una vez. Compatible con MariaDB y MySQL 8.

CREATE TABLE IF NOT EXISTS app_sessions (
    id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payload MEDIUMBLOB NOT NULL,
    last_activity INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_app_sessions_last_activity (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
