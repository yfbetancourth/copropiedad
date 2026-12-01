<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Home\HomeController;

/** @var Router $router */
$router->get('/', [new HomeController(), 'index']);
// Fotos de la galería cuando los archivos se guardan en la base (STORAGE_DRIVER=database, Vercel).
$router->get('/galeria/imagen', [new HomeController(), 'galleryImage']);
