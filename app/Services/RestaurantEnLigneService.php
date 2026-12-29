<?php

namespace App\Services;

use App\Http\Controllers\Dashboard\DashboardController;
use App\Models\Commande;
use App\Models\Institut;
use App\Models\RestaurantCommande;
use App\Models\RestaurantCommandeStatut;
use App\Models\Vente;
use App\Scopes\InstitutScope;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pont entre une commande boutique et la commande restaurant qui la traite
 * (module restaurant, §3.11 de docs/MODULE-METIER-RESTAURANT.md).
 *
 * La commande boutique reste la source de vérité du paiement et du suivi
 * client ; le miroir `restaurant_commandes` porte la préparation, la cuisine,
 * la livraison et l'encaissement. Chaque méthode est idempotente : elle
 * compare le statut boutique courant au statut visé et ne fait rien s'il est
 * déjà atteint (ou si la commande est terminale : annulée, refusée, livrée).
 */
class RestaurantEnLigneService
{
    /** Ordre du parcours de livraison côté boutique. */
    private const RANGS = [
        'nouvelle' => 0,
        'acceptee' => 1,
        'en_preparation' => 2,
        'en_livraison' => 3,
        'livree' => 4,
    ];

    private const SUITE = [
        'nouvelle' => 'acceptee',
        'acceptee' => 'en_preparation',
        'en_preparation' => 'en_livraison',
        'en_livraison' => 'livree',
    ];

    private const TERMINAUX = ['annulee', 'refusee'];

    public function __construct(private CommandeService $commandes) {}

    /**
     * Crée le miroir restaurant d'une commande boutique.
     *
     * Retourne null si l'établissement n'a pas le module restaurant, si un
     * miroir existe déjà ou si l'établissement n'a aucun utilisateur
     * (impossible de renseigner `user_id`, obligatoire).
     */
    public function creerDepuisCommande(Commande $commande): ?RestaurantCommande
    {
        if (! Schema::hasTable('restaurant_commandes')
            || ! Schema::hasColumn('restaurant_commandes', 'commande_id')) {
            return null;
        }

        $deja = RestaurantCommande::withoutGlobalScopes()
            ->where('commande_id', $commande->id)
            ->first();

        if ($deja) {
            return $deja;
        }

        $institut = Institut::find($commande->institut_id);

        if (! $institut || ! $institut->aModule('restaurant')) {
            return null;
        }

        $userId = $institut->proprietaire_id ?: $institut->users()->value('id');

        if (! $userId) {
            return null;
        }

        $commande->loadMissing('items');

        return DB::transaction(function () use ($commande, $userId) {
            $miroir = RestaurantCommande::withoutGlobalScopes()->create([
                'institut_id' => $commande->institut_id,
                'client_id' => $commande->client_id,
                'user_id' => $userId,
                'numero' => $this->genererNumero($commande->institut_id),
                'commande_id' => $commande->id,
                'type_service' => 'livraison',
                'couverts' => 1,
                'statut' => 'en_cours',
                'statut_paiement' => 'impaye',
                'notes' => $commande->notes_client,
                'ouverte_le' => now(),
            ]);

            foreach ($commande->items as $item) {
                // Aucune sortie de stock ici : le stock d'un produit est réservé
                // par la boutique à l'acceptation (CommandeService::reserverStock).
                $miroir->lignes()->create([
                    'prestation_id' => $item->prestation_id,
                    'produit_id' => $item->produit_id,
                    'designation' => $item->nom_snapshot,
                    'quantite' => (int) $item->quantite,
                    'prix_unitaire' => (int) $item->prix_snapshot,
                    'statut' => $item->prestation_id ? 'en_attente' : 'servi',
                ]);
            }

            // Les frais de livraison entrent dans la commande : le total
            // restaurant est alors égal à ce que le client a réglé.
            if ((int) $commande->frais_livraison > 0) {
                $miroir->lignes()->create([
                    'designation' => 'Frais de livraison',
                    'quantite' => 1,
                    'prix_unitaire' => (int) $commande->frais_livraison,
                    'statut' => 'servi',
                ]);
            }

            $miroir->recalculerTotal();

            RestaurantCommandeStatut::create([
                'commande_id' => $miroir->id,
                'statut' => 'en_cours',
                'user_id' => $userId,
                'commentaire' => 'Commande en ligne '.$commande->numero,
            ]);

            $this->purgerCaches($commande->institut_id);

            return $miroir->fresh(['lignes']);
        });
    }

