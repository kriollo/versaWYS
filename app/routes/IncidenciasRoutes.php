<?php

declare(strict_types=1);

namespace app\routes;

use app\controllers\IncidenciasController;
use app\middleware\AuthMiddleware;
use versaWYS\kernel\Router;

// Panel de incidencias del proveedor: las de los clientes y las de la aplicación (solo superadmin)
Router::group(
    '/admin/incidencias',
    function (): void {
        // description: Pantalla de incidencias de clientes y de la aplicación.
        Router::get('', [IncidenciasController::class, 'index']);

        // description: Todas las incidencias, con las sin resolver por origen.
        // query-param name:estado type:string description:abierta, en_curso o resuelta
        // query-param name:origen type:string description:cliente o app
        Router::get('/api', [IncidenciasController::class, 'todas']);

        // description: Incidencias en el formato de customTable (filtros externos estado= y origen=).
        Router::get('/api/tabla', [IncidenciasController::class, 'tabla']);

        // description: Salud del servicio: cola, pagos en línea atascados y pedidos del día por empresa.
        Router::get('/api/monitor', [IncidenciasController::class, 'monitor']);

        // description: Vuelve a encolar un trabajo fallido.
        // path-param name:id type:int description:ID del trabajo en versa_jobs
        Router::post('/api/cola/{id}/reintentar', [IncidenciasController::class, 'reintentar']);

        // description: Una incidencia con su conversación.
        // path-param name:id type:int description:ID de la incidencia
        Router::get('/api/{id}', [IncidenciasController::class, 'ver']);

        // description: Responde una incidencia como soporte.
        // path-param name:id type:int description:ID de la incidencia
        // request-body name:mensaje type:string description:El mensaje
        Router::post('/api/{id}/mensajes', [IncidenciasController::class, 'responderProveedor']);

        // description: Adjunta evidencia (capturas o PDF, hasta 5 MB) a una incidencia.
        // path-param name:id type:int description:ID de la incidencia
        // request-body name:archivos type:file description:Uno o más archivos
        Router::post('/api/{id}/adjuntos', [IncidenciasController::class, 'adjuntarProveedor']);

        // description: Un archivo adjunto de una incidencia.
        // path-param name:id type:int description:ID de la incidencia
        // path-param name:adjunto type:int description:ID del adjunto
        Router::get('/api/{id}/adjuntos/{adjunto}', [IncidenciasController::class, 'adjuntoProveedor']);

        // description: Cambia el estado de una incidencia.
        // path-param name:id type:int description:ID de la incidencia
        // request-body name:estado type:string description:abierta, en_curso o resuelta
        Router::put('/api/{id}/estado', [IncidenciasController::class, 'estado']);
    },
    [
        [AuthMiddleware::class, 'checkSession'],
        [AuthMiddleware::class, 'onlySuperAdmin'],
    ],
);

// Mesa de ayuda del cliente (empresa en sesión): levanta y sigue sus incidencias
Router::group(
    '/admin/mesa-de-ayuda',
    function (): void {
        // description: Pantalla de la mesa de ayuda del cliente.
        Router::get('', [IncidenciasController::class, 'mesaAyuda']);
    },
    [[AuthMiddleware::class, 'checkSession']],
);

Router::group(
    '/admin/mesa-de-ayuda/api',
    function (): void {
        // description: Mis incidencias (mesa de ayuda): las que levantó la empresa en sesión.
        Router::get('/incidencias', [IncidenciasController::class, 'misIncidencias']);

        // description: Levanta una incidencia nueva.
        // request-body name:titulo type:string description:Título corto
        // request-body name:detalle type:string description:Detalle del problema
        Router::post('/incidencias', [IncidenciasController::class, 'crear']);

        // description: Una incidencia mía con su conversación.
        // path-param name:id type:int description:ID de la incidencia
        Router::get('/incidencias/{id}', [IncidenciasController::class, 'verMia']);

        // description: Responde mi incidencia.
        // path-param name:id type:int description:ID de la incidencia
        // request-body name:mensaje type:string description:El mensaje
        Router::post('/incidencias/{id}/mensajes', [IncidenciasController::class, 'responderMia']);

        // description: Adjunta evidencia (capturas o PDF, hasta 5 MB) a mi incidencia.
        // path-param name:id type:int description:ID de la incidencia
        // request-body name:archivos type:file description:Uno o más archivos
        Router::post('/incidencias/{id}/adjuntos', [IncidenciasController::class, 'adjuntarMia']);

        // description: Un archivo adjunto de mi incidencia.
        // path-param name:id type:int description:ID de la incidencia
        // path-param name:adjunto type:int description:ID del adjunto
        Router::get('/incidencias/{id}/adjuntos/{adjunto}', [IncidenciasController::class, 'adjuntoMio']);
    },
    [[AuthMiddleware::class, 'checkSession']],
);
