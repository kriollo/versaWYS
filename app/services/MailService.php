<?php

declare(strict_types=1);

namespace app\services;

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

    public function __construct()
    {
        $this->sender = new MailSender();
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
            return $this->sender->send(
                $to,
                $asunto,
                $cuerpo,
                $tipo,
                [],
                self::conLogo($cuerpo, $imagenesEmbed),
                $adjuntos,
            );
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
            return $this->sender->send($to, $asunto, $html, ContentType::HTML, [], self::conLogo($html, []), $adjuntos);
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
     * Prefiere el logo-horizontal del correo (correo-logo.png) y cae al favicon del panel.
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
            return $this->sender->send(
                $to,
                $asunto,
                $template,
                ContentType::TWIG,
                $contexto,
                self::conLogo('cid:logo', $imagenesEmbed),
                $adjuntos,
            );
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
                    ->from(new Address((string) $config['mail']['username'], (string) $config['mail']['name_from']))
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
