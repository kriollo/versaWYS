<?php

declare(strict_types=1);

namespace app\services;

use app\models\EmpresaCorreo;
use Closure;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;
use versaWYS\kernel\ContentType;
use versaWYS\kernel\Loggin;
use versaWYS\kernel\MailSender;
use versaWYS\kernel\versaTwig;

/**
 * Servicio genérico de envío de correos.
 *
 * Encapsula MailSender para uso en controladores y servicios.
 * Atrapa excepciones y registra errores sin interrumpir el flujo principal.
 *
 * Uso básico (HTML):
 *   $mail = new MailService();
 *   $mail->enviar(['email' => 'x@x.com', 'name' => 'X'], 'Asunto', '<b>Cuerpo</b>');
 *
 * Uso con plantilla Twig:
 *   $mail->enviarTemplate(
 *       ['email' => 'x@x.com', 'name' => 'X'],
 *       'Asunto',
 *       'mail/mi_plantilla',
 *       ['variable' => 'valor'],
 *   );
 */
class MailService
{
    private readonly MailSender $sender;

    /** @param array<string, mixed>|null $cuenta SMTP propia con la forma de $config['mail']; null = la del framework */
    public function __construct(
        private readonly ?array $cuenta = null,
    ) {
        $this->sender = $this->conCuenta(static fn(): MailSender => new MailSender());
    }

    /**
     * Para los correos de los módulos de una empresa: salen con su cuenta (pantalla «Correo de envío») si la tiene
     * activa; si no, con la del framework. Nunca para correos con códigos o enlaces de acceso: quedarían en la
     * carpeta de enviados de la empresa.
     */
    public static function deEmpresa(int $empresaId): self
    {
        return new self($empresaId > 0 ? EmpresaCorreo::smtp($empresaId) : null);
    }

    /** Correo de prueba con la cuenta propia, sin caer a la del framework: true si su servidor lo aceptó. */
    public function probar(array $to): bool
    {
        if ($this->cuenta === null) {
            return false;
        }
        $html = self::renderLayout(
            '<p>Si te llegó este correo, la cuenta de envío está bien configurada: los correos de tus módulos '
            . 'saldrán desde <strong>'
            . htmlspecialchars((string) $this->cuenta['username'], ENT_QUOTES, 'UTF-8')
            . '</strong> y las respuestas llegarán a esa casilla.</p>',
            'Prueba de tu correo de envío',
        );
        try {
            return $this->conCuenta(fn(): bool => $this->sender->send(
                $to,
                'Prueba de tu correo de envío',
                $html,
                ContentType::HTML,
                [],
                self::logo(),
            ));
        } catch (Throwable) {
            return false;
        }
    }

    private ?MailSender $respaldo = null;

    /**
     * Envía con la cuenta propia y, si su servidor falla, con la del framework: el aviso le llega igual al
     * destinatario (aunque sus respuestas no vayan a la casilla de la empresa).
     *
     * @param Closure(MailSender): bool $envio
     */
    private function intentar(Closure $envio): bool
    {
        try {
            if ($this->conCuenta(fn(): bool => $envio($this->sender))) {
                return true;
            }
        } catch (Throwable $throwable) {
            if ($this->cuenta === null) {
                throw $throwable;
            }
        }
        if ($this->cuenta === null) {
            return false;
        }
        Loggin::warning('Falló la cuenta de correo de la empresa; se envía con la del framework', 'MailService', [
            'cuenta' => (string) ($this->cuenta['username'] ?? ''),
        ]);

        return $envio($this->respaldo ??= new MailSender());
    }

