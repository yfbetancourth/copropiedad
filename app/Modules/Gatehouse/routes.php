<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Gatehouse\GatehouseController;

/** @var Router $router */
$gatehouse = new GatehouseController();
$router->get('/porteria', [$gatehouse, 'visitors']);
$router->post('/porteria/visitantes/registrar', [$gatehouse, 'registerVisit']);
$router->post('/porteria/visitantes/salida', [$gatehouse, 'closeVisit']);
$router->get('/porteria/historial', [$gatehouse, 'history']);
$router->get('/porteria/historial/exportar', [$gatehouse, 'exportHistory']);
$router->get('/porteria/paquetes', [$gatehouse, 'packages']);
$router->post('/porteria/paquetes/registrar', [$gatehouse, 'registerPackage']);
$router->post('/porteria/paquetes/entregar', [$gatehouse, 'deliverPackage']);
$router->get('/porteria/parqueaderos', [$gatehouse, 'parking']);
$router->get('/porteria/parqueaderos/estado', [$gatehouse, 'parkingState']);
$router->post('/porteria/parqueaderos/entrada', [$gatehouse, 'parkIn']);
$router->post('/porteria/parqueaderos/salida', [$gatehouse, 'parkOut']);
