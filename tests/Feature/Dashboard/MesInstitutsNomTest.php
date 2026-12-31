<?php

namespace Tests\Feature\Dashboard;

use App\Models\Abonnement;
use App\Models\EtablissementType;
use App\Models\Institut;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Le nom d'établissement est contrôlé aussi depuis « Mes établissements »
 * (création et modification), sans bloquer les fiches existantes qui gardent
 * leur nom historique.
 */
class MesInstitutsNomTest extends TestCase
{
    use RefreshDatabase;

    private function type(): EtablissementType
    {
        return EtablissementType::create([
            'code' => 'salon_coiffure',
            'libelle' => 'Salon de coiffure',
            'actif' => true,
            'position' => 1,
        ]);
    }

    /** Propriétaire avec un institut et un plan « essai » (multi-instituts). */
    private function admin(): array
    {
        $institut = $this->creerInstitut(['nom' => 'Institut Test', 'type' => 'salon_coiffure']);
        $user = User::factory()->create([
            'prenom' => 'Brice', 'nom_famille' => 'Deco', 'role' => 'admin',
            'actif' => true, 'institut_id' => $institut->id,
        ]);
        $institut->forceFill(['proprietaire_id' => $user->id])->save();

        $plan = $this->creerPlan(['slug' => 'essai']);
        Abonnement::create([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'montant' => 0,
            'periode' => 'mensuel', 'statut' => 'actif',
            'debut_le' => now()->toDateString(), 'expire_le' => now()->addDays(30)->toDateString(),
        ]);

        return [$user->fresh(), $institut->fresh()];
    }

    public function test_creer_un_etablissement_avec_un_nom_de_test_est_refuse(): void
    {
        [$admin] = $this->admin();
        $type = $this->type();

        $this->actingAs($admin)
            ->post(route('dashboard.mes-instituts.store'), [
                'nom' => 'Test',
                'ville' => 'Abidjan',
                'type' => $type->code,
            ])
            ->assertSessionHasErrors('nom');

        $this->assertSame(0, Institut::where('nom', 'Test')->count());
    }

    public function test_renommer_un_etablissement_en_nom_de_test_est_refuse(): void
    {
        [$admin, $institut] = $this->admin();
        $type = $this->type();

        $this->actingAs($admin)
            ->put(route('dashboard.mes-instituts.update', $institut), [
                'nom' => 'Test 1',
                'ville' => 'Abidjan',
                'type' => $type->code,
            ])
            ->assertSessionHasErrors('nom');

        $this->assertSame('Institut Test', $institut->fresh()->nom);
    }

    public function test_modifier_une_autre_information_sans_changer_le_nom_reste_possible(): void
    {
        [$admin, $institut] = $this->admin();
        $type = $this->type();

        // Le nom historique « Institut Test » n'est pas renvoyé tel quel : la
        // règle ne s'applique qu'au changement de nom.
        $this->actingAs($admin)
            ->put(route('dashboard.mes-instituts.update', $institut), [
                'nom' => $institut->nom,
                'ville' => 'Bouaké',
                'telephone' => '0505050505',
                'type' => $type->code,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard.mes-instituts.edit', $institut));

        $this->assertSame('Bouaké', $institut->fresh()->ville);
    }

    public function test_un_vrai_nouveau_nom_est_accepte(): void
    {
        [$admin, $institut] = $this->admin();
        $type = $this->type();

        $this->actingAs($admin)
            ->put(route('dashboard.mes-instituts.update', $institut), [
                'nom' => 'Salon Beauté Brice',
                'ville' => 'Abidjan',
                'type' => $type->code,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Salon Beauté Brice', $institut->fresh()->nom);
    }
}
