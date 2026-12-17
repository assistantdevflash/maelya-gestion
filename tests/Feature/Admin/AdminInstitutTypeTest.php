<?php

namespace Tests\Feature\Admin;

use App\Models\EtablissementType;
use App\Models\Institut;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Changement du type d'activité d'un établissement, réservé au super admin.
 *
 * Côté établissement le type est en lecture seule (PageEditionInstitutTest) :
 * sinon un propriétaire pourrait passer d'une activité à l'autre sur le même
 * établissement au lieu de souscrire une formule multi-établissements.
 */
class AdminInstitutTypeTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');

        EtablissementType::create(['code' => 'salon_coiffure', 'libelle' => 'Salon de coiffure', 'actif' => true, 'position' => 1]);
        EtablissementType::create(['code' => 'restaurant', 'libelle' => 'Restaurant', 'actif' => true, 'position' => 2]);

        $this->superAdmin = User::factory()->create(['role' => 'super_admin', 'actif' => true]);
    }

    private function institut(): array
    {
        $admin = $this->creerAdmin([], ['type' => 'salon_coiffure']);

        return [$admin, Institut::find($admin->institut_id)];
    }

    public function test_le_super_admin_peut_changer_le_type_d_un_etablissement(): void
    {
        [, $institut] = $this->institut();

        $this->actingAs($this->superAdmin)
            ->patch(route('admin.instituts.type', $institut), ['type' => 'restaurant'])
            ->assertRedirect(route('admin.instituts.show', $institut))
            ->assertSessionHas('success');

        $this->assertSame('restaurant', $institut->fresh()->type);
    }

    public function test_un_type_inconnu_ou_inactif_est_refuse(): void
    {
        [, $institut] = $this->institut();

        EtablissementType::create(['code' => 'pressing', 'libelle' => 'Pressing', 'actif' => false, 'position' => 3]);

        $this->actingAs($this->superAdmin)
            ->patch(route('admin.instituts.type', $institut), ['type' => 'inexistant'])
            ->assertSessionHasErrors('type');

        $this->actingAs($this->superAdmin)
            ->patch(route('admin.instituts.type', $institut), ['type' => 'pressing'])
            ->assertSessionHasErrors('type');

        $this->assertSame('salon_coiffure', $institut->fresh()->type);
    }

    public function test_un_utilisateur_d_etablissement_ne_peut_pas_appeler_la_route(): void
    {
        [$admin, $institut] = $this->institut();

        $this->actingAs($admin)
            ->patch(route('admin.instituts.type', $institut), ['type' => 'restaurant'])
            ->assertForbidden();

        $this->assertSame('salon_coiffure', $institut->fresh()->type);
    }

    public function test_la_fiche_admin_propose_le_changement_de_type(): void
    {
        [, $institut] = $this->institut();

        $this->actingAs($this->superAdmin)
            ->get(route('admin.instituts.show', $institut))
            ->assertOk()
            ->assertSee('Changer le type')
            ->assertSee(route('admin.instituts.type', $institut), false)
            ->assertSee('<select id="admin-type-institut"', false);
    }
}