    /**
     * MailSender (kernel) lee $config['mail'] al conectar y al armar el remitente: con una cuenta propia se
     * reemplaza solo mientras dura la llamada.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function conCuenta(callable $fn): mixed
    {
        if ($this->cuenta === null) {
            return $fn();
        }
        /** @var array<string, mixed> $config */
        global $config;
        $antes = $config['mail'] ?? [];
        $config['mail'] = $this->cuenta;
        try {
            return $fn();
        } finally {
            $config['mail'] = $antes;
        }
    }

    /**
     * Envía un correo con cuerpo HTML o texto plano.
     *
     * @param  array  $to  Destinatario: ['email' => '...', 'name' => '...']
     * @param  string  $asunto  Asunto del correo
     * @param  string  $cuerpo  Cuerpo del correo (HTML o texto)
     * @param  ContentType  $tipo  Tipo de contenido (HTML o TEXT)
     * @param  list<array{path: string, id: string, mime: string}>  $imagenesEmbed
     * @param  list<string>  $adjuntos
     */
    public function enviar(
        array $to,
        string $asunto,
        string $cuerpo,
        ContentType $tipo = ContentType::HTML,
        array $imagenesEmbed = [],
        array $adjuntos = [],
    ): bool {
        try {
            return $this->intentar(static fn(MailSender $sender): bool => $sender->send(
                $to,
                $asunto,
                $cuerpo,
                $tipo,
                [],
                self::conLogo($cuerpo, $imagenesEmbed),
                $adjuntos,
            ));
        } catch (Throwable $throwable) {
            Loggin::error('Error enviando correo: ' . $throwable->getMessage(), 'MailService', [
                'to' => $to['email'] ?? '',
                'subject' => $asunto,
            ]);

            return false;
        }
    }

    /**
     * Envía un correo HTML con archivos adjuntos (rutas en disco).
     *
     * @param  array{email: string, name?: string}  $to
     * @param  list<string>  $adjuntos
     */
    public function enviarConAdjuntos(array $to, string $asunto, string $html, array $adjuntos): bool
    {
        try {
            return $this->intentar(static fn(MailSender $sender): bool => $sender->send(
                $to,
                $asunto,
                $html,
                ContentType::HTML,
                [],
                self::conLogo($html, []),
                $adjuntos,
            ));
        } catch (Throwable $throwable) {
            Loggin::error('Error enviando correo con adjuntos: ' . $throwable->getMessage(), 'MailService', [
                'to' => $to['email'] ?? '',
                'subject' => $asunto,
            ]);

            return false;
        }
    }

    /**
     * El logo de la cabecera de mail/layout (src="cid:logo") como imagen embebida; [] si no está en disco.
     * correo-logo.png es el logo oficial para la cabecera oscura del correo; cae al favicon del panel.
     *
     * @return list<array{path: string, id: string, mime: string}>
     */
    public static function logo(string $id = 'logo'): array
    {
        $base = dirname(__DIR__, 2) . '/public/dashboard/img';
        foreach (['correo-logo.png', 'favicon.png'] as $archivo) {
            $ruta = $base . '/' . $archivo;
            if (is_file($ruta)) {
                return [['path' => $ruta, 'id' => $id, 'mime' => 'image/png']];
            }
        }

        return [];
    }

    /**
     * Envuelve un fragmento HTML en el layout común de correo (cabecera con logo, pie estándar).
     * Para envíos directos por enviar() que no pasan por el job EnviarCorreo; el logo se embebe aparte.
     * $extra: otras variables del layout (btnhref, btnname, nota).
     */
    public static function renderLayout(
        string $contenido,
        string $titulo,
        string $copyright = '',
        string $urlLogo = '',
        array $extra = [],
    ): string {
        /** @var array<string, mixed> $config */
        global $config;

        /** @var versaTwig|null $twig */
        global $twig;
        $twig ??= new versaTwig($config);

        /** @var array{build?: array{name?: string}} $config */
        $marca = (string) ($config['build']['name'] ?? '');

        return (string) $twig->renderDirect('mail/layout', [
            'title' => $titulo,
            'content' => $contenido,
            'copyright' => $copyright !== ''
                ? $copyright
                : '&copy; ' . date('Y') . ' ' . htmlspecialchars($marca, ENT_QUOTES, 'UTF-8'),
            'url_logo' => $urlLogo,
        ] + $extra);
    }

    /**
     * Las imágenes a embeber más el logo si el correo lo referencia (cid:*logo*) y no viene ya embebido:
     * sin él llegaría roto. El id por defecto es el primer cid referenciado, tal cual lo usa el HTML.
     *
     * @param list<array{path: string, id: string, mime: string}> $imagenes
     * @return list<array{path: string, id: string, mime: string}>
     */
    public static function conLogo(string $html, array $imagenes): array
    {
        if (!preg_match_all('/cid:([A-Za-z0-9_.\-]+(?:@[A-Za-z0-9_.\-]+)?)/i', $html, $coincidencias)) {
            return $imagenes;
        }

        $refsLogo = array_values(array_filter($coincidencias[1], static fn(string $ref): bool => str_contains(
            strtolower($ref),
            'logo',
        )));
        if ($refsLogo === []) {
            return $imagenes;
        }

        $basesRefs = array_map(static fn(string $ref): string => explode('@', $ref)[0], $refsLogo);
        foreach ($imagenes as $imagen) {
            $baseEmbed = explode('@', trim((string) ($imagen['id'] ?? '')))[0];
            if (in_array($baseEmbed, $basesRefs, true)) {
                return $imagenes;
            }
        }

        return [...$imagenes, ...self::logo($refsLogo[0])];
    }

    /**
     * Envía un correo usando una plantilla Twig.
     *
     * @param  array  $to  Destinatario: ['email' => '...', 'name' => '...']
     * @param  string  $asunto  Asunto del correo
     * @param  string  $template  Ruta de la plantilla Twig (ej: 'mail/mi_plantilla')
     * @param  array  $contexto  Variables disponibles en la plantilla
     * @param  array  $imagenesEmbed  Imágenes embebidas: [['path' => '...', 'id' => '...', 'mime' => '...']]
     * @param  list<string>  $adjuntos
     */
    public function enviarTemplate(
        array $to,
        string $asunto,
        string $template,
        array $contexto = [],
        array $imagenesEmbed = [],
        array $adjuntos = [],
    ): bool {
        try {
            return $this->intentar(static fn(MailSender $sender): bool => $sender->send(
                $to,
                $asunto,
                $template,
                ContentType::TWIG,
                $contexto,
                self::conLogo('cid:logo', $imagenesEmbed),
                $adjuntos,
            ));
        } catch (Throwable $throwable) {
            Loggin::error('Error enviando correo con plantilla: ' . $throwable->getMessage(), 'MailService', [
                'to' => $to['email'] ?? '',
                'subject' => $asunto,
                'template' => $template,
            ]);

            return false;
        }
    }

    /**
     * Envía un correo comercial con baja en un clic (List-Unsubscribe): el asunto y el cuerpo van en
     * la plantilla indicada (mail/layout) y el enlace de baja viaja en los headers.
     */
    public function enviarConBaja(array $to, string $asunto, string $template, array $contexto, string $baja): bool
    {
        /**
         * @var array<string, mixed> $config
         * @var versaTwig $twig
         */
        global $config, $twig;

        try {
            $correo = self::conBaja(
                (new Email())
                    ->from(
                        new Address(
                            (string) ($this->cuenta ?? $config['mail'])['username'],
                            (string) ($this->cuenta ?? $config['mail'])['name_from'],
                        ),
                    )
                    ->to(new Address((string) $to['email'], (string) ($to['name'] ?? '')))
                    ->subject($asunto)
                    ->html($twig->render($template, $contexto)),
                $baja,
            );
            foreach (self::logo() as $logo) {
                $correo->embedFromPath($logo['path'], $logo['id'], $logo['mime']);
            }

            // ponytail: MailSender no acepta encabezados; agregar ese parámetro al kernel y quitar este acceso
            /** @var Mailer $mailer */
            $mailer = Closure::bind(fn(): Mailer => $this->mailer, $this->sender, MailSender::class)();
            $mailer->send($correo);

            return true;
        } catch (Throwable $throwable) {
            Loggin::error('Error enviando correo comercial: ' . $throwable->getMessage(), 'MailService', [
                'to' => $to['email'] ?? '',
                'subject' => $asunto,
            ]);

            return false;
        }
    }

    public static function conBaja(Email $correo, string $baja): Email
    {
        $correo->getHeaders()->addTextHeader('List-Unsubscribe', "<{$baja}>");
        $correo->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');

        return $correo;
    }
}
