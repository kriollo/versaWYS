<?php

declare(strict_types=1);

// Los tests corren desde la raíz del proyecto, igual que index.php y versaCLI
chdir(dirname(__DIR__, 2));

require_once __DIR__ . '/../vendor/autoload.php';

// Las conexiones de las pruebas, con la zona de la aplicación como en app/container.php (el servidor del CI está en UTC)
putenv(
    'PGTZ='
    . (
        json_decode((string) file_get_contents(versaWYS\kernel\cli\ConfigManager::path()), true)['build']['timezone']
        ?? 'America/Santiago'
    ),
);

// Las pruebas corren en PostgreSQL, el mismo motor que desarrollo y producción (SQLite aceptaba SQL que PostgreSQL
// rechaza). Sin VERSA_TEST_DB se usa el servidor y el usuario del config.json con la base `<base>_test`, que
// TestDatabase vacía entera en cada corrida: nunca puede ser la base de desarrollo.
(static function (): void {
    if ((string) getenv('VERSA_TEST_DB') === '') {
        $db = (array) (
            json_decode((string) file_get_contents(versaWYS\kernel\cli\ConfigManager::path()), true)['database'] ?? []
        );
        if (!str_contains((string) ($db['driver'] ?? ''), 'postgres')) {
            fwrite(STDERR, "Las pruebas necesitan PostgreSQL: define VERSA_TEST_DB=host:puerto:base:usuario:clave\n");
            exit(1);
        }

        $prueba = strtolower((string) $db['database']) . '_test';
        $partes = [
            (string) $db['host'],
            (string) $db['port'],
            $prueba,
            (string) $db['username'],
            (string) $db['password'],
        ];
        if (array_filter($partes, static fn(string $p): bool => str_contains($p, ':')) !== []) {
            fwrite(STDERR, "Un dato de la base tiene «:»: define VERSA_TEST_DB a mano\n");
            exit(1);
        }

        putenv('VERSA_TEST_DB=' . implode(':', $partes));
    }

    $base = explode(':', (string) getenv('VERSA_TEST_DB'))[2] ?? '';
    if (!str_ends_with($base, '_test')) {
        fwrite(STDERR, "VERSA_TEST_DB tiene que apuntar a una base desechable terminada en _test (se vacía entera)\n");
        exit(1);
    }
})();

/**
 * Una base PostgreSQL desechable propia de una suite (`<base de VERSA_TEST_DB>_<sufijo>`, mismo servidor y usuario):
 * la crea si no existe y la deja vacía. Para las pruebas que levantan su propia aplicación (consola, HTTP,
 * respaldos, instalador) y no pueden compartir la de TestDatabase.
 *
 * @return array{driver: string, host: string, port: string, database: string, username: string, password: string}
 */
function pruebaPostgres(string $sufijo): array
{
    [$host, $port, $base, $usuario, $clave] = explode(':', (string) getenv('VERSA_TEST_DB'));
    $db = [
        'driver' => 'postgresql',
        'host' => $host,
        'port' => $port,
        'database' => "{$base}_{$sufijo}",
        'username' => $usuario,
        'password' => $clave,
    ];
    $servidor = new PDO("pgsql:host={$host};port={$port};dbname={$base}", $usuario, $clave, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $existe = $servidor->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
    $existe->execute([$db['database']]);
    if ($existe->fetchColumn() === false) {
        $servidor->exec('CREATE DATABASE "' . $db['database'] . '"');
    }

    pruebaPdo($db)->exec('DROP SCHEMA IF EXISTS public CASCADE; CREATE SCHEMA public');

    return $db;
}

/** @param array{host: string, port: string, database: string, username: string, password: string} $db */
function pruebaPdo(array $db): PDO
{
    return new PDO(
        "pgsql:host={$db['host']};port={$db['port']};dbname={$db['database']}",
        $db['username'],
        $db['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

// Respaldos con pg_dump/psql e instalador: su propia base desechable (VERSA_TEST_PG), creada si falta
if ((string) getenv('VERSA_TEST_PG') === '') {
    $pg = pruebaPostgres('pg');
    putenv(
        'VERSA_TEST_PG=' . implode(':', [$pg['host'], $pg['port'], $pg['database'], $pg['username'], $pg['password']]),
    );
    unset($pg);
}

// versaCLI exige un config.json: en un checkout limpio (CI) se genera el de por defecto
if (!file_exists(versaWYS\kernel\cli\ConfigManager::path())) {
    exec('php versaCLI config:init');
}
