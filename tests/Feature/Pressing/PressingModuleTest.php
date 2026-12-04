<?php

namespace Tests\Feature\Pressing;

use App\Models\EtablissementType;
use App\Models\Institut;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PressingModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Le registre type → module est mis en cache par Institut::moduleMetier().
        Cache::forget('etablissement_type_modules');
    }

    private function creerTypePressing(): EtablissementType
    {
        return EtablissementType::create([
            'code' => 'pressing',
            'libelle' => 'Pressing / Laverie',
            'module_metier' => 'pressing',
            'actif' => true,
            'position' => 12,
        ]);
    }

    public function test_un_etablissement_sans_module_ne_voit_pas_le_menu_pressing(): void
    {
        $user = $this->creerAdmin(); // salon_coiffure par défaut

        $this->assertFalse($user->aModule('pressing'));

        $this->actingAs($user)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertDontSee('Pressing / Laverie')
            ->assertDontSee('module-metier-block', false)
            ->assertDontSee('data-module="pressing"', false);
    }

    public function test_le_menu_du_module_ne_contient_pas_l_entree_nouveau_depot(): void
    {
        $routes = array_column(config('modules-metier.pressing.menu', []), 'route');

        $this->assertNotContains('dashboard.pressing.depots.create', $routes);
        $this->assertContains('dashboard.pressing.depots.index', $routes);
        $this->assertContains('dashboard.pressing.retraits', $routes);
    }

    public function test_le_bloc_module_est_mis_en_avant_dans_la_sidebar(): void
    {
        $this->creerTypePressing();
        $user = $this->creerAdmin([], ['type' => 'pressing']);

        $html = $this->actingAs($user)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('module-metier-block', $html);
        $this->assertStringContainsString('data-module="pressing"', $html);
        $this->assertStringContainsString('Module métier', $html);
    }

    public function test_les_routes_pressing_sont_inaccessibles_sans_module(): void
    {
        $user = $this->creerAdmin();

        $this->actingAs($user)
            ->get(route('dashboard.pressing.depots.index'))
            ->assertNotFound();
    }

    public function test_un_etablissement_pressing_voit_le_menu_et_accede_aux_ecrans(): void
    {
        $this->creerTypePressing();
        $user = $this->creerAdmin([], ['type' => 'pressing']);

        $this->assertTrue($user->aModule('pressing'));

        $this->actingAs($user)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('Pressing / Laverie');

        $this->actingAs($user)
            ->get(route('dashboard.pressing.depots.index'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('dashboard.pressing.depots.create'))
            ->assertOk();
    }

    public function test_le_module_suit_l_etablissement_actif_en_multi_etablissements(): void
    {
        $this->creerTypePressing();
        $user = $this->creerAdmin([], ['type' => 'pressing']);

        $autreInstitut = $this->creerInstitut([
            'nom' => 'Salon secondaire',
            'type' => 'salon_coiffure',
        ]);

        $this->assertTrue($user->aModule('pressing'));

        session(['current_institut_id' => $autreInstitut->id]);

        $this->assertFalse($user->aModule('pressing'));

        session(['current_institut_id' => $user->institut_id]);

        $this->assertTrue($user->aModule('pressing'));
    }

    public function test_un_type_sans_module_metier_renvoie_null(): void
    {
        EtablissementType::create([
            'code' => 'salon_coiffure',
            'libelle' => 'Salon de coiffure',
            'actif' => true,
        ]);

        $institut = Institut::create([
            'nom' => 'Salon Test',
            'email' => 'salon-module@test.com',
            'telephone' => '0102030405',
            'ville' => 'Abidjan',
            'type' => 'salon_coiffure',
            'actif' => true,
        ]);

        $this->assertNull($institut->moduleMetier());
        $this->assertFalse($institut->aModule('pressing'));
    }

    public function test_un_super_admin_peut_rattacher_un_type_au_module(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'actif' => true,
        ]);

        $type = EtablissementType::create([
            'code' => 'pressing',
            'libelle' => 'Pressing',
            'actif' => true,
            'position' => 12,
        ]);

        $this->actingAs($superAdmin)
            ->put(route('admin.etablissement-types.update', $type), [
                'libelle' => 'Pressing / Laverie',
                'code' => 'pressing',
                'module_metier' => 'pressing',
                'position' => 12,
                'actif' => 1,
            ])
            ->assertRedirect(route('admin.etablissement-types.index'));

        $this->assertSame('pressing', $type->fresh()->module_metier);
    }
}
