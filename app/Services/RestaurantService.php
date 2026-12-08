<?php

namespace App\Services;

use App\Http\Controllers\Dashboard\DashboardController;
use App\Models\Client;
use App\Models\Prestation;
use App\Models\Produit;
use App\Models\RestaurantCommande;
use App\Models\RestaurantCommandeLigne;
use App\Models\RestaurantCommandeStatut;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Cycle de vie d'une commande de restaurant : ouverture, lignes, envoi en
 * cuisine, service, encaissement et annulation.
 *
 * Comme pour le pressing et le lavage, l'encaissement crée une `Vente` : la
 * recette, les rapports et les tickets existants restent la seule source de
 * vérité, sans second système de paiement.
 */
class RestaurantService
{
    public const MODES_PAIEMENT = ['cash', 'mobile_money', 'carte'];

    /**
     * Ouvre une commande sur une table (ou à emporter / livraison).
     */
    public function ouvrirCommande(array $data, User $user): RestaurantCommande
    {
        $institutId = session('current_institut_id', $user->institut_id);
        $type = in_array($data['type_service'] ?? 'sur_place', array_keys(RestaurantCommande::TYPES_SERVICE), true)
            ? $data['type_service']
            : 'sur_place';

        return DB::transaction(function () use ($data, $user, $institutId, $type) {
            $client = $this->resoudreClient($data, $institutId);
            $table = $this->resoudreTable($data, $institutId, $type);

            if ($table && $table->estOccupee()) {
                throw new \InvalidArgumentException(
                    'La table « '.$table->nom.' » a déjà une commande en cours.'
                );
            }

            $commande = RestaurantCommande::create([
                'institut_id' => $institutId,
                'client_id' => $client?->id,
                'table_id' => $table?->id,
                'user_id' => $user->id,
                'numero' => $this->genererNumero($institutId),
                'type_service' => $type,
                'couverts' => max(1, (int) ($data['couverts'] ?? 1)),
                'statut' => 'en_cours',
                'statut_paiement' => 'impaye',
                'notes' => $data['notes'] ?? null,
                'ouverte_le' => now(),
            ]);

            foreach ($data['lignes'] ?? [] as $ligne) {
                $this->creerLigne($commande, $ligne, $institutId, $user);
            }

            $commande->recalculerTotal();

            RestaurantCommandeStatut::create([
                'commande_id' => $commande->id,
                'statut' => 'en_cours',
                'user_id' => $user->id,
                'commentaire' => 'Commande ouverte',
            ]);

            $this->purgerCaches($institutId);

            return $commande->fresh(['lignes', 'client', 'tableSalle', 'user', 'ventes']);
        });
    }

    /**
     * Ajoute un plat à une commande encore ouverte.
     */
    public function ajouterLigne(RestaurantCommande $commande, array $data, User $user): RestaurantCommandeLigne
    {
        if (! $commande->est_ouverte) {
            throw new \InvalidArgumentException('Cette commande n\'est plus ouverte.');
        }

        return DB::transaction(function () use ($commande, $data, $user) {
            $ligne = $this->creerLigne($commande, $data, $commande->institut_id, $user);

            // Un ajout après le service remet la commande en cours.
            if ($commande->statut === 'servie') {
                $commande->statut = 'en_cours';
                $commande->servie_le = null;
                $commande->save();
            }

            $commande->recalculerTotal();
            $this->purgerCaches($commande->institut_id);

            return $ligne;
        });
    }

    public function supprimerLigne(RestaurantCommandeLigne $ligne, User $user): void
    {
        $commande = $ligne->commande;

        if (! $commande || ! $commande->est_ouverte) {
            throw new \InvalidArgumentException('Cette commande n\'est plus modifiable.');
        }

        DB::transaction(function () use ($ligne, $commande) {
            $this->remettreEnStock($ligne, 'Retrait ligne commande '.$commande->numero);
            $ligne->delete();
            $commande->recalculerTotal();
            $this->purgerCaches($commande->institut_id);
        });
    }

