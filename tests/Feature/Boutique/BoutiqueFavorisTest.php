<?php

namespace Tests\Feature\Boutique;

use App\Models\Abonnement;
use App\Models\CategorieProduit;
use App\Models\Commande;
use App\Models\PlanAbonnement;
use App\Models\Produit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Favoris (localStorage + lecture JSON) et « Commander à nouveau ».
 */
class BoutiqueFavorisTest extends TestCase
{
    use RefreshDatabase;

    private Produit $produit;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $institut = $this->creerInstitut([
            'boutique_active' => true,
            'boutique_option_active' => true,
            'boutique_option_expire_le' => now()->addMonth()->toDateString(),
            'boutique_frais_livraison' => 0,
        ]);

        $this->owner = User::factory()->create([
            'prenom' => 'Awa', 'nom_famille' => 'Proprio', 'role' => 'admin',
            'actif' => true, 'institut_id' => $institut->id,
        ]);
        $institut->forceFill(['proprietaire_id' => $this->owner->id])->save();

        $plan = PlanAbonnement::create([
            'nom' => 'Premium', 'slug' => 'premium', 'duree_type' => 'mensuel',
            'duree_jours' => 30, 'prix' => 9900, 'actif' => true,
        ]);
        Abonnement::create([
            'user_id' => $this->owner->id, 'plan_id' => $plan->id, 'montant' => 0,
            'periode' => 'essai', 'statut' => 'actif',
            'debut_le' => now(), 'expire_le' => now()->addDays(30),
        ]);

        $categorie = CategorieProduit::create([
            'institut_id' => $institut->id,
            'nom' => 'Divers',
        ]);

        $this->produit = Produit::create([
            'institut_id' => $institut->id,
            'categorie_id' => $categorie->id,
            'nom' => 'Huile de coco',
            'prix_vente' => 5000,
            'prix_achat' => 2000,
            'stock' => 10,
            'seuil_alerte' => 1,
            'actif' => true,
            'visible_boutique' => true,
        ]);
    }

    public function test_la_page_favoris_est_accessible_sans_compte(): void
    {
        $this->get(route('shop.favoris', $this->owner->institut->slug))
            ->assertOk()
            ->assertSee('Mes favoris');
    }

    public function test_les_favoris_renvoient_les_produits_visibles_uniquement(): void
    {
        $masque = Produit::create([
            'institut_id' => $this->owner->institut->id,
            'categorie_id' => $this->produit->categorie_id,
            'nom' => 'Produit caché',
            'prix_vente' => 3000,
            'prix_achat' => 1000,
            'stock' => 5,
            'actif' => true,
            'visible_boutique' => false,
        ]);

        $reponse = $this->getJson(route('shop.produits.json', [
            'slug' => $this->owner->institut->slug,
            'ids' => [$this->produit->id, $masque->id],
        ]))->assertOk();

        $noms = collect($reponse->json('produits'))->pluck('nom')->all();

        $this->assertSame(['Huile de coco'], $noms);
        $this->assertStringContainsString('/produit/', $reponse->json('produits.0.url'));
    }

    public function test_les_favoris_sont_limites_a_cinquante_identifiants(): void
    {
        $ids = [];
        for ($i = 0; $i < 60; $i++) {
            $ids[] = 'id-'.$i;
        }
        $ids[] = $this->produit->id;

        // Le produit est en 61e position : au-delà de la limite, il est ignoré.
        $reponse = $this->getJson(route('shop.produits.json', [
            'slug' => $this->owner->institut->slug,
            'ids' => $ids,
        ]))->assertOk();

        $this->assertSame([], $reponse->json('produits'));
    }

    public function test_sans_identifiant_aucun_produit_n_est_renvoye(): void
    {
        $this->getJson(route('shop.produits.json', ['slug' => $this->owner->institut->slug]))
            ->assertOk()
            ->assertJson(['produits' => []]);
    }

    public function test_la_fiche_produit_porte_le_bouton_favori(): void
    {
        $this->get(route('shop.produit', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
        ]))
            ->assertOk()
            ->assertSee('$store.favoris.basculer', false)
            ->assertSee('aria-pressed', false);
    }

    public function test_commander_a_nouveau_exige_le_lien_signe(): void
    {
        $commande = $this->commande();

        $this->get(route('shop.recommander', [
            'slug' => $this->owner->institut->slug,
            'numero' => $commande->numero,
        ]))->assertForbidden();

        $this->get(URL::signedRoute('shop.recommander', [
            'slug' => $this->owner->institut->slug,
            'numero' => $commande->numero,
        ]))->assertOk();
    }

    public function test_commander_a_nouveau_renvoie_les_prix_actuels_et_ecarte_les_indisponibles(): void
    {
        $commande = $this->commande();

        // Prix et stock ont changé depuis la commande
        $this->produit->update(['prix_vente' => 6500]);
        $this->produit->update(['stock' => 3]);

        $reponse = $this->getJson(URL::signedRoute('shop.recommander', [
            'slug' => $this->owner->institut->slug,
            'numero' => $commande->numero,
        ]))->assertOk();

        $this->assertSame(6500, $reponse->json('items.0.prix'));
        $this->assertSame(3, $reponse->json('items.0.stock'));
        $this->assertSame([], $reponse->json('indisponibles'));

        // Produit en rupture : il est signalé comme indisponible
        $this->produit->update(['stock' => 0]);

        $reponse = $this->getJson(URL::signedRoute('shop.recommander', [
            'slug' => $this->owner->institut->slug,
            'numero' => $commande->numero,
        ]))->assertOk();

        $this->assertSame([], $reponse->json('items'));
        $this->assertSame(['Huile de coco'], $reponse->json('indisponibles'));
    }

    private function commande(): Commande
    {
        $this->post(route('shop.commander', $this->owner->institut->slug), [
            'prenom' => 'Awa', 'nom' => 'Cliente', 'telephone' => '0701020304',
            'adresse' => 'Cocody',
            'panier' => [['produit_id' => $this->produit->id, 'quantite' => 2]],
        ])->assertSessionMissing('error');

        $commande = Commande::withoutGlobalScopes()->latest('created_at')->firstOrFail();
        $commande->update(['statut' => 'livree']);

        return $commande->fresh();
    }
}
