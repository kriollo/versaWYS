<?php

declare(strict_types=1);

namespace app\controllers;

use app\services\MailService;
use DateTimeImmutable;
use versaWYS\kernel\cli\CommandExecutor;
use versaWYS\kernel\cli\ConfigManager;
use versaWYS\kernel\GlobalControllers;
use versaWYS\kernel\helpers\Functions;
use versaWYS\kernel\Loggin;
use versaWYS\kernel\Schedule;
use versaWYS\kernel\ScheduledTask;

/**
 * Configuración del sitio (superadmin), común a todos los proyectos. Cada producto reemplaza en
 * ConfigSettingsController lo que hace distinto (p. ej. el correo de prueba con su catálogo de correos).
 */
abstract class ConfigSettingsBase extends GlobalControllers
{
    public function __construct()
    {
        global $twig, $session;
        parent::__construct($twig, $session);
    }

    /**
     * Renders the index page for the ConfigSettingsController.
     *
     * @return string the rendered template for the index page
     */
    public function index(): string
    {
        return $this->template->render('dashboard/loader', [
            'm' => '/dashboard/js/configSettings/dashConfigSettings',
        ]);
    }

    /**
     * Devuelve el subconjunto editable (whitelisted) de la configuración de la app.
     * mail.password nunca se devuelve al frontend.
     */
    public function getSettings(): array
    {
        $config = ConfigManager::getConfig();

        return [
            'success' => 1,
            'data' => [
                'mail' => [
                    'host' => $config['mail']['host'] ?? '',
                    'port' => (int) ($config['mail']['port'] ?? 0),
                    'transport' => $config['mail']['transport'] ?? '',
                    'secure' => $config['mail']['secure'] ?? '',
                    'name_from' => $config['mail']['name_from'] ?? '',
                    'username' => $config['mail']['username'] ?? '',
                    'password' => '',
                ],
                'login_attempt' => [
                    'max' => (int) ($config['login_attempt']['max'] ?? 5),
                    'time' => (int) ($config['login_attempt']['time'] ?? 120),
                ],
                'auth' => [
                    'expiration_days_password' => (int) ($config['auth']['expiration_days_password'] ?? 90),
                    'inactive_account_days' => (int) ($config['auth']['inactive_account_days'] ?? 30),
                    'reset_token_minutes' => (int) ($config['auth']['reset_token_minutes'] ?? 60),
                    'password_policy' => [
                        'large' => (int) ($config['auth']['password_policy']['large'] ?? 8),
                        'uppercase' => (bool) ($config['auth']['password_policy']['uppercase'] ?? true),
                        'lowercase' => (bool) ($config['auth']['password_policy']['lowercase'] ?? true),
                        'number' => (bool) ($config['auth']['password_policy']['number'] ?? true),
                        'special_chars' => (bool) ($config['auth']['password_policy']['special_chars'] ?? true),
                    ],
                ],
                'build' => [
                    'name' => $config['build']['name'] ?? '',
                    'version' => $config['build']['version'] ?? '',
                    'timezone' => $config['build']['timezone'] ?? '',
                    'charset' => $config['build']['charset'] ?? '',
                    'base_url' => (string) ($config['build']['base_url'] ?? ''),
                    'debug' => (bool) ($config['build']['debug'] ?? false),
                ],
                'admin' => [
                    'custom_url' => $config['admin']['custom_url'] ?? '',
                    'hide_default' => (bool) ($config['admin']['hide_default'] ?? false),
                    'redirect_404' => (bool) ($config['admin']['redirect_404'] ?? false),
                ],
            ],
        ];
    }

