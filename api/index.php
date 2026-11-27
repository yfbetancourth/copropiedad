<?php

declare(strict_types=1);

/**
 * Punto de entrada único en Vercel (runtime vercel-php). vercel.json envía aquí toda petición que no sea un recurso
 * estático de public/assets; desde aquí se reparte igual que con el servidor de desarrollo de PHP (public/router.php):
 * /admin/… al panel, /usuario/… al portal y el resto al sitio público.
 */

// Vercel termina el TLS en su borde y llega a PHP por HTTP: sin esto la aplicación creería que la conexión no es
// segura (cookies sin «Secure», sin HSTS). En Vercel todo el tráfico pasa por su borde, así que el encabezado es fiable.
if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
    $_SERVER['HTTPS'] = 'on';
}

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

// Retorno de «Conectar con Google / Microsoft»: es un script propio, no una ruta del enrutador.
if ($requestPath === '/correo-oauth.php') {
    $_SERVER['SCRIPT_NAME'] = '/correo-oauth.php';
    require dirname(__DIR__) . '/public/correo-oauth.php';
    return;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
require dirname(__DIR__) . '/public/router.php';
