<?php

declare(strict_types=1);

/* Verificación en dos pasos: opcional por usuario; con ella activa, la clave sola nunca abre la sesión. */

use versaWYS\kernel\DosPasos;
use versaWYS\kernel\Testing\TestClient;
use versaWYS\kernel\Testing\TestDatabase;

beforeAll(fn() => TestDatabase::boot());

beforeEach(function (): void {
    global $config;
    $config['auth']['dos_pasos'] = true;
    $config['auth']['dos_pasos_nombre'] = 'Mi Marca';
});

function dosPasosIngresar(string $email): TestClient
{
    $cliente = TestDatabase::boot();
    $respuesta = $cliente->postJson('/admin/login/autentication', ['email' => $email, 'password' => TestDatabase::PASSWORD]);
    $respuesta->assertOk();
    expect($respuesta->json()['data']['dos_pasos'] ?? false)->toBeTrue();

    return $cliente;
}

/**
 * @param 'admin'|'superadmin'|'user' $rol
 *
 * @return array{0: string, 1: int, 2: list<string>, 3: string} correo, id, códigos de recuperación y secreto
 */
function dosPasosUsuario(string $rol = 'admin'): array
{
    $email = TestDatabase::user($rol);
    $id = (int) TestDatabase::pdo()->query("SELECT id FROM versa_users WHERE email = '{$email}'")->fetchColumn();
    $secreto = DosPasos::nuevoSecreto();
    $codigos = DosPasos::activar($id, $secreto, DosPasos::codigo($secreto, intdiv(time(), 30) - 1));

    return [$email, $id, $codigos ?? [], $secreto];
}

it('calcula los códigos del estándar (RFC 6238, apéndice B)', function (): void {
    $secreto = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // «12345678901234567890» en base32
    foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 20000000000 => '353130'] as $t => $codigo) {
        expect(DosPasos::codigo($secreto, intdiv($t, 30)))->toBe($codigo);
    }
});

it('con ella activa, la clave no abre la sesión hasta escribir un código, que sirve una sola vez', function (): void {
    [$email, , $recuperacion, $secreto] = dosPasosUsuario();
    $codigo = DosPasos::codigo($secreto, intdiv(time(), 30));

    // Ni con la clave sola ni con un código malo hay sesión
    expect(dosPasosIngresar($email)->getJson('/admin/dos-pasos/api')->status)->not->toBe(200);
    $malo = dosPasosIngresar($email);
    $malo->postJson('/admin/login/codigo', ['codigo' => '000000'])->assertStatus(422);
    expect($malo->getJson('/admin/dos-pasos/api')->status)->not->toBe(200);

    $cliente = dosPasosIngresar($email);
    $cliente->postJson('/admin/login/codigo', ['codigo' => $codigo])->assertOk();
    $cliente->getJson('/admin/dos-pasos/api')->assertOk();

    // El mismo código, en otro equipo, ya no entra; uno de recuperación sí, una vez
    $otro = dosPasosIngresar($email);
    $otro->postJson('/admin/login/codigo', ['codigo' => $codigo])->assertStatus(422);
    $otro->postJson('/admin/login/codigo', ['codigo' => strtolower($recuperacion[0])])->assertOk();
    dosPasosIngresar($email)->postJson('/admin/login/codigo', ['codigo' => $recuperacion[0]])->assertStatus(422);
});

it('sin haber pasado la clave, el código no sirve', function (): void {
    [, , $recuperacion] = dosPasosUsuario();
    $cliente = TestDatabase::boot();
    $cliente->postJson('/admin/login/codigo', ['codigo' => $recuperacion[0]])->assertStatus(422);
    expect($cliente->getJson('/admin/dos-pasos/api')->status)->not->toBe(200);
});

it('un ingreso a medias no sobrevive a que entre otra cuenta', function (): void {
    [$email, , $recuperacion] = dosPasosUsuario();
    $cliente = dosPasosIngresar($email);
    $cliente->postJson('/admin/login/autentication', ['email' => TestDatabase::user('user'), 'password' => TestDatabase::PASSWORD])->assertOk();
    $cliente->postJson('/admin/login/codigo', ['codigo' => $recuperacion[0]])->assertStatus(422);
});

