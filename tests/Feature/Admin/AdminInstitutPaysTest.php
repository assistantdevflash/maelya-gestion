<?php

namespace Tests\Feature\Admin;

use App\Models\EtablissementType;
use App\Models\Institut;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminInstitutPaysTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_fiche_etablissement_admin_affiche_le_pays(): void
    {
        EtablissementType::create(['code' => 'salon_coiffure', 'libelle' => 'Salon de coiffure', 'actif' => true, 'position' => 1]);

        $admin = $this->creerAdmin([], ['type' => 'salon_coiffure', 'pays' => 'Sénégal']);
        $institut = Institut::find($admin->institut_id);
        $superAdmin = User::factory()->create(['role' => 'super_admin', 'actif' => true]);

        $this->actingAs($superAdmin)
            ->get(route('admin.instituts.show', $institut))
            ->assertOk()
            ->assertSee('Pays')
            ->assertSee('Sénégal');
    }
}
