<?php

declare(strict_types=1);

namespace app\models;

use versaWYS\kernel\model\VersaORMModel;

/** Incidencias de clientes y de la aplicación, con su conversación (migración m20261119120000_incidencias). */
class Incidencias extends VersaORMModel
{
    public const array ESTADOS = ['abierta', 'en_curso', 'resuelta'];

    protected string $table = 'incidencias';

    public function crear(array $datos): int
    {
        $id = (int) $this
            ->orm()
            ->table('incidencias')
            ->insertGetId(
                $datos
                + [
                    'estado' => 'abierta',
                    'ocurrencias' => 1,
                    'created_at' => self::ahora(),
                    'updated_at' => self::ahora(),
                ],
            );
        // Al proveedor: toda incidencia nueva, de un cliente o de la aplicación
        Notificaciones::avisar(null, "incidencia:{$id}", [
            'tipo' => 'incidencia',
            'nivel' => ($datos['origen'] ?? '') === 'cliente' ? 'aviso' : 'urgente',
            'titulo' => 'Incidencia nueva: ' . (string) ($datos['titulo'] ?? ''),
            'url' => '/admin/incidencias',
        ]);

        return $id;
    }

    /**
     * Una incidencia de la aplicación. Si ya hay una sin resolver con la misma referencia, suma una ocurrencia
     * en vez de crear otra.
     */
    public static function registrar(
        ?int $idEmpresa,
        string $origen,
        string $titulo,
        string $detalle,
        string $referencia,
    ): int {
        $modelo = new self();
        $abierta = self::getRow("SELECT id FROM incidencias WHERE referencia = ? AND estado <> 'resuelta' ORDER BY id DESC LIMIT 1", [
            $referencia,
        ]);
        if ($abierta !== null) {
            $modelo
                ->orm()
                ->table('incidencias')
                ->where('id', '=', $abierta['id'])
                ->update([
                    'ocurrencias' =>
                        (int) self::getCell('SELECT ocurrencias FROM incidencias WHERE id = ?', [$abierta['id']]) + 1,
                    'detalle' => $detalle,
                    'updated_at' => self::ahora(),
                ]);

            return (int) $abierta['id'];
        }

        return $modelo->crear([
            'id_empresa' => $idEmpresa,
            'origen' => $origen,
            'titulo' => mb_substr($titulo, 0, 200),
            'detalle' => $detalle,
            'referencia' => $referencia,
        ]);
    }

    /**
     * @param array{estado?: string, origen?: string, id_empresa?: int} $filtros
     */
    public function listar(array $filtros): array
    {
        $sql = 'SELECT i.*, e.nombre AS empresa,
                    (SELECT COUNT(*) FROM incidencia_mensajes m WHERE m.id_incidencia = i.id) AS mensajes
                FROM incidencias i LEFT JOIN empresas e ON e.id = i.id_empresa WHERE 1 = 1';
        $params = [];
        foreach ([
            'estado' => 'i.estado = ?',
            'origen' => 'i.origen = ?',
            'id_empresa' => 'i.id_empresa = ?',
        ] as $f => $cond) {
            if (($filtros[$f] ?? null) === null) {
                continue;
            }

            $sql .= " AND {$cond}";
            $params[] = $filtros[$f];
        }

        return self::getAll($sql . ' ORDER BY i.updated_at DESC, i.id DESC LIMIT 500', $params);
    }

