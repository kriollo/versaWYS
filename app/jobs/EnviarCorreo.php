<?php

declare(strict_types=1);

namespace app\jobs;

use app\services\MailService;
use Override;
use RuntimeException;
use versaWYS\kernel\ContentType;
use versaWYS\kernel\Job;
use versaWYS\kernel\versaTwig;

/**
 * Un correo enviado desde la cola: la petición web responde sin esperar al servidor SMTP y, si el envío
 * falla, la cola lo reintenta.
 *
 *     Queue::push(EnviarCorreo::class, [
 *         'to' => ['email' => $email, 'name' => $nombre],
 *         'subject' => 'Bienvenido',
 *         'type' => 'twig',                 // twig (por defecto) | html | text
 *         'template' => 'mail/layout',      // con type=twig
 *         'body' => '<p>…</p>',             // con type=html|text
 *         'data' => [...],                  // variables de la plantilla
 *         'images_embed' => [['path' => $ruta, 'id' => 'logo', 'mime' => 'image/png']],
 *         'adjuntos' => [$rutaArchivo],     // archivos temporales: se borran al enviarse bien
 *         'baja' => $urlBaja,               // opcional, con type=twig: List-Unsubscribe en un clic
 *         'empresa_id' => $empresaId,       // opcional: correo de un módulo, sale con la cuenta de la empresa
 *     ]);
 *
 * Formato único: los fragmentos html/text se envuelven en mail/layout (cabecera con logo cid:logo,
 * pie estándar) y el job garantiza el logo embebido —trayéndolo si el caller no lo adjuntó— para que
 * ninguna plantilla llegue con la imagen rota. Los documentos HTML completos se envían tal cual.
 *
 * Con empresa_id y la empresa con su cuenta activa (pantalla «Correo de envío»), sale desde ella; si su
 * servidor falla, MailService lo envía igual con la del framework.
 */
final readonly class EnviarCorreo implements Job
{
    public function __construct(
        private MailService $mail,
    ) {}

    /** @param array<array-key, mixed> $data */
    #[Override]
    public function handle(array $data): void
    {
        $mail = ($data['empresa_id'] ?? null) !== null
            ? MailService::deEmpresa((int) $data['empresa_id'])
            : $this->mail;
        $sent = $this->enviar($mail, $data);

        if (!$sent) {
            // MailService ya registró el motivo; la excepción hace que la cola lo reintenga
            throw new RuntimeException(
                'No se pudo enviar el correo a ' . (string) (((array) ($data['to'] ?? []))['email'] ?? ''),
            );
        }

        $adjuntos = $this->adjuntos($data);
        if ($adjuntos !== []) {
            array_map(unlink(...), $adjuntos);
        }
    }

    /**
     * Los adjuntos que siguen en disco.
     *
     * @param array<array-key, mixed> $data
     * @return list<string>
     */
    private function adjuntos(array $data): array
    {
        return array_values(array_filter(
            array_filter((array) ($data['adjuntos'] ?? []), is_string(...)),
            static fn(string $ruta): bool => is_file($ruta),
        ));
    }

    /** @param array<array-key, mixed> $data */
    private function enviar(MailService $mail, array $data): bool
    {
        /** @var array<string, mixed> $config */
        global $config;

        $to = (array) ($data['to'] ?? []);
        $subject = (string) ($data['subject'] ?? '');
        $type = (string) ($data['type'] ?? 'twig');
        $body = (string) ($data['body'] ?? '');
        // Una imagen que ya no está en disco no impide el envío
        $images = array_values(array_filter(
            (array) ($data['images_embed'] ?? []),
            static fn(mixed $img): bool => is_array($img) && is_file((string) ($img['path'] ?? '')),
        ));
        $adjuntos = $this->adjuntos($data);
        $baja = (string) ($data['baja'] ?? '');

        if ($type === 'twig') {
            /** @var versaTwig $twig */
            global $twig;
            // En la cola (CLI) Twig no se arranca solo
            $twig ??= new versaTwig($config);

            $contexto = (array) ($data['data'] ?? []);
            $contexto['logo_cid'] = 'logo';
            $sent = $baja !== ''
                ? $mail->enviarConBaja($to, $subject, (string) ($data['template'] ?? ''), $contexto, $baja)
                : $mail->enviarTemplate(
                    $to,
                    $subject,
                    (string) ($data['template'] ?? ''),
                    $contexto,
                    $this->normalizarLogo($images),
                    $adjuntos,
                );
        } elseif ($type === 'html' && $adjuntos !== [] && !$this->esDocumentoCompleto($body)) {
            // Con adjuntos temporales el cuerpo va tal cual (facturas): se borran solo si se envió bien
            $sent = $mail->enviarConAdjuntos($to, $subject, $body, $adjuntos);
        } elseif ($type === 'html' && $this->esDocumentoCompleto($body)) {
            // Documento completo (pedidos, etc.): se respeta su formato y sus cids; solo se le agrega
            // la tabla fantasma MSO para que Outlook de escritorio centre y acote el ancho a 600px.
            $sent = $mail->enviar(
                $to,
                $subject,
                $this->envolverParaOutlook($body),
                ContentType::HTML,
                $images,
                $adjuntos,
            );
        } else {
            // Fragmento html o texto: se envuelve en el layout común (logo cid:logo incluido)
            /** @var versaTwig $twig */
            global $twig;
            $twig ??= new versaTwig($config);

            $contenido = $type === 'text'
                ? '<p>' . nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')) . '</p>'
                : $body;
            $sent = $mail->enviarTemplate(
                $to,
                $subject,
                'mail/layout',
                [
                    'title' => $subject,
                    'content' => $contenido,
                    'copyright' => '&copy; ' . date('Y') . ' ' . htmlspecialchars($this->marca(), ENT_QUOTES, 'UTF-8'),
                ],
                $this->normalizarLogo($images),
                $adjuntos,
            );
        }

        return $sent;
    }

    /**
     * El logo que venga con cualquier id que contenga "logo" (logo_empresa, logo@…) se embebe como
     * cid:logo, que es el que referencian layout y las plantillas de citas estandarizadas.
     *
     * @param list<array{path: string, id: string, mime: string}> $images
     * @return list<array{path: string, id: string, mime: string}>
     */
    private function normalizarLogo(array $images): array
    {
        foreach ($images as $i => $img) {
            if (!str_contains(strtolower((string) ($img['id'] ?? '')), 'logo')) {
                continue;
            }

            $images[$i]['id'] = 'logo';
        }

        return $images;
    }

    /** Envuelve el contenido en una tabla fantasma solo visible para Outlook (Word): ancho fijo centrado. */
    private function envolverParaOutlook(string $body): string
    {
        if (str_contains($body, '[if mso]')) {
            return $body;
        }

        $apertura = '<!--[if mso]><table role="presentation" width="600" align="center" border="0" cellpadding="0" cellspacing="0"><tr><td><![endif]-->';
        $cierre = '<!--[if mso]></td></tr></table><![endif]-->';
        $body = preg_replace('/(<body[^>]*>)/i', '$1' . $apertura, $body, 1) ?? $body;

        return preg_replace('/<\/body\s*>/i', $cierre . '</body>', $body, 1) ?? $body;
    }

    private function esDocumentoCompleto(string $body): bool
    {
        return preg_match('/^\s*<!doctype|<html[\s>]/i', $body) === 1;
    }

    private function marca(): string
    {
        /** @var array<string, mixed> $config */
        global $config;

        return (string) ($config['build']['name'] ?? 'versaWYS');
    }
}
