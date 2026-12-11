<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\EmpresaCorreo;
use app\services\MailService;
use versaWYS\kernel\GlobalControllers;
use versaWYS\kernel\Request;

/**
 * Correo de envío de la empresa (Administración de la empresa → Correo de envío): la cuenta SMTP desde la que salen los correos de
 * sus módulos (agenda, pedidos, cotizaciones, inbox), así sus clientes le responden a ella. Los correos del
 * framework (cuenta, suscripción, avisos de la plataforma) siguen saliendo con config.json.
 */
class CorreoEmpresaController extends GlobalControllers
{
    public function __construct()
    {
        global $twig, $session;
        parent::__construct($twig, $session);
    }

    public function index(): string
    {
        return $this->template->render('dashboard/loader', ['m' => 'dashboard/js/correoEnvio/CorreoEnvio']);
    }

    /** GET /correo-envio/api */
    public function obtener(): array
    {
        return ['success' => 1, 'data' => EmpresaCorreo::paraPanel((int) $this->empresaSelected['id'])];
    }

    /** POST /correo-envio/api */
    public function guardar(Request $request): array
    {
        $error = EmpresaCorreo::guardar((int) $this->empresaSelected['id'], $request->getAllParams());

        return (
            $error === null
                ? ['success' => 1, 'message' => 'Correo de envío guardado.']
                : ['success' => 0, 'message' => $error, 'code' => 422]
        );
    }

    /** POST /correo-envio/api/probar: envía una prueba con la cuenta guardada al correo del usuario. */
    public function probar(): array
    {
        $cuenta = EmpresaCorreo::smtp((int) $this->empresaSelected['id'], false);
        if ($cuenta === null) {
            return ['success' => 0, 'message' => 'Primero guarda la cuenta de correo.', 'code' => 422];
        }
        $para = (string) ($this->user['email'] ?? '');
        if ((new MailService($cuenta))->probar(['email' => $para, 'name' => (string) ($this->user['name'] ?? '')])) {
            return ['success' => 1, 'message' => "Prueba enviada a {$para}. Revisa tu bandeja."];
        }

        return [
            'success' => 0,
            'message' => 'El servidor rechazó el envío: revisa servidor, puerto, seguridad, usuario y contraseña.',
            'code' => 502,
        ];
    }
}
