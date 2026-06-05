<?php

namespace App\Mail;

use App\Models\PickupCorrection;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * CorrectionMail (SANA-4, F4) — notifica una corrección aprobada al GeneratorResponsible
 * que firmó el troquel original, adjuntando AMBOS PDFs (original + corrección) cuando
 * están disponibles. El original queda intacto; la corrección es un PDF adicional.
 */
class CorrectionMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public PickupCorrection $correction) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Corrección del troquel {$this->correction->pickup?->code}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.trazabilidad.correccion',
            with: ['correction' => $this->correction],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $files = [];

        if ($this->correction->pickup?->troquel_pdf_url !== null) {
            $files[] = Attachment::fromStorage($this->correction->pickup->troquel_pdf_url)
                ->as("{$this->correction->pickup->code}.pdf")
                ->withMime('application/pdf');
        }

        if ($this->correction->pdf_url !== null) {
            $files[] = Attachment::fromStorage($this->correction->pdf_url)
                ->as("correccion-{$this->correction->uuid}.pdf")
                ->withMime('application/pdf');
        }

        return $files;
    }
}
