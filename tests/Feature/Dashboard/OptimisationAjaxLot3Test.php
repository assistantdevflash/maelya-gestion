<?php

namespace Tests\Feature\Dashboard;

use App\Models\EtablissementType;
use App\Models\Institut;
use App\Models\LavagePassage;
use App\Models\PressingDepot;
use App\Models\PressingDepotLigne;
use App\Models\RestaurantCommande;
use App\Models\RestaurantCommandeLigne;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Optimisation AJAX — lot 3 : lavage, pressing, restaurant, sport.
 *
 * Chaque test frappe le chemin JSON : c'est lui qui re-rend les partiels
 * `_file`, `_retraits`, `_show`, `_cuisine`, `_formules`… rendus seuls (une
 * variable oubliée dans un partiel ne se voit que là).
 */
class OptimisationAjaxLot3Test extends TestCase
{
    use RefreshDatabase;

    private const JSON = ['Accept' => 'application/json'];

    protected User $admin;

    protected Institut $institut;

    protected function setUp(): void
    {
        parent::setUp();

        // Les écrans de ces modules vivent sous le module métier : l'établissement
        // doit porter le bon type (sinon les routes répondent 404).
        foreach (['restaurant' => 'restaurant', 'salle_de_sport' => 'salle_de_sport', 'lavage_auto' => 'lavage_auto', 'pressing' => 'pressing'] as $code => $module) {
            EtablissementType::updateOrCreate(
                ['code' => $code],
                ['libelle' => ucfirst($code), 'module_metier' => $module, 'actif' => true, 'position' => 1]
            );
        }
        Cache::forget('etablissement_type_modules');
    }

    /** Un établissement du type demandé (les écrans sont sous leur module métier). */
    private function adminDe(string $type): User
    {
        $this->admin = $this->creerAdmin(['role' => 'admin'], ['type' => $type]);
        $this->institut = Institut::findOrFail($this->admin->institut_id);

        return $this->admin;
    }

    // ── Sport : formules (le partiel recalcule `$typeDemande`) ────────────────

    public function test_sport_formule_creation_en_json_renvoie_la_page(): void
    {
        $reponse = $this->actingAs($this->adminDe('salle_de_sport'))
            ->post(route('dashboard.sport.formules.store'), [
                'nom' => 'Abonnement test',
                'type' => 'mois',
                'prix' => 25000,
                'duree_jours' => 30,
                'nb_seances' => 8,
            ], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);

        $html = $reponse->json('html');
        $this->assertStringContainsString('Formules', $html);
        $this->assertStringContainsString('Abonnement test', $html);
        $this->assertSame('nouvelle', $reponse->json('cible.etat'));
    }

    // ── Lavage : file d'attente ───────────────────────────────────────────────

    public function test_lavage_file_statut_en_json_renvoie_la_file(): void
    {
        $this->adminDe('lavage_auto');

        $passage = LavagePassage::create([
            'institut_id' => $this->institut->id,
            'user_id' => $this->admin->id,
            'numero' => 'L-1',
            'statut' => 'en_attente',
            'statut_paiement' => 'impaye',
            'date_passage' => now(),
            'montant_total' => 3000,
            'montant_paye' => 0,
        ]);

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.lavage.passages.statut', $passage).'?fragment=file', ['statut' => 'en_cours'], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('File d\'attente', $reponse->json('html'));
        $this->assertSame('en_cours', $passage->fresh()->statut);
    }

    // ── Pressing : retraits du jour ───────────────────────────────────────────

    public function test_pressing_retraits_statut_en_json_renvoie_la_page(): void
    {
        $this->adminDe('pressing');

        $depot = PressingDepot::create([
            'institut_id' => $this->institut->id,
            'user_id' => $this->admin->id,
            'numero' => 'P-1',
            'code_retrait' => 'ABCDEF',
            'statut' => 'depose',
            'statut_paiement' => 'impaye',
            'date_depot' => now(),
            'date_retrait_prevue' => now(),
            'montant_total' => 2000,
            'montant_paye' => 0,
        ]);

        PressingDepotLigne::create([
            'depot_id' => $depot->id,
            'designation' => 'Chemise',
            'type_piece' => 'Chemise',
            'quantite' => 2,
            'prix_unitaire' => 1000,
            'sous_total' => 2000,
        ]);

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.pressing.depots.statut', $depot).'?fragment=retraits', ['statut' => 'en_traitement'], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('Retraits du jour', $reponse->json('html'));
        $this->assertSame('en_traitement', $depot->fresh()->statut);
    }

    // ── Restaurant : cuisine + salle ──────────────────────────────────────────

    public function test_restaurant_cuisine_ligne_prete_en_json_renvoie_l_ecran(): void
    {
        $this->adminDe('restaurant');

        $commande = RestaurantCommande::create([
            'institut_id' => $this->institut->id,
            'user_id' => $this->admin->id,
            'numero' => 'R-1',
            'type_service' => 'sur_place',
            'couverts' => 2,
            'statut' => 'en_cours',
            'statut_paiement' => 'impaye',
            'montant_total' => 5000,
            'montant_paye' => 0,
            'ouverte_le' => now(),
        ]);

        $ligne = RestaurantCommandeLigne::create([
            'commande_id' => $commande->id,
            'designation' => 'Poulet braisé',
            'quantite' => 1,
            'prix_unitaire' => 5000,
            'sous_total' => 5000,
            'statut' => 'en_preparation',
            'envoye_le' => now(),
        ]);

        $reponse = $this->actingAs($this->admin)
            ->patch(route('dashboard.restaurant.cuisine.ligne', $ligne), ['statut' => 'pret'], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('Cuisine', $reponse->json('html'));
        $this->assertStringContainsString('Poulet braisé', $reponse->json('html'));
        $this->assertSame('pret', $ligne->fresh()->statut);
    }

    public function test_restaurant_salle_ajout_de_table_en_json_renvoie_la_salle(): void
    {
        $reponse = $this->actingAs($this->adminDe('restaurant'))
            ->post(route('dashboard.restaurant.tables.store'), [
                'nom' => 'T1',
                'zone' => 'salle',
                'capacite' => 4,
            ], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('Salle', $reponse->json('html'));
        $this->assertStringContainsString('data-table="', $reponse->json('html'));
    }
}
