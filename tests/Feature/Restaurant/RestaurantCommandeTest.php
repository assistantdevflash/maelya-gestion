<?php

namespace Tests\Feature\Restaurant;

use App\Models\Avoir;
use App\Models\CategoriePrestation;
use App\Models\EtablissementType;
use App\Models\Prestation;
use App\Models\RestaurantCommande;
use App\Models\RestaurantCommandeLigne;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RestaurantCommandeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');

        EtablissementType::updateOrCreate(
            ['code' => 'restaurant'],
            ['libelle' => 'Restaurant', 'module_metier' => 'restaurant', 'actif' => true, 'position' => 30]
        );

        $this->admin = $this->creerAdmin([], ['type' => 'restaurant']);
    }

    private function section(string $nom = 'Plats'): CategoriePrestation
    {
        return CategoriePrestation::firstOrCreate(
            ['institut_id' => $this->admin->institut_id, 'nom' => $nom],
            ['ordre' => 0]
        );
    }

    private function plat(string $nom = 'Poulet braisé', int $prix = 3000): Prestation
    {
        return Prestation::create([
            'institut_id' => $this->admin->institut_id,
            'categorie_id' => $this->section()->id,
            'nom' => $nom,
            'prix' => $prix,
            'actif' => true,
        ]);
    }

    private function table(string $nom = 'T1'): RestaurantTable
    {
        return RestaurantTable::firstOrCreate(
            ['nom' => $nom],
            ['zone' => 'salle', 'capacite' => 4, 'position' => 1, 'active' => true]
        );
    }

    private function ouvrir(array $surcharges = [], ?User $user = null)
    {
        $user ??= $this->admin;
        $plat = $this->plat();

        return $this->actingAs($user)->post(route('dashboard.restaurant.commandes.store'), array_merge([
            'type_service' => 'sur_place',
            'table_id' => $this->table()->id,
            'couverts' => 2,
            'lignes' => [
                ['prestation_id' => $plat->id, 'quantite' => 2],
            ],
        ], $surcharges));
    }

    public function test_ouverture_d_une_commande_calcule_le_total_et_le_numero(): void
    {
        $this->ouvrir()->assertRedirect();

        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        $this->assertSame('en_cours', $commande->statut);
        $this->assertSame('impaye', $commande->statut_paiement);
        $this->assertSame(6000, (int) $commande->montant_total);
        $this->assertSame('sur_place', $commande->type_service);
        $this->assertSame(2, (int) $commande->couverts);
        $this->assertStringStartsWith('R-'.now()->format('ymd').'-', $commande->numero);
        $this->assertSame('en_attente', $commande->lignes->first()->statut);
    }

    public function test_le_prix_est_relu_en_base_et_non_depuis_le_formulaire(): void
    {
        $plat = $this->plat('Attiéké poisson', 2500);

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.store'), [
            'type_service' => 'emporter',
            'couverts' => 1,
            'lignes' => [
                ['prestation_id' => $plat->id, 'quantite' => 1, 'prix_unitaire' => 1],
            ],
        ])->assertRedirect();

        $ligne = RestaurantCommandeLigne::firstOrFail();

        $this->assertSame(2500, (int) $ligne->prix_unitaire);
    }

    public function test_une_table_occupee_ne_peut_pas_recevoir_une_seconde_commande(): void
    {
        $this->ouvrir()->assertRedirect();

        $this->ouvrir()->assertSessionHas('error');

        $this->assertSame(1, RestaurantCommande::count());
    }

    public function test_un_service_sur_place_exige_une_table(): void
    {
        $plat = $this->plat();

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.store'), [
            'type_service' => 'sur_place',
            'couverts' => 2,
            'lignes' => [['prestation_id' => $plat->id, 'quantite' => 1]],
        ])->assertSessionHasErrors('table_id');

        $this->assertSame(0, RestaurantCommande::count());
    }

    public function test_l_envoi_en_cuisine_passe_les_lignes_en_preparation(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.cuisine', $commande))
            ->assertSessionHas('success');

        $ligne = $commande->lignes()->firstOrFail();

        $this->assertSame('en_preparation', $ligne->statut);
        $this->assertNotNull($ligne->envoye_le);
        $this->assertSame('en_cours', $commande->fresh()->statut);
    }

    public function test_un_plat_peut_etre_envoye_seul_en_cuisine(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        // Deuxième plat, encore en attente.
        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.ligne.store', $commande), [
            'prestation_id' => $this->plat('Attiéké poisson', 2500)->id,
            'quantite' => 1,
        ])->assertSessionHas('success');

        $ligne = $commande->lignes()->where('statut', 'en_attente')->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.ligne.cuisine', [$commande, $ligne]))
            ->assertSessionHas('success');

        $this->assertSame('en_preparation', $ligne->fresh()->statut);
        $this->assertNotNull($ligne->fresh()->envoye_le);

        // L'autre ligne n'a pas bougé.
        $this->assertSame(1, $commande->lignes()->where('statut', 'en_attente')->count());
    }

    public function test_le_bouton_global_disparait_quand_tout_est_envoye(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        // Tout est encore en attente : bouton global + bouton par ligne.
        $html = $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.show', $commande))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(route('dashboard.restaurant.commandes.cuisine', $commande), $html);
        $this->assertStringContainsString(route('dashboard.restaurant.commandes.ligne.cuisine', [$commande, $commande->lignes->first()]), $html);

        // Tout part en cuisine : plus aucun bouton d'envoi, ni global ni par ligne.
        $ligne = $commande->lignes->first();
        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.cuisine', $commande));

        $html = $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.show', $commande))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString(route('dashboard.restaurant.commandes.cuisine', $commande), $html);
        $this->assertStringNotContainsString(route('dashboard.restaurant.commandes.ligne.cuisine', [$commande, $ligne]), $html);
    }

    public function test_la_commande_passe_servie_quand_toutes_les_lignes_sont_pretes(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();
        $ligne = $commande->lignes()->firstOrFail();

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.cuisine', $commande));

        $this->actingAs($this->admin)
            ->patch(route('dashboard.restaurant.cuisine.ligne', $ligne), ['statut' => 'pret'])
            ->assertRedirect();

        $commande->refresh();

        $this->assertSame('pret', $ligne->fresh()->statut);
        $this->assertSame('servie', $commande->statut);
        $this->assertNotNull($commande->servie_le);
    }

    public function test_le_bouton_plats_remis_au_client_cloture_le_service(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        $html = $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.show', $commande))
            ->assertOk()
            ->assertSee('Plats remis au client')
            ->getContent();

        $this->assertStringNotContainsString('Marquer servie', $html);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.servie', $commande))
            ->assertSessionHas('success');

        $commande->refresh();

        $this->assertSame('servie', $commande->statut);
        $this->assertNotNull($commande->servie_le);
        $this->assertSame('servi', $commande->lignes()->first()->statut);

        // Une commande servie n'offre plus le bouton, mais reste à encaisser.
        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.show', $commande))
            ->assertOk()
            ->assertDontSee('Plats remis au client')
            ->assertSee('Encaisser');
    }

    public function test_l_encaissement_cree_une_vente_rattachee_et_passe_la_commande_payee(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.paiement', $commande), [
                'montant' => 6000,
                'mode_paiement' => 'mobile_money',
            ])
            ->assertSessionHas('success');

        $commande->refresh();
        $vente = Vente::where('restaurant_commande_id', $commande->id)->firstOrFail();

        $this->assertSame(6000, (int) $vente->total);
        $this->assertSame('mobile_money', $vente->mode_paiement);
        $this->assertSame(6000, (int) $commande->montant_paye);
        $this->assertSame('paye', $commande->statut_paiement);
        $this->assertSame('payee', $commande->statut);
    }

    public function test_un_encaissement_partiel_laisse_la_commande_a_encaisser(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.paiement', $commande), [
                'montant' => 2000,
                'mode_paiement' => 'cash',
            ])
            ->assertSessionHas('success');

        $commande->refresh();

        $this->assertSame('partiel', $commande->statut_paiement);
        $this->assertSame(4000, $commande->montant_restant);
        $this->assertNotSame('payee', $commande->statut);
    }

    public function test_un_encaissement_superieur_au_total_est_refuse(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.paiement', $commande), [
                'montant' => 9000,
                'mode_paiement' => 'cash',
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, Vente::count());
    }

    public function test_l_annulation_d_une_commande_encaissee_cree_un_avoir(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.paiement', $commande), [
            'montant' => 2000,
            'mode_paiement' => 'cash',
        ]);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.annuler', $commande), ['motif_annulation' => 'Erreur de saisie'])
            ->assertSessionHas('success');

        $commande->refresh();

        $this->assertSame('annulee', $commande->statut);
        $this->assertSame('Erreur de saisie', $commande->motif_annulation);
        $this->assertSame('annulee', Vente::where('restaurant_commande_id', $commande->id)->firstOrFail()->statut);
        $this->assertSame(1, Avoir::count());
    }

    public function test_une_commande_entierement_payee_ne_peut_plus_etre_annulee(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.paiement', $commande), [
            'montant' => 6000,
            'mode_paiement' => 'cash',
        ]);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.annuler', $commande))
            ->assertSessionHas('error');

        $this->assertSame('payee', $commande->fresh()->statut);
    }

    public function test_un_employe_ne_peut_pas_annuler_une_commande(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        $employe = User::factory()->create([
            'role' => 'employe',
            'actif' => true,
            'institut_id' => $this->admin->institut_id,
        ]);

        $this->actingAs($employe)
            ->post(route('dashboard.restaurant.commandes.annuler', $commande))
            ->assertForbidden();

        $this->assertSame('en_cours', $commande->fresh()->statut);
    }

    public function test_le_ticket_pdf_est_genere(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        $reponse = $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.ticket', $commande));

        $reponse->assertOk();
        $reponse->assertHeader('content-type', 'application/pdf');

        $contenu = $reponse->streamedContent() ?: $reponse->getContent();
        $this->assertStringStartsWith('%PDF', $contenu);
    }

    public function test_un_plat_peut_etre_ajoute_apres_l_envoi_en_cuisine(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        // Les lignes existantes partent en cuisine : la commande reste ouverte.
        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.cuisine', $commande));

        $nouveau = $this->plat('Attiéké poisson', 2500);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.ligne.store', $commande), [
                'prestation_id' => $nouveau->id,
                'quantite' => 2,
                'notes' => 'Bien pimenté',
            ])
            ->assertSessionHas('success');

        $commande->refresh();

        $this->assertSame(2, $commande->lignes()->count());
        $this->assertSame(11000, (int) $commande->montant_total); // 6 000 + 2 × 2 500

        $ligne = $commande->lignes()->where('prestation_id', $nouveau->id)->firstOrFail();
        $this->assertSame('en_attente', $ligne->statut);
        $this->assertSame('Bien pimenté', $ligne->notes);
        $this->assertSame(5000, (int) $ligne->sous_total);
    }

    public function test_un_admin_peut_ajouter_un_plat_hors_carte(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.ligne.store', $commande), [
                'designation' => 'Plat du jour',
                'prix_unitaire' => 1500,
                'quantite' => 1,
            ])
            ->assertSessionHas('success');

        $ligne = $commande->lignes()->where('designation', 'Plat du jour')->firstOrFail();

        $this->assertNull($ligne->prestation_id);
        $this->assertSame(1500, (int) $ligne->prix_unitaire);
        $this->assertSame(7500, (int) $commande->fresh()->montant_total);
    }

    public function test_l_ajout_exige_un_plat_ou_une_designation(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.ligne.store', $commande), ['quantite' => 1])
            ->assertSessionHasErrors(['prestation_id']);

        $this->assertSame(1, $commande->lignes()->count());
    }

    public function test_l_ajout_d_un_plat_est_refuse_sur_une_commande_payee(): void
    {
        $this->ouvrir()->assertRedirect();
        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.paiement', $commande), [
            'montant' => 6000,
            'mode_paiement' => 'cash',
        ]);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.ligne.store', $commande), [
                'prestation_id' => $this->plat('Nouveau plat', 1000)->id,
                'quantite' => 1,
            ])
            ->assertSessionHas('error');

        $this->assertSame(1, $commande->lignes()->count());
    }

    public function test_le_menu_alimente_le_formulaire_de_commande(): void
    {
        $this->plat('Poulet braisé', 3000);
        $this->section('Boissons');

        $html = $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.create'))
            ->assertOk()
            ->assertSee('Nouvelle commande')
            ->getContent();

        // Le menu est injecté en JSON dans le composant Alpine : l'accent est
        // échappé, on vérifie donc la présence du plat en clair.
        $this->assertStringContainsString('Poulet brais', $html);
    }

    public function test_la_recherche_de_client_est_proposee(): void
    {
        $this->actingAs($this->admin)
            ->getJson(route('dashboard.restaurant.clients.recherche').'?q=Awa')
            ->assertOk()
            ->assertJsonStructure([]);
    }
}