it('limita los intentos por usuario aunque se cambie de sesión', function (): void {
    [$email, , $recuperacion] = dosPasosUsuario();
    // Contadores propios: los del servidor quedan en disco entre corridas
    $dir = sys_get_temp_dir() . '/dos-pasos-' . bin2hex(random_bytes(6)) . '/';
    $reglas = ['login' => ['requests' => 20, 'window' => 300, 'enabled' => true]];
    TestClient::withConfig(['rate_limiting' => ['cache_dir' => $dir, 'enabled' => true, 'rules' => $reglas]], function () use ($email, $recuperacion): void {
        $estados = [];
        for ($i = 0; $i < 4; ++$i) {
            $cliente = dosPasosIngresar($email);
            for ($j = 0; $j < 5; ++$j) {
                $estados[] = $cliente->postJson('/admin/login/codigo', ['codigo' => '000000'])->status;
            }
        }
        expect(array_unique($estados))->toBe([422]);
        dosPasosIngresar($email)->postJson('/admin/login/codigo', ['codigo' => $recuperacion[0]])->assertStatus(429);
    });
    array_map(unlink(...), glob($dir . '*') ?: []);
    is_dir($dir) && rmdir($dir);
});

it('el usuario la activa y la desactiva en su perfil, siempre con su clave', function (): void {
    $email = TestDatabase::user('user');
    $cliente = TestDatabase::login($email);
    $api = '/admin/dos-pasos/api';
    expect($cliente->getJson($api)->json()['data']['activa'])->toBeFalse();

    $cliente->postJson("{$api}/iniciar", ['password' => 'otra'])->assertStatus(422);
    $inicio = $cliente->postJson("{$api}/iniciar", ['password' => TestDatabase::PASSWORD]);
    $inicio->assertOk();
    $datos = $inicio->json()['data'];
    expect($datos['qr'])->toStartWith('data:image/svg+xml;base64,');

    $cliente->postJson("{$api}/activar", ['codigo' => '000000'])->assertStatus(422);
    expect($datos['nombre'])->toBe('Mi Marca');
    $activar = $cliente->postJson("{$api}/activar", ['codigo' => DosPasos::codigo($datos['secreto'], intdiv(time(), 30))]);
    $activar->assertOk();
    $codigos = $activar->json()['data']['codigos'];
    expect($codigos)->toHaveCount(8)
        ->and($cliente->getJson($api)->json()['data'])->toBe(['disponible' => true, 'activa' => true, 'restantes' => 8]);
    // En la base no queda nada legible
    $fila = implode(' ', TestDatabase::pdo()->query('SELECT secreto, codigos FROM usuarios_dos_pasos ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_NUM));
    expect($fila)->not->toContain($datos['secreto'])->not->toContain($codigos[0]);

    $cliente->postJson("{$api}/desactivar", ['password' => TestDatabase::PASSWORD, 'codigo' => '000000'])->assertStatus(422);
    $cliente->postJson("{$api}/desactivar", ['password' => TestDatabase::PASSWORD, 'codigo' => $codigos[0]])->assertOk();
    TestDatabase::login($email)->getJson($api)->assertOk();
});

it('un administrador la quita a los suyos, no a otra empresa ni a sí mismo', function (): void {
    [$propio, $idPropio] = dosPasosUsuario('user');
    [, $idSuper] = dosPasosUsuario('superadmin');
    $token = static fn(int $id): string => (string) TestDatabase::pdo()->query("SELECT tokenid FROM versa_users WHERE id = {$id}")->fetchColumn();
    $email = TestDatabase::user('admin');
    $admin = TestDatabase::login($email);
    $idAdmin = (int) TestDatabase::pdo()->query("SELECT id FROM versa_users WHERE email = '{$email}'")->fetchColumn();
    $ajena = TestDatabase::empresa('Dos pasos ajena');
    TestDatabase::pdo()->exec("UPDATE versa_users SET id_empresa = {$ajena} WHERE id = {$idSuper}");

    preg_match('/id="csrf_token" value="([^"]+)"/', $admin->get('/admin/dashboard')->body, $campo);
    $quitar = static fn(int $id) => $admin->json('POST', '/admin/dos-pasos/api/quitar-usuario', ['tokenid' => $token($id), 'csrf_token' => $campo[1] ?? '']);
    $quitar($idSuper)->assertStatus(403);
    $quitar($idAdmin)->assertStatus(403);
    $quitar($idPropio)->assertOk();
    expect(DosPasos::activa($idSuper))->toBeTrue()->and(DosPasos::activa($idPropio))->toBeFalse();
    TestDatabase::login($propio)->getJson('/admin/dos-pasos/api')->assertOk();
});