    /**
     * Envoie en cuisine toutes les lignes encore en attente.
     */
    public function envoyerEnCuisine(RestaurantCommande $commande, User $user): int
    {
        if (! $commande->est_ouverte) {
            throw new \InvalidArgumentException('Cette commande n\'est plus ouverte.');
        }

        $lignes = $commande->lignes()->where('statut', 'en_attente')->get();

        if ($lignes->isEmpty()) {
            return 0;
        }

        foreach ($lignes as $ligne) {
            $ligne->update(['statut' => 'en_preparation', 'envoye_le' => now()]);
        }

        $this->purgerCaches($commande->institut_id);

        return $lignes->count();
    }

    /**
     * Envoie une seule ligne en cuisine.
     *
     * Le serveur peut ainsi lancer les plats au fil de la commande, sans
     * attendre que tout soit saisi : les entrées partent, le dessert attend.
     */
    public function envoyerLigneEnCuisine(RestaurantCommandeLigne $ligne, User $user): RestaurantCommandeLigne
    {
        $commande = $ligne->commande;

        if (! $commande || ! $commande->est_ouverte) {
            throw new \InvalidArgumentException('Cette commande n\'est plus ouverte.');
        }

        if ($ligne->statut !== 'en_attente') {
            throw new \InvalidArgumentException('Ce plat a déjà été envoyé en cuisine.');
        }

        DB::transaction(function () use ($ligne, $commande) {
            $ligne->update(['statut' => 'en_preparation', 'envoye_le' => now()]);

            // Une commande déjà servie repasse en cours : un nouveau plat arrive.
            if ($commande->statut === 'servie') {
                $commande->statut = 'en_cours';
                $commande->servie_le = null;
                $commande->save();
            }

            app(RestaurantTicketPdfService::class)->oublier($commande);
            $this->purgerCaches($commande->institut_id);
        });

        return $ligne->fresh();
    }

    /**
     * Change le statut d'une ligne : en préparation ⇄ prêt.
     *
     * Quand toutes les lignes sont prêtes, la commande passe automatiquement
     * à « servie » : c'est le signal donné au serveur.
     */
    public function changerStatutLigne(RestaurantCommandeLigne $ligne, string $statut, User $user): RestaurantCommandeLigne
    {
        if (! array_key_exists($statut, RestaurantCommandeLigne::STATUTS)) {
            throw new \InvalidArgumentException('Statut de ligne inconnu.');
        }

        $commande = $ligne->commande;

        if (! $commande || ! $commande->est_ouverte) {
            throw new \InvalidArgumentException('Cette commande n\'est plus ouverte.');
        }

        $transitions = [
            'en_attente' => ['en_preparation'],
            'en_preparation' => ['pret'],
            'pret' => ['en_preparation'],
            'servi' => [],
        ];

        if (! in_array($statut, $transitions[$ligne->statut] ?? [], true)) {
            throw new \InvalidArgumentException('Transition de statut non autorisée.');
        }

        DB::transaction(function () use ($ligne, $statut, $commande) {
            $ligne->update(['statut' => $statut]);

            $commande->refresh();

            if ($commande->statut === 'en_cours' && $commande->lignesPretes()) {
                $commande->statut = 'servie';
                $commande->servie_le = now();
                $commande->save();

                RestaurantCommandeStatut::create([
                    'commande_id' => $commande->id,
                    'statut' => 'servie',
                    'user_id' => auth()->id(),
                    'commentaire' => 'Toutes les lignes sont prêtes',
                ]);
            }

            app(RestaurantTicketPdfService::class)->oublier($commande);
            $this->purgerCaches($commande->institut_id);
        });

        return $ligne->fresh(['commande']);
    }

