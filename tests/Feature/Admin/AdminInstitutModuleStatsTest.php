<?php

namespace Tests\Feature\Admin;

use App\Models\Client;
use App\Models\EtablissementType;
use App\Models\Institut;
use App\Models\LavageAbonnement;
use App\Models\LavagePassage;
use App\Models\PressingDepot;
use App\Models\PressingDepotLigne;
use App\Models\RestaurantCommande;
use App\Models\SportAbonnement;
use App\Models\SportMembre;
use App\Models\SportPassage;
use App\Models\User;
use App\Models\Vente;
use App\Services\ModuleMetierStatistiqueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Statistiques du module métier sur la fiche établissement du super admin.
 *
 * Le super admin consulte n'importe quel établissement hors session : les
 * chiffres du module (pressing, lavage, restaurant, salle de sport) doivent
 * être cadrés sur l'établissement affiché, pas sur celui de l'admin.
 */
class AdminInstitutModuleStatsTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');

        $this->superAdmin = User::factory()->create(['role' => 'super_admin', 'actif' => true]);
    }

    private function type(string $code, ?string $module): void
    {
        EtablissementType::updateOrCreate(
            ['code' => $code],
            ['libelle' => ucfirst($code), 'module_metier' => $module, 'actif' => true, 'position' => 1]
        );

        Cache::forget('etablissement_type_modules');
    }

    private function vente(Institut $institut, User $user, int $total, array $attrs = []): Vente
    {
        return Vente::create(array_merge([
            'institut_id' => $institut->id,
            'user_id' => $user->id,
            'numero' => 'V-'.uniqid(),
            'total' => $total,
            'statut' => 'validee',
            'mode_paiement' => 'cash',
        ], $attrs));
    }

    /** @return array<string, array<string, mixed>> */
    private function cartes(Institut $institut): array
    {
        $stats = app(ModuleMetierStatistiqueService::class)->pour($institut->fresh());

        $this->assertNotNull($stats, 'Le module métier aurait dû produire des statistiques.');

        return collect($stats['cartes'])->keyBy('label')->all();
    }

    // ── Restaurant ───────────────────────────────────────────────────────────

    public function test_le_module_restaurant_affiche_ses_statistiques(): void
    {
        $this->type('restaurant', 'restaurant');
        $admin = $this->creerAdmin([], ['type' => 'restaurant']);
        $institut = $admin->institut;

        $commande = RestaurantCommande::create([
            'institut_id' => $institut->id,
            'user_id' => $admin->id,
            'numero' => 'R-1',
            'type_service' => 'sur_place',
            'couverts' => 2,
            'statut' => 'en_cours',
            'statut_paiement' => 'impaye',
            'montant_total' => 5000,
            'montant_paye' => 2000,
            'ouverte_le' => now(),
        ]);

        // Annulée le mois précédent : comptée dans « annulées », hors « commandes ».
        RestaurantCommande::create([
            'institut_id' => $institut->id,
            'user_id' => $admin->id,
            'numero' => 'R-2',
            'type_service' => 'emporter',
            'couverts' => 1,
            'statut' => 'annulee',
            'statut_paiement' => 'impaye',
            'montant_total' => 3000,
            'ouverte_le' => now()->startOfMonth()->subDay(),
        ]);

        $this->vente($institut, $admin, 5000, ['restaurant_commande_id' => $commande->id]);

        $cartes = $this->cartes($institut);

        $this->assertSame(1, $cartes['Commandes']['total']);
        $this->assertSame(1, $cartes['Commandes']['jour']);
        $this->assertSame(2, $cartes['Couverts']['total']);
        $this->assertSame(5000, $cartes['Ticket moyen']['total']);
        $this->assertSame(5000, $cartes['Recette encaissée']['total']);
        $this->assertSame(1, $cartes['Commandes annulées']['total']);
        $this->assertSame(0, $cartes['Commandes annulées']['mois']);
        $this->assertSame(0, $cartes['Commandes en ligne']['total']);

        $html = $this->actingAs($this->superAdmin)
            ->get(route('admin.instituts.show', $institut))
            ->assertOk()
            ->assertSee('data-module-stats="restaurant"', false)
            ->assertSee('Module Restaurant')
            ->assertSee('Commandes en ligne')
            ->assertSee('Tables occupées')
            ->assertSee('Impayés')
            ->assertSee('3 000 F')
            ->getContent();

        $this->assertStringContainsString('Ticket moyen', $html);
    }

    // ── Pressing / laverie ───────────────────────────────────────────────────

    public function test_le_module_pressing_affiche_ses_statistiques(): void
    {
        $this->type('pressing', 'pressing');
        $admin = $this->creerAdmin([], ['type' => 'pressing']);
        $institut = $admin->institut;

        $depot = PressingDepot::create([
            'institut_id' => $institut->id,
            'user_id' => $admin->id,
            'numero' => 'P-1',
            'code_retrait' => 'ABCDEF',
            'statut' => 'pret',
            'statut_paiement' => 'partiel',
            'date_depot' => now(),
            'date_retrait_prevue' => now()->addDay(),
            'montant_total' => 2000,
            'montant_paye' => 1000,
        ]);

        PressingDepotLigne::create([
            'depot_id' => $depot->id,
            'designation' => 'Chemise',
            'type_piece' => 'Chemise',
            'quantite' => 3,
            'prix_unitaire' => 500,
            'sous_total' => 1500,
        ]);

        // Dépôt annulé : exclu des compteurs.
        PressingDepot::create([
            'institut_id' => $institut->id,
            'user_id' => $admin->id,
            'numero' => 'P-2',
            'code_retrait' => 'GHIJKL',
            'statut' => 'annule',
            'statut_paiement' => 'impaye',
            'date_depot' => now(),
            'montant_total' => 9000,
            'montant_paye' => 0,
        ]);

        $this->vente($institut, $admin, 1000, ['pressing_depot_id' => $depot->id]);

        $cartes = $this->cartes($institut);

        $this->assertSame(1, $cartes['Dépôts']['total']);
        $this->assertSame(3, $cartes['Pièces']['total']);
        $this->assertSame(1000, $cartes['Recette']['total']);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.instituts.show', $institut))
            ->assertOk()
            ->assertSee('data-module-stats="pressing"', false)
            ->assertSee('Module Pressing / Laverie')
            ->assertDontSee('9 000 FCFA')
            ->assertSee('1 000 F');
    }

    // ── Lavage auto ──────────────────────────────────────────────────────────

    public function test_le_module_lavage_affiche_ses_statistiques(): void
    {
        $this->type('lavage_auto', 'lavage_auto');
        $admin = $this->creerAdmin([], ['type' => 'lavage_auto']);
        $institut = $admin->institut;

        $passage = LavagePassage::create([
            'institut_id' => $institut->id,
            'user_id' => $admin->id,
            'numero' => 'L-1',
            'statut' => 'termine',
            'statut_paiement' => 'paye',
            'date_passage' => now(),
            'montant_total' => 3000,
            'montant_paye' => 3000,
        ]);

        LavagePassage::create([
            'institut_id' => $institut->id,
            'user_id' => $admin->id,
            'numero' => 'L-2',
            'statut' => 'annule',
            'statut_paiement' => 'impaye',
            'date_passage' => now(),
            'montant_total' => 8000,
            'montant_paye' => 0,
        ]);

        LavageAbonnement::create([
            'institut_id' => $institut->id,
            'user_id' => $admin->id,
            'libelle' => 'Carnet 10 lavages',
            'nb_lavages' => 10,
            'prix_total' => 25000,
            'statut' => 'actif',
            'achete_le' => now(),
        ]);

        $this->vente($institut, $admin, 3000, ['lavage_passage_id' => $passage->id]);

        $cartes = $this->cartes($institut);

        $this->assertSame(1, $cartes['Passages']['total']);
        $this->assertSame(3000, $cartes['Recette']['total']);
        $this->assertSame(1, $cartes['Abonnements']['total']);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.instituts.show', $institut))
            ->assertOk()
            ->assertSee('data-module-stats="lavage_auto"', false)
            ->assertSee('Module Lavage auto')
            ->assertSee('Passages')
            ->assertSee('Abonnements actifs');
    }

    // ── Salle de sport ───────────────────────────────────────────────────────

    public function test_le_module_salle_de_sport_affiche_ses_statistiques(): void
    {
        $this->type('salle_de_sport', 'salle_de_sport');
        $admin = $this->creerAdmin([], ['type' => 'salle_de_sport']);
        $institut = $admin->institut;

        $client = Client::create([
            'institut_id' => $institut->id,
            'prenom' => 'Awa',
            'nom' => 'Cliente',
            'telephone' => '0701020304',
            'actif' => true,
        ]);

        $membre = SportMembre::create([
            'institut_id' => $institut->id,
            'client_id' => $client->id,
            'numero' => 'M-1',
            'date_inscription' => now()->toDateString(),
            'actif' => true,
        ]);

        $abonnement = SportAbonnement::create([
            'institut_id' => $institut->id,
            'membre_id' => $membre->id,
            'user_id' => $admin->id,
            'libelle' => 'Mensuel',
            'date_debut' => now()->toDateString(),
            'date_fin' => now()->addDays(30)->toDateString(),
            'montant_total' => 10000,
            'montant_paye' => 5000,
            'statut' => 'actif',
            'statut_paiement' => 'partiel',
        ]);

        SportPassage::create([
            'institut_id' => $institut->id,
            'membre_id' => $membre->id,
            'abonnement_id' => $abonnement->id,
            'user_id' => $admin->id,
            'date_entree' => now(),
            'type' => 'abonnement',
        ]);

        $this->vente($institut, $admin, 5000, ['sport_abonnement_id' => $abonnement->id]);

        $cartes = $this->cartes($institut);

        $this->assertSame(1, $cartes['Passages']['total']);
        $this->assertSame(1, $cartes['Membres']['total']);
        $this->assertSame(1, $cartes['Abonnements']['total']);
        $this->assertSame(5000, $cartes['Recette']['total']);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.instituts.show', $institut))
            ->assertOk()
            ->assertSee('data-module-stats="salle_de_sport"', false)
            ->assertSee('Module Salle de sport')
            ->assertSee('Membres actifs')
            ->assertSee('5 000 F');
    }

    // ── Non-régression ───────────────────────────────────────────────────────

    public function test_un_etablissement_sans_module_naffiche_pas_de_bloc_module(): void
    {
        $this->type('salon_coiffure', null);
        $admin = $this->creerAdmin([], ['type' => 'salon_coiffure']);

        $this->assertNull(app(ModuleMetierStatistiqueService::class)->pour($admin->institut));

        $this->actingAs($this->superAdmin)
            ->get(route('admin.instituts.show', $admin->institut))
            ->assertOk()
            ->assertDontSee('data-module-stats', false)
            ->assertDontSee('Module métier');
    }
}
