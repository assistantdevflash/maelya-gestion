<?php

namespace App\Services;

use App\Models\Institut;
use App\Models\LavageAbonnement;
use App\Models\LavagePassage;
use App\Models\PressingDepot;
use App\Models\RestaurantCommande;
use App\Models\SportAbonnement;
use App\Models\SportCours;
use App\Models\SportMembre;
use App\Models\SportPassage;
use App\Models\Vente;
use App\Scopes\InstitutScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Statistiques propres au module métier d'un établissement, pour la fiche
 * établissement de l'espace super admin.
 *
 * Les écrans de statistiques des modules filtrent par l'établissement courant
 * (session) : le super admin, qui consulte n'importe quel établissement,
 * n'entre jamais dans ce contexte. Ici chaque requête est donc cadrée
 * explicitement sur `institut_id` (sans le scope multi-tenant) et reprend les
 * mêmes indicateurs que l'écran du module — mêmes tableaux, mêmes dates de
 * référence — pour que les chiffres concordent d'un écran à l'autre.
 *
 * Retourne null quand l'établissement n'a pas de module métier actif (ou que
 * ses tables ne sont pas encore migrées) : la fiche garde son affichage
 * d'origine.
 */
class ModuleMetierStatistiqueService
{
    /**
     * @return array{module: string, libelle: string, emoji: string, cartes: array<int, array<string, mixed>>, instantanes: array<int, array{label: string, valeur: string}>}|null
     */
    public function pour(Institut $institut): ?array
    {
        $module = $institut->moduleMetier();

        if (! $module) {
            return null;
        }

        $config = (array) config('modules-metier.'.$module, []);

        $stats = match ($module) {
            'pressing' => $this->pressing($institut),
            'lavage_auto' => $this->lavage($institut),
            'restaurant' => $this->restaurant($institut),
            'salle_de_sport' => $this->sport($institut),
            default => null,
        };

        if ($stats === null) {
            return null;
        }

        return [
            'module' => $module,
            'libelle' => $config['libelle'] ?? ucfirst($module),
            'emoji' => $config['emoji'] ?? '📦',
            'cartes' => $stats['cartes'],
            'instantanes' => $stats['instantanes'],
        ];
    }

    // ── Restaurant ───────────────────────────────────────────────────────────

