<?php

declare(strict_types=1);

namespace app\cron;

use app\models\Incidencias;
use Throwable;
use versaWYS\kernel\Loggin;

/**
 * Salud del servidor cada 10 minutos: sobrecarga de CPU, memoria o disco, cola de trabajos atrasada y trabajos
 * fallando quedan en el registro de incidencias (una por tipo mientras siga sin resolver, sumando ocurrencias).
 * Mismo archivo en todos los proyectos versaWYS (versaBOT, versaSTORE, anima, versaREMUNE, versaDTE, vserv, versaWYS).
 */
class SaludServidor
{
    private const int UMBRAL_FALLOS_HORA = 5;
    private const int UMBRAL_ATRASO_COLA_SEGUNDOS = 120;

    public function run(): void
    {
        try {
            $graves = self::detectar();
            self::registrar($graves);
            echo '[SaludServidor] ' . ($graves === [] ? 'sin problemas' : implode(', ', array_keys($graves))) . "\n";
        } catch (Throwable $throwable) {
            Loggin::error('SaludServidor falló: ' . $throwable->getMessage(), 'salud');
        }
    }

    /** @return array<string, array{0: string, 1: string}> clave => [título, detalle] */
    public static function detectar(): array
    {
        return self::evaluar(self::medir(time()));
    }

    /** @param array<string, array{0: string, 1: string}> $graves */
    public static function registrar(array $graves): void
    {
        foreach ($graves as $clave => [$titulo, $detalle]) {
            Incidencias::registrar(null, 'app', $titulo, $detalle, "salud:{$clave}");
        }
    }

    /**
     * Umbrales. Pública y pura para probarla. Lo que no se pudo medir llega en null y no se evalúa.
     *
     * @param array<string, float|int|string|null> $m
     * @return array<string, array{0: string, 1: string}>
     */
    public static function evaluar(array $m): array
    {
        $graves = [];
        $cpus = max(1, (int) ($m['cpus'] ?? 1));
        if (($m['carga5'] ?? null) !== null && $m['carga5'] >= ($cpus * 2)) {
            $graves['cpu'] = [
                'Sobrecarga: CPU saturada',
                sprintf(
                    'Carga promedio de 5 min %.1f con %d CPU (umbral %d). Las respuestas se atrasan.',
                    $m['carga5'],
                    $cpus,
                    $cpus * 2,
                ),
            ];
        }
        if (
            ($m['mem_total_kb'] ?? 0) > 0
            && ($m['mem_disponible_kb'] ?? null) !== null
            && ($m['mem_disponible_kb'] / $m['mem_total_kb']) < 0.10
        ) {
            $graves['memoria'] = [
                'Sobrecarga: memoria casi agotada',
                sprintf(
                    'Quedan %.2f GB libres de %.2f GB (menos del 10 %%).',
                    $m['mem_disponible_kb'] / 1_048_576,
                    $m['mem_total_kb'] / 1_048_576,
                ),
            ];
        }
        if (($m['disco_libre_pct'] ?? null) !== null && $m['disco_libre_pct'] < 10) {
            $graves['disco'] = ['Falla grave: disco casi lleno', "Queda {$m['disco_libre_pct']} % libre."];
        }
        if (($m['cola_atraso_s'] ?? 0) >= self::UMBRAL_ATRASO_COLA_SEGUNDOS) {
            $graves['cola_atraso'] = [
                'Sobrecarga: la cola de trabajos está atrasada',
                sprintf(
                    'El trabajo más antiguo de la cola «%s» espera hace %d min sin tomarse (correos, mensajes y tareas en segundo plano se atrasan).',
                    (string) ($m['cola_atrasada'] ?? '?'),
                    intdiv((int) $m['cola_atraso_s'], 60),
                ),
            ];
        }
        if (($m['fallos_1h'] ?? 0) >= self::UMBRAL_FALLOS_HORA) {
            $graves['cola_fallos'] = [
                'Falla grave: trabajos de la cola fallando',
                "{$m['fallos_1h']} trabajo(s) fallaron en la última hora. Revisar en Incidencias → Monitor.",
            ];
        }

        return $graves;
    }

    /** @return array<string, float|int|string|null> */
    private static function medir(int $ahora): array
    {
        $mem = [];
        foreach (is_readable('/proc/meminfo') ? (array) file('/proc/meminfo') : [] as $linea) {
            if (preg_match('/^(MemTotal|MemAvailable):\s+(\d+)/', (string) $linea, $c) === 1) {
                $mem[$c[1]] = (int) $c[2];
            }
        }
        $raiz = (string) getcwd();
        $total = disk_total_space($raiz);
        $libre = disk_free_space($raiz);
        $atrasada = Incidencias::getRow(
            'SELECT queue, available_at FROM versa_jobs WHERE reserved_at IS NULL AND failed_at IS NULL AND available_at <= ? ORDER BY available_at LIMIT 1',
            [$ahora],
        );
        $carga = function_exists('sys_getloadavg') ? sys_getloadavg() : false;

        return [
            'carga5' => $carga === false ? null : $carga[1],
            'cpus' => max(1, (int) trim((string) shell_exec('nproc 2>/dev/null'))),
            'mem_total_kb' => $mem['MemTotal'] ?? null,
            'mem_disponible_kb' => $mem['MemAvailable'] ?? null,
            'disco_libre_pct' => $total ? round(((float) $libre / $total) * 100, 1) : null,
            'cola_atrasada' => $atrasada['queue'] ?? null,
            'cola_atraso_s' => $atrasada === null ? 0 : $ahora - (int) $atrasada['available_at'],
            'fallos_1h' =>
                (int) Incidencias::getCell('SELECT COUNT(*) FROM versa_jobs WHERE failed_at IS NOT NULL AND failed_at > ?', [
                    $ahora - 3600,
                ]),
        ];
    }
}
