<?php

namespace Tests\Feature\Lavage;

use App\Models\EtablissementType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LavageModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');
    }

    private function creerTypeLavage(): EtablissementType
    {
        return EtablissementType::updateOrCreate(
            ['code' => 'lavage_auto'],
            [
                'libelle' => 'Lavage auto',
                'module_metier' => 'lavage_auto',
                'actif' => true,
                'position' => 11,
            ]
        );
    }

    private function navMobile(string $html): string
    {
        preg_match('/<nav class="lg:hidden fixed bottom-0.*?<\/nav>/s', $html, $matches);

        $this->assertNotEmpty($matches, 'Barre de navigation mobile introuvable');

        return $matches[0];
    }

    public function test_un_etablissement_sans_module_ne_voit_pas_le_menu_lavage(): void
    {
        $user = $this->creerAdmin(); // salon_coiffure

        $this->assertFalse($user->aModule('lavage_auto'));

        $this->actingAs($user)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertDontSee('Lavage auto')
            ->assertDontSee('data-module="lavage_auto"', false)
            ->assertDontSee('Lavage auto</h2>', false);
    }

    public function test_les_routes_lavage_sont_inaccessibles_sans_module(): void
    {
        $user = $this->creerAdmin();

        $this->actingAs($user)
            ->get(route('dashboard.lavage.passages.index'))
            ->assertNotFound();

        $this->actingAs($user)
            ->get(route('dashboard.lavage.file'))
            ->assertNotFound();
    }

    public function test_un_etablissement_lavage_voit_le_menu_et_accede_aux_ecrans(): void
    {
        $this->creerTypeLavage();
        $user = $this->creerAdmin([], ['type' => 'lavage_auto']);

        $this->assertTrue($user->aModule('lavage_auto'));

        $html = $this->actingAs($user)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('Lavage auto')
            ->assertSee('data-module="lavage_auto"', false)
            ->getContent();

        $this->assertStringContainsString('Lavages', $html);
        $this->assertStringContainsString('File d\'attente', $html);

        $this->actingAs($user)->get(route('dashboard.lavage.passages.index'))->assertOk();
    }

    public function test_le_menu_du_module_ne_contient_pas_d_entree_de_creation(): void
    {
        $routes = array_column(config('modules-metier.lavage_auto.menu', []), 'route');

        $this->assertNotContains('dashboard.lavage.passages.create', $routes);
        $this->assertContains('dashboard.lavage.passages.index', $routes);
        $this->assertContains('dashboard.lavage.file', $routes);
        $this->assertContains('dashboard.lavage.abonnements.index', $routes);
    }

    public function test_la_barre_mobile_reprend_le_menu_du_module_avec_le_tableau_de_bord(): void
    {
        $this->creerTypeLavage();
        $user = $this->creerAdmin([], ['type' => 'lavage_auto']);

        $html = $this->actingAs($user)
            ->get(route('dashboard.lavage.passages.index'))
            ->assertOk()
            ->getContent();

        $nav = $this->navMobile($html);

        $this->assertStringContainsString(route('dashboard.index'), $nav);
        $this->assertStringContainsString(route('dashboard.lavage.passages.index'), $nav);
        $this->assertStringContainsString(route('dashboard.lavage.file'), $nav);
        $this->assertStringContainsString(route('dashboard.lavage.abonnements.index'), $nav);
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
        $this->assertStringNotContainsString('dashboard.lavage', $nav);
    }

    public function test_le_module_suit_l_etablissement_actif(): void
    {
        $this->creerTypeLavage();
        $user = $this->creerAdmin([], ['type' => 'lavage_auto']);

        $autre = $this->creerInstitut(['nom' => 'Salon secondaire', 'type' => 'salon_coiffure']);

        $this->assertTrue($user->aModule('lavage_auto'));

        session(['current_institut_id' => $autre->id]);

        $this->assertFalse($user->aModule('lavage_auto'));
    }

    public function test_un_super_admin_peut_rattacher_un_type_au_module(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'actif' => true,
        ]);

        $type = EtablissementType::create([
            'code' => 'lavage_auto',
            'libelle' => 'Lavage auto',
            'actif' => true,
            'position' => 11,
        ]);

        $this->actingAs($superAdmin)
            ->put(route('admin.etablissement-types.update', $type), [
                'libelle' => 'Lavage auto',
                'code' => 'lavage_auto',
                'module_metier' => 'lavage_auto',
                'position' => 11,
                'actif' => 1,
            ])
            ->assertRedirect(route('admin.etablissement-types.index'));

        $this->assertSame('lavage_auto', $type->fresh()->module_metier);
    }
}
