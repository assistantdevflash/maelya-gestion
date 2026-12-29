<?php

namespace App\Mail;

use App\Models\Institut;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Lien de connexion à l'espace client (valable 30 minutes, sans mot de passe). */
class LienCompteClient extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Institut $institut, public string $lien) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Votre lien de connexion — ' . $this->institut->nom);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.compte-lien');
    }
}
