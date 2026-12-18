<?php

namespace App\Mail;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

/**
 * Envía correos por la API HTTPS de Mailtrap (Email Sending) en lugar de SMTP.
 * Railway bloquea la salida SMTP (puertos 25/465/587) en el plan Hobby; la API va por el 443.
 * El token es el mismo que la contraseña SMTP de Mailtrap (usuario "api").
 */
class MailtrapApiTransport extends AbstractTransport
{
    public const URL = 'https://send.api.mailtrap.io/api/send';

    public function __construct(private string $token, private int $timeout = 15)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $envelope = $message->getEnvelope();

        $direccion = fn (Address $a) => array_filter(['email' => $a->getAddress(), 'name' => $a->getName() ?: null]);
        $enCopia = array_map(fn (Address $a) => $a->getAddress(), [...$email->getCc(), ...$email->getBcc()]);

        // "to" = destinatarios del sobre que no van en copia.
        $to = array_values(array_filter($envelope->getRecipients(), fn (Address $a) => ! in_array($a->getAddress(), $enCopia, true)));

        $cuerpo = array_filter([
            'from' => $direccion($email->getFrom()[0] ?? $envelope->getSender()),
            'to' => array_map($direccion, $to),
            'cc' => array_map($direccion, $email->getCc()),
            'bcc' => array_map($direccion, $email->getBcc()),
            'reply_to' => ($r = $email->getReplyTo()[0] ?? null) ? $direccion($r) : null,
            'subject' => (string) $email->getSubject(),
            'text' => $email->getTextBody() ? (string) $email->getTextBody() : null,
            'html' => $email->getHtmlBody() ? (string) $email->getHtmlBody() : null,
            'attachments' => array_map(fn ($adjunto) => array_filter([
                'content' => base64_encode($adjunto->getBody()),
                'filename' => $adjunto->getPreparedHeaders()->getHeaderParameter('Content-Disposition', 'filename') ?? 'adjunto',
                'type' => $adjunto->getMediaType().'/'.$adjunto->getMediaSubtype(),
                'disposition' => $adjunto->getPreparedHeaders()->getHeaderBody('Content-Disposition') === 'inline' ? 'inline' : 'attachment',
            ]), $email->getAttachments()),
            'headers' => $this->cabeceras($email) ?: null,
        ], fn ($v) => $v !== null && $v !== []);

        if (! isset($cuerpo['text']) && ! isset($cuerpo['html'])) {
            $cuerpo['text'] = ' ';
        }

        try {
            $respuesta = Http::withToken($this->token)->acceptJson()->timeout($this->timeout)->post(self::URL, $cuerpo);
        } catch (\Throwable $e) {
            throw new TransportException('Mailtrap API: '.$e->getMessage(), 0, $e);
        }

        if (! $respuesta->successful()) {
            $errores = implode('; ', (array) ($respuesta->json('errors') ?? $respuesta->body()));
            throw new TransportException("Mailtrap API ({$respuesta->status()}): {$errores}");
        }

        if ($id = $respuesta->json('message_ids.0')) {
            $message->setMessageId($id);
        }
    }

    /** Cabeceras propias (X-…) que no arma Mailtrap. */
    private function cabeceras($email): array
    {
        $propias = [];
        foreach ($email->getHeaders()->all() as $cabecera) {
            if (str_starts_with(strtolower($cabecera->getName()), 'x-')) {
                $propias[$cabecera->getName()] = $cabecera->getBodyAsString();
            }
        }

        return $propias;
    }

    public function __toString(): string
    {
        return 'mailtrap+api://send.api.mailtrap.io';
    }
}
