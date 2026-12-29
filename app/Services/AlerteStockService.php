<?php

namespace App\Services;

use App\Mail\AlerteStockRetour;
use App\Models\AlerteStock;
use App\Models\Institut;
use App\Models\Produit;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Alertes « prévenez-moi quand ce produit revient ».
 *
 * Un seul e-mail par alerte : `envoye_le` est renseigné dès l'envoi, ce qui
 * évite les doublons si le stock est remonté deux fois de suite.
 */
class AlerteStockService
{
    /** Prévient tous les inscrits d'un produit revenu en stock. */
    public function notifierRetour(Produit $produit): int
    {
        if (! class_exists(AlerteStock::class) || ! \Illuminate\Support\Facades\Schema::hasTable('alertes_stock')) {
            return 0;
        }

        $alertes = AlerteStock::withoutGlobalScopes()
            ->where('produit_id', $produit->id)
            ->whereNull('envoye_le')
            ->get();

        if ($alertes->isEmpty()) {
            return 0;
        }

        $institut = Institut::find($produit->institut_id);
        $envoyes = 0;

        foreach ($alertes as $alerte) {
            $alerte->update(['envoye_le' => now()]);

            // Un contact téléphone seul ne permet pas d'envoyer un e-mail :
            // l'alerte est marquée comme traitée (pas de relance en boucle).
            if (! $alerte->email || ! $institut) {
                continue;
            }

            try {
                Mail::to($alerte->email)->send(new AlerteStockRetour($produit, $institut));
                $envoyes++;
            } catch (\Throwable $e) {
                Log::warning('[Alerte stock] envoi impossible : ' . $e->getMessage());
            }
        }

        return $envoyes;
    }
}