    /**
     * Marque la commande comme servie (le client a reçu ses plats).
     */
    public function marquerServie(RestaurantCommande $commande, User $user): RestaurantCommande
    {
        if (! $commande->peutPasserA('servie')) {
            throw new \InvalidArgumentException('Cette commande ne peut pas être marquée servie.');
        }

        DB::transaction(function () use ($commande, $user) {
            $commande->statut = 'servie';
            $commande->servie_le = now();
            $commande->save();

            $commande->lignes()->whereIn('statut', ['en_attente', 'en_preparation', 'pret'])->update(['statut' => 'servi']);

            RestaurantCommandeStatut::create([
                'commande_id' => $commande->id,
                'statut' => 'servie',
                'user_id' => $user->id,
                'commentaire' => 'Commande servie',
            ]);

            app(RestaurantTicketPdfService::class)->oublier($commande);
            $this->purgerCaches($commande->institut_id);
        });

        return $commande->fresh(['lignes', 'tableSalle', 'client', 'ventes']);
    }

    /**
     * Encaisse tout ou partie de la commande et crée la vente correspondante.
     */
    public function encaisser(
        RestaurantCommande $commande,
        int $montant,
        string $mode,
        ?string $reference,
        User $user
    ): Vente {
        if ($commande->statut === 'annulee') {
            throw new \InvalidArgumentException('Impossible d’encaisser une commande annulée.');
        }

        if ($montant <= 0) {
            throw new \InvalidArgumentException('Le montant doit être supérieur à zéro.');
        }

        if ($montant > $commande->montant_restant) {
            throw new \InvalidArgumentException('Le montant dépasse le reste à payer.');
        }

        if (! in_array($mode, self::MODES_PAIEMENT, true)) {
            $mode = 'cash';
        }

        return DB::transaction(function () use ($commande, $montant, $mode, $reference, $user) {
            $vente = Vente::create([
                'institut_id' => $commande->institut_id,
                'client_id' => $commande->client_id,
                'restaurant_commande_id' => $commande->id,
                'user_id' => $user->id,
                'total' => $montant,
                'montant_paye' => $montant,
                'mode_paiement' => $mode,
                'reference_paiement' => $reference,
                'statut' => 'validee',
                'montant_cash' => $mode === 'cash' ? $montant : 0,
                'montant_mobile' => $mode === 'mobile_money' ? $montant : 0,
                'montant_carte' => $mode === 'carte' ? $montant : 0,
                'notes' => 'Encaissement commande '.$commande->numero,
                'ip_address' => request()->ip(),
            ]);

            $vente->items()->create([
                'type' => 'libre',
                'item_id' => null,
                'type_libre' => 'prestation',
                'nom_snapshot' => 'Commande '.$commande->numero,
                'prix_snapshot' => $montant,
                'quantite' => 1,
                'sous_total' => $montant,
            ]);

            $commande->montant_paye = (int) $commande->montant_paye + $montant;
            $commande->recalculerPaiement();

            if ($commande->statut_paiement === 'paye' && $commande->statut !== 'annulee') {
                $commande->statut = 'payee';
                $commande->encaissee_le = now();
                $commande->save();

                // Tout est encaissé : les lignes en attente n'ont plus lieu d'être.
                $commande->lignes()->whereIn('statut', ['en_attente', 'en_preparation', 'pret'])->update(['statut' => 'servi']);

                RestaurantCommandeStatut::create([
                    'commande_id' => $commande->id,
                    'statut' => 'payee',
                    'user_id' => $user->id,
                    'commentaire' => 'Commande encaissée',
                ]);
            }

            app(RestaurantTicketPdfService::class)->oublier($commande);
            $this->purgerCaches($commande->institut_id);

            return $vente;
        });
    }

