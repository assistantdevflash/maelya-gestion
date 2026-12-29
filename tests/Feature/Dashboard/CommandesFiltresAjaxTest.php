<?php

namespace Tests\Feature\Dashboard;

use App\Models\Commande;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Liste des commandes boutique : la carte « Filtres » est repliable (fermée
 * par défaut) et applique les filtres en AJAX, sans recharger la page.
 */
class CommandesFiltresAjaxTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->creerAdmin(['role' => 'admin']);
    }

    private function commande(array $attributs = []): Commande
    {
        return Commande::create(array_merge([
            'institut_id' => $this->admin->institut_id,
            'client_prenom' => 'Zaouri',
            'client_nom' => 'Basile',
            'client_telephone' => '0748606366',
            'client_adresse' => 'Bingerville, rue 12',
            'sous_total' => 5000,
            'frais_livraison' => 1500,
            'total' => 6500,
            'statut' => 'nouvelle',
            'mode_paiement' => 'cash',
            'payee' => false,
        ], $attributs));
    }

    public function test_la_carte_des_filtres_est_repliable_et_fermee_par_defaut(): void
    {
        $this->actingAs($this->admin)
            ->get(route('dashboard.boutique.commandes.index'))
            ->assertOk()
            ->assertSee('<div class="card" x-data="{ filtresOuverts: false }">', false)
            // Le formulaire de filtres part en AJAX (GET intercepté)
            ->assertSee('id="commandes-filtres"', false)
            ->assertSee('data-ajax', false)
            ->assertSee('aria-controls="commandes-filtres"', false);
    }

    public function test_la_carte_est_ouverte_quand_un_filtre_est_actif(): void
    {
        $this->actingAs($this->admin)
            ->get(route('dashboard.boutique.commandes.index', ['statut' => 'nouvelle']))
            ->assertOk()
            ->assertSee('<div class="card" x-data="{ filtresOuverts: true }">', false)
            // Le compteur de filtres actifs est affiché dans l'en-tête
            ->assertSee('min-w-[1.25rem]', false);
    }

    public function test_le_filtre_en_ajax_renvoie_le_fragment_de_la_liste(): void
    {
        $attente = $this->commande(['client_nom' => 'Attente']);
        $livree = $this->commande(['client_nom' => 'Livree', 'statut' => 'livree']);

        $reponse = $this->actingAs($this->admin)
            ->getJson(route('dashboard.boutique.commandes.index', ['statut' => 'livree']))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $html = $reponse->json('html');

        $this->assertStringContainsString('Livree', $html);
        $this->assertStringNotContainsString('Attente', $html);
        // Le fragment contient bien la carte de filtres re-rendue, ouverte
        $this->assertStringContainsString('filtresOuverts: true', $html);
        $this->assertStringContainsString($livree->numero, $html);
        $this->assertStringNotContainsString($attente->numero, $html);
    }

    public function test_le_filtre_renvoie_un_message_avec_le_nombre_de_resultats(): void
    {
        $this->commande(['client_nom' => 'Attente']);
        $this->commande(['client_nom' => 'Livree1', 'statut' => 'livree']);
        $this->commande(['client_nom' => 'Livree2', 'statut' => 'livree']);

        $this->actingAs($this->admin)
            ->getJson(route('dashboard.boutique.commandes.index', ['statut' => 'livree']))
            ->assertOk()
            ->assertJson(['ok' => true, 'message' => '2 commandes trouvées.']);

        $this->actingAs($this->admin)
            ->getJson(route('dashboard.boutique.commandes.index', ['statut' => 'annulee']))
            ->assertOk()
            ->assertJson(['ok' => true, 'message' => 'Aucune commande ne correspond à ces filtres.']);
    }

    public function test_la_liste_affiche_toujours_le_nombre_de_commandes(): void
    {
        $this->commande();
        $this->commande(['client_nom' => 'Autre', 'statut' => 'livree']);

        $this->actingAs($this->admin)
            ->get(route('dashboard.boutique.commandes.index'))
            ->assertOk()
            ->assertSee('2 commandes')
            // Sans filtre actif, pas de mention « filtrées »
            ->assertDontSee('· filtrées', false);

        $this->actingAs($this->admin)
            ->get(route('dashboard.boutique.commandes.index', ['statut' => 'livree']))
            ->assertOk()
            ->assertSee('1 commande')
            ->assertSee('· filtrées', false);
    }

    public function test_le_helper_ajax_bascule_un_etat_de_chargement(): void
    {
        // Le spinner est posé sur le bouton et la zone est estompée le temps
        // de la requête (filtres compris).
        $script = file_get_contents(resource_path('js/ajax-crud.js'));
        $this->assertStringContainsString("bouton.classList.add('btn-chargement')", $script);
        $this->assertStringContainsString("this.zone.classList.add('maelya-zone-chargement')", $script);
        $this->assertStringContainsString("this.zone.classList.remove('maelya-zone-chargement')", $script);

        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.maelya-zone-chargement', $css);
        $this->assertStringContainsString('.btn-chargement::after', $css);
    }

    public function test_le_filtre_de_recherche_reste_serveur_et_shareable(): void
    {
        $trouvee = $this->commande(['client_nom' => 'RechercheUnique']);
        $autre = $this->commande(['client_nom' => 'AutreClient']);

        $html = $this->actingAs($this->admin)
            ->getJson(route('dashboard.boutique.commandes.index', ['search' => 'RechercheUnique']))
            ->assertOk()
            ->json('html');

        $this->assertStringContainsString($trouvee->numero, $html);
        $this->assertStringNotContainsString($autre->numero, $html);
    }
}
