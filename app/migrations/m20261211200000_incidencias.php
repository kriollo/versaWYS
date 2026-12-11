<?php

declare(strict_types=1);

namespace app\migrations;

use Exception;
use VersaORM\Schema\Blueprint;
use versaWYS\kernel\model\VersaORMModel;

/**
 * Mesa de ayuda (incidencias de clientes y de la aplicación, con su conversación), mismo esquema
 * que en versaSTORE/versaBOT/versaDTE.
 */
class m20261211200000_incidencias extends VersaORMModel
{
    public function up(): array
    {
        try {
            $schema = $this->orm()->schemaBuilder();
            $schema->create(
                'incidencias',
                static function (Blueprint $table): void {
                    $table->id();
                    $table->integer('id_empresa')->nullable(); // null: de la aplicación, sin empresa
                    $table->string('origen', 20); // cliente | app
                    $table->string('titulo', 200);
                    $table->text('detalle')->nullable();
                    $table->string('estado', 20)->default('abierta'); // abierta | en_curso | resuelta
                    // Las automáticas se agrupan por referencia: repetirse suma ocurrencias
                    $table->string('referencia', 100)->nullable();
                    $table->integer('ocurrencias')->default(1);
                    $table->integer('id_usuario')->nullable();
                    $table->timestamps();
                    $table->index(['id_empresa', 'estado']);
                    $table->index(['referencia']);
                },
                true,
            );

            $schema->create(
                'incidencia_mensajes',
                static function (Blueprint $table): void {
                    $table->id();
                    $table->integer('id_incidencia');
                    $table->integer('id_usuario')->nullable();
                    $table->string('autor', 100);
                    $table->boolean('del_proveedor')->default(false);
                    $table->text('mensaje');
                    $table->timestamps();
                    $table->index(['id_incidencia']);
                },
                true,
            );

            return ['message' => 'Migración ejecutada con éxito.', 'success' => true];
        } catch (Exception $exception) {
            return ['message' => $exception->getMessage(), 'success' => false];
        }
    }

    public function down(): array
    {
        try {
            $schema = $this->orm()->schemaBuilder();
            $schema->dropIfExists('incidencia_mensajes');
            $schema->dropIfExists('incidencias');

            return ['message' => 'Migración revertida con éxito.', 'success' => true];
        } catch (Exception $exception) {
            return ['message' => $exception->getMessage(), 'success' => false];
        }
    }
}