    private function restaurant(Institut $institut): ?array
    {
        if (! Schema::hasTable('restaurant_commandes')) {
            return null;
        }

        $debutMois = now()->startOfMonth();
        $debutJour = now()->startOfDay();

        $commandes = fn () => RestaurantCommande::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->where('statut', '!=', 'annulee');

        $agg = $commandes()->selectRaw(
            'COUNT(*) AS nb_total,
             COALESCE(SUM(couverts), 0) AS couverts_total,
             COALESCE(SUM(montant_total), 0) AS montant_total,
             COUNT(CASE WHEN ouverte_le >= ? THEN 1 END) AS nb_mois,
             COALESCE(SUM(CASE WHEN ouverte_le >= ? THEN couverts ELSE 0 END), 0) AS couverts_mois,
             COALESCE(SUM(CASE WHEN ouverte_le >= ? THEN montant_total ELSE 0 END), 0) AS montant_mois,
             COUNT(CASE WHEN ouverte_le >= ? THEN 1 END) AS nb_jour,
             COALESCE(SUM(CASE WHEN ouverte_le >= ? THEN couverts ELSE 0 END), 0) AS couverts_jour,
             COALESCE(SUM(CASE WHEN ouverte_le >= ? THEN montant_total ELSE 0 END), 0) AS montant_jour',
            [$debutMois, $debutMois, $debutMois, $debutJour, $debutJour, $debutJour]
        )->first();

        $ticket = fn (int $montant, int $nb) => $nb > 0 ? (int) round($montant / $nb) : 0;

        $annulees = RestaurantCommande::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->where('statut', 'annulee')
            ->selectRaw(
                'COUNT(*) AS total,
                 COUNT(CASE WHEN ouverte_le >= ? THEN 1 END) AS mois,
                 COUNT(CASE WHEN ouverte_le >= ? THEN 1 END) AS jour',
                [$debutMois, $debutJour]
            )->first();

        $recette = Vente::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->whereNotNull('restaurant_commande_id')
            ->where('statut', 'validee')
            ->selectRaw(
                'COALESCE(SUM(total), 0) AS total,
                 COALESCE(SUM(CASE WHEN created_at >= ? THEN total ELSE 0 END), 0) AS mois,
                 COALESCE(SUM(CASE WHEN created_at >= ? THEN total ELSE 0 END), 0) AS jour',
                [$debutMois, $debutJour]
            )->first();

        $cartes = [
            $this->carte('Commandes', (int) $agg->nb_total, (int) $agg->nb_mois, (int) $agg->nb_jour),
            $this->carte('Couverts', (int) $agg->couverts_total, (int) $agg->couverts_mois, (int) $agg->couverts_jour),
            $this->carte(
                'Ticket moyen',
                $ticket((int) $agg->montant_total, (int) $agg->nb_total),
                $ticket((int) $agg->montant_mois, (int) $agg->nb_mois),
                $ticket((int) $agg->montant_jour, (int) $agg->nb_jour),
                'montant'
            ),
            $this->carte('Recette encaissée', (int) $recette->total, (int) $recette->mois, (int) $recette->jour, 'montant'),
            $this->carte('Commandes annulées', (int) $annulees->total, (int) $annulees->mois, (int) $annulees->jour),
        ];

        if (Schema::hasColumn('restaurant_commandes', 'commande_id')) {
            $enLigne = $commandes()
                ->whereNotNull('commande_id')
                ->selectRaw(
                    'COUNT(*) AS total,
                     COUNT(CASE WHEN ouverte_le >= ? THEN 1 END) AS mois,
                     COUNT(CASE WHEN ouverte_le >= ? THEN 1 END) AS jour',
                    [$debutMois, $debutJour]
                )->first();

            $cartes[] = $this->carte('Commandes en ligne', (int) $enLigne->total, (int) $enLigne->mois, (int) $enLigne->jour);
        }

        $impayes = (int) $commandes()
            ->whereColumn('montant_paye', '<', 'montant_total')
            ->selectRaw('COALESCE(SUM(montant_total - montant_paye), 0) AS total')
            ->value('total');

        $tablesOccupees = $commandes()
            ->whereNotNull('table_id')
            ->where('statut', 'en_cours')
            ->distinct()
            ->count('table_id');

        return [
            'cartes' => $cartes,
            'instantanes' => [
                ['label' => 'En cours', 'valeur' => (string) $commandes()->where('statut', 'en_cours')->count()],
                ['label' => 'Tables occupées', 'valeur' => (string) $tablesOccupees],
                ['label' => 'Impayés', 'valeur' => $this->montant($impayes)],
            ],
        ];
    }

    // ── Pressing / laverie ───────────────────────────────────────────────────

    private function pressing(Institut $institut): ?array
    {
        if (! Schema::hasTable('pressing_depots')) {
            return null;
        }

        $debutMois = now()->startOfMonth();
        $debutJour = now()->startOfDay();

        $depots = fn () => PressingDepot::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->where('statut', '!=', 'annule');

        $agg = $depots()->selectRaw(
            'COUNT(*) AS nb_total,
             COUNT(CASE WHEN date_depot >= ? THEN 1 END) AS nb_mois,
             COUNT(CASE WHEN date_depot >= ? THEN 1 END) AS nb_jour',
            [$debutMois, $debutJour]
        )->first();

        $pieces = ['total' => 0, 'mois' => 0, 'jour' => 0];

        if (Schema::hasTable('pressing_depot_lignes')) {
            $pieces = (array) DB::table('pressing_depot_lignes AS l')
                ->join('pressing_depots AS d', 'd.id', '=', 'l.depot_id')
                ->where('d.institut_id', $institut->id)
                ->whereNull('d.deleted_at')
                ->where('d.statut', '!=', 'annule')
                ->selectRaw(
                    'COALESCE(SUM(l.quantite), 0) AS total,
                     COALESCE(SUM(CASE WHEN d.date_depot >= ? THEN l.quantite ELSE 0 END), 0) AS mois,
                     COALESCE(SUM(CASE WHEN d.date_depot >= ? THEN l.quantite ELSE 0 END), 0) AS jour',
                    [$debutMois, $debutJour]
                )->first();
        }

        $recette = Vente::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->whereNotNull('pressing_depot_id')
            ->selectRaw(
                'COALESCE(SUM(total), 0) AS total,
                 COALESCE(SUM(CASE WHEN created_at >= ? THEN total ELSE 0 END), 0) AS mois,
                 COALESCE(SUM(CASE WHEN created_at >= ? THEN total ELSE 0 END), 0) AS jour',
                [$debutMois, $debutJour]
            )->first();

        $impayes = (int) $depots()
            ->whereColumn('montant_paye', '<', 'montant_total')
            ->selectRaw('COALESCE(SUM(montant_total - montant_paye), 0) AS total')
            ->value('total');

        return [
            'cartes' => [
                $this->carte('Dépôts', (int) $agg->nb_total, (int) $agg->nb_mois, (int) $agg->nb_jour),
                $this->carte('Pièces', (int) $pieces['total'], (int) $pieces['mois'], (int) $pieces['jour']),
                $this->carte('Recette', (int) $recette->total, (int) $recette->mois, (int) $recette->jour, 'montant'),
            ],
            'instantanes' => [
                ['label' => 'En cours', 'valeur' => (string) $depots()->whereIn('statut', ['depose', 'en_traitement', 'pret', 'partiellement_retire'])->count()],
                ['label' => 'Prêts', 'valeur' => (string) $depots()->where('statut', 'pret')->count()],
                ['label' => 'Impayés', 'valeur' => $this->montant($impayes)],
            ],
        ];
    }

