<?php

declare(strict_types=1);

namespace app\migrations;

use Exception;
use versaWYS\kernel\DosPasos;
use versaWYS\kernel\model\VersaORMModel;

/** Verificación en dos pasos: una fila por usuario que la activó (versaWYS\kernel\DosPasos). */
class m20261224120000_dos_pasos extends VersaORMModel
{
    public function up(): array
    {
        try {
            DosPasos::createTable($this->orm());

            return ['message' => 'Tabla de verificación en dos pasos creada.', 'success' => true];
        } catch (Exception $exception) {
            return ['message' => 'Error creando usuarios_dos_pasos: ' . $exception->getMessage(), 'success' => false];
        }
    }

    public function down(): array
    {
        try {
            $this->orm()->schemaBuilder()->dropIfExists('usuarios_dos_pasos');

            return ['message' => 'Tabla de verificación en dos pasos eliminada.', 'success' => true];
        } catch (Exception $exception) {
            return ['message' => 'Error: ' . $exception->getMessage(), 'success' => false];
        }
    }
}
