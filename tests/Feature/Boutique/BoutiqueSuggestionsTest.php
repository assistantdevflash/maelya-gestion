<?php

namespace Tests\Feature\Boutique;

use App\Models\Abonnement;
use App\Models\CategorieProduit;
use App\Models\Institut;
use App\Models\PlanAbonnement;
use App\Models\Produit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Recherche instantanée : suggestions JSON (produits visibles uniquement) et
 * repli formulaire GET conservé.
 */
class BoutiqueSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    private Institut $institut;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institut = $this->creerInstitut([
            'boutique_active' => true,
            'boutique_option_active' => true,
            'boutique_option_expire_le' => now()->addMonth()->toDateString(),
            'boutique_frais_livraison' => 1000,
        ]);

        $owner = User::factory()->create([
            'prenom' => 'Awa', 'nom_famille' => 'Proprio', 'role' => 'admin',
            'actif' => true, 'institut_id' => $this->institut->id,
        ]);
        $this->institut->forceFill(['proprietaire_id' => $owner->id])->save();

        $plan = PlanAbonnement::create([
            'nom' => 'Premium', 'slug' => 'premium', 'duree_type' => 'mensuel',
            'duree_jours' => 30, 'prix' => 9900, 'actif' => true,
        ]);
        Abonnement::create([
            'user_id' => $owner->id, 'plan_id' => $plan->id, 'montant' => 0,
            'periode' => 'essai', 'statut' => 'actif',
            'debut_le' => now(), 'expire_le' => now()->addDays(30),
        ]);

        $categorie = CategorieProduit::create([
            'institut_id' => $this->institut->id,
            'nom' => 'Boissons',
        ]);

        Produit::create([
            'institut_id' => $this->institut->id, 'categorie_id' => $categorie->id,
            'nom' => 'Vin rouge de palme', 'prix_vente' => 6000, 'prix_achat' => 3000,
            'stock' => 5, 'actif' => true, 'visible_boutique' => true,
        ]);

        Produit::create([
            'institut_id' => $this->institut->id, 'categorie_id' => $categorie->id,
            'nom' => 'Vin caché', 'prix_vente' => 6000, 'prix_achat' => 3000,
            'stock' => 5, 'actif' => true, 'visible_boutique' => false,
        ]);
    }

    public function test_un_terme_trop_court_ne_renvoie_rien(): void
    {
        $this->getJson(route('shop.suggestions', ['slug' => $this->institut->slug, 'q' => 'v']))
            ->assertOk()
            ->assertJson(['produits' => [], 'plats' => [], 'categories' => []]);
    }

    public function test_les_suggestions_renvoient_les_produits_visibles(): void
    {
        $reponse = $this->getJson(route('shop.suggestions', ['slug' => $this->institut->slug, 'q' => 'vin']))
            ->assertOk();

        $noms = collect($reponse->json('produits'))->pluck('nom')->all();

        $this->assertSame(['Vin rouge de palme'], $noms);
        $this->assertSame(6000, $reponse->json('produits.0.prix'));
        $this->assertStringContainsString('/produit/', $reponse->json('produits.0.url'));
    }

    public function test_les_suggestions_renvoient_aussi_les_categories(): void
    {
        $reponse = $this->getJson(route('shop.suggestions', ['slug' => $this->institut->slug, 'q' => 'bois']))
            ->assertOk();

        $this->assertSame('Boissons', $reponse->json('categories.0.nom'));
    }

    public function test_la_suggestion_est_limitee_en_nombre(): void
    {
        $categorie = CategorieProduit::withoutGlobalScopes()->firstOrFail();

        for ($i = 1; $i <= 12; $i++) {
            Produit::create([
                'institut_id' => $this->institut->id, 'categorie_id' => $categorie->id,
                'nom' => 'Jus tropical '.$i, 'prix_vente' => 1000, 'prix_achat' => 500,
                'stock' => 5, 'actif' => true, 'visible_boutique' => true,
            ]);
        }

        $this->getJson(route('shop.suggestions', ['slug' => $this->institut->slug, 'q' => 'jus']))
            ->assertOk()
            ->assertJsonCount(8, 'produits');
    }

    public function test_le_formulaire_get_reste_le_repli_sans_javascript(): void
    {
        $this->get(route('shop.index', ['slug' => $this->institut->slug, 'q' => 'vin']))
            ->assertOk()
            ->assertSee('Vin rouge de palme')
            ->assertDontSee('Vin caché')
            // Le champ de recherche reste un formulaire GET soumis normalement
            ->assertSee('name="q"', false)
            ->assertSee('action="'.route('shop.index', $this->institut->slug).'"', false);
    }

    public function test_la_page_porte_le_composant_de_recherche_instantanee(): void
    {
        $this->get(route('shop.index', $this->institut->slug))
            ->assertOk()
            ->assertSee('rechercheInstant(', false)
            ->assertSee('role="listbox"', false)
            ->assertSee('aria-controls="boutique-suggestions"', false)
            ->assertSee('data-suggestions-url="'.route('shop.suggestions', $this->institut->slug).'"', false);
    }
}
