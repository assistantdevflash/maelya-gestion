<?php

namespace App\Services;

use App\Http\Controllers\Dashboard\DashboardController;
use App\Mail\PressingDepotPret;
use App\Models\Avoir;
use App\Models\Client;
use App\Models\CodeReduction;
use App\Models\CodeReductionUtilisation;
use App\Models\PressingDepot;
use App\Models\PressingDepotRetrait;
use App\Models\PressingDepotStatut;
use App\Models\User;
use App\Models\Vente;
use App\Support\TarificationPressing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class PressingService
{
    public const MODES_PAIEMENT = ['cash', 'mobile_money', 'carte'];

    /**
     * Crée un dépôt pressing avec ses lignes et, si demandé, l'encaissement
     * initial. Le total est toujours recalculé côté serveur.
     */
    public function creerDepot(array $data, User $user): PressingDepot
    {
        $institutId = session('current_institut_id', $user->institut_id);

        return DB::transaction(function () use ($data, $user, $institutId) {
            $client = $this->resoudreClient($data, $institutId);

            $depot = PressingDepot::create([
                'institut_id' => $institutId,
                'client_id' => $client?->id,
                'user_id' => $user->id,
                'numero' => $this->genererNumero($institutId),
                'statut' => 'depose',
                'statut_paiement' => 'impaye',
                'date_depot' => now(),
                'date_retrait_prevue' => $data['date_retrait_prevue'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['lignes'] as $ligne) {
                // Un prix saisi prime ; sinon il se compose des services cochés.
                $prixUnitaire = isset($ligne['prix_unitaire'])
                    ? max(0, (int) $ligne['prix_unitaire'])
                    : TarificationPressing::prixUnitaire(
                        $ligne['prestation_id'] ?? null,
                        (array) ($ligne['options'] ?? []),
                        $institutId
                    );

                $depot->lignes()->create([
                    'prestation_id' => $ligne['prestation_id'] ?? null,
                    'designation' => $ligne['designation'],
                    'type_piece' => $ligne['type_piece'] ?? null,
                    'quantite' => max(1, (int) ($ligne['quantite'] ?? 1)),
                    'prix_unitaire' => $prixUnitaire,
                    'options' => $ligne['options'] ?? null,
                    'observations' => $ligne['observations'] ?? null,
                ]);
            }

            // Remise : un code de réduction ou un avoir peut solder tout ou
            // partie du dépôt. Le prix net devient le montant total.
            $remise = 0;
            $code = null;

            if (! empty($data['code_reduction'])) {
                $brut = (int) $depot->lignes()->sum('sous_total');
                $code = $this->resoudreCodeReduction(
                    (string) $data['code_reduction'],
                    $brut,
                    $client?->id,
                    $institutId
                );

                $remise = $code->calculerRemise($brut);
                $depot->remise = $remise;
                $depot->code_reduction_id = $code->id;
                $depot->save();
            }

            $depot->recalculerTotal();

            if ($code) {
                $this->enregistrerUtilisationCode($depot, $code, $client?->id);
            }

            if ((int) ($data['montant_paye'] ?? 0) > $depot->montant_total) {
                throw new \InvalidArgumentException('Le montant encaissé dépasse le total après remise.');
            }

            $montantPaye = max(0, (int) ($data['montant_paye'] ?? 0));

            if ($montantPaye > 0) {
                $this->encaisser(
                    $depot,
                    $montantPaye,
                    $data['mode_paiement'] ?? 'cash',
                    $data['reference_paiement'] ?? null,
                    $user
                );
            }

            PressingDepotStatut::create([
                'depot_id' => $depot->id,
                'statut' => 'depose',
                'user_id' => $user->id,
                'commentaire' => 'Dépôt créé',
            ]);

            $this->purgerCaches($institutId);

            return $depot->fresh(['lignes', 'client', 'user', 'ventes']);
        });
    }

    /**
     * Enregistre un encaissement et crée la vente correspondante.
     *
     * On réutilise la table `ventes` pour que le chiffre d'affaires, les
     * rapports et les tickets PDF existants restent cohérents.
     */
    public function encaisser(
        PressingDepot $depot,
        int $montant,
        string $mode,
        ?string $reference,
        User $user
    ): Vente {
        if ($depot->statut === 'annule') {
            throw new \InvalidArgumentException('Impossible d’encaisser un dépôt annulé.');
        }

        if ($montant <= 0) {
            throw new \InvalidArgumentException('Le montant doit être supérieur à zéro.');
        }

        if ($montant > $depot->montant_restant) {
            throw new \InvalidArgumentException('Le montant dépasse le reste à payer.');
        }

        if (! in_array($mode, self::MODES_PAIEMENT, true)) {
            $mode = 'cash';
        }

        return DB::transaction(function () use ($depot, $montant, $mode, $reference, $user) {
            $vente = Vente::create([
                'institut_id' => $depot->institut_id,
                'client_id' => $depot->client_id,
                'pressing_depot_id' => $depot->id,
                'user_id' => $user->id,
                'total' => $montant,
                'montant_paye' => $montant,
                'mode_paiement' => $mode,
                'reference_paiement' => $reference,
                'statut' => 'validee',
                'montant_cash' => $mode === 'cash' ? $montant : 0,
                'montant_mobile' => $mode === 'mobile_money' ? $montant : 0,
                'montant_carte' => $mode === 'carte' ? $montant : 0,
                'notes' => 'Encaissement dépôt pressing '.$depot->numero,
                'ip_address' => request()->ip(),
            ]);

            $vente->items()->create([
                'type' => 'libre',
                'item_id' => null,
                'type_libre' => 'prestation',
                'nom_snapshot' => 'Dépôt pressing '.$depot->numero,
                'prix_snapshot' => $montant,
                'quantite' => 1,
                'sous_total' => $montant,
            ]);

            // Le code de réduction du dépôt est rattaché à la première vente
            // encaissée, pour que l'historique des remises reste lisible.
            if ($depot->code_reduction_id) {
                CodeReductionUtilisation::query()
                    ->where('pressing_depot_id', $depot->id)
                    ->whereNull('vente_id')
                    ->update(['vente_id' => $vente->id]);
            }

            $depot->montant_paye = (int) $depot->montant_paye + $montant;
            $depot->recalculerPaiement();

            app(PressingTicketPdfService::class)->oublier($depot);
            $this->purgerCaches($depot->institut_id);

            return $vente;
        });
    }

    /**
     * Enregistre un retrait, total ou partiel, des articles sélectionnés.
     *
     * @param  array<string, int>  $lignes  [id_ligne => quantité à retirer]
     */
    public function retirerPartiellement(
        PressingDepot $depot,
        array $lignes,
        User $user,
        ?string $commentaire = null
    ): PressingDepot {
        if (! in_array($depot->statut, ['pret', 'partiellement_retire'], true)) {
            throw new \InvalidArgumentException('Seul un dépôt prêt peut être retiré.');
        }

        $depot->loadMissing('lignes');

        $selection = collect($lignes)
            ->map(fn ($quantite, $ligneId) => [
                'id' => (string) $ligneId,
                'quantite' => (int) $quantite,
            ])
            ->filter(fn ($item) => $item['quantite'] > 0);

        if ($selection->isEmpty()) {
            throw new \InvalidArgumentException('Sélectionnez au moins un article à retirer.');
        }

        foreach ($selection as $item) {
            $ligne = $depot->lignes->firstWhere('id', $item['id']);

            if (! $ligne) {
                throw new \InvalidArgumentException('Article introuvable dans ce dépôt.');
            }

            if ($item['quantite'] > $ligne->quantite_restante) {
                throw new \InvalidArgumentException(
                    'La quantité à retirer dépasse le reste pour « '.$ligne->designation.' ».'
                );
            }
        }

        return DB::transaction(function () use ($depot, $selection, $user, $commentaire) {
            $details = [];

            foreach ($selection as $item) {
                $ligne = $depot->lignes->firstWhere('id', $item['id']);
                $ligne->quantite_retiree = (int) $ligne->quantite_retiree + $item['quantite'];
                $ligne->save();

                $details[] = [
                    'ligne_id' => $ligne->id,
                    'designation' => $ligne->designation,
                    'quantite' => $item['quantite'],
                ];
            }

            PressingDepotRetrait::create([
                'depot_id' => $depot->id,
                'user_id' => $user->id,
                'lignes' => $details,
                'commentaire' => $commentaire,
            ]);

            $depot->load('lignes');
            $toutRetire = $depot->lignes->every(fn ($ligne) => $ligne->quantite_restante === 0);

            $depot->statut = $toutRetire ? 'retire' : 'partiellement_retire';

            if ($toutRetire) {
                $depot->retire_le = now();
            }

            $depot->save();

            $resume = collect($details)
                ->map(fn ($detail) => $detail['quantite'].'× '.$detail['designation'])
                ->implode(', ');

            PressingDepotStatut::create([
                'depot_id' => $depot->id,
                'statut' => $depot->statut,
                'user_id' => $user->id,
                'commentaire' => $commentaire ?: ($toutRetire ? 'Retrait complet : ' : 'Retrait partiel : ').$resume,
            ]);

            app(PressingTicketPdfService::class)->oublier($depot);
            $this->purgerCaches($depot->institut_id);

            return $depot->fresh(['lignes', 'client', 'statuts', 'retraits', 'ventes']);
        });
    }

    /**
     * Change le statut d'un dépôt en respectant les transitions autorisées.
     */
    public function changerStatut(
        PressingDepot $depot,
        string $statut,
        User $user,
        ?string $commentaire = null
    ): PressingDepot {
        if (! array_key_exists($statut, PressingDepot::STATUTS)) {
            throw new \InvalidArgumentException('Statut inconnu.');
        }

        if (! $depot->peutPasserA($statut)) {
            throw new \InvalidArgumentException('Transition de statut non autorisée.');
        }

        DB::transaction(function () use ($depot, $statut, $user, $commentaire) {
            $depot->statut = $statut;

            if ($statut === 'retire') {
                $depot->retire_le = now();
            }

            $depot->save();

            PressingDepotStatut::create([
                'depot_id' => $depot->id,
                'statut' => $statut,
                'user_id' => $user->id,
                'commentaire' => $commentaire,
            ]);

            if ($statut === 'pret') {
                $this->notifierClientPret($depot->fresh(['client', 'institut', 'lignes']));
            }

            app(PressingTicketPdfService::class)->oublier($depot);
            $this->purgerCaches($depot->institut_id);
        });

        return $depot->fresh(['lignes', 'client', 'statuts', 'ventes']);
    }

    /**
     * Annule un dépôt. Les ventes déjà encaissées sont annulées et
     * transformées en avoirs, pour ne pas fausser la caisse.
     */
    public function annuler(PressingDepot $depot, User $user, ?string $motif = null): void
    {
        if ($depot->estTermine()) {
            throw new \InvalidArgumentException('Ce dépôt ne peut plus être annulé.');
        }

        if ($depot->aDesArticlesRetires()) {
            throw new \InvalidArgumentException('Impossible d’annuler un dépôt dont des articles ont déjà été retirés.');
        }

        DB::transaction(function () use ($depot, $user, $motif) {
            foreach ($depot->ventes()->where('statut', 'validee')->get() as $vente) {
                app(AvoirService::class)->creer([
                    'institut_id' => $depot->institut_id,
                    'vente_id' => $vente->id,
                    'client_id' => $depot->client_id,
                    'user_id' => $user->id,
                    'montant' => (int) $vente->total,
                    'motif' => 'Annulation dépôt pressing '.$depot->numero,
                ]);

                $vente->update([
                    'statut' => 'annulee',
                    'motif_annulation' => 'Annulation dépôt pressing '.$depot->numero,
                    'annulee_le' => now(),
                    'annulee_par' => $user->id,
                ]);
            }

            $this->libererCodeReduction($depot);

            $depot->statut = 'annule';
            $depot->annule_le = now();
            $depot->annule_par = $user->id;
            $depot->motif_annulation = $motif;
            $depot->save();

            PressingDepotStatut::create([
                'depot_id' => $depot->id,
                'statut' => 'annule',
                'user_id' => $user->id,
                'commentaire' => $motif,
            ]);

            app(PressingTicketPdfService::class)->oublier($depot);
            $this->purgerCaches($depot->institut_id);
        });
    }

    /**
     * Vérifie un code de réduction ou un avoir pour un montant brut.
     *
     * @throws \InvalidArgumentException si le code est inconnu ou inutilisable
     */
    public function resoudreCodeReduction(string $code, int $brut, ?string $clientId, string $institutId): CodeReduction
    {
        $code = strtoupper(trim($code));

        if ($code === '') {
            throw new \InvalidArgumentException('Saisissez un code de réduction.');
        }

        $reduction = CodeReduction::query()
            ->where('institut_id', $institutId)
            ->where('code', $code)
            ->first();

        if (! $reduction) {
            throw new \InvalidArgumentException('Code de réduction inconnu.');
        }

        $erreur = $reduction->validerPourTotal($brut, $clientId);

        if ($erreur) {
            throw new \InvalidArgumentException($erreur);
        }

        return $reduction;
    }

    /**
     * Trace l'usage du code sur le dépôt : compteur, historique et avoir lié.
     */
    private function enregistrerUtilisationCode(PressingDepot $depot, CodeReduction $code, ?string $clientId): void
    {
        CodeReductionUtilisation::create([
            'code_reduction_id' => $code->id,
            'institut_id' => $depot->institut_id,
            'pressing_depot_id' => $depot->id,
            'client_id' => $clientId,
            'code' => $code->code,
            'montant_remise' => (int) $depot->remise,
        ]);

        $code->increment('nb_utilisations');

        // Un avoir passe de « émis » à « utilisé » dès qu'il sert de remise.
        Avoir::query()
            ->where('code_reduction_id', $code->id)
            ->where('statut', 'emis')
            ->update(['statut' => 'utilise']);
    }

    /**
     * Rend le code disponible lorsque le dépôt est annulé : le compteur
     * redescend, l'historique est retiré et l'avoir redevient utilisable.
     */
    private function libererCodeReduction(PressingDepot $depot): void
    {
        if (! $depot->code_reduction_id) {
            return;
        }

        $utilisations = CodeReductionUtilisation::query()
            ->where('pressing_depot_id', $depot->id)
            ->get();

        if ($utilisations->isEmpty()) {
            return;
        }

        foreach ($utilisations as $utilisation) {
            $utilisation->delete();
        }

        $code = CodeReduction::query()->find($depot->code_reduction_id);

        if (! $code) {
            return;
        }

        $code->update(['nb_utilisations' => max(0, (int) $code->nb_utilisations - $utilisations->count())]);

        $encoreUtilise = CodeReductionUtilisation::query()
            ->where('code_reduction_id', $code->id)
            ->exists();

        if (! $encoreUtilise) {
            Avoir::query()
                ->where('code_reduction_id', $code->id)
                ->where('statut', 'utilise')
                ->update(['statut' => 'emis']);
        }
    }

    /**
     * Retrouve ou crée le client associé au dépôt.
     *
     * - `client_id` : client existant de l'établissement ;
     * - `client_telephone` / `client_nom` : création rapide, sans doublon.
     */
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

        if ($telephone === '' && $nom === '') {
            return null;
        }

        if ($telephone !== '') {
            $existant = Client::trouverParTelephoneOuEmail($institutId, $telephone, null);

            if ($existant) {
                return $existant;
            }
        }

        // La colonne `telephone` est obligatoire : sans numéro, on reste sur
        // un dépôt anonyme plutôt que de créer une fiche incomplète.
        if ($telephone === '') {
            return null;
        }

        $morceaux = preg_split('/\s+/', $nom !== '' ? $nom : 'Client Pressing', 2);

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

    /**
     * Numéro séquentiel par établissement et par jour : P-YYMMDD-0001.
     */
    private function genererNumero(string $institutId): string
    {
        $prefix = 'P-'.now()->format('ymd').'-';

        $dernier = PressingDepot::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->where('numero', 'like', $prefix.'%')
            ->lockForUpdate()
            ->max('numero');

        $sequence = $dernier
            ? ((int) substr($dernier, strlen($prefix))) + 1
            : 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    private function notifierClientPret(PressingDepot $depot): void
    {
        $client = $depot->client;

        if (! $client || empty($client->email)) {
            return;
        }

        try {
            Mail::to($client->email)->send(new PressingDepotPret($depot));
        } catch (\Throwable $e) {
            // Une notification ne doit jamais faire échouer un changement de statut.
            Log::warning('[Pressing] Notification de disponibilité impossible : '.$e->getMessage());
        }
    }

    private function purgerCaches(string $institutId): void
    {
        Cache::forget('sidebar_pressing_retraits_'.$institutId);

        DashboardController::purgerCache($institutId);
    }
}