    /**
     * Guarda el subconjunto editable de la configuración, mezclándolo sobre el config.json actual.
     * Las claves no whitelisted (database, session, twig, redis, rate_limiting, assets, sp) no se tocan.
     * mail.password solo se sobrescribe si llega no vacío; en blanco conserva el valor actual.
     */
    public function saveSettings(): array
    {
        global $request;

        $params = $request->getAllParams();
        $config = ConfigManager::getConfig();

        $config['mail']['host'] = Functions::text($params['mail']['host'] ?? null);
        $config['mail']['port'] = (int) $params['mail']['port'];
        $config['mail']['transport'] = Functions::text($params['mail']['transport'] ?? null);
        $config['mail']['secure'] = Functions::text($params['mail']['secure'] ?? null);
        $config['mail']['name_from'] = Functions::text($params['mail']['name_from'] ?? null);
        $config['mail']['username'] = Functions::text($params['mail']['username'] ?? null);
        // Sin sanear: la contraseña SMTP debe guardarse exacta
        $mailPassword = (string) ($request->getRawParams()['mail']['password'] ?? '');
        if ($mailPassword !== '') {
            $config['mail']['password'] = $mailPassword;
        }

        $config['login_attempt']['max'] = (int) $params['login_attempt']['max'];
        $config['login_attempt']['time'] = (int) $params['login_attempt']['time'];

        $config['auth']['expiration_days_password'] = (int) $params['auth']['expiration_days_password'];
        $config['auth']['inactive_account_days'] = (int) $params['auth']['inactive_account_days'];
        $config['auth'] = self::conValor(
            $config,
            'auth',
            'reset_token_minutes',
            (int) Functions::text(self::valor($params, 'auth', 'reset_token_minutes'), '60'),
        );
        $config['auth']['password_policy']['large'] = (int) $params['auth']['password_policy']['large'];
        $config['auth']['password_policy']['uppercase'] = $this->toBool(
            $params['auth']['password_policy']['uppercase'] ?? false,
        );
        $config['auth']['password_policy']['lowercase'] = $this->toBool(
            $params['auth']['password_policy']['lowercase'] ?? false,
        );
        $config['auth']['password_policy']['number'] = $this->toBool(
            $params['auth']['password_policy']['number'] ?? false,
        );
        $config['auth']['password_policy']['special_chars'] = $this->toBool(
            $params['auth']['password_policy']['special_chars'] ?? false,
        );

        $config['build']['name'] = Functions::text($params['build']['name'] ?? null);
        $config['build']['version'] = Functions::text($params['build']['version'] ?? null);
        $config['build']['timezone'] = Functions::text($params['build']['timezone'] ?? null);
        $config['build']['charset'] = Functions::text($params['build']['charset'] ?? null);
        // Los enlaces de los correos (recuperar clave) se arman con ella, nunca con el Host de la petición
        $config['build'] = self::conValor(
            $config,
            'build',
            'base_url',
            rtrim(trim(Functions::text(self::valor($params, 'build', 'base_url'))), '/'),
        );

        // El modo debug muestra rutas, trazas y SQL en los errores: cada cambio queda en el log de seguridad
        $debug = $this->toBool($params['build']['debug'] ?? false);
        if ($debug !== (bool) ($config['build']['debug'] ?? false)) {
            Loggin::warning(
                $debug ? 'Modo debug activado desde el panel' : 'Modo debug desactivado desde el panel',
                'security',
                [
                    'usuario' => $this->user['email'] ?? '',
                ],
            );
        }

        $config['build']['debug'] = $debug;

        $config['admin']['custom_url'] = Functions::text($params['admin']['custom_url'] ?? null);
        $config['admin']['hide_default'] = $this->toBool($params['admin']['hide_default'] ?? false);
        $config['admin']['redirect_404'] = $this->toBool($params['admin']['redirect_404'] ?? false);

        ConfigManager::saveConfig($config);

        return ['success' => 1, 'message' => 'Configuración guardada correctamente'];
    }

    /**
     * Envía un correo de prueba al usuario en sesión con la configuración guardada.
     */
    public function testMail(MailService $mail): array
    {
        // Por inyección: en las pruebas el contenedor entrega un MailService que no envía nada
        $sent = $mail->enviar(
            ['email' => $this->user['email'], 'name' => $this->user['name']],
            'Correo de prueba',
            MailService::renderLayout(
                '<p>La configuración de correo saliente funciona correctamente.</p>',
                'Correo de prueba',
            ),
            imagenesEmbed: MailService::logo(),
        );

        return (
            $sent
                ? ['success' => 1, 'message' => 'Correo de prueba enviado a ' . $this->user['email']]
                : [
                    'success' => 0,
                    'message' => 'No se pudo enviar el correo de prueba. Revise el log de correo.',
                    'code' => 502,
                ]
        );
    }

    /**
     * Las tareas de app/schedule.php, lo mismo que muestra `php versaCLI app:schedule:list`.
     */
    public function scheduledTasks(): array
    {
        return ['success' => 1] + Schedule::load()->report(new DateTimeImmutable());
    }

    /**
     * Ejecuta una tarea ahora, en su propio proceso: la respuesta no espera a que termine. Su
     * resultado aparece en la lista como «última ejecución».
     */
    public function runScheduledTask(): array
    {
        global $request;

        $task = Schedule::load()->find($request->string('id'));
        if (!$task instanceof ScheduledTask) {
            return ['success' => 0, 'message' => 'La tarea no existe.', 'code' => 404];
        }

        CommandExecutor::runInBackground('schedule:exec', [$task->id()]);

        return ['success' => 1, 'message' => 'Tarea lanzada: ' . $task->description()];
    }

    /** `$datos[$grupo][$clave]` sin suponer que cada nivel es un arreglo (la petición y config.json llegan `mixed`). */
    protected static function valor(mixed $datos, string $grupo, string $clave): mixed
    {
        return is_array($datos) && is_array($datos[$grupo] ?? null) ? $datos[$grupo][$clave] ?? null : null;
    }

    /**
     * El grupo `$grupo` de config.json con `$clave` cambiada.
     *
     * @return array<array-key, mixed>
     */
    protected static function conValor(mixed $config, string $grupo, string $clave, mixed $valor): array
    {
        $nivel = is_array($config) && is_array($config[$grupo] ?? null) ? $config[$grupo] : [];
        $nivel[$clave] = $valor;

        return $nivel;
    }

    protected function toBool(mixed $value): bool
    {
        return in_array($value, [true, 'true', 1, '1'], true);
    }
}
