<?php

declare(strict_types=1);

namespace app\migrations;

use Exception;
use VersaORM\Schema\Blueprint;
use versaWYS\kernel\model\VersaORMModel;

/**
 * Notificaciones del panel (campana) y su lectura por usuario, mismo esquema que en versaSTORE:
 * la campana y el historial en sesión, con aviso por correo solo en las urgentes.
 */
class m20261211202000_notificaciones extends VersaORMModel
{
    public function up(): array
    {
        try {
            $schema = $this->orm()->schemaBuilder();
            $schema->create(
                'notificaciones',
                static function (Blueprint $table): void {
                    $table->id();
                    $table->integer('id_empresa')->nullable(); // null = del proveedor (superadmin)
                    $table->integer('id_usuario')->nullable(); // null = todos los que tengan el permiso
                    $table->string('permiso', 100)->nullable(); // url_submenu que la ve; null = toda la empresa
                    $table->string('tipo', 40);
                    $table->string('nivel', 10); // info | aviso | urgente
                    $table->string('titulo', 150);
                    $table->string('mensaje', 500)->nullable();
                    $table->string('url', 200)->nullable();
                    $table->string('referencia', 150);
                    $table->dateTime('resuelta_at')->nullable();
                    $table->dateTime('created_at');
                    $table->index(['id_empresa', 'referencia']);
                    $table->index(['id_empresa', 'created_at']);
                },
                true,
            );
            $schema->create(
                'notificaciones_lecturas',
                static function (Blueprint $table): void {
                    $table->id();
                    $table->integer('id_notificacion');
                    $table->integer('id_usuario');
                    $table->dateTime('leida_at');
                    $table->unique(['id_notificacion', 'id_usuario']);
                },
                true,
            );
            $schema->create(
                'notificaciones_correo',
                static function (Blueprint $table): void {
                    $table->id();
                    $table->integer('id_usuario')->unique();
                    $table->dateTime('created_at');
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
            $schema->dropIfExists('notificaciones_correo');
            $schema->dropIfExists('notificaciones_lecturas');
            $schema->dropIfExists('notificaciones');

            return ['message' => 'Migración revertida con éxito.', 'success' => true];
        } catch (Exception $exception) {
            return ['message' => $exception->getMessage(), 'success' => false];
        }
    }
}
