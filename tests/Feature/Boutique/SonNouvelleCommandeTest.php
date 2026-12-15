<?php

namespace Tests\Feature\Boutique;

use App\Models\Commande;
use App\Models\Institut;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Son de « nouvelle commande » (push + polling de secours).
 *
 * Le navigateur n'expose aucun réglage de son personnalisé pour les
 * notifications système : l'application joue son propre son dans la page dès
 * qu'un push arrive (message du service worker) ou que le compteur de
 * commandes « nouvelle » augmente.
 */
class SonNouvelleCommandeTest extends TestCase
{
    use RefreshDatabase;

    private function creerCommande(Institut $institut, string $statut = 'nouvelle'): Commande
    {
        return Commande::create([
            'institut_id' => $institut->id,
            'client_prenom' => 'Awa',
            'client_nom' => 'Client',
            'client_telephone' => '0701020304',
            'client_adresse' => 'Cocody, Abidjan',
            'sous_total' => 1000,
            'frais_livraison' => 0,
            'total' => 1000,
            'statut' => $statut,
        ]);
    }

    public function test_le_son_et_son_declencheur_sont_presents_dans_le_tableau_de_bord(): void
    {
        $admin = $this->creerAdmin();

        $this->actingAs($admin)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('id="maelya-son-commande"', false)
            ->assertSee('sounds/nouvelle-commande.wav', false)
            ->assertSee('maelya:notification-son', false)
            ->assertSee('count-nouvelles', false);
    }

    public function test_le_fichier_son_existe_et_est_un_wav_valide(): void
    {
        $chemin = public_path('sounds/nouvelle-commande.wav');

        $this->assertFileExists($chemin);
        $this->assertGreaterThan(1000, filesize($chemin));

        $entete = file_get_contents($chemin, false, null, 0, 12);
        $this->assertStringStartsWith('RIFF', $entete);
        $this->assertSame('WAVE', substr($entete, 8, 4));
    }

    public function test_le_service_worker_relaie_le_push_aux_onglets_ouverts(): void
    {
        $sw = file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString('silent:  false', $sw);
        $this->assertStringContainsString('maelya:notification-son', $sw);
        $this->assertStringContainsString('clients.matchAll', $sw);
    }

    public function test_le_compteur_ne_compte_que_les_commandes_nouvelles_de_l_etablissement(): void
    {
        $admin = $this->creerAdmin();

        $this->creerCommande($admin->institut);
        $this->creerCommande($admin->institut);
        $this->creerCommande($admin->institut, 'acceptee');
        $this->creerCommande($admin->institut, 'livree');

        $autre = $this->creerInstitut(['nom' => 'Autre établissement']);
        $this->creerCommande($autre);

        $this->actingAs($admin)
            ->getJson(route('dashboard.boutique.commandes.count-nouvelles'))
            ->assertOk()
            ->assertJson(['count' => 2]);
    }
}
