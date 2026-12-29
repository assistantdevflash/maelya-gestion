<?php

namespace App\Services;

use App\Mail\DemandeAvisProduitClient;
use App\Models\Commande;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * Demande d'avis produit après livraison.
 *
 * Un seul e-mail par commande : `avis_demande_le` est renseigné dès l'envoi.
 * N'échoue jamais la transition de statut (tout est encapsulé).
 */
class DemandeAvisService
{
    /** Envoie la demande d'avis si la commande est livrée et jamais relancée. */
    public function envoyerSiLivre(Commande $commande): bool
    {
        try {
            if (! Schema::hasTable('commandes') || ! Schema::hasColumn('commandes', 'avis_demande_le')) {
                return false;
            }

            if ($commande->statut !== 'livree' || $commande->avis_demande_le !== null) {
                return false;
            }

            if (! $commande->client_email) {
                return false;
            }

            $commande->loadMissing(['institut', 'items.produit']);

            if (! $commande->institut) {
                return false;
            }

            $aNoter = $commande->items->contains(fn ($item) => $item->produit_id && $item->produit);

            if (! $aNoter) {
                return false;
            }

            // Marquée avant l'envoi : un échec SMTP ne doit pas déclencher de
            // relance en boucle à chaque consultation de la commande.
            $commande->forceFill(['avis_demande_le' => now()])->save();

            Mail::to($commande->client_email)->send(new DemandeAvisProduitClient($commande));

            return true;
        } catch (\Throwable $e) {
            Log::warning('[Demande avis] envoi impossible : '.$e->getMessage());

            return false;
        }
    }
}
