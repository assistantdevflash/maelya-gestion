<?php

namespace App\Mail;

use App\Models\LavageAbonnement;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Envoie au client le lien de suivi de son carnet de lavage : solde restant
 * et historique de consommation, sans compte à créer.
 */
class LavageCarnetSuivi extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public LavageAbonnement $abonnement,
        public string $lien,
    ) {}

    public function envelope(): Envelope
    {
        $etablissement = $this->abonnement->institut->nom ?? config('app.name');

        return new Envelope(
            subject: 'Votre carnet de lavage — '.$etablissement,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.lavage-carnet-suivi',
        );
    }
}
