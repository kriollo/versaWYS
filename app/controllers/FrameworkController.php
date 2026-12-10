<?php

declare(strict_types=1);

namespace app\controllers;

use Throwable;
use versaWYS\kernel\GlobalControllers;
use versaWYS\kernel\Loggin;
use versaWYS\kernel\RedisExplorer;
use versaWYS\kernel\Request;
use versaWYS\kernel\Session;
use versaWYS\kernel\versaTwig;

/**
 * Herramientas del framework para el superadmin (aside → Framework): el visor de los logs de versaWYS/logs (cada
 * línea es un JSON del kernel o del ORM; cron.log es texto).
 */
class FrameworkController extends GlobalControllers
{
    /** Cuánto se lee del final de un log: lo reciente, sin cargar en memoria un archivo de cientos de MB */
    private const int BYTES = 2_000_000;

    public function __construct()
    {
        /**
         * @var versaTwig $twig
         * @var Session $session
         */
        global $twig, $session;
        parent::__construct($twig, $session);
    }

    public function logs(): string
    {
        return $this->template->render('dashboard/loader', ['m' => 'dashboard/js/framework/logsVisor']);
    }

    /** Pantalla con todos los correos que envía la app (catálogo en CorreosController vía /proveedor/api/correos). */
    public function correos(): string
    {
        return $this->template->render('dashboard/loader', ['m' => 'dashboard/js/framework/correosPagina']);
    }

    /** Pantalla del explorador de Redis (claves reales del servidor, valores en JSON cuando aplica). */
    public function redis(): string
    {
        return $this->template->render('dashboard/loader', ['m' => 'dashboard/js/framework/redisVisor']);
    }

    /**
     * Página de claves por SCAN (patrón y tipo opcionales), con resumen del servidor.
     * query-param name:patron type:string description:Patrón glob, p. ej. queue:* (vacío: todas)
     * query-param name:tipo type:string description:string|hash|list|set|zset|stream (vacío: todos)
     * query-param name:cursor type:int description:Cursor de SCAN (0: desde el inicio)
     * query-param name:limite type:int description:Cuántas claves devolver (1 a 500, por omisión 100)
     */
    public function claves(Request $request): array
    {
        try {
            $resultado = RedisExplorer::escanear(
                (string) $request->get('patron', ''),
                (string) $request->get('tipo', ''),
                (int) $request->get('cursor', 0),
                (int) $request->get('limite', 100),
            );
            $resultado['resumen'] = RedisExplorer::resumen();
        } catch (Throwable $throwable) {
            Loggin::error('Error al escanear Redis', 'FrameworkController', ['error' => $throwable->getMessage()]);

            return ['success' => 0, 'message' => 'Redis no disponible', 'code' => 500];
        }

        return ['success' => 1, 'data' => $resultado];
    }

    /**
     * Valor tipado de una clave (los JSON se devuelven ya decodificados para mostrarlos formateados).
     * query-param name:clave type:string description:Nombre exacto de la clave
     * query-param name:limite type:int description:Elementos máximos en colecciones (1 a 500, por omisión 200)
     */
    public function verClave(Request $request): array
    {
        $clave = (string) $request->get('clave', '');
        if ($clave === '') {
            return ['success' => 0, 'message' => 'Falta el parámetro clave', 'code' => 400];
        }

        try {
            $valor = RedisExplorer::valor($clave, (int) $request->get('limite', 200));
        } catch (Throwable $throwable) {
            Loggin::error('Error al leer clave de Redis', 'FrameworkController', ['error' => $throwable->getMessage()]);

            return ['success' => 0, 'message' => 'Redis no disponible', 'code' => 500];
        }

        if ($valor === null) {
            return ['success' => 0, 'message' => 'Esa clave no existe', 'code' => 404];
        }

        return ['success' => 1, 'data' => $valor];
    }

    /**
     * Borra una clave puntual (POST con CSRF). Sin operación de vaciado masivo a propósito.
     */
    public function eliminarClave(Request $request): array
    {
        $clave = (string) $request->get('clave', '');
        if ($clave === '') {
            return ['success' => 0, 'message' => 'Falta el parámetro clave', 'code' => 400];
        }

        try {
            $eliminada = RedisExplorer::eliminar($clave);
        } catch (Throwable $throwable) {
            Loggin::error('Error al eliminar clave de Redis', 'FrameworkController', [
                'error' => $throwable->getMessage(),
            ]);

            return ['success' => 0, 'message' => 'Redis no disponible', 'code' => 500];
        }

        return ['success' => 1, 'data' => ['clave' => $clave, 'eliminada' => $eliminada]];
    }

    /**
     * La carpeta de logs que configura el kernel (`logging.dir`), la misma en la que escribe el logger: en producción,
     * versaWYS/logs; en las pruebas, la carpeta de la corrida. Una ruta relativa (./versaWYS/logs/) es desde el proyecto.
     */
    public static function directorio(): string
    {
        $dir = Loggin::directory();

        return str_starts_with($dir, '/') ? $dir : dirname(__DIR__, 2) . '/' . ltrim($dir, './');
    }