    // ── Lavage auto ──────────────────────────────────────────────────────────

    private function lavage(Institut $institut): ?array
    {
        if (! Schema::hasTable('lavage_passages')) {
            return null;
        }

        $debutMois = now()->startOfMonth();
        $debutJour = now()->startOfDay();

        $passages = fn () => LavagePassage::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->where('statut', '!=', 'annule');

        $agg = $passages()->selectRaw(
            'COUNT(*) AS nb_total,
             COUNT(CASE WHEN date_passage >= ? THEN 1 END) AS nb_mois,
             COUNT(CASE WHEN date_passage >= ? THEN 1 END) AS nb_jour',
            [$debutMois, $debutJour]
        )->first();

        $recette = Vente::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->where(fn ($q) => $q->whereNotNull('lavage_passage_id')->orWhereNotNull('lavage_abonnement_id'))
            ->selectRaw(
                'COALESCE(SUM(total), 0) AS total,
                 COALESCE(SUM(CASE WHEN created_at >= ? THEN total ELSE 0 END), 0) AS mois,
                 COALESCE(SUM(CASE WHEN created_at >= ? THEN total ELSE 0 END), 0) AS jour',
                [$debutMois, $debutJour]
            )->first();

        $cartes = [
            $this->carte('Passages', (int) $agg->nb_total, (int) $agg->nb_mois, (int) $agg->nb_jour),
            $this->carte('Recette', (int) $recette->total, (int) $recette->mois, (int) $recette->jour, 'montant'),
        ];

        if (Schema::hasTable('lavage_abonnements')) {
            $abonnements = LavageAbonnement::withoutGlobalScope(InstitutScope::class)
                ->where('institut_id', $institut->id)
                ->selectRaw(
                    'COUNT(*) AS total,
                     COUNT(CASE WHEN achete_le >= ? THEN 1 END) AS mois,
                     COUNT(CASE WHEN achete_le >= ? THEN 1 END) AS jour',
                    [$debutMois, $debutJour]
                )->first();

            $cartes[] = $this->carte('Abonnements', (int) $abonnements->total, (int) $abonnements->mois, (int) $abonnements->jour);
        }

        $impayes = (int) $passages()
            ->whereColumn('montant_paye', '<', 'montant_total')
            ->selectRaw('COALESCE(SUM(montant_total - montant_paye), 0) AS total')
            ->value('total');

        $instantanes = [
            ['label' => 'En attente', 'valeur' => (string) $passages()->where('statut', 'en_attente')->count()],
            ['label' => 'En cours', 'valeur' => (string) $passages()->where('statut', 'en_cours')->count()],
            ['label' => 'Impayés', 'valeur' => $this->montant($impayes)],
        ];

        if (Schema::hasTable('lavage_abonnements')) {
            $instantanes[] = [
                'label' => 'Abonnements actifs',
                'valeur' => (string) LavageAbonnement::withoutGlobalScope(InstitutScope::class)
                    ->where('institut_id', $institut->id)
                    ->where('statut', 'actif')
                    ->count(),
            ];
        }

        return ['cartes' => $cartes, 'instantanes' => $instantanes];
    }

