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
