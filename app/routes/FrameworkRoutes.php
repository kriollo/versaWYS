<?php

declare(strict_types=1);

namespace app\routes;

use app\controllers\FrameworkController;
use app\middleware\AuthMiddleware;
use versaWYS\kernel\Router;

// Herramientas del framework (solo superadmin): visores de logs y de Redis de la app
Router::group(
    '/admin/framework',
    function (): void {
        // description: Pantalla del visor de logs (versaWYS/logs).
        Router::get('/logs', [FrameworkController::class, 'logs']);

        // description: Los archivos de log, con su tamaño y última modificación.
        Router::get('/api/logs', [FrameworkController::class, 'archivos']);

        // description: Las últimas líneas de un log, de la más nueva a la más antigua.
        // query-param name:archivo type:string description:Nombre del log, p. ej. schedule_2026_11_25.log u orm/versaorm_errors_2026-11-25.log
        // query-param name:nivel type:string description:INFO, WARNING, ERROR... (vacío: todos)
        // query-param name:buscar type:string description:Texto que debe contener la línea
        // query-param name:limite type:int description:Cuántas líneas (1 a 1000, por omisión 300)
        Router::get('/api/logs/ver', [FrameworkController::class, 'ver']);

        // description: Pantalla del explorador de Redis (claves del servidor, estilo RedisInsight).
        Router::get('/redis', [FrameworkController::class, 'redis']);

        // description: Página de claves por SCAN, con filtro de patrón/tipo y resumen del servidor.
        // query-param name:patron type:string description:Patrón glob, p. ej. queue:* (vacío: todas)
        // query-param name:tipo type:string description:string|hash|list|set|zset|stream (vacío: todos)
        // query-param name:cursor type:int description:Cursor de SCAN (0: desde el inicio)
        // query-param name:limite type:int description:Cuántas claves devolver (1 a 500, por omisión 100)
        Router::get('/api/redis/claves', [FrameworkController::class, 'claves']);

        // description: Valor tipado de una clave (los JSON ya decodificados para mostrarlos formateados).
        // query-param name:clave type:string description:Nombre exacto de la clave
        // query-param name:limite type:int description:Elementos máximos en colecciones (1 a 500, por omisión 200)
        Router::get('/api/redis/ver', [FrameworkController::class, 'verClave']);

        // description: Borra una clave puntual de Redis (con CSRF; no hay vaciado masivo a propósito).
        Router::post('/api/redis/eliminar', [FrameworkController::class, 'eliminarClave'])->middleware([
            [AuthMiddleware::class, 'validateCSRFToken'],
        ]);
    },
    [
        [AuthMiddleware::class, 'checkSession'],
        [AuthMiddleware::class, 'onlySuperAdmin'],
    ],
);
