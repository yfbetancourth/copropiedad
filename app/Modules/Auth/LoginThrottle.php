<?php

declare(strict_types=1);

namespace App\Modules\Auth;

use App\Core\Database;
use App\Core\SecretBox;
use PDOException;
use RuntimeException;

/**
 * Límite de intentos de acceso (migración 056).
 *
 *   - Cuenta + IP: 5 fallos en 15 minutos bloquean esa cuenta 15 minutos, solo desde esa IP. Así nadie puede dejar
 *     sin acceso a otra persona (ni al Superadmin) escribiendo mal su usuario desde otro lugar.
 *   - IP: 20 fallos en 15 minutos (sumando todas las cuentas, existan o no) ponen en pausa esa IP 15 minutos,
 *     para frenar a quien prueba contraseñas en muchas cuentas.
 *
 * Las llaves son un HMAC con APP_KEY: la tabla no guarda IP ni usuarios en claro. Si la migración 056 aún no se
 * aplicó, el límite no actúa (se registra en el log) en lugar de impedir el acceso a todos.
 */
final class LoginThrottle
{
    private const ACCOUNT_LIMIT = 5;
    private const IP_LIMIT = 20;
    private const WINDOW_MINUTES = 15;

    public function __construct(private readonly string $ipAddress)
    {
    }

    /** true si la IP está en pausa (antes de buscar la cuenta). */
    public function ipBlocked(): bool
    {
        return $this->locked($this->ipKey());
    }

    /** true si esta cuenta está bloqueada desde esta IP. */
    public function accountBlocked(int $userId): bool
    {
        return $this->locked($this->accountKey($userId));
    }

    /** Suma un fallo a la IP y, si la cuenta existe, a la cuenta desde esta IP. */
    public function recordFailure(?int $userId): void
    {
        $this->increment($this->ipKey(), self::IP_LIMIT);
        if ($userId !== null) {
            $this->increment($this->accountKey($userId), self::ACCOUNT_LIMIT);
        }
        if (random_int(1, 50) === 1) {
            $this->prune();
        }
    }

    /** Acceso correcto: olvida los fallos de la cuenta desde esta IP (los de la IP siguen contando). */
    public function recordSuccess(int $userId): void
    {
        $this->run('DELETE FROM auth_login_throttle WHERE scope_key = ?', [$this->accountKey($userId)]);
    }

    private function locked(string $key): bool
    {
        $statement = $this->run(
            'SELECT 1 FROM auth_login_throttle WHERE scope_key = ? AND locked_until > UTC_TIMESTAMP()',
            [$key]
        );

        return $statement !== null && $statement->fetchColumn() !== false;
    }

    /**
     * Un fallo más en la ventana actual; al llegar al límite, bloquea 15 minutos. Si la ventana ya venció, empieza
     * una nueva. En ON DUPLICATE KEY UPDATE las columnas se asignan en orden: locked_until y failures leen los
     * valores anteriores de failures y window_started_at, que se actualizan después.
     */
    private function increment(string $key, int $limit): void
    {
        $window = self::WINDOW_MINUTES;
        $this->run(
            "INSERT INTO auth_login_throttle (scope_key, failures, window_started_at, locked_until)
             VALUES (?, 1, UTC_TIMESTAMP(), NULL)
             ON DUPLICATE KEY UPDATE
                 locked_until = IF(window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL {$window} MINUTE),
                                   NULL,
                                   IF(failures + 1 >= ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL {$window} MINUTE), locked_until)),
                 failures = IF(window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL {$window} MINUTE), 1, failures + 1),
                 window_started_at = IF(window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL {$window} MINUTE),
                                        UTC_TIMESTAMP(), window_started_at)",
            [$key, $limit]
        );
    }

    /** Borra registros viejos ya sin bloqueo vigente. */
    private function prune(): void
    {
        $this->run(
            'DELETE FROM auth_login_throttle
             WHERE window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)
               AND (locked_until IS NULL OR locked_until < UTC_TIMESTAMP())',
            []
        );
    }

    private function ipKey(): string
    {
        return $this->key('ip|' . $this->ipAddress);
    }

    private function accountKey(int $userId): string
    {
        return $this->key('account|' . $userId . '|' . $this->ipAddress);
    }

    private function key(string $data): string
    {
        try {
            return SecretBox::mac('login-throttle', $data);
        } catch (RuntimeException) {
            return hash('sha256', 'login-throttle|' . $data); // Sin APP_KEY: sigue limitando, sin el secreto.
        }
    }

    /** @param list<int|string> $parameters */
    private function run(string $sql, array $parameters): ?\PDOStatement
    {
        try {
            $statement = Database::connection()->prepare($sql);
            $statement->execute($parameters);

            return $statement;
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() !== '42S02') {
                throw $exception;
            }
            error_log('Límite de intentos de acceso inactivo: falta aplicar la migración 056 (auth_login_throttle).');

            return null;
        }
    }
}
