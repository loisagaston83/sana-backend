<?php

namespace App\Mail;

use App\Models\Pickup;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * TroquelMail (SANA-4, F5) — comprobante de recolección con el PDF del troquel adjunto.
 * El PDF se adjunta desde el disco de archivos (troquel_pdf_url), generado por el
 * GenerateTroquelJob.
 */
class TroquelMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public Pickup $pickup) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Troquel de recolección {$this->pickup->code}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.trazabilidad.troquel',
            with: ['pickup' => $this->pickup],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        if ($this->pickup->troquel_pdf_url === null) {
            return [];
        }

        return [
            Attachment::fromStorage($this->pickup->troquel_pdf_url)
                ->as("{$this->pickup->code}.pdf")
                ->withMime('application/pdf'),
        ];
    }
}
