<?php

namespace Tests\Feature\Dashboard;

use App\Models\Client;
use App\Models\Credit;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Organisation de la fiche client : 6 onglets groupés, synthèse (panier moyen),
 * carte « À retenir », contacts actionnables et archivage sans rechargement.
 */
class ClientFicheOrganisationTest extends TestCase
{
    use RefreshDatabase;

    private function clientAvecVentes(User $admin): Client
    {
        $client = Client::create([
            'institut_id' => $admin->institut_id,
            'type_client' => 'personne_physique',
            'prenom' => 'Basile',
            'nom' => 'Tie',
            'telephone' => '0748606366',
            'email' => 'basile@example.com',
            'actif' => true,
        ]);

        foreach ([30000, 10000] as $total) {
            Vente::create([
                'institut_id' => $admin->institut_id,
                'user_id' => $admin->id,
                'client_id' => $client->id,
                'numero' => 'V-'.uniqid(),
                'total' => $total,
                'montant_paye' => $total,
                'mode_paiement' => 'cash',
                'statut' => 'validee',
            ]);
        }

        return $client;
    }

    private function fiche(User $admin, Client $client, string $query = ''): TestResponse
    {
        return $this->actingAs($admin)
            ->get(route('dashboard.clients.show', $client).$query);
    }

    public function test_les_onglets_sont_groupes_en_six_sections(): void
    {
        $admin = $this->creerAdmin();
        $client = $this->clientAvecVentes($admin);

        $html = $this->fiche($admin, $client)->assertOk()->getContent();

        // 6 onglets (onglet + contrôle segmenté), plus aucun onglet « plat » hérité.
        $this->assertSame(6, substr_count($html, 'role="tab"'));
        $this->assertStringContainsString("setTab('documents')", $html);
        $this->assertStringContainsString("setTab('finances')", $html);
        $this->assertStringContainsString("setTab('activite')", $html);
        $this->assertStringNotContainsString("setTab('devis')", $html);
        $this->assertStringNotContainsString("setTab('remises')", $html);
        $this->assertStringNotContainsString("setTab('timeline')", $html);

        // Sous-onglets segmentés
        $this->assertStringContainsString("setSous('achats', 'ventes')", $html);
        $this->assertStringContainsString("setSous('achats', 'commandes')", $html);
        $this->assertStringContainsString("setSous('documents', 'devis')", $html);
        $this->assertStringContainsString("setSous('finances', 'credits')", $html);
    }

    public function test_les_anciens_liens_d_onglet_ouvrent_le_bon_groupe(): void
    {
        $admin = $this->creerAdmin();
        $client = $this->clientAvecVentes($admin);

        // ?onglet=devis → onglet « documents », sous-onglet « devis »
        $html = $this->fiche($admin, $client, '?onglet=devis')->assertOk()->getContent();
        $this->assertStringContainsString('tab: \'documents\'', $html);
        $this->assertStringContainsString('\u0022documents\u0022:\u0022devis\u0022', $html);

        // ?onglet=timeline → onglet « activite »
        $html = $this->fiche($admin, $client, '?onglet=timeline')->assertOk()->getContent();
        $this->assertStringContainsString('tab: \'activite\'', $html);

        // ?onglet=commandes → onglet « achats », sous-onglet « commandes »
        $html = $this->fiche($admin, $client, '?onglet=commandes')->assertOk()->getContent();
        $this->assertStringContainsString('tab: \'achats\'', $html);
        $this->assertStringContainsString('\u0022achats\u0022:\u0022commandes\u0022', $html);
    }

    public function test_le_panier_moyen_et_le_nombre_de_visites_sont_affiches(): void
    {
        $admin = $this->creerAdmin();
        $client = $this->clientAvecVentes($admin);

        $this->fiche($admin, $client)
            ->assertOk()
            ->assertSee('Panier moyen')
            // 40 000 F pour 2 achats → 20 000 F de panier moyen
            ->assertSee('20 000')
            ->assertSee('40 000');
    }

