<?php

declare(strict_types=1);

namespace app\routes;

use app\controllers\NotificacionesController;
use app\middleware\AuthMiddleware;
use versaWYS\kernel\Router;

// Historial de notificaciones del usuario en sesión (pantalla con customTable)
Router::group(
    '/admin/notificaciones',
    function (): void {
        // description: Historial de notificaciones (customTable) con marcar todas como leídas.
        Router::get('', [NotificacionesController::class, 'index']);
    },
    [[AuthMiddleware::class, 'checkSession']],
);

// Notificaciones del usuario en sesión (cliente o proveedor): solo ve las de su empresa y de los menús de su perfil
Router::group(
    '/admin/notificaciones/api',
    function (): void {
        // description: No leídas y el nivel más alto entre ellas.
        Router::get('/contador', [NotificacionesController::class, 'contador']);

        // description: Las 10 más recientes con su estado de lectura.
        Router::get('/ultimas', [NotificacionesController::class, 'ultimas']);

        // description: Historial paginado (customTable).
        Router::get('/tabla', [NotificacionesController::class, 'tabla']);

        // description: Marca como leídas las indicadas, o todas.
        // request-body name:ids type:array description:Ids a marcar (sin él, todas)
        Router::put('/leidas', [NotificacionesController::class, 'marcarLeidas']);

        // description: Si el usuario recibe también por correo las notificaciones urgentes.
        Router::get('/correo', [NotificacionesController::class, 'correo']);

        // description: Activa o desactiva el correo de las notificaciones urgentes del usuario.
        // request-body name:activo type:bool description:true para recibirlas por correo
        Router::put('/correo', [NotificacionesController::class, 'cambiarCorreo']);
    },
    [[AuthMiddleware::class, 'checkSession']],
);
