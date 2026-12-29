<?php

namespace App\Mail;

use App\Models\Institut;
use App\Models\Produit;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * E-mail « le produit que vous attendiez est de retour » (un seul envoi par
 * alerte, marqué dès l'envoi).
 */
class AlerteStockRetour extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Produit $produit,
        public Institut $institut
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "De retour en stock : {$this->produit->nom}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.alerte-stock-retour',
        );
    }
}
