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
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string
    {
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
        return $this->pdo->prepare('DELETE FROM app_sessions WHERE id = :id')->execute(['id' => $id]);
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
}
