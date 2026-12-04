<?php

namespace App\Mail;

use App\Models\PressingDepot;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PressingDepotPret extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public PressingDepot $depot) {}

    public function envelope(): Envelope
    {
        $etablissement = $this->depot->institut->nom ?? config('app.name');

        return new Envelope(
            subject: 'Votre linge est prêt — '.$etablissement,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.pressing-depot-pret',
        );
    }
}
