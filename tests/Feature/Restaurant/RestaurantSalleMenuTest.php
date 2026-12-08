<?php

namespace Tests\Feature\Restaurant;

use App\Models\CategoriePrestation;
use App\Models\EtablissementType;
use App\Models\Prestation;
use App\Models\RestaurantCommande;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RestaurantSalleMenuTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');

        EtablissementType::updateOrCreate(
            ['code' => 'restaurant'],
            ['libelle' => 'Restaurant', 'module_metier' => 'restaurant', 'actif' => true, 'position' => 30]
        );

        $this->admin = $this->creerAdmin([], ['type' => 'restaurant']);
    }

    private function creerTable(string $nom = 'T1', array $surcharges = []): RestaurantTable
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.tables.store'), array_merge([
                'nom' => $nom,
                'zone' => 'salle',
                'capacite' => 4,
            ], $surcharges))
            ->assertSessionHas('success');

        return RestaurantTable::where('nom', strtoupper($nom))->firstOrFail();
    }

    private function creerSection(string $nom = 'Plats'): CategoriePrestation
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.menu.sections.store'), ['nom' => $nom])
            ->assertSessionHas('success');

        return CategoriePrestation::where('nom', $nom)->firstOrFail();
    }

    private function creerPlat(string $nom, int $prix, CategoriePrestation $section): Prestation
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.menu.plats.store'), [
                'nom' => $nom,
                'prix' => $prix,
                'categorie_id' => $section->id,
            ])
            ->assertSessionHas('success');

        return Prestation::where('nom', $nom)->firstOrFail();
    }

    // ── Salle ────────────────────────────────────────────────────────────────

    public function test_l_ecran_salle_affiche_les_tables_par_zone(): void
    {
        $this->creerTable('T1');
        $this->creerTable('Terrasse 1', ['zone' => 'terrasse']);

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.salle'))
            ->assertOk()
            ->assertSee('T1')
            ->assertSee('TERRASSE 1')
            ->assertSee('Terrasse')
            ->assertSee('Libre');
    }

    public function test_le_nom_d_une_table_est_unique_par_etablissement(): void
    {
        $this->creerTable('T1');

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.tables.store'), ['nom' => 't1', 'zone' => 'salle'])
            ->assertSessionHasErrors('nom');

        $this->assertSame(1, RestaurantTable::count());
    }

    public function test_une_table_peut_etre_renommee_et_desactivee(): void
    {
        $table = $this->creerTable('T1');

        $this->actingAs($this->admin)
            ->put(route('dashboard.restaurant.tables.update', $table), [
                'nom' => 'T1 bis',
                'zone' => 'terrasse',
                'capacite' => 6,
            ])
            ->assertSessionHas('success');

        $this->assertSame('T1 BIS', $table->fresh()->nom);
        $this->assertSame('terrasse', $table->fresh()->zone);
        $this->assertSame(6, $table->fresh()->capacite);

        $this->actingAs($this->admin)
            ->patch(route('dashboard.restaurant.tables.toggle', $table))
            ->assertSessionHas('success');

        $this->assertFalse($table->fresh()->active);
    }

    public function test_une_table_utilisee_ne_peut_pas_etre_supprimee(): void
    {
        $table = $this->creerTable('T1');
        $section = $this->creerSection();
        $plat = $this->creerPlat('Poulet', 3000, $section);

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.store'), [
            'type_service' => 'sur_place',
            'table_id' => $table->id,
            'couverts' => 2,
            'lignes' => [['prestation_id' => $plat->id, 'quantite' => 1]],
        ])->assertRedirect();

        $this->actingAs($this->admin)
            ->delete(route('dashboard.restaurant.tables.destroy', $table))
            ->assertSessionHas('error');

        $this->assertNotSoftDeleted('restaurant_tables', ['id' => $table->id]);
    }

    public function test_l_occupation_de_la_table_se_deduit_de_la_commande(): void
    {
        $table = $this->creerTable('T1');
        $section = $this->creerSection();
        $plat = $this->creerPlat('Poulet', 3000, $section);

        $this->assertFalse($table->estOccupee());

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.store'), [
            'type_service' => 'sur_place',
            'table_id' => $table->id,
            'couverts' => 2,
            'lignes' => [['prestation_id' => $plat->id, 'quantite' => 1]],
        ])->assertRedirect();

        $commande = RestaurantCommande::firstOrFail();

        $this->assertTrue($table->fresh()->estOccupee());

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.paiement', $commande), [
            'montant' => 3000,
            'mode_paiement' => 'cash',
        ]);

        $this->assertFalse($table->fresh()->estOccupee());
    }

    // ── Menu ─────────────────────────────────────────────────────────────────

    public function test_les_sections_standard_sont_creees_en_un_clic(): void
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.menu.sections.defaut'))
            ->assertSessionHas('success');

        $noms = CategoriePrestation::orderBy('ordre')->pluck('nom')->all();

        $this->assertSame(['Entrées', 'Plats', 'Grillades', 'Boissons', 'Desserts'], $noms);

        // Idempotent
        $this->actingAs($this->admin)->post(route('dashboard.restaurant.menu.sections.defaut'));
        $this->assertSame(5, CategoriePrestation::count());
    }

    public function test_un_plat_est_cree_modifie_et_desactive(): void
    {
        $section = $this->creerSection();
        $plat = $this->creerPlat('Poulet braisé', 3000, $section);

        $this->assertSame(3000, (int) $plat->prix);
        $this->assertTrue($plat->actif);

        $boissons = $this->creerSection('Boissons');

        $this->actingAs($this->admin)
            ->put(route('dashboard.restaurant.menu.plats.update', $plat), [
                'nom' => 'Poulet braisé complet',
                'prix' => 3500,
                'categorie_id' => $boissons->id,
            ])
            ->assertSessionHas('success');

        $this->assertSame('Poulet braisé complet', $plat->fresh()->nom);
        $this->assertSame(3500, (int) $plat->fresh()->prix);

        $this->actingAs($this->admin)
            ->patch(route('dashboard.restaurant.menu.plats.toggle', $plat))
            ->assertSessionHas('success');

        $this->assertFalse($plat->fresh()->actif);
    }

    public function test_une_section_avec_des_plats_ne_peut_pas_etre_supprimee(): void
    {
        $section = $this->creerSection();
        $this->creerPlat('Poulet', 3000, $section);

        $this->actingAs($this->admin)
            ->delete(route('dashboard.restaurant.menu.sections.destroy', $section))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('categories_prestations', ['id' => $section->id]);
    }

    public function test_un_plat_deja_commande_ne_peut_pas_etre_supprime(): void
    {
        $section = $this->creerSection();
        $plat = $this->creerPlat('Poulet', 3000, $section);
        $table = $this->creerTable('T1');

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.store'), [
            'type_service' => 'sur_place',
            'table_id' => $table->id,
            'couverts' => 1,
            'lignes' => [['prestation_id' => $plat->id, 'quantite' => 1]],
        ])->assertRedirect();

        $this->actingAs($this->admin)
            ->delete(route('dashboard.restaurant.menu.plats.destroy', $plat))
            ->assertSessionHas('error');

        $this->assertNotSoftDeleted('prestations', ['id' => $plat->id]);
    }

    public function test_un_plat_desactive_n_est_plus_propose_mais_reste_lisible(): void
    {
        $section = $this->creerSection();
        $plat = $this->creerPlat('Poulet', 3000, $section);
        $table = $this->creerTable('T1');

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.store'), [
            'type_service' => 'sur_place',
            'table_id' => $table->id,
            'couverts' => 1,
            'lignes' => [['prestation_id' => $plat->id, 'quantite' => 1]],
        ])->assertRedirect();

        $this->actingAs($this->admin)->patch(route('dashboard.restaurant.menu.plats.toggle', $plat));

        // Le formulaire de commande ne le propose plus…
        $html = $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Poulet', $html);

        // …mais la commande passée garde son libellé et son prix.
        $commande = RestaurantCommande::firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.show', $commande))
            ->assertOk()
            ->assertSee('Poulet')
            ->assertSee('3 000');
    }

    public function test_un_employe_ne_peut_pas_gerer_le_menu(): void
    {
        $employe = User::factory()->create([
            'role' => 'employe',
            'actif' => true,
            'institut_id' => $this->admin->institut_id,
        ]);

        $this->actingAs($employe)
            ->post(route('dashboard.restaurant.menu.sections.store'), ['nom' => 'Test'])
            ->assertForbidden();

        $this->actingAs($employe)
            ->post(route('dashboard.restaurant.tables.store'), ['nom' => 'T9', 'zone' => 'salle'])
            ->assertForbidden();
    }
}