    public function test_la_carte_a_retenir_signale_un_credit_en_retard(): void
    {
        $admin = $this->creerAdmin();
        $client = $this->clientAvecVentes($admin);

        // Sans alerte : la carte n'est pas rendue.
        $this->fiche($admin, $client)->assertOk()->assertDontSee('À retenir');

        $vente = Vente::where('client_id', $client->id)->firstOrFail();

        Credit::create([
            'institut_id' => $admin->institut_id,
            'client_id' => $client->id,
            'vente_id' => $vente->id,
            'montant_total' => 30000,
            'apport_initial' => 0,
            'reste_a_payer' => 12000,
            'nb_echeances' => 3,
            'frequence' => 'mensuelle',
            'statut' => 'retard',
            'date_debut' => now()->subMonth()->toDateString(),
            'date_fin_prevue' => now()->addMonths(2)->toDateString(),
        ]);

        $this->fiche($admin, $client)
            ->assertOk()
            ->assertSee('À retenir')
            ->assertSee('crédit en retard')
            ->assertSee('12 000');
    }

    public function test_la_note_client_et_l_anniversaire_apparaissent_dans_a_retenir(): void
    {
        $admin = $this->creerAdmin();
        $client = $this->clientAvecVentes($admin);
        $client->update([
            'notes' => 'Bon client et régulier dans ses achats',
            'date_naissance' => now()->format('m-d'),
        ]);

        $this->fiche($admin, $client)
            ->assertOk()
            ->assertSee('À retenir')
            ->assertSee('Anniversaire aujourd')
            ->assertSee('Bon client et régulier dans ses achats');
    }

    public function test_les_contacts_sont_des_actions_directes(): void
    {
        $admin = $this->creerAdmin();
        $client = $this->clientAvecVentes($admin);

        $this->fiche($admin, $client)
            ->assertOk()
            ->assertSee('href="tel:0748606366"', false)
            ->assertSee('href="mailto:basile@example.com"', false)
            ->assertSee('https://wa.me/0748606366', false)
            // L'ancienne carte « Actions » (doublon des contacts) n'existe plus.
            ->assertDontSee('>Actions<', false);
    }

    public function test_archiver_depuis_la_fiche_renvoie_la_fiche_et_non_la_liste(): void
    {
        $admin = $this->creerAdmin();
        $client = $this->clientAvecVentes($admin);

        $reponse = $this->actingAs($admin)->postJson(
            route('dashboard.clients.archiver', $client).'?fragment=show'
        );

        $reponse->assertOk()->assertJsonPath('ok', true);

        $html = $reponse->json('html');
        $this->assertStringContainsString('data-client="'.$client->id.'"', $html);
        $this->assertStringContainsString('Archivé', $html);
        $this->assertStringNotContainsString('data-clients-zone', $html);
    }

    public function test_l_historique_des_ventes_se_filtre_par_client(): void
    {
        $admin = $this->creerAdmin();
        $client = $this->clientAvecVentes($admin);

        // Un autre client avec sa propre vente ne doit pas apparaître.
        $autre = Client::create([
            'institut_id' => $admin->institut_id,
            'type_client' => 'personne_physique',
            'prenom' => 'Zebulon',
            'nom' => 'Farfelu',
            'telephone' => '0700000000',
            'actif' => true,
        ]);
        Vente::create([
            'institut_id' => $admin->institut_id,
            'user_id' => $admin->id,
            'client_id' => $autre->id,
            'numero' => 'V-AUTRE',
            'total' => 9000,
            'montant_paye' => 9000,
            'mode_paiement' => 'cash',
            'statut' => 'validee',
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard.ventes.index', ['client_id' => $client->id]))
            ->assertOk()
            ->assertSee('Basile')
            ->assertDontSee('Farfelu');
    }
}