    /** La incidencia con sus mensajes; con $idEmpresa, solo si es de esa empresa. */
    public function ver(int $id, ?int $idEmpresa = null): ?array
    {
        $incidencia = $idEmpresa === null
            ? self::getRow('SELECT * FROM incidencias WHERE id = ?', [$id])
            : self::getRow('SELECT * FROM incidencias WHERE id = ? AND id_empresa = ?', [$id, $idEmpresa]);
        if ($incidencia === null) {
            return null;
        }

        $incidencia['mensajes'] = self::getAll('SELECT id, autor, del_proveedor, mensaje, created_at FROM incidencia_mensajes WHERE id_incidencia = ? ORDER BY id', [
            $id,
        ]);
        $incidencia['adjuntos'] = self::getAll('SELECT id, nombre, mime, bytes, created_at FROM incidencia_adjuntos
             WHERE id_incidencia = ? ORDER BY id', [$id]);

        return $incidencia;
    }

    public function adjuntar(int $id, array $datos): void
    {
        $this
            ->orm()
            ->table('incidencia_adjuntos')
            ->insert($datos + ['id_incidencia' => $id, 'created_at' => self::ahora()]);
        $this->orm()->table('incidencias')->where('id', '=', $id)->update(['updated_at' => self::ahora()]);
    }

    public function adjunto(int $id, int $idAdjunto): ?array
    {
        return self::getRow('SELECT * FROM incidencia_adjuntos WHERE id = ? AND id_incidencia = ?', [$idAdjunto, $id]);
    }

    /** Agrega un mensaje. El del cliente reabre una incidencia resuelta; el del proveedor la pone en curso. */
    public function responder(int $id, array $autor, string $mensaje, bool $delProveedor): void
    {
        $this
            ->orm()
            ->table('incidencia_mensajes')
            ->insert([
                'id_incidencia' => $id,
                'id_usuario' => $autor['id'] ?? null,
                'autor' => mb_substr((string) ($autor['name'] ?? 'Usuario'), 0, 100),
                'del_proveedor' => $delProveedor,
                'mensaje' => $mensaje,
                'created_at' => self::ahora(),
                'updated_at' => self::ahora(),
            ]);

        $incidencia =
            (array) self::getRow('SELECT estado, id_empresa, id_usuario, titulo FROM incidencias WHERE id = ?', [$id]);
        $estado = (string) ($incidencia['estado'] ?? '');
        $this->avisarRespuesta($id, $incidencia, $delProveedor);
        $this->cambiarEstado($id, match (true) {
            !$delProveedor && $estado === 'resuelta' => 'abierta',
            $delProveedor && $estado === 'abierta' => 'en_curso',
            default => $estado,
        });
    }

    /**
     * Soporte respondió: a la empresa (quien tenga la mesa de ayuda); el cliente respondió: al proveedor. Cada
     * respuesta avisa de nuevo (la anterior queda resuelta).
     */
    private function avisarRespuesta(int $id, array $incidencia, bool $delProveedor): void
    {
        $idEmpresa = ($incidencia['id_empresa'] ?? null) === null ? null : (int) $incidencia['id_empresa'];
        if ($delProveedor && $idEmpresa === null) {
            return;
        }

        $destino = $delProveedor ? $idEmpresa : null;
        $referencia = "incidencia-respuesta:{$id}";
        Notificaciones::resolver($destino, $referencia);
        Notificaciones::avisar($destino, $referencia, [
            'tipo' => 'incidencia',
            'nivel' => 'aviso',
            'titulo' =>
                ($delProveedor ? 'Soporte respondió: ' : 'El cliente respondió: ') . ($incidencia['titulo'] ?? ''),
            // La Mesa de ayuda no pide permiso: la respuesta de soporte le llega a quien abrió la incidencia (o, si
            // la abrió el sistema, a toda la empresa)
            'permiso' => null,
            'url' => $delProveedor ? '/admin/suscripcion' : '/admin/incidencias',
            ...(
                $delProveedor && ($incidencia['id_usuario'] ?? null) !== null
                    ? ['id_usuario' => (int) $incidencia['id_usuario']]
                    : []
            ),
        ]);
    }

    public function cambiarEstado(int $id, string $estado): bool
    {
        return $this
            ->orm()
            ->table('incidencias')
            ->where('id', '=', $id)
            ->update(['estado' => $estado, 'updated_at' => self::ahora()]) > 0;
    }

    /** @return array<string, int> incidencias sin resolver por origen */
    public function pendientes(): array
    {
        return array_column(
            self::getAll("SELECT origen, COUNT(*) AS n FROM incidencias WHERE estado <> 'resuelta' GROUP BY origen"),
            'n',
            'origen',
        );
    }

    private static function ahora(): string
    {
        return date('Y-m-d H:i:s');
    }
}
