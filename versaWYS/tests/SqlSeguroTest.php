<?php

declare(strict_types=1);

/*
 * Ninguna consulta SQL nueva arma su texto con variables sin revisión. Los valores siempre van como parámetros
 * (`?`); una variable dentro del texto solo se acepta si es un fragmento revisado: nombres de tabla o columna de una
 * lista fija, listas de `?`, enteros ya convertidos o condiciones armadas en el código. Revisadas el 2026-12-02.
 *
 * Si esta prueba falla: pasa el valor como parámetro. Si de verdad es un nombre de tabla o columna fijo, revisa que
 * no pueda venir de la petición y agrega la firma que muestra el error a SQL_REVISADAS.
 */

/** @return list<string> archivo::función::variables de cada llamada SQL con variables en su texto */
function sqlConVariables(string $raiz): array
{
    $firmas = [];
    $metodos = ['getAll', 'getRow', 'getCell', 'exec', 'raw', 'whereRaw', 'selectRaw', 'orderByRaw', 'havingRaw'];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS)) as $f) {
        $ruta = $f->getPathname();
        if ($f->getExtension() !== 'php' || str_contains($ruta, '/migrations/')) {
            continue;
        }
        $t = token_get_all((string) file_get_contents($ruta));
        $n = count($t);
        $funcion = '';
        for ($i = 0; $i < $n; $i++) {
            if (is_array($t[$i]) && $t[$i][0] === T_FUNCTION) {
                for ($k = $i + 1; $k < $n && $k < $i + 4; $k++) {
                    if (is_array($t[$k]) && $t[$k][0] === T_STRING) {
                        $funcion = $t[$k][1];
                        break;
                    }
                }
            }
            if (!is_array($t[$i]) || $t[$i][0] !== T_STRING || !in_array($t[$i][1], $metodos, true)) {
                continue;
            }
            $j = $i + 1;
            while ($j < $n && is_array($t[$j]) && $t[$j][0] === T_WHITESPACE) {
                $j++;
            }
            // Solo llamadas a métodos (->exec / ::getAll), no funciones sueltas como exec() de PHP
            $previo = $i - 1;
            while ($previo > 0 && is_array($t[$previo]) && $t[$previo][0] === T_WHITESPACE) {
                $previo--;
            }
            if (($t[$j] ?? null) !== '(' || !is_array($t[$previo]) || !in_array($t[$previo][0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NULLSAFE_OBJECT_OPERATOR], true)) {
                continue;
            }
            $nivel = 0;
            $vars = [];
            for ($k = $j + 1; $k < $n; $k++) {
                $tk = $t[$k];
                if ($tk === '(' || $tk === '[') {
                    $nivel++;
                } elseif ($tk === ')' || $tk === ']') {
                    if ($nivel === 0) {
                        break;
                    }
                    $nivel--;
                } elseif ($tk === ',' && $nivel === 0) {
                    break;
                } elseif (is_array($tk) && $tk[0] === T_VARIABLE) {
                    $vars[] = $tk[1];
                }
            }
            if ($vars !== []) {
                $vars = array_unique($vars);
                sort($vars);
                $firmas[] = substr($ruta, strlen($raiz) + 1) . '::' . $funcion . '::' . implode(',', $vars);
            }
        }
    }

    return array_values(array_unique($firmas));
}

it('ninguna consulta SQL arma su texto con variables sin revisión', function (): void {
    $nuevas = array_values(array_diff(sqlConVariables(dirname(__DIR__, 2) . '/app'), SQL_REVISADAS));
    expect($nuevas)->toBe([]);
});

const SQL_REVISADAS = [
    'commands/UserListCommand.php::execute::$empresa',
    'models/Empresa_modulo.php::all::$table',
    'models/Empresa_modulo.php::getModulesByEmpresa::$sql',
    'models/EmpresasBase.php::all::$this',
    'models/EmpresasBase.php::getEmpresasPaginated::$filter',
    'models/EmpresasBase.php::getEmpresasPaginated::$order',
    'models/EmpresasBase.php::getEmpresasPaginated::$pathLogo',
    'models/MediaFolder.php::getFolders::$filter',
    'models/MediaStore.php::getMediaPaginate::$filter',
    'models/Pagination.php::pagination::$filter',
    'models/Pagination.php::pagination::$order',
    'models/PerfilBase.php::getPerfilPermisos::$sql',
    'models/UsersBase.php::getUsersPaginate::$filter',
    'models/UsersBase.php::getUsersPaginate::$order',
    'services/DatabaseQueryService.php::run::$trimmed',
    // Módulo de incidencias y notificaciones portado desde anima (2026-12-11), donde ya estaban revisadas: los
    // fragmentos son fijos y los valores van como parámetros
    'models/Incidencias.php::listar::$sql',
    'models/Notificaciones.php::porCorreo::$condiciones',
    'models/Notificaciones.php::contador::$sql',
    'models/Notificaciones.php::ultimas::$cantidad',
    'models/Notificaciones.php::marcarLeidas::$filtro',
    'models/Tabla.php::paginar::$p,$sql,$where',
];
