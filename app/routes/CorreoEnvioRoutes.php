<?php

declare(strict_types=1);

namespace app\routes;

use app\controllers\CorreoEmpresaController;
use app\middleware\AuthMiddleware;
use versaWYS\kernel\Router;

// Correo de envío de la empresa: la cuenta SMTP de los correos de sus módulos (solo su admin)
Router::group(
    '/admin/correo-envio',
    function (): void {
        // description: Vista del correo de envío de la empresa
        Router::get('', [CorreoEmpresaController::class, 'index']);

        // description: Cuenta de correo de envío de la empresa (sin la contraseña)
        Router::get('/api', [CorreoEmpresaController::class, 'obtener']);
    },
    [
        [AuthMiddleware::class, 'checkSession'],
        [AuthMiddleware::class, 'onlyAdmin'],
    ],
);

Router::group(
    '/admin/correo-envio',
    function (): void {
        // description: Guarda la cuenta de correo de envío de la empresa (contraseña cifrada)
        Router::post('/api', [CorreoEmpresaController::class, 'guardar']);

        // description: Envía un correo de prueba con la cuenta guardada al usuario en sesión
        Router::post('/api/probar', [CorreoEmpresaController::class, 'probar']);
    },
    [
        [AuthMiddleware::class, 'checkSession'],
        [AuthMiddleware::class, 'onlyAdmin'],
        [AuthMiddleware::class, 'validateCSRFToken'],
    ],
);
