<?php

namespace Tests\Feature\Boutique;

use App\Models\Abonnement;
use App\Models\AvisProduit;
use App\Models\CategorieProduit;
use App\Models\Commande;
use App\Models\PlanAbonnement;
use App\Models\Produit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Avis produits : modération a priori (jamais visibles avant approbation),
 * dépôt réservé aux clients ayant une commande livrée.
 */
class AvisProduitTest extends TestCase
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

    /** Crée une commande livrée (ou non) pour ce produit. */
    private function commandeLivree(bool $livree = true, string $email = 'awa@example.com'): Commande
    {
        $this->post(route('shop.commander', $this->owner->institut->slug), [
            'prenom' => 'Awa', 'nom' => 'Cliente', 'telephone' => '0701020304',
            'email' => $email,
            'adresse' => 'Cocody',
            'panier' => [['produit_id' => $this->produit->id, 'quantite' => 1]],
        ])->assertSessionMissing('error');

        $commande = Commande::withoutGlobalScopes()->latest('created_at')->firstOrFail();

        if ($livree) {
            $commande->update(['statut' => 'livree']);
        }

        return $commande->fresh();
    }

    private function deposer(array $attrs = []): TestResponse
    {
        return $this->post(route('shop.avis.store', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
        ]), array_merge([
            'auteur_nom' => 'Awa Cliente',
            'contact' => 'awa@example.com',
            'note' => 5,
            'commentaire' => 'Très bon produit, livraison rapide.',
        ], $attrs));
    }

    public function test_un_avis_sans_commande_livree_est_refuse(): void
    {
        $this->deposer()
            ->assertSessionHas('error', 'Seuls les clients ayant acheté ce produit peuvent laisser un avis.');

        $this->assertSame(0, AvisProduit::withoutGlobalScopes()->count());
    }

    public function test_un_avis_avec_commande_non_livree_est_refuse(): void
    {
        $this->commandeLivree(false);

        $this->deposer()->assertSessionHas('error');

        $this->assertSame(0, AvisProduit::withoutGlobalScopes()->count());
    }

    public function test_un_avis_avec_commande_livree_est_cree_en_attente(): void
    {
        $commande = $this->commandeLivree();

        $this->deposer()
            ->assertSessionMissing('error')
            ->assertSessionHas('success');

        $avis = AvisProduit::withoutGlobalScopes()->firstOrFail();

        $this->assertSame(AvisProduit::STATUT_EN_ATTENTE, $avis->statut);
        $this->assertSame($commande->id, $avis->commande_id);
        $this->assertSame(5, $avis->note);
    }

    public function test_un_avis_en_attente_n_est_ni_visible_ni_compte(): void
    {
        Cache::flush();
        $this->commandeLivree();
        $this->deposer();

        $html = $this->get(route('shop.produit', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
        ]))->assertOk()->getContent();

        $this->assertStringNotContainsString('Très bon produit', $html);
        $this->assertStringNotContainsString('aggregateRating', $html);

        $index = $this->get(route('shop.index', $this->owner->institut->slug))->getContent();
        $this->assertStringNotContainsString('★', $index);
    }

    public function test_un_avis_approuve_devient_visible_avec_sa_note_moyenne(): void
    {
        Cache::flush();
        $this->commandeLivree();
        $this->deposer();

        $avis = AvisProduit::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($this->owner)
            ->postJson(route('dashboard.boutique.avis.approuver', $avis))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertSame(AvisProduit::STATUT_PUBLIE, $avis->fresh()->statut);

        $html = $this->get(route('shop.produit', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
        ]))->assertOk()->getContent();

        $this->assertStringContainsString('Très bon produit', $html);
        $this->assertStringContainsString('aggregateRating', $html);
        $this->assertStringContainsString('"ratingValue": 5', preg_replace('/\s+/', ' ', $html));

        $index = $this->get(route('shop.index', $this->owner->institut->slug))->getContent();
        $this->assertStringContainsString('★ 5,0', $index);
    }

    public function test_un_avis_refuse_reste_invisible(): void
    {
        Cache::flush();
        $this->commandeLivree();
        $this->deposer();

        $avis = AvisProduit::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($this->owner)
            ->postJson(route('dashboard.boutique.avis.refuser', $avis))
            ->assertOk();

        $html = $this->get(route('shop.produit', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
        ]))->getContent();

        $this->assertStringNotContainsString('Très bon produit', $html);
    }

    public function test_la_reponse_du_proprietaire_est_affichee(): void
    {
        Cache::flush();
        $this->commandeLivree();
        $this->deposer();

        $avis = AvisProduit::withoutGlobalScopes()->firstOrFail();
        $avis->update(['statut' => AvisProduit::STATUT_PUBLIE]);

        $this->actingAs($this->owner)
            ->postJson(route('dashboard.boutique.avis.repondre', $avis), [
                'reponse' => 'Merci pour votre confiance !',
            ])
            ->assertOk();

        $html = $this->get(route('shop.produit', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
        ]))->getContent();

        $this->assertStringContainsString('Merci pour votre confiance !', $html);
    }

    public function test_un_second_avis_sur_la_meme_commande_est_refuse(): void
    {
        $this->commandeLivree();
        $this->deposer()->assertSessionMissing('error');

        $this->deposer()
            ->assertSessionHas('error', 'Vous avez déjà laissé un avis sur ce produit.');

        $this->assertSame(1, AvisProduit::withoutGlobalScopes()->count());
    }

    public function test_le_formulaire_d_avis_est_propose_par_le_lien_de_suivi(): void
    {
        $commande = $this->commandeLivree();

        $url = route('shop.produit', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
        ]);

        $this->get($url)->assertOk()->assertDontSee('Laisser un avis');

        $this->get($url.'?avis=1')
            ->assertOk()
            ->assertSee('Laisser un avis')
            ->assertSee('name="site_web"', false);

        // Le lien est aussi présent sur le suivi d'une commande livrée
        $this->get(URL::signedRoute('shop.suivi', [
            'slug' => $this->owner->institut->slug,
            'numero' => $commande->numero,
        ]))->assertOk()->assertSee('Donner mon avis');
    }

    public function test_la_liste_de_moderation_classe_les_avis_par_statut(): void
    {
        $this->commandeLivree();
        $this->deposer();
        AvisProduit::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.avis.index'))
            ->assertOk()
            ->assertSee('Avis produits')
            ->assertSee('Très bon produit');
    }
}