    /** Los archivos de log (también los de orm/), del más reciente al más antiguo. */
    public function archivos(): array
    {
        $dir = self::directorio();
        $archivos = [];
        $logsRaiz = glob($dir . '/*.log');
        $logsSub = glob($dir . '/*/*.log');
        foreach ([...($logsRaiz === false ? [] : $logsRaiz), ...($logsSub === false ? [] : $logsSub)] as $ruta) {
            $archivos[] = [
                'archivo' => substr($ruta, strlen($dir) + 1),
                'bytes' => (int) filesize($ruta),
                'modificado' => date('Y-m-d H:i:s', (int) filemtime($ruta)),
            ];
        }

        usort($archivos, static fn(array $a, array $b): int => strcmp($b['modificado'], $a['modificado']));

        return ['success' => 1, 'data' => $archivos];
    }

    /**
     * Las últimas líneas de un log, de la más nueva a la más antigua, filtradas por nivel y texto. Cada una con su
     * fecha, nivel, módulo y mensaje; el resto del JSON va en `datos`.
     */
    public function ver(Request $request): array
    {
        $archivo = (string) $request->get('archivo', '');
        $ruta = self::ruta($archivo);
        if ($ruta === null) {
            return ['success' => 0, 'message' => 'Ese archivo de log no existe', 'code' => 404];
        }

        $nivel = strtoupper(trim((string) $request->get('nivel', '')));
        $buscar = mb_strtolower(trim((string) $request->get('buscar', '')));
        $limite = max(1, min(1000, (int) $request->get('limite', 300)));

        $bytes = (int) filesize($ruta);
        $f = fopen($ruta, 'rb');
        if ($f === false) {
            return ['success' => 0, 'message' => 'No se pudo leer el log', 'code' => 500];
        }

        $desde = max(0, $bytes - self::BYTES);
        fseek($f, $desde);
        $texto = (string) stream_get_contents($f);
        fclose($f);
        $lineas = explode("\n", $texto);
        // Si se empezó a leer a mitad de archivo, la primera línea viene cortada
        if ($desde > 0) {
            array_shift($lineas);
        }

        $entradas = [];
        $total = 0;
        foreach (array_reverse($lineas) as $linea) {
            if (trim($linea) === '') {
                continue;
            }

            $entrada = self::entrada($linea);
            if ($nivel !== '' && $entrada['nivel'] !== $nivel) {
                continue;
            }

            if ($buscar !== '' && !str_contains(mb_strtolower($linea), $buscar)) {
                continue;
            }

            ++$total;
            if (count($entradas) < $limite) {
                $entradas[] = $entrada;
            }
        }

        return [
            'success' => 1,
            'data' => ['entradas' => $entradas, 'coinciden' => $total, 'recortado' => $desde > 0, 'bytes' => $bytes],
        ];
    }

    /** La ruta real de un log dentro de versaWYS/logs, o null: nunca sale de esa carpeta ni lee otra cosa que .log */
    public static function ruta(string $archivo): ?string
    {
        if (preg_match('#^([A-Za-z0-9_-]+/)?[A-Za-z0-9_.-]+\.log$#', $archivo) !== 1) {
            return null;
        }

        $dir = realpath(self::directorio());
        $ruta = realpath(self::directorio() . '/' . $archivo);

        return $dir !== false && $ruta !== false && str_starts_with($ruta, $dir . '/') && is_file($ruta) ? $ruta : null;
    }

    /**
     * Una línea como entrada: el formato del kernel (timestamp, level, module, message), el del ORM (error_code, sin
     * level: es un error) o texto plano (cron.log).
     *
     * @return array{fecha: string, nivel: string, modulo: string, mensaje: string, datos: mixed}
     */
    public static function entrada(string $linea): array
    {
        $json = json_decode($linea, true);
        if (!is_array($json)) {
            $nivel = preg_match('/\b(error|fatal|exception|fall[oó])/i', $linea) === 1 ? 'ERROR' : 'INFO';

            return ['fecha' => '', 'nivel' => $nivel, 'modulo' => '', 'mensaje' => $linea, 'datos' => null];
        }

        $nivel = strtoupper((string) ($json['level'] ?? (($json['error_code'] ?? null) !== null ? 'ERROR' : 'INFO')));
        $modulo = (string) ($json['module'] ?? $json['error_code'] ?? '');
        $mensaje = (string) ($json['message'] ?? '');
        $fecha = (string) ($json['timestamp'] ?? '');
        unset($json['timestamp'], $json['level'], $json['module'], $json['message']);

        return ['fecha' => $fecha, 'nivel' => $nivel, 'modulo' => $modulo, 'mensaje' => $mensaje, 'datos' => $json];
    }
}
