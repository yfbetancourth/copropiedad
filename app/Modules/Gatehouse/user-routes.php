<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Gatehouse\GatehousePortalController;

/** @var Router $router */
$router->get('/usuario/porteria', [new GatehousePortalController(), 'index']);
