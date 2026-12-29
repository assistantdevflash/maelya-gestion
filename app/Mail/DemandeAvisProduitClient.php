<?php

namespace App\Mail;

use App\Models\Commande;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * « Comment s'est passé votre achat ? » : envoyé au client une seule fois,
 * quand sa commande passe en `livree`. Chaque produit commandé renvoie vers
 * son formulaire d'avis (lien signé, le contact est prérempli).
 */
class DemandeAvisProduitClient extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Commande $commande
    ) {
        $this->commande->loadMissing(['institut', 'items.produit']);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Votre avis sur votre commande {$this->commande->numero} - {$this->commande->institut->nom}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.commande.demande-avis-client',
        );
    }
}
