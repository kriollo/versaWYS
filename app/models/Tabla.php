<?php

declare(strict_types=1);

namespace app\models;

use versaWYS\kernel\model\VersaORMModel;

/**
 * La respuesta que espera customTable (data, columns y meta) para cualquier consulta, con la búsqueda, los
 * filtros externos, el orden y la página que arma GlobalControllers::getParamsPaginate. La consulta va como
 * subconsulta, así que búsqueda, filtros y orden usan los nombres de sus columnas.
 */
final class Tabla extends VersaORMModel
{
    /**
     * @param array<string, mixed> $p        lo que devuelve getParamsPaginate
     * @param list<mixed>          $bindings los de $sql
     * @param list<array>          $columns  las columnas de customTable
     */
    public static function paginar(array $p, string $sql, array $bindings, array $columns): array
    {
        $where = (string) $p['filter'] !== '' ? "WHERE {$p['filter']}" : '';
        $filas = self::getAll("SELECT t.*, COUNT(*) OVER() AS total_registros FROM ({$sql}) t {$where}
             ORDER BY {$p['order']} LIMIT "
        . (int) $p['limitNumber']
        . ' OFFSET '
        . (int) $p['offset'], [...$bindings, ...$p['bindings']]);

        return self::respuesta($p, $filas, (int) ($filas[0]['total_registros'] ?? 0), $columns);
    }

    /**
     * Lo mismo para filas ya calculadas en PHP: busca en $buscar, ordena y pagina el arreglo.
     *
     * @param list<array<string, mixed>> $filas
     * @param list<string>               $buscar
     */
    public static function desdeArreglo(array $p, array $filas, array $buscar, array $columns): array
    {
        $texto = mb_strtolower((string) $p['filtro']);
        if ($texto !== '') {
            $filas = array_values(array_filter($filas, static function (array $f) use ($buscar, $texto): bool {
                foreach ($buscar as $campo) {
                    if (str_contains(mb_strtolower((string) ($f[$campo] ?? '')), $texto)) {
                        return true;
                    }
                }

                return false;
            }));
        }

        [$campo, $direccion] = explode(' ', (string) $p['order']) + [1 => 'ASC'];
        usort(
            $filas,
            static fn(array $a, array $b): int => (
                (($a[$campo] ?? null) <=> ($b[$campo] ?? null)) * ($direccion === 'DESC' ? -1 : 1)
            ),
        );

        return self::respuesta(
            $p,
            array_slice($filas, (int) $p['offset'], (int) $p['limitNumber']),
            count($filas),
            $columns,
        );
    }

    private static function respuesta(array $p, array $filas, int $total, array $columns): array
    {
        $paginas = max(1, (int) ceil($total / max(1, (int) $p['per_page'])));

        return [
            'success' => 1,
            'data' => $filas,
            'columns' => $columns,
            'meta' => [
                'filter' => $p['filtro'],
                'total' => $total,
                'from' => (int) $p['page'] + 1,
                'to' => (int) $p['page'] + count($filas),
                'page' => $paginas === 1 ? 0 : $p['page'],
                'total_pages' => $paginas,
            ],
        ];
    }
}
