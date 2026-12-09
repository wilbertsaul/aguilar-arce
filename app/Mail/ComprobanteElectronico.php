<?php

namespace App\Mail;

use App\Models\Comprobante;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Comprobante para el cliente: PDF, XML firmado y constancia de SUNAT (CDR).
 * Sale con el nombre de la empresa emisora y responde a su correo.
 */
class ComprobanteElectronico extends Mailable
{
    /** @param  array{pdf: string, xml: string, cdr: ?string}  $archivos */
    public function __construct(public readonly Comprobante $comprobante, private readonly array $archivos) {}

    public function envelope(): Envelope
    {
        $c = $this->comprobante;
        $e = $c->empresa;
        $asunto = $c->tipoNombre().' '.$c->numeroCompleto().' de '.($e->nombre_comercial ?: $e->razon_social);

        return new Envelope(
            from: new Address((string) config('mail.from.address'), mb_substr($e->nombre_comercial ?: $e->razon_social, 0, 70)),
            replyTo: filled($e->email) ? [new Address($e->email)] : [],
            subject: $c->ambiente === 'beta' ? '[PRUEBA] '.$asunto : $asunto,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.comprobante', with: ['c' => $this->comprobante, 'e' => $this->comprobante->empresa]);
    }

    public function attachments(): array
    {
        $c = $this->comprobante;
        $nombre = $c->nombre_xml ?: $c->empresa->ruc.'-'.$c->tipo_doc.'-'.$c->numeroCompleto();

        return array_values(array_filter([
            Attachment::fromData(fn () => $this->archivos['pdf'], $nombre.'.pdf')->withMime('application/pdf'),
            Attachment::fromData(fn () => $this->archivos['xml'], $nombre.'.xml')->withMime('application/xml'),
            filled($this->archivos['cdr']) ? Attachment::fromData(fn () => $this->archivos['cdr'], 'R-'.$nombre.'.zip')->withMime('application/zip') : null,
        ]));
    }
}