    // ── Salle de sport ───────────────────────────────────────────────────────

    private function sport(Institut $institut): ?array
    {
        if (! Schema::hasTable('sport_passages')) {
            return null;
        }

        $debutMois = now()->startOfMonth();
        $debutJour = now()->startOfDay();

        $passages = SportPassage::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->whereNull('annule_le')
            ->selectRaw(
                'COUNT(*) AS total,
                 COUNT(CASE WHEN date_entree >= ? THEN 1 END) AS mois,
                 COUNT(CASE WHEN date_entree >= ? THEN 1 END) AS jour',
                [$debutMois, $debutJour]
            )->first();

        $membres = SportMembre::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->selectRaw(
                'COUNT(*) AS total,
                 COUNT(CASE WHEN date_inscription >= ? THEN 1 END) AS mois,
                 COUNT(CASE WHEN date_inscription >= ? THEN 1 END) AS jour',
                [$debutMois, $debutJour]
            )->first();

        $abonnements = SportAbonnement::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->where('statut', '!=', 'annule')
            ->selectRaw(
                'COUNT(*) AS total,
                 COUNT(CASE WHEN date_debut >= ? THEN 1 END) AS mois,
                 COUNT(CASE WHEN date_debut >= ? THEN 1 END) AS jour',
                [$debutMois, $debutJour]
            )->first();

        // Même calcul que SportService::recette : un abonnement à crédit
        // n'est compté que pour ce qui a été encaissé.
        $montantVente = "CASE WHEN mode_paiement = 'credit' THEN COALESCE(montant_paye, 0) ELSE total END";

        $recette = Vente::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->where('statut', 'validee')
            ->where(fn ($q) => $q->whereNotNull('sport_abonnement_id')->orWhereNotNull('sport_passage_id'))
            ->selectRaw(
                "COALESCE(SUM({$montantVente}), 0) AS total,
                 COALESCE(SUM(CASE WHEN created_at >= ? THEN {$montantVente} ELSE 0 END), 0) AS mois,
                 COALESCE(SUM(CASE WHEN created_at >= ? THEN {$montantVente} ELSE 0 END), 0) AS jour",
                [$debutMois, $debutJour]
            )->first();

        $impayes = (int) SportAbonnement::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->where('statut', '!=', 'annule')
            ->whereColumn('montant_paye', '<', 'montant_total')
            ->selectRaw('COALESCE(SUM(montant_total - montant_paye), 0) AS total')
            ->value('total');

        $instantanes = [
            ['label' => 'Membres actifs', 'valeur' => (string) SportMembre::withoutGlobalScope(InstitutScope::class)->where('institut_id', $institut->id)->where('actif', true)->count()],
            ['label' => 'Abonnements actifs', 'valeur' => (string) SportAbonnement::withoutGlobalScope(InstitutScope::class)
                ->where('institut_id', $institut->id)
                ->where('statut', 'actif')
                ->where(fn ($q) => $q->whereNull('date_fin')->orWhereDate('date_fin', '>=', now()->toDateString()))
                ->count()],
            ['label' => 'Impayés', 'valeur' => $this->montant($impayes)],
        ];

        if (Schema::hasTable('sport_cours')) {
            $instantanes[] = [
                'label' => 'Cours actifs',
                'valeur' => (string) SportCours::withoutGlobalScope(InstitutScope::class)
                    ->where('institut_id', $institut->id)
                    ->where('actif', true)
                    ->count(),
            ];
        }

        return [
            'cartes' => [
                $this->carte('Passages', (int) $passages->total, (int) $passages->mois, (int) $passages->jour),
                $this->carte('Membres', (int) $membres->total, (int) $membres->mois, (int) $membres->jour),
                $this->carte('Abonnements', (int) $abonnements->total, (int) $abonnements->mois, (int) $abonnements->jour),
                $this->carte('Recette', (int) $recette->total, (int) $recette->mois, (int) $recette->jour, 'montant'),
            ],
            'instantanes' => $instantanes,
        ];
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** @return array{label: string, format: string, total: int, mois: int, jour: int} */
    private function carte(string $label, int $total, int $mois, int $jour, string $format = 'nombre'): array
    {
        return compact('label', 'format', 'total', 'mois', 'jour');
    }

    private function montant(int $montant): string
    {
        return number_format($montant, 0, ',', ' ').' F';
    }
}
