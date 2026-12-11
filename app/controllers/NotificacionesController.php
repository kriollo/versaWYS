<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\Notificaciones;
use app\models\Tabla;
use Throwable;
use versaWYS\kernel\GlobalControllers;
use versaWYS\kernel\GlobalMiddleware;
use versaWYS\kernel\Request;
use versaWYS\kernel\Session;
use versaWYS\kernel\versaTwig;

/** La campana del panel: contador, últimas, historial y marcar como leídas (del usuario en sesión). */
class NotificacionesController extends GlobalControllers
{
    public function __construct()
    {
        /**
         * @var versaTwig $twig
         * @var Session $session
         */
        global $twig, $session;
        parent::__construct($twig, $session);
    }

    /** Página del historial de notificaciones (customTable). */
    public function index(): string
    {
        return $this->template->render('dashboard/loader', ['m' => 'dashboard/js/notificaciones/historial']);
    }

    public function contador(): array
    {
        // La campana pregunta cada 60 s con la pestaña visible: sirve de señal de que el usuario está conectado
        $idUsuario = (int) (((array) GlobalMiddleware::getLoadedUserData())['user']['id'] ?? 0);
        if ($idUsuario > 0) {
            try {
                (new Notificaciones())
                    ->orm()
                    ->table('versa_users')
                    ->where('id', '=', $idUsuario)
                    ->update(['ultima_actividad' => date('Y-m-d H:i:s')]);

                // @mago-expect lint:no-empty-catch-clause (sin la columna en esta instalación: la campana igual funciona)
            } catch (Throwable) {
                // Sin la columna en esta instalación: la campana igual funciona
            }
        }

        return ['success' => 1, 'data' => Notificaciones::contador()];
    }

    public function ultimas(): array
    {
        return ['success' => 1, 'data' => Notificaciones::ultimas()];
    }

    public function tabla(Request $request): array
    {
        $p = $this->getParamsPaginate(
            $request,
            ['titulo', 'mensaje', 'tipo', 'nivel'],
            orderDefault: 'id,desc',
            allowedFilters: ['nivel' => 'nivel', 'leida' => 'leida'],
        );

        return Tabla::paginar($p, Notificaciones::consulta(), Notificaciones::parametros(), [
            ['field' => 'created_at', 'title' => 'Fecha', 'export' => true],
            ['field' => 'nivel', 'title' => 'Nivel', 'export' => true],
            ['field' => 'titulo', 'title' => 'Notificación', 'export' => true],
            ['field' => 'mensaje', 'title' => 'Detalle', 'export' => true],
            ['field' => 'lectura', 'title' => 'Lectura', 'export' => true],
        ]);
    }

    /** Si el usuario recibe también por correo las urgentes. */
    public function correo(): array
    {
        return ['success' => 1, 'data' => ['activo' => Notificaciones::recibeCorreo()]];
    }

    public function cambiarCorreo(Request $request): array
    {
        Notificaciones::cambiarCorreo(in_array($request->get('activo'), [true, 1, '1', 'true'], true));

        return ['success' => 1, 'data' => ['activo' => Notificaciones::recibeCorreo()]];
    }

    /** `ids` marca esas; sin `ids`, todas. */
    public function marcarLeidas(Request $request): array
    {
        $ids = $request->get('ids');

        return ['success' => 1, 'data' => ['marcadas' => Notificaciones::marcarLeidas(is_array($ids) ? $ids : null)]];
    }
}