    /** Accepte la commande en ligne : statut boutique `acceptee` + stock réservé. */
    public function accepter(RestaurantCommande $commande): void
    {
        $boutique = $this->commandeLiee($commande);

        if (! $boutique) {
            return;
        }

        $this->avancerJusqua($boutique, 'acceptee');
        $this->purgerCaches($commande->institut_id);
    }

    /** Passe la commande boutique en préparation (accepte d'abord si besoin). */
    public function demarrerPreparation(RestaurantCommande $commande): void
    {
        $boutique = $this->commandeLiee($commande);

        if (! $boutique) {
            return;
        }

        $this->avancerJusqua($boutique, 'en_preparation');
        $this->purgerCaches($commande->institut_id);
    }

    /** Expédie la commande : statut boutique `en_livraison`. */
    public function expedier(RestaurantCommande $commande): void
    {
        $boutique = $this->commandeLiee($commande);

        if (! $boutique) {
            return;
        }

        $this->avancerJusqua($boutique, 'en_livraison');
        $this->purgerCaches($commande->institut_id);
    }

    /**
     * Livre la commande : statut boutique `livree`, miroir `servie` puis
     * `payee` s'il était déjà soldé (paiement en ligne).
     */
    public function livrer(RestaurantCommande $commande): void
    {
        $boutique = $this->commandeLiee($commande);

        if ($boutique) {
            $this->avancerJusqua($boutique, 'livree');
        }

        DB::transaction(function () use ($commande) {
            if ($commande->statut === 'en_cours') {
                $commande->statut = 'servie';
                $commande->servie_le = now();
                $commande->save();

                $commande->lignes()
                    ->whereIn('statut', ['en_attente', 'en_preparation', 'pret'])
                    ->update(['statut' => 'servi']);

                RestaurantCommandeStatut::create([
                    'commande_id' => $commande->id,
                    'statut' => 'servie',
                    'user_id' => auth()->id(),
                    'commentaire' => 'Commande livrée',
                ]);
            }

            if ($commande->statut_paiement === 'paye'
                && in_array($commande->statut, ['en_cours', 'servie'], true)) {
                $commande->statut = 'payee';
                $commande->encaissee_le = now();
                $commande->save();

                RestaurantCommandeStatut::create([
                    'commande_id' => $commande->id,
                    'statut' => 'payee',
                    'user_id' => auth()->id(),
                    'commentaire' => 'Commande livrée et déjà réglée',
                ]);
            }
        });

        app(RestaurantTicketPdfService::class)->oublier($commande);
        $this->purgerCaches($commande->institut_id);
    }

    /**
     * Annule la commande boutique depuis le restaurant : le stock réservé est
     * libéré par la boutique, le miroir est annulé sans second mouvement.
     */
    public function annuler(RestaurantCommande $commande, ?string $motif = null): void
    {
        $boutique = $this->commandeLiee($commande);

        if ($boutique && ! in_array($boutique->statut, self::TERMINAUX, true)) {
            $this->commandes->annuler(
                $boutique,
                'annulee',
                $motif ?: 'Annulée par l\'établissement',
                'admin'
            );
        }
    }

    /** Le client (ou la boutique) annule : le miroir restaurant suit. */
    public function annulerMiroir(Commande $commande): void
    {
        $miroir = $this->miroirDe($commande);

        if (! $miroir || $miroir->statut === 'annulee') {
            return;
        }

        $miroir->statut = 'annulee';
        $miroir->annule_le = now();
        $miroir->motif_annulation = 'Annulée côté boutique';
        $miroir->save();

        $miroir->lignes()
            ->whereIn('statut', ['en_attente', 'en_preparation', 'pret'])
            ->update(['statut' => 'servi']);

        RestaurantCommandeStatut::create([
            'commande_id' => $miroir->id,
            'statut' => 'annulee',
            'user_id' => auth()->id(),
            'commentaire' => 'Annulée côté boutique',
        ]);

        app(RestaurantTicketPdfService::class)->oublier($miroir);
        $this->purgerCaches($miroir->institut_id);
    }

    /**
     * Paiement en ligne encaissé côté boutique : la vente est rattachée au
     * miroir et celui-ci est soldé **sans** seconde vente. Le statut reste
     * `en_cours` pour que la cuisine continue de voir la commande.
     */
    public function solderEnLigne(Commande $commande, Vente $vente): void
    {
        $miroir = $this->miroirDe($commande);

        if (! $miroir || $miroir->statut === 'annulee') {
            return;
        }

        $vente->update(['restaurant_commande_id' => $miroir->id]);

        $miroir->montant_paye = min(
            (int) $miroir->montant_total,
            (int) $miroir->montant_paye + (int) $vente->total
        );
        $miroir->encaissee_le = now();
        $miroir->recalculerPaiement();

        RestaurantCommandeStatut::create([
            'commande_id' => $miroir->id,
            'statut' => 'payee',
            'user_id' => auth()->id(),
            'commentaire' => 'Payée en ligne (GeniusPay)',
        ]);

        $this->purgerCaches($miroir->institut_id);
    }

