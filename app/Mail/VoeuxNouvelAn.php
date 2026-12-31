<?php

namespace App\Mail;

use App\Models\Institut;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Vœux de nouvel an envoyés à chaque établissement le 1er janvier.
 *
 * Un seul envoi par établissement et par année (cf. commande
 * `voeux:nouvel-an` et table `voeux_envoyes`).
 */
class VoeuxNouvelAn extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $destinataire,
        public ?Institut $institut = null,
        public int $annee = 2027,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "🎉 Bonne année {$this->annee} — toute l'équipe de Maëlya Gestion",
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.voeux-nouvel-an');
    }
}
