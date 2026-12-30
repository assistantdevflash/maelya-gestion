<?php

namespace Tests\Feature\Dashboard;

use App\Models\Client;
use App\Models\Institut;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Code client : séquentiel et lisible par établissement (CL-0001…), généré à
 * la création, affiché sur la fiche et les PDF, retrouvable par la recherche
 * (liste, caisse, recherche globale).
 */
class ClientCodeTest extends TestCase
{
    use RefreshDatabase;

    private function creer(string $institutId, string $prenom, string $nom, array $attrs = []): Client
    {
        return Client::create(array_merge([
            'institut_id' => $institutId,
            'type_client' => 'personne_physique',
            'prenom' => $prenom,
            'nom' => $nom,
            'telephone' => '07'.random_int(10000000, 99999999),
            'actif' => true,
        ], $attrs));
    }

    public function test_le_code_est_sequentiel_par_etablissement(): void
    {
        $admin = $this->creerAdmin();
        $autre = $this->creerAdmin();

        $premier = $this->creer($admin->institut_id, 'Awa', 'Koné');
        $second = $this->creer($admin->institut_id, 'Basile', 'Tie');
        $ailleurs = $this->creer($autre->institut_id, 'Zebulon', 'Farfelu');

        $this->assertSame('CL-0001', $premier->code_client);
        $this->assertSame('CL-0002', $second->code_client);
        // Chaque établissement a sa propre numérotation.
        $this->assertSame('CL-0001', $ailleurs->code_client);
    }

    public function test_le_code_continue_apres_le_dernier_existant(): void
    {
        $admin = $this->creerAdmin();

        $this->creer($admin->institut_id, 'Awa', 'Koné', ['code_client' => 'CL-0042']);

        $nouveau = $this->creer($admin->institut_id, 'Basile', 'Tie');

        $this->assertSame('CL-0043', $nouveau->code_client);
    }

    public function test_un_client_supprime_ne_libere_pas_son_code(): void
    {
        $admin = $this->creerAdmin();

        $supprime = $this->creer($admin->institut_id, 'Awa', 'Koné');
        $supprime->delete();

        $nouveau = $this->creer($admin->institut_id, 'Basile', 'Tie');

        $this->assertSame('CL-0002', $nouveau->code_client);
    }

    public function test_la_liste_retrouve_un_client_par_son_code(): void
    {
        $admin = $this->creerAdmin();
        $this->creer($admin->institut_id, 'Awa', 'Koné');
        $cible = $this->creer($admin->institut_id, 'Basile', 'Tie');

        $this->actingAs($admin)
            ->get(route('dashboard.clients.index', ['q' => $cible->code_client]))
            ->assertOk()
            ->assertSee('Basile')
            ->assertDontSee('Awa');
    }

    public function test_la_recherche_caisse_retrouve_le_code_et_le_renvoie(): void
    {
        $admin = $this->creerAdmin();
        $cible = $this->creer($admin->institut_id, 'Basile', 'Tie');

        $reponse = $this->actingAs($admin)
            ->getJson(route('dashboard.clients.recherche-json', ['q' => $cible->code_client]))
            ->assertOk();

        $this->assertContains($cible->id, collect($reponse->json())->pluck('id')->all());
        $this->assertSame($cible->code_client, collect($reponse->json())->firstWhere('id', $cible->id)['code']);
    }

    public function test_la_recherche_globale_trouve_le_client_par_son_code(): void
    {
        $admin = $this->creerAdmin();
        $cible = $this->creer($admin->institut_id, 'Basile', 'Tie');

        $this->actingAs($admin)
            ->getJson(route('dashboard.search').'?q='.$cible->code_client)
            ->assertOk()
            ->assertSee($cible->code_client);
    }

    public function test_la_fiche_affiche_le_code_client(): void
    {
        $admin = $this->creerAdmin();
        $client = $this->creer($admin->institut_id, 'Basile', 'Tie');

        $this->actingAs($admin)
            ->get(route('dashboard.clients.show', $client))
            ->assertOk()
            ->assertSee('Code client')
            ->assertSee($client->code_client);
    }

    public function test_le_pdf_de_la_fiche_affiche_le_code_client(): void
    {
        $admin = $this->creerAdmin();
        $client = $this->creer($admin->institut_id, 'Basile', 'Tie');

        $reponse = $this->actingAs($admin)
            ->get(route('dashboard.clients.fiche-pdf', $client))
            ->assertOk();

        // Le PDF est binaire : on vérifie le HTML source de la vue.
        $html = view('pdf.fiche-client', [
            'client' => $client,
            'institut' => Institut::find($admin->institut_id),
            'show' => ['achats' => false, 'rdv' => false, 'credits' => false, 'factures' => false, 'commandes' => false],
            'ventes' => collect(),
            'rdvs' => collect(),
            'credits' => collect(),
            'factures' => collect(),
            'commandes' => collect(),
        ])->render();

        $this->assertStringContainsString($client->code_client, $html);
        $this->assertStringNotContainsString(substr($client->id, 0, 12), $html);
        $this->assertStringContainsString('application/pdf', $reponse->headers->get('content-type'));
    }
}
