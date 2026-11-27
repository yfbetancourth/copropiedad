<?php

declare(strict_types=1);

/**
 * Crea un conjunto con todos sus módulos y su administrador, igual que la consola del Superadmin (TenantService).
 * Útil donde no hay consola: una copia fija de un conjunto (APP_TENANT), como el despliegue en Vercel.
 *
 * Uso:  php bin/create-conjunto.php [--env=.env.vercel]
 * Lee del archivo de configuración (o del entorno):
 *   CONJUNTO_SLUG, CONJUNTO_NOMBRE, CONJUNTO_ADMIN_USUARIO, CONJUNTO_ADMIN_CORREO, CONJUNTO_ADMIN_PASSWORD
 * La contraseña no se escribe en la línea de comandos ni se muestra.
 */

use App\Core\Env;
use App\Core\ModuleCatalog;
use App\Core\WebBootstrap;
use App\Modules\Platform\TenantService;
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
Dotenv::createImmutable($root, $envFile)->load();
WebBootstrap::configureTimezone();

$values = [];
foreach (['CONJUNTO_SLUG', 'CONJUNTO_NOMBRE', 'CONJUNTO_ADMIN_USUARIO', 'CONJUNTO_ADMIN_CORREO', 'CONJUNTO_ADMIN_PASSWORD'] as $name) {
    $values[$name] = Env::get($name, $name !== 'CONJUNTO_ADMIN_PASSWORD');
    if ($values[$name] === '') {
        fwrite(STDERR, "Falta $name en $envFile.\n");
        exit(2);
    }
}

try {
    $tenantId = (new TenantService())->create(
        $values['CONJUNTO_NOMBRE'],
        strtolower($values['CONJUNTO_SLUG']),
        array_keys(ModuleCatalog::MODULES),
        $values['CONJUNTO_ADMIN_USUARIO'],
        $values['CONJUNTO_ADMIN_CORREO'],
        $values['CONJUNTO_ADMIN_PASSWORD']
    );
} catch (RuntimeException $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}

printf(
    "Conjunto «%s» creado (id %d, slug %s) con %d módulos y el administrador «%s».\n",
    $values['CONJUNTO_NOMBRE'],
    $tenantId,
    strtolower($values['CONJUNTO_SLUG']),
    count(ModuleCatalog::MODULES),
    $values['CONJUNTO_ADMIN_USUARIO']
);
