<?php

namespace App\Mail;

use App\Models\Institut;
use App\Models\PanierBoutique;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Relance d'un panier non converti, avec lien de restauration signé. */
class PanierAbandonneClient extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Institut $institut,
        public PanierBoutique $panier,
        public string $lien
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Votre panier vous attend chez ' . $this->institut->nom);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.panier-abandonne');
    }
}
