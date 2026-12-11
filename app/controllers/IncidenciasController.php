<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\Incidencias;
use app\models\Tabla;
use finfo;
use versaWYS\kernel\GlobalControllers;
use versaWYS\kernel\GlobalMiddleware;
use versaWYS\kernel\NotFound;
use versaWYS\kernel\Queue;
use versaWYS\kernel\Request;
use versaWYS\kernel\Session;
use versaWYS\kernel\Storage;
use versaWYS\kernel\Validator;
use versaWYS\kernel\versaTwig;

/**
 * Mesa de ayuda: el cliente levanta y sigue sus incidencias (Mi suscripción, empresa en sesión) y el
 * proveedor ve todas, incluidas las de la aplicación, y las responde (/admin/incidencias, solo superadmin).
 */
class IncidenciasController extends GlobalControllers
{
    /** Nombre y color (badge) de cada estado */
    public const array ESTADOS = [
        'abierta' => ['Abierta', 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900 dark:text-yellow-300'],
        'en_curso' => ['En curso', 'bg-blue-100 text-blue-700 dark:bg-blue-900 dark:text-blue-300'],
        'resuelta' => ['Resuelta', 'bg-green-100 text-green-700 dark:bg-green-900 dark:text-green-300'],
    ];

    public const array ORIGENES = [
        'cliente' => ['Cliente', 'bg-blue-100 text-blue-700 dark:bg-blue-900 dark:text-blue-300'],
        'app' => ['Aplicación', 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300'],
    ];

    /** Tipos permitidos como evidencia y su extensión */
    private const array ADJUNTOS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    private const int MAX_BYTES = 5 * 1024 * 1024;

    private const int MAX_ADJUNTOS = 10;

    private readonly Incidencias $modelo;

    public function __construct()
    {
        /**
         * @var versaTwig $twig
         * @var Session $session
         */
        global $twig, $session;
        parent::__construct($twig, $session);
        $this->modelo = new Incidencias();
    }

    public function index(): string
    {
        return $this->template->render('dashboard/loader', ['m' => 'dashboard/js/incidencias/dashIncidencias']);
    }

    /** Mesa de ayuda del cliente (empresa en sesión): sus incidencias y la conversación con soporte. */
    public function mesaAyuda(): string
    {
        return $this->template->render('dashboard/loader', ['m' => 'dashboard/js/incidencias/mesaAyuda']);
    }

    // ===================================
    // CLIENTE
    // ===================================

    public function misIncidencias(): array
    {
        return ['success' => 1, 'data' => $this->modelo->listar(['id_empresa' => $this->empresa()])];
    }

    public function crear(Request $request): array
    {
        $v = Validator::make($request->getAllParams(), [
            'titulo' => 'required|string|max:200',
            'detalle' => 'required|string|max:5000',
        ]);
        if ($v->fails()) {
            return $this->errores($v->errors());
        }

        $usuario = $this->usuario();
        $id = $this->modelo->crear([
            'id_empresa' => $this->empresa(),
            'origen' => 'cliente',
            'titulo' => trim((string) $v->validated()['titulo']),
            'detalle' => trim((string) $v->validated()['detalle']),
            'id_usuario' => $usuario['id'] ?? null,
        ]);

        return ['success' => 1, 'data' => $this->modelo->ver($id), 'code' => 201];
    }

    public function verMia(int $id): array
    {
        return ['success' => 1, 'data' => $this->modelo->ver($id, $this->empresa()) ?? throw new NotFound()];
    }

    public function responderMia(Request $request, int $id): array
    {
        if ($this->modelo->ver($id, $this->empresa()) === null) {
            throw new NotFound();
        }

        return $this->responder($request, $id, false);
    }

    public function adjuntarMia(Request $request, int $id): array
    {
        if ($this->modelo->ver($id, $this->empresa()) === null) {
            throw new NotFound();
        }

        return $this->adjuntar($request, $id);
    }

    public function adjuntoMio(int $id, int $adjunto): void
    {
        if ($this->modelo->ver($id, $this->empresa()) === null) {
            throw new NotFound();
        }

        $this->entregar($id, $adjunto);
    }

    // ===================================
    // PROVEEDOR
    // ===================================

    public function todas(Request $request): array
    {
        $filtros = array_filter(
            [
                'estado' => trim((string) $request->get('estado', '')),
                'origen' => trim((string) $request->get('origen', '')),
            ],
            static fn(string $v): bool => $v !== '',
        );

        return [
            'success' => 1,
            'data' => $this->modelo->listar($filtros),
            'pendientes' => $this->modelo->pendientes(),
        ];
    }

    /** Todas las incidencias para customTable; filtros externos estado= y origen=. */
    public function tabla(Request $request): array
    {
        $p = $this->getParamsPaginate(
            $request,
            ['titulo', 'empresa', 'origen_texto', 'estado_texto'],
            orderDefault: 'updated_at,desc',
            allowedFilters: ['estado' => 'estado', 'origen' => 'origen'],
        );
        $sql =
            'SELECT i.id, i.titulo, i.estado, i.origen, i.ocurrencias, i.updated_at, e.nombre AS empresa,
                    '
            . $this->caso('i.estado', self::ESTADOS)
            . ' AS estado_texto,
                    '
            . $this->caso('i.origen', self::ORIGENES)
            . ' AS origen_texto
                FROM incidencias i LEFT JOIN empresas e ON e.id = i.id_empresa';

        return Tabla::paginar(
            $p,
            $sql,
            [],
            [
                ['field' => 'titulo', 'title' => 'Incidencia', 'export' => true],
                ['field' => 'empresa', 'title' => 'Empresa', 'export' => true],
                [
                    'field' => 'origen_texto',
                    'title' => 'Origen',
                    'type' => 'badge',
                    'export' => true,
                    'config' => ['valueMap' => array_column(self::ORIGENES, 1, 0)],
                ],
                [
                    'field' => 'estado_texto',
                    'title' => 'Estado',
                    'type' => 'badge',
                    'export' => true,
                    'config' => ['valueMap' => array_column(self::ESTADOS, 1, 0)],
                ],
                ['field' => 'ocurrencias', 'title' => 'Veces', 'export' => true],
                ['field' => 'updated_at', 'title' => 'Actualizada', 'type' => 'datetime', 'export' => true],
                [
                    'field' => 'actions',
                    'title' => 'Acciones',
                    'type' => 'actions',
                    'buttons' => [$this->boton('Ver conversación', 'bi bi-chat-dots-fill text-xl text-brand', 'ver')],
                ],
            ],
        );
    }

    public function ver(int $id): array
    {
        return ['success' => 1, 'data' => $this->modelo->ver($id) ?? throw new NotFound()];
    }

    public function responderProveedor(Request $request, int $id): array
    {
        if ($this->modelo->ver($id) === null) {
            throw new NotFound();
        }

        return $this->responder($request, $id, true);
    }

    public function adjuntarProveedor(Request $request, int $id): array
    {
        if ($this->modelo->ver($id) === null) {
            throw new NotFound();
        }

        return $this->adjuntar($request, $id);
    }

    public function adjuntoProveedor(int $id, int $adjunto): void
    {
        $this->entregar($id, $adjunto);
    }

    public function estado(Request $request, int $id): array
    {
        $estado = (string) $request->get('estado', '');
        if (!in_array($estado, Incidencias::ESTADOS, true)) {
            return $this->errores(['estado' => 'El estado tiene que ser ' . implode(', ', Incidencias::ESTADOS)]);
        }

        if (!$this->modelo->cambiarEstado($id, $estado)) {
            throw new NotFound();
        }

        return ['success' => 1, 'data' => $this->modelo->ver($id)];
    }

    /**
     * Salud del servicio: la cola (pendientes y fallidos), las incidencias abiertas hace más de un día y las del día por empresa.
     */
    public function monitor(): array
    {
        $ahora = time();

        return [
            'success' => 1,
            'data' => [
                'cola_pendientes' => (int) Incidencias::getCell(
                    'SELECT COUNT(*) FROM versa_jobs WHERE failed_at IS NULL',
                ),
                'cola_fallidos' => array_map(
                    static fn(array $t): array => [
                        'id' => (int) $t['id'],
                        'job' => basename(str_replace('\\', '/', (string) $t['job'])),
                        'payload' => $t['payload'],
                        'intentos' => (int) $t['attempts'],
                        'fallo' => date('Y-m-d H:i', (int) $t['failed_at']),
                    ],
                    array_slice(array_reverse(Queue::failed()), 0, 50),
                ),
                'atascados' => Incidencias::getAll("SELECT e.nombre AS empresa, 'abierta +24 h' AS estado, COUNT(*) AS pedidos, MIN(i.created_at) AS desde
                     FROM incidencias i JOIN empresas e ON e.id = i.id_empresa
                     WHERE i.estado <> 'resuelta' AND i.created_at < ?
                     GROUP BY e.nombre ORDER BY pedidos DESC", [date('Y-m-d H:i:s', $ahora - 86_400)]),
                'hoy' => Incidencias::getAll(
                    "SELECT e.nombre AS empresa, COUNT(*) AS pedidos,
                            SUM(CASE WHEN i.origen = 'app' THEN 1 ELSE 0 END) AS con_error
                     FROM incidencias i JOIN empresas e ON e.id = i.id_empresa
                     WHERE i.created_at >= ? GROUP BY e.nombre ORDER BY pedidos DESC",
                    [date('Y-m-d 00:00:00', $ahora)],
                ),
            ],
        ];
    }

    public function reintentar(int $id): array
    {
        if (Queue::retry($id) === 0) {
            throw new NotFound();
        }

        return ['success' => 1, 'message' => 'El trabajo vuelve a la cola'];
    }

    /** Capturas o documentos de evidencia: el tipo se lee del contenido, no del nombre ni de lo que declara el cliente. */
    private function adjuntar(Request $request, int $id): array
    {
        $archivos = $request->getAllFiles('archivos');
        if (
            $archivos === []
            || (count($archivos) + count($this->modelo->ver($id)['adjuntos'] ?? [])) > self::MAX_ADJUNTOS
        ) {
            return $this->errores(['archivos' => 'Elige hasta ' . self::MAX_ADJUNTOS . ' archivos por incidencia']);
        }

        $validos = [];
        foreach ($archivos as $archivo) {
            $tmp = (string) $archivo->getTmpName();
            $bytes = is_file($tmp) ? (int) filesize($tmp) : 0;
            $mime = $bytes > 0 ? (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmp) : '';
            if ((self::ADJUNTOS[$mime] ?? null) === null || $bytes > self::MAX_BYTES) {
                return $this->errores(['archivos' => 'Solo imágenes PNG, JPG o WebP y PDF de hasta 5 MB']);
            }

            $validos[] = [$archivo, $tmp, $bytes, $mime];
        }

        foreach ($validos as [$archivo, $tmp, $bytes, $mime]) {
            $nombre = bin2hex(random_bytes(16)) . '.' . self::ADJUNTOS[$mime];
            Storage::put("incidencias/{$id}/{$nombre}", (string) file_get_contents($tmp));
            $this->modelo->adjuntar($id, [
                'id_usuario' => $this->usuario()['id'] ?? null,
                'nombre' => mb_substr(basename((string) $archivo->getName()), 0, 160),
                'archivo' => $nombre,
                'mime' => $mime,
                'bytes' => $bytes,
            ]);
        }

        return ['success' => 1, 'data' => $this->modelo->ver($id)];
    }

    private function entregar(int $id, int $idAdjunto): void
    {
        $a = $this->modelo->adjunto($id, $idAdjunto);
        $contenido = $a === null ? null : Storage::get("incidencias/{$id}/{$a['archivo']}");
        if ($a === null || $contenido === null) {
            throw new NotFound();
        }

        header('Content-Type: ' . $a['mime']);
        header('X-Content-Type-Options: nosniff');
        header(
            'Content-Disposition: inline; filename="' . preg_replace('/[^\w.\- ]/', '_', (string) $a['nombre']) . '"',
        );
        echo $contenido;
    }

    private function responder(Request $request, int $id, bool $delProveedor): array
    {
        $mensaje = trim((string) $request->get('mensaje', ''));
        if ($mensaje === '' || mb_strlen($mensaje) > 5000) {
            return $this->errores(['mensaje' => 'Escribe un mensaje de hasta 5000 caracteres']);
        }

        $this->modelo->responder($id, $this->usuario(), $mensaje, $delProveedor);

        return ['success' => 1, 'data' => $this->modelo->ver($id)];
    }

    private function empresa(): int
    {
        return (int) ($this->empresaSelected['id'] ?? 0);
    }

    /** El CASE SQL de un mapa valor => [texto, clase], para las columnas de texto de customTable. */
    private function caso(string $campo, array $mapa): string
    {
        $cuando = '';
        foreach ($mapa as $valor => [$texto]) {
            $cuando .= sprintf(
                " WHEN %s THEN '%s'",
                is_int($valor) ? $valor : "'{$valor}'",
                str_replace("'", "''", $texto),
            );
        }

        return "CASE {$campo}{$cuando} ELSE '' END";
    }

    /** Botón de acción de customTable (mismo formato que en el resto del panel). */
    private function boton(
        string $titulo,
        string $icono,
        string $accion,
        ?string $condicion = null,
        mixed $valor = null,
    ): array {
        return array_filter(
            [
                'title' => $titulo,
                'icon' => $icono,
                'class' => 'text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white',
                'action' => $accion,
                'condition' => $condicion,
                'condition_value' => $valor,
            ],
            static fn(mixed $v): bool => $v !== null,
        );
    }

    /** @return array{id?: int, name?: string} */
    private function usuario(): array
    {
        return (array) (((array) GlobalMiddleware::getLoadedUserData())['user'] ?? []);
    }

    private function errores(array $errores): array
    {
        return [
            'success' => 0,
            'message' => 'Los datos enviados no son correctos',
            'errors' => $errores,
            'code' => 422,
        ];
    }
}
