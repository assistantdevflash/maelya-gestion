<?php

namespace Tests\Feature\Sport;

use App\Models\EtablissementType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * La couche « salle de sport » suit le type d'établissement, pas le plan :
 * un salon ne doit rien voir ni pouvoir appeler.
 */
class SportModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');
    }

    private function typeSport(): EtablissementType
    {
        return EtablissementType::updateOrCreate(
            ['code' => 'salle_de_sport'],
            [
                'libelle' => 'Salle de sport',
                'module_metier' => 'salle_de_sport',
                'actif' => true,
                'position' => 18,
            ]
        );
    }

    private function adminSport(): User
    {
        $this->typeSport();

        return $this->creerAdmin([], ['type' => 'salle_de_sport']);
    }

    private function navMobile(string $html): string
    {
        preg_match('/<nav class="lg:hidden fixed bottom-0.*?<\/nav>/s', $html, $matches);

        $this->assertNotEmpty($matches, 'Barre de navigation mobile introuvable');

        return $matches[0];
    }

    public function test_un_etablissement_sans_module_ne_voit_pas_le_menu_sport(): void
    {
        $user = $this->creerAdmin(); // salon_coiffure

        $this->assertFalse($user->aModule('salle_de_sport'));

        $this->actingAs($user)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertDontSee('data-module="salle_de_sport"', false)
            ->assertDontSee('Accueil / pointage');
    }

    public function test_les_routes_sport_sont_inaccessibles_sans_module(): void
    {
        $user = $this->creerAdmin();

        $this->actingAs($user)->get(route('dashboard.sport.accueil'))->assertNotFound();
        $this->actingAs($user)->get(route('dashboard.sport.membres.index'))->assertNotFound();
        $this->actingAs($user)->get(route('dashboard.sport.abonnements.index'))->assertNotFound();
        $this->actingAs($user)->get(route('dashboard.sport.cours.index'))->assertNotFound();
        $this->actingAs($user)->get(route('dashboard.sport.statistiques'))->assertNotFound();
    }

    public function test_la_salle_de_sport_voit_le_module_et_l_accueil(): void
    {
        $user = $this->adminSport();

        $this->assertTrue($user->aModule('salle_de_sport'));

        $this->actingAs($user)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('data-module="salle_de_sport"', false)
            ->assertSee('Salle de sport');

        $this->actingAs($user)
            ->get(route('dashboard.sport.accueil'))
            ->assertOk()
            ->assertSee('Pointer une entrée');
    }

    public function test_la_navigation_mobile_reprend_les_ecrans_du_module(): void
    {
        $user = $this->adminSport();

        $html = $this->actingAs($user)->get(route('dashboard.sport.accueil'))->assertOk()->getContent();
        $nav = $this->navMobile($html);

        $this->assertStringContainsString(route('dashboard.sport.accueil'), $nav);
        $this->assertStringContainsString(route('dashboard.sport.membres.index'), $nav);
        $this->assertStringContainsString(route('dashboard.sport.abonnements.index'), $nav);
    }

    public function test_les_ecrans_du_module_s_affichent(): void
    {
        $user = $this->adminSport();

        foreach ([
            'dashboard.sport.membres.index',
            'dashboard.sport.abonnements.index',
            'dashboard.sport.cours.index',
            'dashboard.sport.formules',
            'dashboard.sport.statistiques',
        ] as $route) {
            $this->actingAs($user)->get(route($route))->assertOk();
        }
    }
}
