<?php

declare(strict_types=1);

use app\models\Incidencias;

/*
 * Cada excepción no controlada y cada error fatal de la aplicación (los llama el ErrorHandler de versawys/kernel
 * ≥ 4.1.8) quedan como incidencia del proveedor en Incidencias: una por lugar del error (clase, archivo y línea), con
 * las ocurrencias contadas, la ruta de la petición y la traza. Memoria agotada y tiempo máximo son los síntomas de un
 * servidor sobrecargado y se titulan así. Nunca incluye datos de la petición (cuerpo, cabeceras, sesión).
 */
return static function (Throwable $e): void {
    $raiz = (string) getcwd() . '/';
    $archivo = str_replace($raiz, '', $e->getFile());
    $ruta = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $mensaje = $e->getMessage();
    $titulo = match (true) {
        str_contains($mensaje, 'Allowed memory size') => 'Sobrecarga: un proceso agotó su memoria',
        str_contains($mensaje, 'Maximum execution time') => 'Sobrecarga: un proceso superó el tiempo máximo',
        str_contains($mensaje, 'too many clients') || str_contains($mensaje, 'Too many connections')
            => 'Sobrecarga: la base de datos no acepta más conexiones',
        default => "Error en la aplicación: {$mensaje}",
    };
    $peticion = isset($_SERVER['REQUEST_METHOD'])
        ? $_SERVER['REQUEST_METHOD'] . ' ' . ($ruta === '' ? '—' : $ruta)
        : 'CLI ' . implode(' ', array_slice((array) ($_SERVER['argv'] ?? []), 1, 3));
    Incidencias::registrar(
        null,
        'app',
        mb_substr($titulo, 0, 200),
        sprintf(
            "%s\n%s en %s:%d\nPetición: %s\n\n%s",
            $mensaje,
            $e::class,
            $archivo,
            $e->getLine(),
            $peticion,
            mb_substr(str_replace($raiz, '', $e->getTraceAsString()), 0, 4000),
        ),
        'error:' . substr(sha1($e::class . $archivo . $e->getLine()), 0, 16),
    );
};
