<?php

namespace Tests\Feature\Dashboard;

use App\Models\Client;
use App\Models\Institut;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChangementEtablissementTest extends TestCase
{
    use RefreshDatabase;

    private function creerClient(string $institutId): Client
    {
        return Client::create([
            'institut_id' => $institutId,
            'type_client' => 'personne_physique',
            'prenom' => 'Frank',
            'nom' => 'Ballo',
            'telephone' => '0700000001',
            'actif' => true,
            'points_fidelite' => 0,
        ]);
    }

    private function basculerVers(User $user, Institut $institut, string $depuis): void
    {
        $institut->forceFill(['proprietaire_id' => $user->id])->save();

        $this->actingAs($user)
            ->from($depuis)
            ->post(route('dashboard.mes-instituts.switch', $institut))
            ->assertRedirect($depuis);
    }

    public function test_une_fiche_de_l_ancien_etablissement_redirige_vers_le_dashboard_apres_bascule(): void
    {
        $user = $this->creerAdmin();
        $client = $this->creerClient($user->institut_id);

        $this->actingAs($user)
            ->get(route('dashboard.clients.show', $client))
            ->assertOk();

        $autre = $this->creerInstitut(['nom' => 'Deuxième établissement']);
        $this->basculerVers($user, $autre, route('dashboard.clients.show', $client));

        // L'enregistrement appartient à l'établissement précédent : au lieu d'un
        // 404, l'utilisateur revient sur son tableau de bord.
        $this->actingAs($user)
            ->get(route('dashboard.clients.show', $client))
            ->assertRedirect(route('dashboard.index'))
            ->assertSessionHas('warning');

        $this->actingAs($user)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('Vous êtes maintenant sur « Deuxième établissement »');
    }

    public function test_un_404_normal_est_conserve_sans_changement_d_etablissement(): void
    {
        $user = $this->creerAdmin();
        $client = $this->creerClient($user->institut_id);

        $autre = $this->creerInstitut(['nom' => 'Deuxième établissement']);

        session(['current_institut_id' => $autre->id]);

        $this->actingAs($user)
            ->get(route('dashboard.clients.show', $client))
            ->assertNotFound();
    }
}
