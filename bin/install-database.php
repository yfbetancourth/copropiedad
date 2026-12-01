<?php

declare(strict_types=1);

/**
 * Instala la estructura completa en una base VACÍA: database/schema/copropiedad-schema.sql (migraciones 001-055) y
 * database/schema/copropiedad-seed.sql (rol Superadmin). Se niega a tocar una base que ya tenga tablas.
 *
 * Uso:  php bin/install-database.php [--env=.env.vercel]
 *   --env  archivo de configuración con los DB_* de la base de destino (por defecto, .env).
 */

use App\Core\Database;
use Dotenv\Dotenv;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$envFile = '.env';
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--env=')) {
        $envFile = substr($argument, strlen('--env='));
    } else {
        fwrite(STDERR, "Argumento no reconocido: $argument\n");
        exit(2);
    }
}
if (basename($envFile) !== $envFile || !is_file($root . '/' . $envFile)) {
    fwrite(STDERR, "No existe el archivo de configuración $envFile en la raíz del proyecto.\n");
    exit(2);
}
// El archivo indicado se carga primero: con createImmutable, sus valores no los reemplaza el .env local.
Dotenv::createImmutable($root, $envFile)->load();

$pdo = Database::connection();
$database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
$existing = (int) $pdo->query(
    'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()'
)->fetchColumn();
if ($existing > 0) {
    fwrite(STDERR, "La base «{$database}» ya tiene {$existing} tabla(s). Este comando solo instala en una base vacía;"
        . " una base existente se actualiza con database/migrations/.\n");
    exit(1);
}

$server = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
echo "Base «{$database}» en el servidor {$server}: vacía, se instala la estructura.\n";

foreach (['copropiedad-schema.sql', 'copropiedad-seed.sql'] as $file) {
    $sql = (string) file_get_contents($root . '/database/schema/' . $file);
    $count = 0;
    foreach (splitStatements($sql) as $statement) {
        try {
            $pdo->exec($statement);
        } catch (PDOException $exception) {
            fwrite(STDERR, "Falló en $file:\n" . mb_substr($statement, 0, 300) . "\n" . $exception->getMessage() . "\n");
            exit(1);
        }
        $count++;
    }
    echo "  $file: $count sentencia(s).\n";
}

$tables = (int) $pdo->query(
    'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()'
)->fetchColumn();
$foreignKeys = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.table_constraints
     WHERE constraint_schema = DATABASE() AND constraint_type = 'FOREIGN KEY'"
)->fetchColumn();
$superadmin = (int) $pdo->query(
    "SELECT COUNT(*) FROM admin_role_permissions p JOIN admin_roles r ON r.id = p.role_id
     WHERE r.tenant_id IS NULL AND r.name = 'Superadmin'"
)->fetchColumn();
echo "Listo: {$tables} tablas, {$foreignKeys} llaves foráneas, rol Superadmin con {$superadmin} permisos.\n";

/**
 * Sentencias de un volcado de mysqldump o de la semilla: sin líneas de comentario «--» y separadas por «;» al final
 * de línea. Los volcados no traen procedimientos ni disparadores (sin DELIMITER).
 *
 * @return list<string>
 */
function splitStatements(string $sql): array
{
    $lines = array_filter(
        preg_split('/\R/', $sql) ?: [],
        static fn (string $line): bool => !str_starts_with(ltrim($line), '--')
    );
    $statements = [];
    foreach (preg_split('/;\s*\R/', implode("\n", $lines) . "\n") ?: [] as $statement) {
        $statement = trim($statement);
        if ($statement !== '' && !preg_match('~^/\*M?!?[0-9]*\\\\?-? ?enable the sandbox mode \*/$~', $statement)) {
            $statements[] = $statement;
        }
    }

    return $statements;
}
