<?php

declare(strict_types=1);

namespace app\models;

use app\jobs\EnviarCorreo;
use versaWYS\kernel\GlobalMiddleware;
use versaWYS\kernel\model\VersaORMModel;
use versaWYS\kernel\Queue;
use versaWYS\kernel\Tenant;

/**
 * Notificaciones del panel (la campana). Una por condición abierta: `avisar` no repite mientras siga sin resolver la
 * misma referencia, y `resolver` la cierra cuando la condición desaparece. La lectura es por usuario. Cada usuario
 * ve las de su empresa con un permiso de su perfil (los administradores, todas) y el superadmin las del proveedor.
 */
class Notificaciones extends VersaORMModel
{
    private const array NIVELES = ['alto' => 'urgente', 'medio' => 'aviso'];

    private const int DIAS_RETENCION = 90;

    /**
     * @param array{tipo: string, titulo: string, mensaje?: string, nivel?: string, permiso?: string, url?: string, id_usuario?: int} $aviso
     */
    public static function avisar(?int $idEmpresa, string $referencia, array $aviso): int
    {
        $abierta = self::abierta($idEmpresa, $referencia);
        if ($abierta !== null) {
            return $abierta;
        }

        $id = (int) (new self())
            ->orm()
            ->table('notificaciones')
            ->insertGetId([
                'id_empresa' => $idEmpresa,
                'id_usuario' => $aviso['id_usuario'] ?? null,
                'permiso' => $aviso['permiso'] ?? null,
                'tipo' => $aviso['tipo'],
                'nivel' => $aviso['nivel'] ?? 'info',
                'titulo' => mb_substr($aviso['titulo'], 0, 150),
                'mensaje' => ($aviso['mensaje'] ?? null) === null ? null : mb_substr($aviso['mensaje'], 0, 500),
                'url' => $aviso['url'] ?? null,
                'referencia' => mb_substr($referencia, 0, 150),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        if (($aviso['nivel'] ?? 'info') === 'urgente') {
            self::porCorreo($idEmpresa, $aviso);
        }

        return $id;
    }

    /** ¿El usuario en sesión recibe las urgentes por correo? */
    public static function recibeCorreo(): bool
    {
        return self::getCell('SELECT id FROM notificaciones_correo WHERE id_usuario = ?', [self::usuario()]) !== null;
    }

    public static function cambiarCorreo(bool $activo): void
    {
        $orm = (new self())->orm();
        $orm->table('notificaciones_correo')->where('id_usuario', '=', self::usuario())->delete();
        if ($activo) {
            $orm->table('notificaciones_correo')->insert([
                'id_usuario' => self::usuario(),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * Las urgentes, también por correo (en la cola) a quien lo activó y la puede ver: los usuarios activos de la
     * empresa con el permiso (los administradores siempre) o, si es del proveedor, los superadmin.
     */
    private static function porCorreo(?int $idEmpresa, array $aviso): void
    {
        $permiso = $aviso['permiso'] ?? null;
        $idUsuario = $aviso['id_usuario'] ?? null;
        $condiciones = $idEmpresa === null ? ["u.role = 'superadmin'"] : ['u.id_empresa = ?'];
        $params = $idEmpresa === null ? [] : [$idEmpresa];
        if ($idUsuario !== null) {
            $condiciones[] = 'u.id = ?';
            $params[] = $idUsuario;
        }

        if ($idEmpresa !== null && $permiso !== null) {
            $condiciones[] = "(u.role IN ('admin', 'superadmin') OR EXISTS (
                SELECT 1 FROM versa_perfildetalleuser d JOIN versa_submenu s ON s.id = d.submenu_id
                WHERE d.id_user = u.id AND s.url = ?))";
            $params[] = $permiso;
        }

        $destinatarios = self::getAll('SELECT u.name, u.email FROM versa_users u JOIN notificaciones_correo c ON c.id_usuario = u.id
             WHERE u.status = true AND '
            . implode(' AND ', $condiciones), $params);
        /** @var array<string, mixed> $config */
        global $config;
        $marca = (string) ($config['build']['name'] ?? 'versaWYS');
        foreach ($destinatarios as $u) {
            $titulo = htmlspecialchars($aviso['titulo'], ENT_QUOTES, 'UTF-8');
            $mensaje = htmlspecialchars((string) ($aviso['mensaje'] ?? ''), ENT_QUOTES, 'UTF-8');
            Queue::push(EnviarCorreo::class, [
                'to' => ['email' => $u['email'], 'name' => $u['name']],
                'subject' => $aviso['titulo'],
                'type' => 'html',
                'body' =>
                    "<p><strong>{$titulo}</strong></p>"
                        . ($mensaje === '' ? '' : "<p>{$mensaje}</p>")
                        . "<p>— {$marca}</p>",
            ]);
        }
    }

    public static function resolver(?int $idEmpresa, string $referencia): void
    {
        $abierta = self::abierta($idEmpresa, $referencia);
        if ($abierta !== null) {
            (new self())
                ->orm()
                ->table('notificaciones')
                ->where('id', '=', $abierta)
                ->update([
                    'resuelta_at' => date('Y-m-d H:i:s'),
                ]);
        }
    }

    /**
     * Deja las notificaciones `aviso:*` de la empresa iguales a sus avisos vigentes (los de Reportes): avisa los
     * nuevos y resuelve los que ya no están. Un aviso que cambia de nivel (quedan pocos folios → no quedan) avisa
     * de nuevo.
     *
     * @param list<array{clave: string, nivel: string, mensaje: string}> $avisos
     */
    public static function sincronizar(int $idEmpresa, array $avisos): void
    {
        $vigentes = [];
        foreach ($avisos as $a) {
            $referencia = "aviso:{$a['clave']}:{$a['nivel']}";
            $vigentes[] = $referencia;
            $permiso = self::permisoDeAviso($a['clave']);
            self::avisar($idEmpresa, $referencia, [
                'tipo' => 'aviso',
                'nivel' => self::NIVELES[$a['nivel']] ?? 'info',
                'titulo' => $a['mensaje'],
                'permiso' => $permiso,
                'url' => '/admin' . $permiso,
            ]);
        }

        $abiertas = self::getAll("SELECT referencia FROM notificaciones WHERE id_empresa = ? AND referencia LIKE 'aviso:%' AND resuelta_at IS NULL", [
            $idEmpresa,
        ]);
        foreach (array_diff(array_map(strval(...), array_column($abiertas, 'referencia')), $vigentes) as $referencia) {
            self::resolver($idEmpresa, $referencia);
        }
    }

    /** @return array{no_leidas: int, nivel: ?string} el nivel más alto entre las no leídas */
    public static function contador(): array
    {
        [$sql, $params] = self::visibles();
        $filas = self::getAll(
            "SELECT n.nivel, COUNT(*) AS n FROM notificaciones n WHERE {$sql} AND n.resuelta_at IS NULL
             AND NOT EXISTS (SELECT 1 FROM notificaciones_lecturas l WHERE l.id_notificacion = n.id AND l.id_usuario = ?)
             GROUP BY n.nivel",
            [...$params, self::usuario()],
        );
        $niveles = array_column($filas, 'n', 'nivel');
        $nivel = array_values(array_filter(['urgente', 'aviso', 'info'], static fn(string $n): bool => array_key_exists(
            $n,
            $niveles,
        )));

        return ['no_leidas' => array_sum(array_map(intval(...), $niveles)), 'nivel' => $nivel[0] ?? null];
    }

    /** Las más recientes visibles, con su lectura. @return list<array<string, mixed>> */
    public static function ultimas(int $cantidad = 10): array
    {
        return self::getAll(
            self::consulta() . ' ORDER BY n.id DESC LIMIT ' . max(1, min(50, $cantidad)),
            self::parametros(),
        );
    }

    /** La consulta de las visibles (con `leida` 0 o 1 y `lectura` en texto), para listarlas o paginarlas. */
    public static function consulta(): string
    {
        [$sql] = self::visibles();

        return "SELECT n.id, n.tipo, n.nivel, n.titulo, n.mensaje, n.url, n.created_at, n.resuelta_at,
                CASE WHEN l.id IS NULL THEN 0 ELSE 1 END AS leida,
                CASE WHEN l.id IS NULL THEN 'Sin leer' ELSE 'Leída' END AS lectura
             FROM notificaciones n
             LEFT JOIN notificaciones_lecturas l ON l.id_notificacion = n.id AND l.id_usuario = ?
             WHERE {$sql}";
    }

    /** @return list<mixed> */
    public static function parametros(): array
    {
        return [self::usuario(), ...self::visibles()[1]];
    }

    /** Marca leídas las indicadas (o todas las visibles con null); solo las que el usuario puede ver. */
    public static function marcarLeidas(?array $ids = null): int
    {
        $filtro = $ids === null ? '' : ' AND n.id IN (' . implode(',', array_map(intval(...), [0, ...$ids])) . ')';
        $pendientes = self::getAll(self::consulta() . $filtro . ' AND l.id IS NULL', self::parametros());
        $orm = (new self())->orm();
        foreach ($pendientes as $n) {
            $orm->table('notificaciones_lecturas')->insert([
                'id_notificacion' => (int) $n['id'],
                'id_usuario' => self::usuario(),
                'leida_at' => date('Y-m-d H:i:s'),
            ]);
        }

        return count($pendientes);
    }

    /** Borra las resueltas o leídas por alguien de más de 90 días; las abiertas sin leer se quedan. */
    public static function limpiar(): int
    {
        $antes = date('Y-m-d H:i:s', (int) strtotime('-' . self::DIAS_RETENCION . ' days'));
        $viejas = array_column(self::getAll(
            'SELECT n.id FROM notificaciones n WHERE n.created_at < ?
             AND (n.resuelta_at IS NOT NULL OR EXISTS (SELECT 1 FROM notificaciones_lecturas l WHERE l.id_notificacion = n.id))',
            [$antes],
        ), 'id');
        if ($viejas !== []) {
            $orm = (new self())->orm();
            $orm->table('notificaciones_lecturas')->whereIn('id_notificacion', $viejas)->delete();
            $orm->table('notificaciones')->whereIn('id', $viejas)->delete();
        }

        return count($viejas);
    }

    private static function abierta(?int $idEmpresa, string $referencia): ?int
    {
        $id = $idEmpresa === null
            ? self::getCell('SELECT id FROM notificaciones WHERE id_empresa IS NULL AND referencia = ? AND resuelta_at IS NULL', [
                $referencia,
            ])
            : self::getCell('SELECT id FROM notificaciones WHERE id_empresa = ? AND referencia = ? AND resuelta_at IS NULL', [
                $idEmpresa,
                $referencia,
            ]);

        return $id === null ? null : (int) $id;
    }

    /**
     * El filtro de lo que ve el usuario en sesión (sobre el alias `n`).
     *
     * @return array{string, list<mixed>}
     */
    private static function visibles(): array
    {
        $datos = (array) GlobalMiddleware::getLoadedUserData();
        $rol = (string) ($datos['user']['role'] ?? '');
        $permisos = array_values(array_filter(array_column((array) ($datos['menu_user'] ?? []), 'url_submenu')));
        $admin = in_array($rol, ['admin', 'superadmin'], true);
        $conPermiso = match (true) {
            $admin => 'TRUE',
            $permisos === [] => 'n.permiso IS NULL',
            default => 'n.permiso IS NULL OR n.permiso IN (' . implode(',', array_fill(0, count($permisos), '?')) . ')',
        };
        $proveedor = $rol === 'superadmin' ? ' OR n.id_empresa IS NULL' : '';

        return [
            "(n.id_usuario IS NULL OR n.id_usuario = ?) AND ((n.id_empresa = ? AND ({$conPermiso})){$proveedor})",
            [self::usuario(), Tenant::id(), ...($admin ? [] : $permisos)],
        ];
    }

    private static function usuario(): int
    {
        return (int) (((array) GlobalMiddleware::getLoadedUserData())['user']['id'] ?? 0);
    }

    /** El submenú que ve un aviso (para filtrar por perfil). */
    public static function permisoDeAviso(string $clave): string
    {
        return '/suscripcion';
    }
}
