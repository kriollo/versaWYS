<?php

declare(strict_types=1);

namespace app\services;

use Throwable;
use versaWYS\kernel\model\VersaORMModel;

/**
 * Consola SQL del panel de Configuración (solo superadmin): consultas de lectura y hasta 500 filas. Se ejecutan en
 * una transacción de solo lectura que siempre se revierte (VersaORM::readOnly), así que ni una CTE que borra ni una
 * función que escribe pueden cambiar datos. Los cambios van por migraciones. La auditoría la registra el controlador.
 */
class DatabaseQueryService
{
    private const int MAX_ROWS = 500;

    public function run(string $sql): array
    {
        $trimmed = trim($sql);
        if ($trimmed === '') {
            return ['success' => false, 'message' => 'La consulta no puede estar vacía.'];
        }

        if (preg_match('/^\(*\s*(SELECT|WITH|EXPLAIN|SHOW|VALUES|TABLE)\b/i', $trimmed) !== 1) {
            return [
                'success' => false,
                'message' => 'La consola solo lee datos (SELECT, WITH, EXPLAIN o SHOW). Los cambios van por migraciones.',
            ];
        }

        try {
            $result = VersaORMModel::orm()->readOnly(static fn($orm): mixed => $orm->exec($trimmed));
        } catch (Throwable $throwable) {
            return ['success' => false, 'message' => $throwable->getMessage()];
        }

        if (is_array($result)) {
            $total = count($result);
            $rows = array_slice($result, 0, self::MAX_ROWS);

            return [
                'success' => true,
                'type' => 'rows',
                'columns' => $rows === [] ? [] : array_keys($rows[0]),
                'rows' => $rows,
                'total' => $total,
                'truncated' => $total > self::MAX_ROWS,
            ];
        }

        return ['success' => true, 'type' => 'ack', 'message' => 'Consulta ejecutada correctamente.'];
    }
}
