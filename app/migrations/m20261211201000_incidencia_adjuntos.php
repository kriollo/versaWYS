<?php

declare(strict_types=1);

namespace app\migrations;

use Exception;
use VersaORM\Schema\Blueprint;
use versaWYS\kernel\model\VersaORMModel;

/**
 * Adjuntos de evidencia en las incidencias de la mesa de ayuda (mismo modelo que versaREMUNE):
 * capturas o PDF que el cliente o el proveedor agregan a la conversación.
 */
class m20261211201000_incidencia_adjuntos extends VersaORMModel
{
    public function up(): array
    {
        try {
            $schemaBuilder = $this->orm()->schemaBuilder();
            if (!$schemaBuilder->hasTable('incidencia_adjuntos')) {
                $schemaBuilder->create('incidencia_adjuntos', static function (Blueprint $table): void {
                    $table->id();
                    $table->integer('id_incidencia');
                    $table->integer('id_usuario')->nullable();
                    $table->string('nombre', 160);
                    $table->string('archivo', 80);
                    $table->string('mime', 60);
                    $table->integer('bytes');
                    $table->dateTime('created_at');
                    $table->index(['id_incidencia']);
                });
            }

            return ['message' => 'Tabla incidencia_adjuntos creada.', 'success' => true];
        } catch (Exception $exception) {
            return ['message' => $exception->getMessage(), 'success' => false];
        }
    }

    public function down(): array
    {
        try {
            $this->orm()->schemaBuilder()->dropIfExists('incidencia_adjuntos');

            return ['message' => 'Tabla incidencia_adjuntos eliminada.', 'success' => true];
        } catch (Exception $exception) {
            return ['message' => $exception->getMessage(), 'success' => false];
        }
    }
}
