<?php

namespace Tests\Feature\Admin;

use App\Models\EtablissementType;
use App\Models\Institut;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Renommage d'un établissement par le super admin : corrige les noms de test
 * laissés par un compte (« Test »), avec la même règle de contenu.
 */
class AdminInstitutRenommerTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        EtablissementType::create([
            'code' => 'lavage_auto', 'libelle' => 'Lavage auto', 'actif' => true, 'position' => 1,
        ]);

        $this->superAdmin = User::factory()->create(['role' => 'super_admin', 'actif' => true]);
    }

    private function institutTest(): Institut
    {
        $admin = $this->creerAdmin([], ['type' => 'lavage_auto']);

        $institut = Institut::findOrFail($admin->institut_id);
        $institut->update(['nom' => 'Test']);

        return $institut->fresh();
    }

    public function test_le_super_admin_renomme_un_etablissement(): void
    {
        $institut = $this->institutTest();

        $this->actingAs($this->superAdmin)
            ->patch(route('admin.instituts.renommer', $institut), ['nom' => 'Lavage Auto Kofi'])
            ->assertRedirect(route('admin.instituts.show', $institut))
            ->assertSessionHas('success');

        $this->assertSame('Lavage Auto Kofi', $institut->fresh()->nom);
    }

    public function test_un_nouveau_nom_de_test_est_refuse(): void
    {
        $institut = $this->institutTest();

        $this->actingAs($this->superAdmin)
            ->patch(route('admin.instituts.renommer', $institut), ['nom' => 'Test 2'])
            ->assertSessionHasErrors(['nom' => 'Ce nom semble être un nom de test. Indiquez le nom réel de votre établissement (ex. « Salon Beauté Awa »).']);

        $this->assertSame('Test', $institut->fresh()->nom);
    }

    public function test_le_libelle_du_type_seul_est_refuse(): void
    {
        $institut = $this->institutTest();

        $this->actingAs($this->superAdmin)
            ->patch(route('admin.instituts.renommer', $institut), ['nom' => 'Lavage auto'])
            ->assertSessionHasErrors('nom');

        $this->assertSame('Test', $institut->fresh()->nom);
    }

    public function test_un_admin_simple_ne_peut_pas_renommer_un_etablissement(): void
    {
        $institut = $this->institutTest();
        $admin = $this->creerAdmin();

        $this->actingAs($admin)
            ->patch(route('admin.instituts.renommer', $institut), ['nom' => 'Autre nom'])
            ->assertForbidden();

        $this->assertSame('Test', $institut->fresh()->nom);
    }

    public function test_la_fiche_admin_propose_le_renommage(): void
    {
        $institut = $this->institutTest();

        $this->actingAs($this->superAdmin)
            ->get(route('admin.instituts.show', $institut))
            ->assertOk()
            ->assertSee(route('admin.instituts.renommer', $institut), false)
            ->assertSee('Renommer');
    }
}
