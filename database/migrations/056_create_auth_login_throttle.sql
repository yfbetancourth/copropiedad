-- Límite de intentos de acceso por cuenta y dirección IP, y por dirección IP.
--   Antes, cinco contraseñas equivocadas bloqueaban la cuenta 15 minutos desde cualquier lugar: cualquiera podía
--   dejar sin acceso a otra persona (incluido el Superadmin, que también entra desde el acceso de cada conjunto)
--   con solo escribir mal su usuario. Ahora el bloqueo es por cuenta + IP (solo afecta a quien se equivoca) y,
--   además, una IP con demasiados fallos en total queda en pausa, para frenar a quien prueba muchas cuentas.
-- scope_key es un HMAC (APP_KEY) de «tipo|cuenta|IP» o «tipo|IP»: no guarda la IP ni el usuario en claro.
-- Las horas van en UTC (UTC_TIMESTAMP), igual que los vencimientos de los enlaces de recuperación.
-- Las columnas admin_users.failed_attempts y locked_until dejan de usarse para bloquear; se conservan.
-- Idempotente: se puede aplicar más de una vez. Compatible con MariaDB y MySQL 8.

CREATE TABLE IF NOT EXISTS auth_login_throttle (
    scope_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    failures SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    window_started_at DATETIME NOT NULL,
    locked_until DATETIME NULL,
    PRIMARY KEY (scope_key),
    KEY idx_auth_login_throttle_window (window_started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