    /**
     * Annule une commande non encaissée : les ventes déjà réglées deviennent
     * des avoirs, comme pour le pressing et le lavage.
     */
    public function annuler(RestaurantCommande $commande, User $user, ?string $motif = null): void
    {
        if ($commande->statut === 'annulee') {
            throw new \InvalidArgumentException('Cette commande est déjà annulée.');
        }

        if ($commande->statut_paiement === 'paye') {
            throw new \InvalidArgumentException('Une commande entièrement payée ne peut plus être annulée : créez un avoir.');
        }

        DB::transaction(function () use ($commande, $user, $motif) {
            foreach ($commande->ventes()->where('statut', 'validee')->get() as $vente) {
                app(AvoirService::class)->creer([
                    'institut_id' => $commande->institut_id,
                    'vente_id' => $vente->id,
                    'client_id' => $commande->client_id,
                    'user_id' => $user->id,
                    'montant' => (int) $vente->total,
                    'motif' => 'Annulation commande '.$commande->numero,
                ]);

                $vente->update([
                    'statut' => 'annulee',
                    'motif_annulation' => 'Annulation commande '.$commande->numero,
                    'annulee_le' => now(),
                    'annulee_par' => $user->id,
                ]);
            }

            // Les produits déjà sortis du stock reviennent au frigo.
            foreach ($commande->lignes()->whereNotNull('produit_id')->get() as $ligne) {
                $this->remettreEnStock($ligne, 'Annulation commande '.$commande->numero);
            }

            $commande->statut = 'annulee';
            $commande->annule_le = now();
            $commande->annule_par = $user->id;
            $commande->motif_annulation = $motif;
            $commande->save();

            RestaurantCommandeStatut::create([
                'commande_id' => $commande->id,
                'statut' => 'annulee',
                'user_id' => $user->id,
                'commentaire' => $motif,
            ]);

            app(RestaurantTicketPdfService::class)->oublier($commande);
            $this->purgerCaches($commande->institut_id);
        });
    }

    // ── Interne ──────────────────────────────────────────────────────────────

    /**
     * Crée une ligne de commande. Le prix vient toujours de la base : un prix
     * posté par le navigateur n'est accepté que pour un admin / gérant.
     */
    private function creerLigne(
        RestaurantCommande $commande,
        array $donnees,
        string $institutId,
        User $user
    ): RestaurantCommandeLigne {
        if (! empty($donnees['produit_id'])) {
            return $this->creerLigneProduit($commande, $donnees, $institutId);
        }

        $prestation = null;

        if (! empty($donnees['prestation_id'])) {
            $prestation = Prestation::withoutGlobalScopes()
                ->where('institut_id', $institutId)
                ->where('id', $donnees['prestation_id'])
                ->first();

            if (! $prestation) {
                throw new \InvalidArgumentException('Ce plat est introuvable dans le menu.');
            }
        }

        $prix = (int) ($prestation->prix ?? 0);
        $prixForce = $donnees['prix_unitaire'] ?? null;

        // Pas de plat au catalogue : la désignation libre fait foi, avec son
        // prix pour un admin / gérant (plat du jour, extra).
        if (! $prestation && ! in_array($user->role, ['admin', 'gerant'], true)) {
            throw new \InvalidArgumentException('Choisissez un plat du menu.');
        }

        if (in_array($user->role, ['admin', 'gerant'], true)
            && $prixForce !== null && $prixForce !== ''
            && (int) $prixForce !== $prix) {
            $prix = max(0, (int) $prixForce);
        }

        return $commande->lignes()->create([
            'prestation_id' => $prestation?->id,
            'designation' => $prestation?->nom ?? ($donnees['designation'] ?? 'Article'),
            'quantite' => max(1, (int) ($donnees['quantite'] ?? 1)),
            'prix_unitaire' => $prix,
            'statut' => 'en_attente',
            'notes' => $donnees['notes'] ?? null,
        ]);
    }

