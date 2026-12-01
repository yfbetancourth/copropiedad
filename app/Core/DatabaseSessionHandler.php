<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use SessionHandlerInterface;
use SessionUpdateTimestampHandlerInterface;

/**
 * Sesiones de PHP en la tabla app_sessions (migración 050). Se activa con SESSION_DRIVER=database, para servidores
 * sin disco compartido como Vercel. Implementa validateId para que session.use_strict_mode siga rechazando
 * identificadores que el servidor no emitió.
 */
final class DatabaseSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    /** Segundos que una petición espera a que otra de la misma sesión termine. */
    private const LOCK_TIMEOUT = 10;

    private ?string $lock = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        $this->releaseLock();

        return true;
    }

    /**
     * Bloquea la sesión desde que se lee hasta que se cierra, como hacen las sesiones en archivo: sin esto, dos
     * peticiones simultáneas de la misma sesión se pisan al guardar (se pierden avisos o el token CSRF).
     */
    public function read(string $id): string
    {
        $this->acquireLock($id);
        $statement = $this->pdo->prepare('SELECT payload FROM app_sessions WHERE id = :id AND last_activity >= :since');
        $statement->execute(['id' => $id, 'since' => time() - self::lifetime()]);
        $payload = $statement->fetchColumn();

        return is_string($payload) ? $payload : '';
    }

    public function write(string $id, string $data): bool
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO app_sessions (id, payload, last_activity) VALUES (:id, :payload, :now)
             ON DUPLICATE KEY UPDATE payload = VALUES(payload), last_activity = VALUES(last_activity)'
        );
        $statement->bindValue('id', $id);
        $statement->bindValue('payload', $data, PDO::PARAM_LOB);
        $statement->bindValue('now', time(), PDO::PARAM_INT);

        return $statement->execute();
    }

    public function destroy(string $id): bool
    {
        $deleted = $this->pdo->prepare('DELETE FROM app_sessions WHERE id = :id')->execute(['id' => $id]);
        $this->releaseLock();

        return $deleted;
    }

    public function gc(int $max_lifetime): int|false
    {
        $statement = $this->pdo->prepare('DELETE FROM app_sessions WHERE last_activity < :limit');
        $statement->execute(['limit' => time() - $max_lifetime]);

        return $statement->rowCount();
    }

    public function validateId(string $id): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM app_sessions WHERE id = :id AND last_activity >= :since');
        $statement->execute(['id' => $id, 'since' => time() - self::lifetime()]);

        return $statement->fetchColumn() !== false;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        $statement = $this->pdo->prepare('UPDATE app_sessions SET last_activity = :now WHERE id = :id');

        return $statement->execute(['id' => $id, 'now' => time()]);
    }

    private static function lifetime(): int
    {
        return max(1, (int) ini_get('session.gc_maxlifetime'));
    }

    private function acquireLock(string $id): void
    {
        $this->releaseLock(); // una sesión regenerada cambia de id: se suelta el bloqueo anterior
        // Los nombres de bloqueo admiten 64 caracteres: se usa un resumen del id, que además no lo expone.
        $name = 'copropiedad_sess_' . hash('sha256', $id);
        $name = substr($name, 0, 64);
        $statement = $this->pdo->prepare('SELECT GET_LOCK(:name, :timeout)');
        $statement->execute(['name' => $name, 'timeout' => self::LOCK_TIMEOUT]);
        if ((int) $statement->fetchColumn() === 1) {
            $this->lock = $name;
        } else {
            // Sin bloqueo se sigue atendiendo (mejor que fallar), pero queda constancia.
            error_log('No se obtuvo el bloqueo de la sesión a tiempo; se continúa sin él.');
        }
    }

    private function releaseLock(): void
    {
        if ($this->lock === null) {
            return;
        }
        $this->pdo->prepare('SELECT RELEASE_LOCK(:name)')->execute(['name' => $this->lock]);
        $this->lock = null;
    }
}
