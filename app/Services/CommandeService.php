<?php

namespace App\Services;

use App\Models\Commande;
use App\Models\Institut;
use App\Models\Produit;
use App\Models\User;
use App\Models\Vente;
use App\Models\VenteItem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Règles métier des commandes boutique.
 *
 * Le stock est réservé dès l'acceptation de la commande : sans cela, deux
 * clients pouvaient commander le même dernier article, et le stock n'était
 * décrémenté qu'à l'encaissement (donc après la livraison).
 */
class CommandeService
{
    /**
     * Sort le stock du magasin pour cette commande.
     *
     * @throws StockInsuffisantException si un article n'est plus disponible
     */
    public function reserverStock(Commande $commande): void
    {
        if ($commande->stockReserve()) {
            return;
        }

        DB::transaction(function () use ($commande) {
            $commande->loadMissing('items.produit');

            // StockService contrôle la disponibilité (lève
            // StockInsuffisantException) et trace chaque mouvement : sans cela
            // une commande boutique modifiait le stock sans laisser de trace.
            foreach ($commande->items as $item) {
                if (! $item->produit) {
                    continue;
                }

                app(StockService::class)->sortir($item->produit, (int) $item->quantite, [
                    'type' => StockService::SORTIE_VENTE,
                    'motif' => StockService::MOTIF_RESERVATION,
                    'note' => 'Réservation commande '.$commande->numero,
                ]);
            }

            $commande->update(['stock_decremente_at' => now()]);
        });
    }

    /** Remet en stock les articles d'une commande annulée ou refusée. */
    public function libererStock(Commande $commande): void
    {
        if (! $commande->stockReserve()) {
            return;
        }

        DB::transaction(function () use ($commande) {
            $commande->loadMissing('items');

            foreach ($commande->items as $item) {
                if (! $item->produit_id) {
                    continue;
                }

                $produit = Produit::withoutGlobalScopes()->find($item->produit_id);
                if ($produit) {
                    app(StockService::class)->entrer($produit, (int) $item->quantite, [
                        'type' => StockService::ENTREE,
                        'motif' => StockService::MOTIF_LIBERATION,
                        'note' => 'Libération commande '.$commande->numero,
                    ]);
                }
            }

            $commande->update(['stock_decremente_at' => null]);
        });
    }

    /**
     * Enregistre l'encaissement : crée la vente, ses lignes et met la commande
     * à jour. Le stock n'est décrémenté ici que pour les commandes plus
     * anciennes, dont la réservation n'existait pas encore.
     */
    public function encaisser(Commande $commande, ?string $mode = null): Vente
    {
        if ($commande->payee) {
            throw new \RuntimeException('Cette commande est déjà payée.');
        }

        return DB::transaction(function () use ($commande, $mode) {
            $modeVente = match ($mode ?: $commande->mode_paiement) {
                'mobile_money', 'en_ligne' => 'mobile_money',
                'mixte' => 'mixte',
                default => 'cash',
            };

            $vente = Vente::create([
                'institut_id' => $commande->institut_id,
                'client_id' => $commande->client_id,
                // Paiement en ligne : la confirmation arrive sans session
                // (retour prestataire / webhook). `ventes.user_id` est
                // obligatoire : on rattache la vente au propriétaire.
                'user_id' => $this->utilisateurFacturation($commande),
                'total' => $commande->total,
                'montant_paye' => $commande->total,
                'mode_paiement' => $modeVente,
                'montant_cash' => $modeVente === 'mobile_money' ? 0 : $commande->total,
                'montant_mobile' => $modeVente === 'mobile_money' ? $commande->total : 0,
                'statut' => 'validee',
                // Remise du code promo de la boutique : la vente reflète ce que
                // le client a réellement payé.
                'remise' => (int) ($commande->remise ?? 0),
                'pourboire' => 0,
            ]);

            if ($commande->code_promo) {
                app(BoutiquePromoService::class)->rattacherVente($commande, $vente->id);
            }

            $stockDejaSorti = $commande->stockReserve();

            foreach ($commande->items as $item) {
                $estPlat = $item->prestation_id !== null;

                VenteItem::create([
                    'vente_id' => $vente->id,
                    'type' => $estPlat ? 'prestation' : 'produit',
                    'item_id' => $estPlat ? $item->prestation_id : $item->produit_id,
                    'nom_snapshot' => $item->nom_snapshot,
                    'prix_snapshot' => $item->prix_snapshot,
                    'quantite' => $item->quantite,
                    'sous_total' => $item->sous_total,
                ]);

                // Commandes antérieures à la réservation : le stock n'est pas
                // encore sorti, on le décrémente maintenant.
                if (! $stockDejaSorti && $item->produit) {
                    app(StockService::class)->sortir($item->produit, (int) $item->quantite, [
                        'type' => StockService::SORTIE_VENTE,
                        'motif' => StockService::MOTIF_RESERVATION,
                    ]);
                }
            }

            $commande->update([
                'payee' => true,
                'payee_at' => now(),
                'vente_id' => $vente->id,
                'stock_decremente_at' => $commande->stock_decremente_at ?: now(),
            ]);

            // Commande en ligne d'un restaurant : la vente est rattachée au
            // miroir restaurant, qui est soldé sans créer de seconde vente.
            if ($this->aUnMiroirRestaurant($commande)) {
                app(RestaurantEnLigneService::class)->solderEnLigne($commande, $vente);
            }

            // Fidélité : les points sont crédités au client de la commande, sur
            // le montant réellement payé (net de remise).
            try {
                app(FideliteService::class)->attribuerPointsPourVente($vente, $vente->user_id);
            } catch (\Throwable $e) {
                Log::warning('[Boutique] points de fidélité non attribués : ' . $e->getMessage());
            }

            return $vente;
        });
    }

    /** Annule ou refuse la commande et libère les articles réservés. */
    public function annuler(Commande $commande, string $statut, ?string $motif = null, string $par = 'admin'): void
    {
        DB::transaction(function () use ($commande, $statut, $motif, $par) {
            $commande->changerStatut($statut);
            $commande->update([
                'annulee_par' => $par,
                'motif_annulation' => $motif,
            ]);

            $this->libererStock($commande);

            // Le code promo redevient utilisable et son compteur redescend.
            if ($commande->code_promo) {
                app(BoutiquePromoService::class)->liberer($commande);
            }

            // Le miroir restaurant suit l'annulation (sans second mouvement
            // de stock : il est géré par la boutique).
            if ($this->aUnMiroirRestaurant($commande)) {
                app(RestaurantEnLigneService::class)->annulerMiroir($commande);
            }
        });
    }

    /**
     * La commande boutique est-elle le miroir d'une commande restaurant ?
     *
     * Les tables restaurant peuvent être absentes d'un déploiement antérieur :
     * dans ce cas, aucune requête n'est tentée et le flux boutique reste
     * identique à avant.
     */
    private function aUnMiroirRestaurant(Commande $commande): bool
    {
        if (! Schema::hasTable('restaurant_commandes')
            || ! Schema::hasColumn('restaurant_commandes', 'commande_id')) {
            return false;
        }

        return $commande->restaurantCommande !== null;
    }

    /**
     * Auteur de la vente : l'utilisateur connecté, sinon le propriétaire de
     * l'établissement (paiement en ligne sans session).
     */
    private function utilisateurFacturation(Commande $commande): ?string
    {
        if (Auth::id()) {
            return Auth::id();
        }

        $institut = Institut::find($commande->institut_id);

        return $institut?->proprietaire_id
            ?: User::where('institut_id', $commande->institut_id)->value('id');
    }
}
