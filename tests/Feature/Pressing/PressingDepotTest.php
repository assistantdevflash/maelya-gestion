<?php

namespace Tests\Feature\Pressing;

use App\Models\Avoir;
use App\Models\CategoriePrestation;
use App\Models\Client;
use App\Models\EtablissementType;
use App\Models\PressingDepot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PressingDepotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');
    }

    private function adminPressing(): User
    {
        EtablissementType::updateOrCreate(
            ['code' => 'pressing'],
            [
                'libelle' => 'Pressing / Laverie',
                'module_metier' => 'pressing',
                'actif' => true,
                'position' => 12,
            ]
        );

        return $this->creerAdmin([], ['type' => 'pressing']);
    }

    private function creerDepot(User $user, array $surcharges = []): PressingDepot
    {
        $payload = array_merge([
            'client_nom' => 'Awa Traoré',
            'client_telephone' => '0701020304',
            'date_retrait_prevue' => now()->addDay()->toDateString(),
            'lignes' => [
                ['designation' => 'Chemise', 'type_piece' => 'Chemise', 'quantite' => 2, 'prix_unitaire' => 1000],
                ['designation' => 'Pantalon', 'type_piece' => 'Pantalon', 'quantite' => 1, 'prix_unitaire' => 1500],
            ],
            'montant_paye' => 0,
            'mode_paiement' => 'cash',
        ], $surcharges);

        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.store'), $payload)
            ->assertRedirect();

        return PressingDepot::latest('created_at')->firstOrFail();
    }

    public function test_creation_d_un_depot_avec_lignes_et_client(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user);

        $this->assertSame('depose', $depot->statut);
        $this->assertSame(3500, $depot->montant_total);
        $this->assertSame(0, $depot->montant_paye);
        $this->assertSame('impaye', $depot->statut_paiement);
        $this->assertNotNull($depot->client);
        $this->assertSame('Awa Traoré', $depot->client->nom_affichage);
        $this->assertCount(2, $depot->lignes);
        $this->assertStringStartsWith('P-'.now()->format('ymd').'-', $depot->numero);
    }

    public function test_encaissement_initial_cree_une_vente_et_un_paiement_partiel(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user, ['montant_paye' => 2000]);

        $this->assertSame(2000, $depot->montant_paye);
        $this->assertSame(1500, $depot->montant_restant);
        $this->assertSame('partiel', $depot->statut_paiement);
        $this->assertSame(1, $depot->ventes()->count());
        $this->assertSame($depot->id, $depot->ventes()->first()->pressing_depot_id);
    }

    public function test_le_solde_peut_etre_encaisse_au_retrait(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user, ['montant_paye' => 2000]);

        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.paiement', $depot), [
                'montant' => 1500,
                'mode_paiement' => 'mobile_money',
            ])
            ->assertRedirect();

        $depot->refresh();

        $this->assertSame(3500, $depot->montant_paye);
        $this->assertSame('paye', $depot->statut_paiement);
        $this->assertSame(2, $depot->ventes()->count());
    }

    public function test_les_transitions_de_statut_sont_controlees(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user);

        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.statut', $depot), ['statut' => 'pret'])
            ->assertSessionHas('error');

        $this->assertSame('depose', $depot->fresh()->statut);

        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.statut', $depot), ['statut' => 'en_traitement'])
            ->assertRedirect();

        $this->assertSame('en_traitement', $depot->fresh()->statut);

        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.statut', $depot), ['statut' => 'pret'])
            ->assertRedirect();

        $this->assertSame('pret', $depot->fresh()->statut);

        // Le retrait ne passe plus par le changement de statut : il exige la
        // sélection des articles et les quantités.
        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.statut', $depot), ['statut' => 'retire'])
            ->assertSessionHasErrors('statut');

        $this->assertSame('pret', $depot->fresh()->statut);

        $selection = [];
        $quantites = [];

        foreach ($depot->fresh('lignes')->lignes as $ligne) {
            $selection[$ligne->id] = '1';
            $quantites[$ligne->id] = $ligne->quantite;
        }

        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.retrait', $depot), [
                'selection' => $selection,
                'quantites' => $quantites,
            ])
            ->assertRedirect();

        $depot->refresh();

        $this->assertSame('retire', $depot->statut);
        $this->assertNotNull($depot->retire_le);
    }

    public function test_le_retrait_partiel_met_a_jour_les_quantites_et_le_statut(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user);
        $depot->update(['statut' => 'pret']);

        $ligne = $depot->lignes()->firstOrFail();

        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.retrait', $depot), [
                'selection' => [$ligne->id => '1'],
                'quantites' => [$ligne->id => 1],
            ])
            ->assertRedirect();

        $depot->refresh();
        $ligne->refresh();

        $this->assertSame('partiellement_retire', $depot->statut);
        $this->assertSame(1, $ligne->quantite_retiree);
        $this->assertSame(1, $ligne->quantite_restante);
        $this->assertSame(1, $depot->retraits()->count());
        $this->assertDatabaseHas('pressing_depot_statuts', [
            'depot_id' => $depot->id,
            'statut' => 'partiellement_retire',
        ]);
    }

    public function test_le_retrait_complet_apres_un_retrait_partiel_passe_au_statut_retire(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user);
        $depot->update(['statut' => 'pret']);

        $premiereLigne = $depot->lignes()->firstOrFail();

        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.retrait', $depot), [
                'selection' => [$premiereLigne->id => '1'],
                'quantites' => [$premiereLigne->id => 1],
            ])
            ->assertRedirect();

        $depot->refresh();
        $selection = [];
        $quantites = [];

        foreach ($depot->lignes as $ligne) {
            if ($ligne->quantite_restante > 0) {
                $selection[$ligne->id] = '1';
                $quantites[$ligne->id] = $ligne->quantite_restante;
            }
        }

        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.retrait', $depot), [
                'selection' => $selection,
                'quantites' => $quantites,
            ])
            ->assertRedirect();

        $depot->refresh();

        $this->assertSame('retire', $depot->statut);
        $this->assertNotNull($depot->retire_le);
        $this->assertSame(0, $depot->total_restant);
    }

    public function test_une_quantite_de_retrait_superieure_au_reste_est_refusee(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user);
        $depot->update(['statut' => 'pret']);

        $ligne = $depot->lignes()->firstOrFail();

        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.retrait', $depot), [
                'selection' => [$ligne->id => '1'],
                'quantites' => [$ligne->id => 99],
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, $ligne->fresh()->quantite_retiree);
        $this->assertSame('pret', $depot->fresh()->statut);
    }

    public function test_l_annulation_est_refusee_apres_un_retrait_partiel(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user);
        $depot->update(['statut' => 'pret']);

        $ligne = $depot->lignes()->firstOrFail();

        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.retrait', $depot), [
                'selection' => [$ligne->id => '1'],
                'quantites' => [$ligne->id => 1],
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.annuler', $depot), [
                'motif_annulation' => 'Test',
            ])
            ->assertSessionHas('error');

        $this->assertSame('partiellement_retire', $depot->fresh()->statut);
    }

    public function test_le_formulaire_de_retrait_affiche_les_articles_restants(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user);
        $depot->update(['statut' => 'pret']);

        $ligne = $depot->lignes()->firstOrFail();

        $this->actingAs($user)
            ->get(route('dashboard.pressing.depots.show', $depot))
            ->assertOk()
            ->assertSee('Retirer les articles')
            ->assertSee('name="selection['.$ligne->id.']"', false)
            ->assertSee('name="quantites['.$ligne->id.']"', false);
    }

    public function test_annulation_avec_paiement_cree_un_avoir_et_annule_la_vente(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user, ['montant_paye' => 2000]);

        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.annuler', $depot), [
                'motif_annulation' => 'Erreur de saisie',
            ])
            ->assertRedirect();

        $depot->refresh();

        $this->assertSame('annule', $depot->statut);
        $this->assertSame('Erreur de saisie', $depot->motif_annulation);
        $this->assertSame('annulee', $depot->ventes()->first()->statut);
        $this->assertDatabaseCount('avoirs', 1);
        $this->assertSame(2000, (int) Avoir::withoutGlobalScopes()->first()->montant);
    }

    public function test_le_ticket_et_le_suivi_publics_sont_accessibles_par_lien_signe(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user);

        $ticketUrl = URL::signedRoute('pressing.ticket.public', ['depot' => $depot->id]);
        $suiviUrl = URL::signedRoute('pressing.suivi.public', ['depot' => $depot->id]);

        $this->get($ticketUrl)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->get($suiviUrl)
            ->assertOk()
            ->assertSee('#'.$depot->numero)
            ->assertSee('Déposé');
    }

    public function test_une_signature_invalide_est_refusee(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user);

        $this->get('/pressing/suivi/'.$depot->id)->assertForbidden();
    }

    public function test_un_employe_ne_peut_pas_gerer_les_tarifs(): void
    {
        $admin = $this->adminPressing();

        $employe = User::factory()->create([
            'role' => 'employe',
            'actif' => true,
            'institut_id' => $admin->institut_id,
        ]);

        $this->actingAs($employe)
            ->get(route('dashboard.pressing.tarifs'))
            ->assertForbidden();
    }

    public function test_les_ecrans_du_module_s_affichent_sans_erreur(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user, ['montant_paye' => 1000]);

        $this->actingAs($user)->get(route('dashboard.pressing.depots.show', $depot))->assertOk();
        $this->actingAs($user)->get(route('dashboard.pressing.retraits'))->assertOk();
        $this->actingAs($user)->get(route('dashboard.pressing.tarifs'))->assertOk();
        $this->actingAs($user)->get(route('dashboard.pressing.statistiques'))->assertOk();
        $this->actingAs($user)->get(route('dashboard.index'))->assertOk()->assertSee('Pressing / Laverie');
    }

    public function test_ajout_d_un_tarif_cree_la_categorie_pressing(): void
    {
        $user = $this->adminPressing();

        $this->actingAs($user)
            ->post(route('dashboard.pressing.tarifs.store'), [
                'nom' => 'Chemise — lavage + repassage',
                'prix' => 1000,
            ])
            ->assertRedirect();

        $categorie = CategoriePrestation::where('nom', 'Pressing')->first();

        $this->assertNotNull($categorie);
        $this->assertDatabaseHas('prestations', [
            'categorie_id' => $categorie->id,
            'nom' => 'Chemise — lavage + repassage',
            'prix' => 1000,
        ]);
    }

    public function test_la_fiche_client_affiche_les_depots_pressing(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user);

        $this->actingAs($user)
            ->get(route('dashboard.clients.show', $depot->client))
            ->assertOk()
            ->assertSee('#'.$depot->numero);
    }

    public function test_un_client_selectionne_prime_sur_les_champs_de_passage(): void
    {
        $user = $this->adminPressing();

        $client = Client::create([
            'institut_id' => $user->institut_id,
            'type_client' => 'personne_physique',
            'prenom' => 'Frank',
            'nom' => 'Ballo',
            'telephone' => '0700000001',
            'actif' => true,
            'points_fidelite' => 0,
        ]);

        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.store'), [
                'client_id' => $client->id,
                // Ces champs sont masqués côté interface dès qu'un client est
                // sélectionné ; le serveur doit malgré tout privilégier client_id.
                'client_nom' => 'Autre Personne',
                'client_telephone' => '0709999999',
                'lignes' => [
                    ['designation' => 'Chemise', 'quantite' => 1, 'prix_unitaire' => 1000],
                ],
                'montant_paye' => 0,
                'mode_paiement' => 'cash',
            ])
            ->assertRedirect();

        $depot = PressingDepot::latest('created_at')->firstOrFail();

        $this->assertSame($client->id, $depot->client_id);
        $this->assertDatabaseMissing('clients', ['telephone' => '0709999999']);
    }

    public function test_le_bouton_ajouter_une_ligne_est_place_apres_la_derniere_ligne(): void
    {
        $user = $this->adminPressing();

        $html = $this->actingAs($user)
            ->get(route('dashboard.pressing.depots.create'))
            ->assertOk()
            ->getContent();

        $header = strpos($html, 'Pièces déposées');
        $bouton = strpos($html, 'Ajouter une ligne', $header);

        $this->assertNotFalse($header);
        $this->assertNotFalse($bouton);

        $avantBouton = substr($html, 0, $bouton);
        $dernierTemplate = strrpos($avantBouton, '</template>');

        $this->assertNotFalse($dernierTemplate);
        $this->assertGreaterThan($header, $dernierTemplate);
    }

    public function test_le_bouton_imprimer_lance_limpression_directe(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user);

        $html = $this->actingAs($user)
            ->get(route('dashboard.pressing.depots.show', $depot))
            ->assertOk()
            ->getContent();

        $ticketUrl = route('dashboard.pressing.depots.ticket', $depot);

        $this->assertStringContainsString('x-data="printButton()"', $html);
        $this->assertStringContainsString("print('".$ticketUrl."', 'Ticket-".$depot->code_retrait.".pdf')", $html);
        $this->assertStringNotContainsString('href="'.$ticketUrl.'" target="_blank"', $html);

        // Sur mobile, une iframe ne peut pas être imprimée : on partage le PDF
        $this->assertStringContainsString('function impressionMobile()', $html);
        $this->assertStringContainsString('navigator.canShare', $html);
    }

    public function test_le_formulaire_masque_le_client_de_passage_et_filtre_les_prestations(): void
    {
        $user = $this->adminPressing();

        $html = $this->actingAs($user)
            ->get(route('dashboard.pressing.depots.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('x-show="!selected"', $html);
        $this->assertStringContainsString(':disabled="selected"', $html);
        $this->assertStringContainsString('prestationsDisponibles(index)', $html);
    }
}
