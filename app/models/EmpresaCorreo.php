<?php

declare(strict_types=1);

namespace app\models;

use Throwable;
use versaWYS\kernel\Crypt;
use versaWYS\kernel\model\VersaORMModel;

/**
 * Cuenta SMTP de la empresa (tabla empresa_correo) para los correos de sus módulos. La contraseña va cifrada y
 * nunca sale al panel: se muestra enmascarada y, si vuelve enmascarada al guardar, se conserva la guardada.
 */
class EmpresaCorreo extends VersaORMModel
{
    protected string $table = 'empresa_correo';

    public const string MASCARA = '••••••••';

    public const array SEGURIDADES = ['tls', 'ssl', ''];

    /** Para el panel: sin la contraseña (solo si hay una guardada). */
    public static function paraPanel(int $empresaId): array
    {
        $f = self::fila($empresaId);

        return [
            'activo' => (bool) ($f['activo'] ?? false),
            'host' => (string) ($f['host'] ?? ''),
            'puerto' => (int) ($f['puerto'] ?? 587),
            'seguridad' => (string) ($f['seguridad'] ?? 'tls'),
            'usuario' => (string) ($f['usuario'] ?? ''),
            'password' => ($f['password'] ?? '') !== '' ? self::MASCARA : '',
            'nombre' => (string) ($f['nombre'] ?? ''),
        ];
    }

    /**
     * La configuración de correo de la empresa con la forma de $config['mail'] (la que lee MailSender), o null
     * si no tiene una activa: entonces se usa la del framework.
     *
     * @return array<string, mixed>|null
     */
    public static function smtp(int $empresaId, bool $soloActiva = true): ?array
    {
        $f = self::fila($empresaId);
        if ($f === null || $soloActiva && !in_array($f['activo'], [true, 't', 1, '1'], true)) {
            return null;
        }

        try {
            $password = (string) Crypt::decrypt((string) $f['password']);
        } catch (Throwable) {
            return null;
        }

        return [
            'transport' => 'smtp',
            'host' => (string) $f['host'],
            'port' => (int) $f['puerto'],
            'secure' => (string) $f['seguridad'] === '' ? false : (string) $f['seguridad'],
            'username' => (string) $f['usuario'],
            'password' => $password,
            'name_from' => trim((string) ($f['nombre'] ?? '')) !== '' ? (string) $f['nombre'] : (string) $f['usuario'],
            'verify_peer' => true,
        ];
    }

    /** Guarda la cuenta (valida los datos); devuelve el error o null. */
    public static function guardar(int $empresaId, array $d): ?string
    {
        $host = trim((string) ($d['host'] ?? ''));
        $usuario = trim((string) ($d['usuario'] ?? ''));
        $puerto = (int) ($d['puerto'] ?? 0);
        $seguridad = (string) ($d['seguridad'] ?? 'tls');
        $password = (string) ($d['password'] ?? '');
        $actual = self::fila($empresaId);

        if ($host === '' || !preg_match('/^[a-z0-9.-]+$/i', $host)) {
            return 'Indica el servidor SMTP (por ejemplo smtp.gmail.com).';
        }
        if ($puerto < 1 || $puerto > 65_535) {
            return 'El puerto no es válido.';
        }
        if (!in_array($seguridad, self::SEGURIDADES, true)) {
            return 'La seguridad no es válida.';
        }
        if (!filter_var($usuario, FILTER_VALIDATE_EMAIL)) {
            return 'El usuario debe ser la dirección de correo de la cuenta.';
        }
        $password = match (true) {
            hash_equals(self::MASCARA, $password) => (string) ($actual['password'] ?? ''),
            $password !== '' => Crypt::encrypt($password),
            default => '',
        };
        if ($password === '') {
            return 'Indica la contraseña de la cuenta.';
        }

        $datos = [
            'activo' => (bool) ($d['activo'] ?? false),
            'host' => $host,
            'puerto' => $puerto,
            'seguridad' => $seguridad,
            'usuario' => $usuario,
            'password' => $password,
            'nombre' => trim((string) ($d['nombre'] ?? '')) !== ''
                ? mb_substr(trim((string) $d['nombre']), 0, 100)
                : null,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        $tabla = self::orm()->table('empresa_correo');
        if ($actual === null) {
            $tabla->insert($datos + ['empresa_id' => $empresaId, 'created_at' => date('Y-m-d H:i:s')]);

            return null;
        }
        $tabla->where('empresa_id', '=', $empresaId)->update($datos);

        return null;
    }

    private static function fila(int $empresaId): ?array
    {
        return self::getAll('SELECT * FROM empresa_correo WHERE empresa_id = ?', [$empresaId])[0] ?? null;
    }
}
