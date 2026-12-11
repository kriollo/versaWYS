<?php

declare(strict_types=1);

namespace app\migrations;

use Exception;
use VersaORM\Schema\Blueprint;
use versaWYS\kernel\model\VersaORMModel;

/**
 * Cuenta de correo (SMTP) de cada empresa para los correos de sus módulos (los avisos que envían a sus clientes): salen desde su casilla y
 * las respuestas le llegan a ella. Los correos del framework siguen con config.json. El acceso está en el aside
 * (Administración de la empresa → Correo de envío).
 */
class m20261209160000_empresa_correo extends VersaORMModel
{
    public function up(): array
    {
        try {
            $this->orm()->schemaBuilder()->create(
                'empresa_correo',
                static function (Blueprint $table): void {
                    $table->id();
                    $table->integer('empresa_id')->unique();
                    $table->boolean('activo')->default(false);
                    $table->string('host', 150);
                    $table->integer('puerto')->default(587);
                    $table->string('seguridad', 5)->default('tls'); // tls | ssl | '' (sin cifrado)
                    $table->string('usuario', 150); // también es el remitente
                    $table->text('password'); // cifrada con Crypt
                    $table->string('nombre', 100)->nullable(); // nombre visible del remitente
                    $table->timestamps();
                },
                true,
            );

            return ['message' => 'Correo de envío por empresa creado.', 'success' => true];
        } catch (Exception $exception) {
            return ['message' => 'Error creando el correo de envío: ' . $exception->getMessage(), 'success' => false];
        }
    }

    public function down(): array
    {
        try {
            $this->orm()->schemaBuilder()->dropIfExists('empresa_correo');

            return ['message' => 'Migración revertida con éxito.', 'success' => true];
        } catch (Exception $exception) {
            return [
                'message' => 'Error revirtiendo el correo de envío: ' . $exception->getMessage(),
                'success' => false,
            ];
        }
    }
}
