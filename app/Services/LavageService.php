<?php

namespace App\Services;

use App\Http\Controllers\Dashboard\DashboardController;
use App\Models\Client;
use App\Models\LavageAbonnement;
use App\Models\LavageAbonnementUtilisation;
use App\Models\LavageCategorieVehicule;
use App\Models\LavagePassage;
use App\Models\LavagePassageStatut;
use App\Models\LavageVehicule;
use App\Models\Prestation;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LavageService
{
    public const MODES_PAIEMENT = ['cash', 'mobile_money', 'carte'];

    /**
     * Crée un passage de lavage : véhicule, formules, laveur et encaissement
     * éventuel. Les prix sont toujours relus en base, jamais ceux du formulaire.
     */
    public function creerPassage(array $data, User $user): LavagePassage
    {
        $institutId = session('current_institut_id', $user->institut_id);

        return DB::transaction(function () use ($data, $user, $institutId) {
            $client = $this->resoudreClient($data, $institutId);
            $vehicule = $this->resoudreVehicule($data, $client, $institutId);

            $abonnement = null;

            if (! empty($data['abonnement_id'])) {
                $abonnement = LavageAbonnement::withoutGlobalScopes()
                    ->where('institut_id', $institutId)
                    ->where('id', $data['abonnement_id'])
                    ->first();
            }

            $passage = LavagePassage::create([
                'institut_id' => $institutId,
                'client_id' => $client?->id,
                'vehicule_id' => $vehicule?->id,
                'user_id' => $user->id,
                'employe_id' => $data['employe_id'] ?? null,
                'numero' => $this->genererNumero($institutId),
                'code_suivi' => $this->genererCodeSuivi(),
                'statut' => 'en_attente',
                'statut_paiement' => 'impaye',
                'date_passage' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            // Un admin / gérant peut ajuster le prix proposé par la grille.
            $prixLibre = in_array($user->role, ['admin', 'gerant'], true);

            $lignes = $data['lignes'] ?? [];

            if ($lignes === [] && $abonnement) {
                // Lavage réglé par un carnet : la prestation vient du carnet.
                $prestationCarnet = $abonnement->prestation_id
                    ? Prestation::withoutGlobalScopes()
                        ->with('lavagePrix')
                        ->where('institut_id', $institutId)
                        ->find($abonnement->prestation_id)
                    : null;

                $prixCarnet = $prestationCarnet
                    ? $prestationCarnet->prixPourCategorie($vehicule?->categorie_vehicule_id)
                    : intdiv((int) $abonnement->prix_total, max(1, (int) $abonnement->nb_lavages));

                $lignes = [[
                    'prestation_id' => $prestationCarnet?->id,
                    'designation' => $prestationCarnet?->nom ?? $abonnement->libelle,
                    'quantite' => 1,
                    'prix_unitaire' => $prixCarnet,
                ]];
            }

            foreach ($lignes as $ligne) {
                $prestation = null;

                if (! empty($ligne['prestation_id'])) {
                    $prestation = Prestation::withoutGlobalScopes()
                        ->with('lavagePrix')
                        ->where('institut_id', $institutId)
                        ->where('id', $ligne['prestation_id'])
                        ->first();
                }

                $prix = $this->prixUnitaire(
                    $prestation,
                    $vehicule?->categorie_vehicule_id,
                    $ligne['prix_unitaire'] ?? null,
                    $prixLibre
                );

                $passage->lignes()->create([
                    'prestation_id' => $prestation?->id,
                    'designation' => $prestation?->nom ?? ($ligne['designation'] ?? 'Lavage'),
                    'quantite' => max(1, (int) ($ligne['quantite'] ?? 1)),
                    'prix_unitaire' => $prix,
                    'observations' => $ligne['observations'] ?? null,
                ]);
            }

            $passage->recalculerTotal();

            if ($abonnement) {
                // Lavage déjà payé : il consomme le carnet au lieu d'encaisser.
                $this->consommerAbonnement($passage, $abonnement, $user);
            } else {
                $montantPaye = max(0, (int) ($data['montant_paye'] ?? 0));

                if ($montantPaye > 0) {
                    $this->encaisser(
                        $passage,
                        $montantPaye,
                        $data['mode_paiement'] ?? 'cash',
                        $data['reference_paiement'] ?? null,
                        $user
                    );
                }
            }

            LavagePassageStatut::create([
                'passage_id' => $passage->id,
                'statut' => 'en_attente',
                'user_id' => $user->id,
                'commentaire' => 'Lavage enregistré',
            ]);

            $this->purgerCaches($institutId);

            return $passage->fresh(['lignes', 'client', 'vehicule', 'employe', 'user', 'ventes', 'abonnement']);
        });
    }

    /**
     * Encaissement : crée une vente réelle pour rester cohérent avec la caisse,
     * les rapports et les exports existants.
     */
    public function encaisser(
        LavagePassage $passage,
        int $montant,
        string $mode,
        ?string $reference,
        User $user
    ): Vente {
        if ($passage->statut === 'annule') {
            throw new \InvalidArgumentException('Impossible d’encaisser un lavage annulé.');
        }

        if ($montant <= 0) {
            throw new \InvalidArgumentException('Le montant doit être supérieur à zéro.');
        }

        if ($montant > $passage->montant_restant) {
            throw new \InvalidArgumentException('Le montant dépasse le reste à payer.');
        }

        if (! in_array($mode, self::MODES_PAIEMENT, true)) {
            $mode = 'cash';
        }

        return DB::transaction(function () use ($passage, $montant, $mode, $reference, $user) {
            $vente = Vente::create([
                'institut_id' => $passage->institut_id,
                'client_id' => $passage->client_id,
                'lavage_passage_id' => $passage->id,
                'user_id' => $user->id,
                'total' => $montant,
                'montant_paye' => $montant,
                'mode_paiement' => $mode,
                'reference_paiement' => $reference,
                'statut' => 'validee',
                'montant_cash' => $mode === 'cash' ? $montant : 0,
                'montant_mobile' => $mode === 'mobile_money' ? $montant : 0,
                'montant_carte' => $mode === 'carte' ? $montant : 0,
                'notes' => 'Encaissement lavage '.$passage->numero,
                'ip_address' => request()->ip(),
            ]);

            $vente->items()->create([
                'type' => 'libre',
                'item_id' => null,
                'type_libre' => 'prestation',
                'nom_snapshot' => 'Lavage '.$passage->numero,
                'prix_snapshot' => $montant,
                'quantite' => 1,
                'sous_total' => $montant,
            ]);

            $passage->montant_paye = (int) $passage->montant_paye + $montant;
            $passage->recalculerPaiement();

            app(LavageTicketPdfService::class)->oublier($passage);
            $this->purgerCaches($passage->institut_id);

            return $vente;
        });
    }

    /**
     * Change le statut d'un passage en respectant en_attente → en_cours → termine.
     */
    public function changerStatut(
        LavagePassage $passage,
        string $statut,
        User $user,
        ?string $commentaire = null,
        ?string $employeId = null
    ): LavagePassage {
        if (! array_key_exists($statut, LavagePassage::STATUTS)) {
            throw new \InvalidArgumentException('Statut inconnu.');
        }

        if (! $passage->peutPasserA($statut)) {
            throw new \InvalidArgumentException('Transition de statut non autorisée.');
        }

        DB::transaction(function () use ($passage, $statut, $user, $commentaire, $employeId) {
            $passage->statut = $statut;

            if ($employeId !== null) {
                $passage->employe_id = $employeId !== '' ? $employeId : null;
            } elseif ($statut === 'en_cours' && $passage->employe_id === null && $user->role === 'employe') {
                // Le laveur qui démarre le lavage devient l'employé affecté.
                $passage->employe_id = $user->id;
            }

            if ($statut === 'termine') {
                $passage->termine_le = now();
            }

            $passage->save();

            LavagePassageStatut::create([
                'passage_id' => $passage->id,
                'statut' => $statut,
                'user_id' => $user->id,
                'commentaire' => $commentaire,
            ]);

            app(LavageTicketPdfService::class)->oublier($passage);
            $this->purgerCaches($passage->institut_id);
        });

        return $passage->fresh(['lignes', 'client', 'vehicule', 'employe', 'statuts', 'ventes']);
    }

    /**
     * Annule un lavage non terminé. Les encaissements déjà faits sont
     * transformés en avoirs et le carnet éventuellement consommé est recrédité.
     */
    public function annuler(LavagePassage $passage, User $user, ?string $motif = null): void
    {
        if ($passage->estTermine()) {
            throw new \InvalidArgumentException('Ce lavage ne peut plus être annulé.');
        }

        DB::transaction(function () use ($passage, $user, $motif) {
            foreach ($passage->ventes()->where('statut', 'validee')->get() as $vente) {
                app(AvoirService::class)->creer([
                    'institut_id' => $passage->institut_id,
                    'vente_id' => $vente->id,
                    'client_id' => $passage->client_id,
                    'user_id' => $user->id,
                    'montant' => (int) $vente->total,
                    'motif' => 'Annulation lavage '.$passage->numero,
                ]);

                $vente->update([
                    'statut' => 'annulee',
                    'motif_annulation' => 'Annulation lavage '.$passage->numero,
                    'annulee_le' => now(),
                    'annulee_par' => $user->id,
                ]);
            }

            if ($passage->abonnement_id) {
                $this->recrediterAbonnement($passage);
            }

            $passage->statut = 'annule';
            $passage->annule_le = now();
            $passage->annule_par = $user->id;
            $passage->motif_annulation = $motif;
            $passage->save();

            LavagePassageStatut::create([
                'passage_id' => $passage->id,
                'statut' => 'annule',
                'user_id' => $user->id,
                'commentaire' => $motif,
            ]);

            app(LavageTicketPdfService::class)->oublier($passage);
            $this->purgerCaches($passage->institut_id);
        });
    }

    /**
     * Vend un carnet de lavages : abonnement + vente réelle du pack.
     */
    public function vendreAbonnement(array $data, User $user): LavageAbonnement
    {
        $institutId = session('current_institut_id', $user->institut_id);

        return DB::transaction(function () use ($data, $user, $institutId) {
            $client = $this->resoudreClient($data, $institutId);
            $vehicule = $this->resoudreVehicule($data, $client, $institutId);

            if (! $vehicule) {
                throw new \InvalidArgumentException('Renseignez la plaque du véhicule pour le carnet.');
            }

            $prestation = null;

            if (! empty($data['prestation_id'])) {
                $prestation = Prestation::withoutGlobalScopes()
                    ->where('institut_id', $institutId)
                    ->where('id', $data['prestation_id'])
                    ->first();
            }

            $prixTotal = max(0, (int) ($data['prix_total'] ?? 0));
            $vente = null;

            if ($prixTotal > 0) {
                $mode = in_array($data['mode_paiement'] ?? 'cash', self::MODES_PAIEMENT, true)
                    ? $data['mode_paiement']
                    : 'cash';

                $vente = Vente::create([
                    'institut_id' => $institutId,
                    'client_id' => $client?->id,
                    'user_id' => $user->id,
                    'total' => $prixTotal,
                    'montant_paye' => $prixTotal,
                    'mode_paiement' => $mode,
                    'reference_paiement' => $data['reference_paiement'] ?? null,
                    'statut' => 'validee',
                    'montant_cash' => $mode === 'cash' ? $prixTotal : 0,
                    'montant_mobile' => $mode === 'mobile_money' ? $prixTotal : 0,
                    'montant_carte' => $mode === 'carte' ? $prixTotal : 0,
                    'notes' => 'Carnet de lavages',
                    'ip_address' => request()->ip(),
                ]);

                $vente->items()->create([
                    'type' => 'libre',
                    'item_id' => null,
                    'type_libre' => 'prestation',
                    'nom_snapshot' => $data['libelle'] ?? 'Carnet de lavages',
                    'prix_snapshot' => $prixTotal,
                    'quantite' => 1,
                    'sous_total' => $prixTotal,
                ]);
            }

            $abonnement = LavageAbonnement::create([
                'institut_id' => $institutId,
                'client_id' => $client?->id,
                'vehicule_id' => $vehicule->id,
                'prestation_id' => $prestation?->id,
                'user_id' => $user->id,
                'libelle' => $data['libelle'] ?? 'Carnet de lavages',
                'nb_lavages' => max(1, (int) $data['nb_lavages']),
                'lavages_utilises' => 0,
                'prix_total' => $prixTotal,
                'statut' => 'actif',
                'achete_le' => now(),
                'expire_le' => $data['expire_le'] ?? null,
            ]);

            if ($vente) {
                // La vente porte l'abonnement : le CA est reconnu une seule fois.
                $abonnement->vente_id = $vente->id;
                $abonnement->save();

                $vente->update(['lavage_abonnement_id' => $abonnement->id]);
            }

            $this->purgerCaches($institutId);

            return $abonnement->fresh(['client', 'vehicule', 'prestation']);
        });
    }

    /**
     * Consomme un lavage du carnet.
     */
    public function consommerAbonnement(LavagePassage $passage, LavageAbonnement $abonnement, User $user): void
    {
        if (! $abonnement->estUtilisable()) {
            throw new \InvalidArgumentException('Ce carnet est épuisé ou expiré.');
        }

        if ($abonnement->institut_id !== $passage->institut_id) {
            throw new \InvalidArgumentException('Ce carnet appartient à un autre établissement.');
        }

        DB::transaction(function () use ($passage, $abonnement, $user) {
            $abonnement->lavages_utilises = (int) $abonnement->lavages_utilises + 1;

            if ($abonnement->solde <= 0) {
                $abonnement->statut = 'epuise';
            }

            $abonnement->save();

            LavageAbonnementUtilisation::create([
                'abonnement_id' => $abonnement->id,
                'passage_id' => $passage->id,
                'user_id' => $user->id,
            ]);

            // Le lavage est prépayé : aucune vente n'est créée.
            $passage->abonnement_id = $abonnement->id;
            $passage->montant_paye = (int) $passage->montant_total;
            $passage->statut_paiement = 'paye';
            $passage->save();
        });
    }

    private function recrediterAbonnement(LavagePassage $passage): void
    {
        $abonnement = LavageAbonnement::withoutGlobalScopes()->find($passage->abonnement_id);

        if (! $abonnement) {
            return;
        }

        $abonnement->lavages_utilises = max(0, (int) $abonnement->lavages_utilises - 1);

        if ($abonnement->statut === 'epuise' && $abonnement->solde > 0) {
            $abonnement->statut = 'actif';
        }

        $abonnement->save();

        LavageAbonnementUtilisation::query()
            ->where('abonnement_id', $abonnement->id)
            ->where('passage_id', $passage->id)
            ->delete();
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

        if ($telephone === '' && $nom === '') {
            return null;
        }

        if ($telephone !== '') {
            $existant = Client::trouverParTelephoneOuEmail($institutId, $telephone, null);

            if ($existant) {
                return $existant;
            }
        }

        if ($telephone === '') {
            return null;
        }

        $morceaux = preg_split('/\s+/', $nom !== '' ? $nom : 'Client Lavage', 2);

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
     * Retrouve le véhicule par son identifiant ou par sa plaque. La plaque est
     * la clé métier : la saisir suffit à créer la fiche.
     */
    private function resoudreVehicule(array $data, ?Client $client, string $institutId): ?LavageVehicule
    {
        if (! empty($data['vehicule_id'])) {
            $vehicule = LavageVehicule::withoutGlobalScopes()
                ->where('institut_id', $institutId)
                ->where('id', $data['vehicule_id'])
                ->first();

            if ($vehicule) {
                if ($client && $vehicule->client_id !== $client->id) {
                    $vehicule->client_id = $client->id;
                    $vehicule->save();
                }

                return $vehicule;
            }
        }

        $plaque = \App\Support\PlaqueCiv::normaliser($data['vehicule_plaque'] ?? '');

        if ($plaque === '') {
            return null;
        }

        $vehicule = LavageVehicule::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->where('plaque', $plaque)
            ->first();

        if ($vehicule) {
            $modifie = false;

            if (! empty($data['categorie_vehicule_id'])) {
                $categorie = LavageCategorieVehicule::withoutGlobalScopes()
                    ->where('institut_id', $institutId)
                    ->where('id', $data['categorie_vehicule_id'])
                    ->first();

                if ($categorie && $vehicule->categorie_vehicule_id !== $categorie->id) {
                    $vehicule->categorie_vehicule_id = $categorie->id;
                    $modifie = true;
                }
            }

            foreach (['marque', 'modele', 'couleur', 'type_vehicule'] as $champ) {
                if (! empty($data['vehicule_'.$champ]) && $vehicule->{$champ} !== $data['vehicule_'.$champ]) {
                    $vehicule->{$champ} = $data['vehicule_'.$champ];
                    $modifie = true;
                }
            }

            if ($client && $vehicule->client_id !== $client->id) {
                $vehicule->client_id = $client->id;
                $modifie = true;
            }

            if ($modifie) {
                $vehicule->save();
            }

            return $vehicule;
        }

        return LavageVehicule::create([
            'institut_id' => $institutId,
            'client_id' => $client?->id,
            'categorie_vehicule_id' => $data['categorie_vehicule_id'] ?? null,
            'plaque' => $plaque,
            'marque' => $data['vehicule_marque'] ?? null,
            'modele' => $data['vehicule_modele'] ?? null,
            'couleur' => $data['vehicule_couleur'] ?? null,
            'type_vehicule' => $data['vehicule_type'] ?? 'citadine',
            'actif' => true,
        ]);
    }

    /**
     * Numéro séquentiel par établissement et par jour : L-YYMMDD-0001.
     */
    private function genererNumero(string $institutId): string
    {
        $prefix = 'L-'.now()->format('ymd').'-';

        $dernier = LavagePassage::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->where('numero', 'like', $prefix.'%')
            ->lockForUpdate()
            ->max('numero');

        $sequence = $dernier ? ((int) substr($dernier, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    private function genererCodeSuivi(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';

        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }

    /**
     * Prix d'une ligne : celui de la grille pour la catégorie du véhicule, avec
     * possibilité pour un admin / gérant de forcer un montant.
     */
    public function prixUnitaire(?Prestation $prestation, ?string $categorieId, mixed $prixForce, bool $prixLibre): int
    {
        if (! $prestation) {
            return max(0, (int) $prixForce);
        }

        $prix = $prestation->prixPourCategorie($categorieId);

        if ($prixLibre && $prixForce !== null && $prixForce !== '' && (int) $prixForce !== $prix) {
            $prix = max(0, (int) $prixForce);
        }

        return $prix;
    }

    private function purgerCaches(string $institutId): void
    {
        Cache::forget('sidebar_lavage_file_'.$institutId);

        DashboardController::purgerCache($institutId);
    }
}
