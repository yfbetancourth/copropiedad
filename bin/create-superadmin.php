<?php

declare(strict_types=1);

/**
 * Crea la cuenta Superadmin de la plataforma.
 *
 * Uso:  php bin/create-superadmin.php [--env=.env.vercel]
 *   --env  archivo de configuración de la base de destino (por defecto, .env). SUPERADMIN_PASSWORD se lee del
 *          entorno o de ese archivo; nunca de la línea de comandos.
 */

use App\Core\Database;
use App\Core\Env;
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
if (basename($envFile) !== $envFile || ($envFile !== '.env' && !is_file($root . '/' . $envFile))) {
    fwrite(STDERR, "No existe el archivo de configuración $envFile en la raíz del proyecto.\n");
    exit(2);
}
Dotenv::createImmutable($root, $envFile)->safeLoad();
\App\Core\WebBootstrap::configureTimezone();

$password = Env::get('SUPERADMIN_PASSWORD', false);
if (strlen($password) < 12) {
    fwrite(STDERR, "Define SUPERADMIN_PASSWORD en el entorno o en $envFile (minimo 12 caracteres) y vuelve a ejecutar este comando.\n");
    exit(1);
}

$pdo = Database::connection();
$roleId = $pdo->query(
    "SELECT id FROM admin_roles WHERE name = 'Superadmin' AND is_system = 1 AND tenant_id IS NULL LIMIT 1"
)->fetchColumn();

if ($roleId === false) {
    fwrite(STDERR, "Aplica la migracion 002_create_configuration_roles.sql antes de crear la cuenta Superadmin.\n");
    exit(1);
}

$statement = $pdo->prepare(
    'INSERT INTO admin_users (username, email, password_hash, role_id)
     VALUES (?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
);
$statement->execute([
    'Superadmin',
    'johnfbetancourth@gmail.com',
    password_hash($password, PASSWORD_DEFAULT),
    $roleId,
]);

if ($statement->rowCount() === 1) {
    fwrite(STDOUT, "Cuenta Superadmin creada; la contrasena se almaceno cifrada.\n");
} else {
    fwrite(STDERR, "Ya existe una cuenta con ese usuario o correo; no se modifico ninguna cuenta.\n");
    exit(2);
}