    /**
     * Ligne « bar » : un produit du catalogue (vin, bière, soda…).
     *
     * Le stock sort à la saisie : une rupture se voit tout de suite, pas au
     * moment de l'addition, et le stock affiché reste le reflet du frigo. Rien
     * n'est à préparer, donc la ligne naît `servi` et ne part jamais en cuisine.
     */
    private function creerLigneProduit(
        RestaurantCommande $commande,
        array $donnees,
        string $institutId
    ): RestaurantCommandeLigne {
        $produit = Produit::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->where('id', $donnees['produit_id'])
            ->first();

        if (! $produit) {
            throw new \InvalidArgumentException('Ce produit est introuvable dans le catalogue.');
        }

        if (! $produit->actif) {
            throw new \InvalidArgumentException('« '.$produit->nom.' » est désactivé du catalogue.');
        }

        $quantite = max(1, (int) ($donnees['quantite'] ?? 1));

        try {
            app(StockService::class)->sortir($produit, $quantite, [
                'type' => StockService::SORTIE_VENTE,
                'motif' => StockService::MOTIF_COMMANDE,
                'note' => 'Commande '.$commande->numero,
                'prix_unitaire' => $produit->cout_unitaire,
            ]);
        } catch (StockInsuffisantException $e) {
            // Message du service : « Stock insuffisant pour X (disponible : 0…) ».
            throw new \InvalidArgumentException($e->getMessage());
        }

        return $commande->lignes()->create([
            'produit_id' => $produit->id,
            'designation' => $produit->nom,
            'quantite' => $quantite,
            'prix_unitaire' => (int) ($produit->prix_promo ?: $produit->prix_vente),
            'statut' => 'servi',
            'notes' => $donnees['notes'] ?? null,
        ]);
    }

    /**
     * Rend au stock la quantité d'une ligne produit (retrait, annulation).
     */
    private function remettreEnStock(RestaurantCommandeLigne $ligne, string $note): void
    {
        if (! $ligne->produit_id) {
            return;
        }

        $produit = Produit::withoutGlobalScopes()->find($ligne->produit_id);

        if (! $produit) {
            return;
        }

        app(StockService::class)->entrer($produit, (int) $ligne->quantite, [
            'type' => StockService::ANNULATION_VENTE,
            'note' => $note,
        ]);
    }

    private function resoudreTable(array $data, string $institutId, string $type): ?RestaurantTable
    {
        if ($type !== 'sur_place') {
            return null;
        }

        if (empty($data['table_id'])) {
            throw new \InvalidArgumentException('Choisissez une table pour un service sur place.');
        }

        $table = RestaurantTable::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->where('id', $data['table_id'])
            ->first();

        if (! $table) {
            throw new \InvalidArgumentException('Cette table est introuvable.');
        }

        if (! $table->active) {
            throw new \InvalidArgumentException('Cette table est désactivée.');
        }

        return $table;
    }

    private function resoudreClient(array $data, string $institutId): ?Client
    {
        if (! empty($data['client_id'])) {
            $client = Client::withoutGlobalScopes()
                ->where('institut_id', $institutId)
                ->where('id', $data['client_id'])
                ->first();

            if ($client) {
                return $client;
            }
        }

        $telephone = trim((string) ($data['client_telephone'] ?? ''));
        $nom = trim((string) ($data['client_nom'] ?? ''));

        if ($telephone === '' || $nom === '') {
            return null;
        }

        $existant = Client::trouverParTelephoneOuEmail($institutId, $telephone, null);

        if ($existant) {
            return $existant;
        }

        $morceaux = preg_split('/\s+/', $nom, 2);

        return Client::create([
            'institut_id' => $institutId,
            'type_client' => 'personne_physique',
            'prenom' => $morceaux[0] ?: 'Client',
            'nom' => $morceaux[1] ?? '',
            'telephone' => $telephone,
            'actif' => true,
            'points_fidelite' => 0,
        ]);
    }

    /** Numéro séquentiel par établissement et par jour : R-YYMMDD-0001. */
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

        DashboardController::purgerCache($institutId);
    }
}
