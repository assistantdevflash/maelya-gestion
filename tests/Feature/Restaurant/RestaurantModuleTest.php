<?php

namespace Tests\Feature\Restaurant;

use App\Models\EtablissementType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RestaurantModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');
    }

    private function creerTypeRestaurant(): EtablissementType
    {
        return EtablissementType::updateOrCreate(
            ['code' => 'restaurant'],
            [
                'libelle' => 'Restaurant',
                'module_metier' => 'restaurant',
                'actif' => true,
                'position' => 30,
            ]
        );
    }

    private function navMobile(string $html): string
    {
        preg_match('/<nav class="lg:hidden fixed bottom-0.*?<\/nav>/s', $html, $matches);

        $this->assertNotEmpty($matches, 'Barre de navigation mobile introuvable');

        return $matches[0];
    }

    public function test_un_etablissement_sans_module_ne_voit_pas_le_menu_restaurant(): void
    {
        $user = $this->creerAdmin(); // salon_coiffure

        $this->assertFalse($user->aModule('restaurant'));

        $this->actingAs($user)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertDontSee('data-module="restaurant"', false)
            ->assertDontSee('🍽️ Restaurant');
    }

    public function test_les_routes_restaurant_sont_inaccessibles_sans_module(): void
    {
        $user = $this->creerAdmin();

        $this->actingAs($user)->get(route('dashboard.restaurant.commandes.index'))->assertNotFound();
        $this->actingAs($user)->get(route('dashboard.restaurant.salle'))->assertNotFound();
        $this->actingAs($user)->get(route('dashboard.restaurant.cuisine'))->assertNotFound();
        $this->actingAs($user)->get(route('dashboard.restaurant.menu'))->assertNotFound();
        $this->actingAs($user)->get(route('dashboard.restaurant.statistiques'))->assertNotFound();
    }

    public function test_un_etablissement_restaurant_voit_le_menu_et_accede_aux_ecrans(): void
    {
        $this->creerTypeRestaurant();
        $user = $this->creerAdmin([], ['type' => 'restaurant']);

        $this->assertTrue($user->aModule('restaurant'));

        $html = $this->actingAs($user)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('data-module="restaurant"', false)
            ->getContent();

        $this->assertStringContainsString('Commandes', $html);
        $this->assertStringContainsString('Cuisine', $html);

        $this->actingAs($user)->get(route('dashboard.restaurant.commandes.index'))->assertOk();
        $this->actingAs($user)->get(route('dashboard.restaurant.salle'))->assertOk();
        $this->actingAs($user)->get(route('dashboard.restaurant.cuisine'))->assertOk();
        $this->actingAs($user)->get(route('dashboard.restaurant.menu'))->assertOk();
        $this->actingAs($user)->get(route('dashboard.restaurant.statistiques'))->assertOk();
    }

    public function test_le_widget_du_tableau_de_bord_apparait_pour_un_restaurant(): void
    {
        $this->creerTypeRestaurant();
        $user = $this->creerAdmin([], ['type' => 'restaurant']);

        $this->actingAs($user)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('Restaurant')
            ->assertSee('Nouvelle commande');
    }

    public function test_le_menu_du_module_contient_les_cinq_entrees(): void
    {
        $routes = array_column(config('modules-metier.restaurant.menu', []), 'route');

        $this->assertSame([
            'dashboard.restaurant.commandes.index',
            'dashboard.restaurant.salle',
            'dashboard.restaurant.cuisine',
            'dashboard.restaurant.menu',
            'dashboard.restaurant.statistiques',
        ], $routes);
    }

    public function test_la_barre_mobile_reprend_le_menu_du_module(): void
    {
        $this->creerTypeRestaurant();
        $user = $this->creerAdmin([], ['type' => 'restaurant']);

        $html = $this->actingAs($user)
            ->get(route('dashboard.restaurant.commandes.index'))
            ->assertOk()
            ->getContent();

        $nav = $this->navMobile($html);

        $this->assertStringContainsString(route('dashboard.index'), $nav);
        $this->assertStringContainsString(route('dashboard.restaurant.commandes.index'), $nav);
        $this->assertStringContainsString(route('dashboard.restaurant.salle'), $nav);
        $this->assertStringContainsString(route('dashboard.restaurant.cuisine'), $nav);
        $this->assertStringContainsString('data-module-nav', $nav);

        // La barre générique cède la place au module (4 entrées max + accueil)
        $this->assertStringNotContainsString(route('dashboard.caisse'), $nav);
    }

    public function test_la_barre_mobile_reste_generique_sans_module(): void
    {
        $user = $this->creerAdmin();

        $html = $this->actingAs($user)->get(route('dashboard.index'))->getContent();
        $nav = $this->navMobile($html);

        $this->assertStringContainsString(route('dashboard.caisse'), $nav);
        $this->assertStringNotContainsString('dashboard/restaurant', $nav);
    }

    public function test_le_module_suit_l_etablissement_actif(): void
    {
        $this->creerTypeRestaurant();
        $user = $this->creerAdmin([], ['type' => 'restaurant']);

        $autre = $this->creerInstitut(['nom' => 'Salon secondaire', 'type' => 'salon_coiffure']);

        $this->assertTrue($user->aModule('restaurant'));

        session(['current_institut_id' => $autre->id]);

        $this->assertFalse($user->aModule('restaurant'));
    }

    public function test_le_module_declare_les_tables_qui_le_rendent_disponible(): void
    {
        // Le code peut partir en production avant la migration : le socle
        // vérifie ces tables (Schema::hasTable) et désactive le module si elles
        // manquent, plutôt que de provoquer une erreur SQL.
        $tables = config('modules-metier.restaurant.tables');

        $this->assertContains('restaurant_commandes', $tables);
        $this->assertContains('restaurant_tables', $tables);

        foreach ($tables as $table) {
            $this->assertTrue(
                Schema::hasTable($table),
                "La table {$table} doit exister après migration."
            );
        }
    }

    public function test_un_super_admin_peut_rattacher_un_type_au_module(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'actif' => true,
        ]);

        $type = EtablissementType::create([
            'code' => 'restaurant',
            'libelle' => 'Restaurant',
            'actif' => true,
            'position' => 30,
        ]);

        $this->actingAs($superAdmin)
            ->put(route('admin.etablissement-types.update', $type), [
                'libelle' => 'Restaurant',
                'code' => 'restaurant',
                'module_metier' => 'restaurant',
                'position' => 30,
                'actif' => 1,
            ])
            ->assertRedirect(route('admin.etablissement-types.index'));

        $this->assertSame('restaurant', $type->fresh()->module_metier);
    }
}
