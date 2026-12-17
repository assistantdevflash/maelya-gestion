<?php

namespace Tests\Feature\Restaurant;

use App\Models\CategoriePrestation;
use App\Models\Commande;
use App\Models\EtablissementType;
use App\Models\Prestation;
use App\Models\RestaurantCommande;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RestaurantStatistiqueRechercheTest extends TestCase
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

    private function plat(string $nom, int $prix): Prestation
    {
        $section = CategoriePrestation::firstOrCreate(
            ['institut_id' => $this->admin->institut_id, 'nom' => 'Plats'],
            ['ordre' => 0]
        );

        return Prestation::create([
            'institut_id' => $this->admin->institut_id,
            'categorie_id' => $section->id,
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

    private function ouvrir(string $nom = 'Poulet braisé', int $prix = 3000, int $quantite = 1, array $surcharges = []): RestaurantCommande
    {
        $plat = $this->plat($nom, $prix);

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.store'), array_merge([
            'type_service' => 'sur_place',
            'table_id' => $this->table()->id,
            'couverts' => 2,
            'lignes' => [['prestation_id' => $plat->id, 'quantite' => $quantite]],
        ], $surcharges))->assertRedirect();

        return RestaurantCommande::latest('created_at')->firstOrFail();
    }

    private function commandeEnLigne(int $montant = 7500): RestaurantCommande
    {
        $commande = Commande::create([
            'institut_id' => $this->admin->institut_id,
            'numero' => 'CMD-'.uniqid(),
            'client_prenom' => 'Awa',
            'client_nom' => 'Cliente',
            'client_telephone' => '0701020304',
            'client_adresse' => 'Cocody',
            'sous_total' => $montant,
            'frais_livraison' => 0,
            'total' => $montant,
            'statut' => 'livree',
        ]);

        return RestaurantCommande::create([
            'institut_id' => $this->admin->institut_id,
            'user_id' => $this->admin->id,
            'numero' => 'R-'.uniqid(),
            'commande_id' => $commande->id,
            'type_service' => 'livraison',
            'couverts' => 1,
            'statut' => 'en_cours',
            'statut_paiement' => 'impaye',
            'montant_total' => $montant,
            'ouverte_le' => now(),
        ]);
    }

    // ── Statistiques ─────────────────────────────────────────────────────────

    public function test_les_statistiques_calculent_recette_ticket_moyen_et_plats(): void
    {
        $commande = $this->ouvrir('Poulet braisé', 3000, 2);
        $this->ouvrir('Attiéké poisson', 2500, 1, [
            'type_service' => 'emporter',
            'table_id' => null,
        ]);

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.paiement', $commande), [
            'montant' => 6000,
            'mode_paiement' => 'cash',
        ]);

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.statistiques'))
            ->assertOk()
            ->assertSee('Statistiques restaurant')
            ->assertSee('Poulet brais', false)
            ->assertSee('Ticket moyen')
            ->assertSee('6 000');
    }

    public function test_la_repartition_par_service_isole_les_commandes_en_ligne(): void
    {
        // Livraison saisie à la main au restaurant.
        $this->ouvrir('Brochettes de bœuf', 4000, 1, [
            'type_service' => 'livraison',
            'table_id' => null,
        ]);

        // Commande en ligne : son miroir est rangé en `livraison`, mais elle
        // doit apparaître sur sa propre ligne « En ligne ».
        $this->commandeEnLigne(7500);

        $html = $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.statistiques'))
            ->assertOk()
            ->getContent();

        $debut = strpos($html, 'Répartition par service');
        $fin = strpos($html, 'Plats les plus vendus');
        $bloc = substr($html, $debut, $fin - $debut);

        $this->assertStringContainsString('En ligne', $bloc);
        $this->assertStringContainsString('1 · 7 500 F', $bloc);
        $this->assertStringContainsString('Livraison', $bloc);
        $this->assertStringContainsString('1 · 4 000 F', $bloc);

        $this->assertLessThan(
            strpos($bloc, '>Livraison<'),
            strpos($bloc, '>En ligne<'),
            'La ligne En ligne est présentée avant les types de service classiques.'
        );
    }

    public function test_les_statistiques_excluent_les_commandes_annulees_du_total(): void
    {
        $commande = $this->ouvrir();
        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.annuler', $commande));

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.statistiques'))
            ->assertOk()
            ->assertSee('Commandes annulées');
    }

    public function test_un_employe_ne_voit_pas_les_statistiques(): void
    {
        $employe = User::factory()->create([
            'role' => 'employe',
            'actif' => true,
            'institut_id' => $this->admin->institut_id,
        ]);

        $this->actingAs($employe)
            ->get(route('dashboard.restaurant.statistiques'))
            ->assertForbidden();
    }

    // ── Recherche globale ────────────────────────────────────────────────────

    public function test_la_recherche_globale_trouve_une_commande(): void
    {
        $commande = $this->ouvrir();

        $this->actingAs($this->admin)
            ->getJson(route('dashboard.search').'?q='.$commande->numero)
            ->assertOk()
            ->assertSee('Commandes restaurant')
            ->assertSee($commande->numero);
    }

    public function test_la_recherche_globale_trouve_une_commande_par_table(): void
    {
        $this->ouvrir();

        $this->actingAs($this->admin)
            ->getJson(route('dashboard.search').'?q=T1')
            ->assertOk()
            ->assertSee('Commandes restaurant');
    }

    public function test_un_etablissement_sans_module_ne_recoit_aucun_resultat_restaurant(): void
    {
        $this->ouvrir();

        $autre = $this->creerAdmin([], ['type' => 'salon_coiffure']);

        $this->actingAs($autre)
            ->getJson(route('dashboard.search').'?q=Poulet')
            ->assertOk()
            ->assertDontSee('Commandes restaurant');
    }
}