    /** Encaissement au restaurant (à la livraison) : la commande boutique est payée. */
    public function solderEnRestaurant(RestaurantCommande $commande, Vente $vente): void
    {
        $boutique = $this->commandeLiee($commande);

        if (! $boutique || $boutique->payee) {
            return;
        }

        $boutique->update([
            'payee' => true,
            'payee_at' => now(),
            'vente_id' => $vente->id,
        ]);
    }

    // ── Interne ──────────────────────────────────────────────────────────────

    private function commandeLiee(RestaurantCommande $commande): ?Commande
    {
        if (! $commande->commande_id) {
            return null;
        }

        return Commande::withoutGlobalScopes()->find($commande->commande_id);
    }

    private function miroirDe(Commande $commande): ?RestaurantCommande
    {
        if (! Schema::hasColumn('restaurant_commandes', 'commande_id')) {
            return null;
        }

        return RestaurantCommande::withoutGlobalScopes()
            ->where('commande_id', $commande->id)
            ->first();
    }

    /**
     * Fait avancer la commande boutique jusqu'au statut visé, en respectant
     * l'ordre du parcours. Sans effet si elle est déjà au-delà ou terminale.
     *
     * @throws \InvalidArgumentException si le stock ne permet pas d'accepter
     */
    private function avancerJusqua(Commande $commande, string $cible): void
    {
        if (in_array($commande->statut, self::TERMINAUX, true)) {
            return;
        }

        $rangCible = self::RANGS[$cible] ?? null;

        if ($rangCible === null || ! isset(self::RANGS[$commande->statut])) {
            return;
        }

        while (self::RANGS[$commande->statut] < $rangCible) {
            $suivant = self::SUITE[$commande->statut] ?? null;

            if (! $suivant) {
                return;
            }

            if ($suivant === 'acceptee') {
                try {
                    $this->commandes->reserverStock($commande);
                } catch (StockInsuffisantException $e) {
                    // Message du service : « Stock insuffisant pour X (…) ».
                    throw new \InvalidArgumentException($e->getMessage());
                }
            }

            $commande->changerStatut($suivant);
            $commande->refresh();
        }

        // Commande livrée depuis le restaurant : même demande d'avis que la
        // livraison faite depuis la boutique (un seul envoi).
        if ($commande->statut === 'livree') {
            app(\App\Services\DemandeAvisService::class)->envoyerSiLivre($commande);
        }
    }

    /**
     * Nombre de commandes en ligne reçues **à accepter** : miroirs reliés à une
     * commande boutique encore au statut `nouvelle`. Alimente le badge de
     * l'entrée « Commandes » de la sidebar et sa mise à jour en direct.
     * Les commandes boutique sans miroir (antérieures au module, ou saisies
     * hors boutique) ne sont pas comptées : elles n'apparaissent pas dans la
     * liste du restaurant.
     */
    public function nombreAValider(string $institutId): int
    {
        return (int) Cache::remember(
            'sidebar_restaurant_commandes_'.$institutId,
            now()->addMinute(),
            function () use ($institutId) {
                if (! Schema::hasTable('restaurant_commandes')
                    || ! Schema::hasColumn('restaurant_commandes', 'commande_id')) {
                    return 0;
                }

                return RestaurantCommande::withoutGlobalScope(InstitutScope::class)
                    ->where('institut_id', $institutId)
                    ->whereNotNull('commande_id')
                    ->where('statut', 'en_cours')
                    ->whereHas('commandeBoutique', fn ($q) => $q->where('statut', 'nouvelle'))
                    ->count();
            }
        );
    }

    /** Même numérotation que les commandes restaurant : R-YYMMDD-0001. */
    private function genererNumero(string $institutId): string
    {
        $prefix = 'R-'.now()->format('ymd').'-';

        $dernier = RestaurantCommande::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->where('numero', 'like', $prefix.'%')
            ->lockForUpdate()
            ->max('numero');

        $sequence = $dernier ? ((int) substr($dernier, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    private function purgerCaches(string $institutId): void
    {
        Cache::forget('sidebar_restaurant_cuisine_'.$institutId);
        Cache::forget('sidebar_restaurant_commandes_'.$institutId);
        Cache::forget('cmd_stats:'.$institutId);
        DashboardController::purgerCache($institutId);
    }
}
