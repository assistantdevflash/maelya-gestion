<?php

namespace Tests\Feature\Boutique;

use App\Mail\DemandeAvisProduitClient;
use App\Models\Abonnement;
use App\Models\AvisProduit;
use App\Models\CategorieProduit;
use App\Models\Client;
use App\Models\Commande;
use App\Models\PlanAbonnement;
use App\Models\Produit;
use App\Models\User;
use App\Services\DemandeAvisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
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

    public function test_le_bouton_d_avis_est_toujours_visible_et_ouvre_le_formulaire(): void
    {
        $commande = $this->commandeLivree();

        $url = route('shop.produit', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
        ]);

        // Le bouton est proposé à tous ; le formulaire ne s'affiche qu'avec ?avis=1.
        $this->get($url)
            ->assertOk()
            ->assertSee('Laisser un avis')
            ->assertDontSee('name="site_web"', false);

        $this->get($url.'?avis=1')
            ->assertOk()
            ->assertSee('Laisser un avis')
            ->assertSee('name="site_web"', false);

        // Le suivi d'une commande livrée porte le lien signé vers le formulaire
        $this->get(URL::signedRoute('shop.suivi', [
            'slug' => $this->owner->institut->slug,
            'numero' => $commande->numero,
        ]))->assertOk()->assertSee('Donner mon avis');
    }

    public function test_le_lien_signe_du_suivi_prefill_le_formulaire(): void
    {
        $commande = $this->commandeLivree();

        $lien = URL::signedRoute('shop.avis.form', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
            'commande' => $commande->id,
        ]);

        $this->get($lien)
            ->assertRedirect(route('shop.produit', [
                'slug' => $this->owner->institut->slug,
                'id' => $this->produit->id,
            ]).'?avis=1#avis');

        $this->get(route('shop.produit', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
        ]).'?avis=1')
            ->assertOk()
            ->assertSee('value="awa@example.com"', false)
            ->assertSee('value="Awa Cliente"', false)
            ->assertSee('name="commande_id"', false);

        // Le contact prérempli suffit : l'avis est accepté
        $this->deposer(['auteur_nom' => 'Awa Cliente', 'commande_id' => $commande->id])
            ->assertSessionMissing('error')
            ->assertSessionHas('success');
    }

    public function test_un_lien_d_avis_non_signe_est_refuse(): void
    {
        $commande = $this->commandeLivree();

        $this->get(route('shop.avis.form', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
            'commande' => $commande->id,
        ]))->assertForbidden();
    }

    public function test_un_lien_signe_sans_commande_livree_ne_prefill_rien(): void
    {
        $commande = $this->commandeLivree(false);

        $lien = URL::signedRoute('shop.avis.form', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
            'commande' => $commande->id,
        ]);

        $this->get($lien)
            ->assertRedirect(route('shop.produit', [
                'slug' => $this->owner->institut->slug,
                'id' => $this->produit->id,
            ]))
            ->assertSessionHas('error', 'Seuls les clients ayant acheté ce produit peuvent laisser un avis.');
    }

    public function test_le_compte_client_connecte_prefill_le_formulaire(): void
    {
        $client = Client::create([
            'institut_id' => $this->owner->institut->id,
            'type_client' => 'personne_physique',
            'prenom' => 'Awa',
            'nom' => 'Cliente',
            'email' => 'awa@example.com',
            'telephone' => '0701020304',
        ]);

        $this->withSession(['boutique_client_'.$this->owner->institut->id => $client->id])
            ->get(route('shop.produit', [
                'slug' => $this->owner->institut->slug,
                'id' => $this->produit->id,
            ]).'?avis=1')
            ->assertOk()
            ->assertSee('value="awa@example.com"', false)
            ->assertSee('value="Awa Cliente"', false);
    }

    public function test_la_demande_d_avis_part_une_seule_fois_a_la_livraison(): void
    {
        Mail::fake();
        $commande = $this->commandeLivree(false);
        $commande->update(['statut' => 'en_livraison']);

        $this->actingAs($this->owner)
            ->post(route('dashboard.boutique.commandes.statut', $commande), ['statut' => 'livree'])
            ->assertSessionHas('success');

        Mail::assertSent(DemandeAvisProduitClient::class, 1);
        Mail::assertSent(DemandeAvisProduitClient::class, function ($mail) {
            return $mail->hasTo('awa@example.com')
                && str_contains($mail->render(), 'Noter : Huile de coco');
        });

        $this->assertNotNull($commande->fresh()->avis_demande_le);

        // Un second appel au service ne renvoie rien
        $this->assertFalse(app(DemandeAvisService::class)->envoyerSiLivre($commande->fresh()));
        Mail::assertSent(DemandeAvisProduitClient::class, 1);
    }

    public function test_aucune_demande_d_avis_pour_une_commande_non_livree(): void
    {
        Mail::fake();
        $commande = $this->commandeLivree(false);

        $this->assertFalse(app(DemandeAvisService::class)->envoyerSiLivre($commande));
        Mail::assertNotSent(DemandeAvisProduitClient::class);
        $this->assertNull($commande->fresh()->avis_demande_le);
    }

    public function test_le_depot_d_avis_en_ajax_repond_en_json_sans_redirection(): void
    {
        $this->commandeLivree();

        $reponse = $this->postJson(route('shop.avis.store', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
        ]), [
            'auteur_nom' => 'Awa Cliente',
            'contact' => 'awa@example.com',
            'note' => 4,
            'commentaire' => 'Bien reçu, merci.',
        ]);

        $reponse->assertOk()->assertJson([
            'ok' => true,
            'message' => 'Merci ! Votre avis sera publié après validation par l\'établissement.',
        ]);

        $this->assertSame(AvisProduit::STATUT_EN_ATTENTE, AvisProduit::withoutGlobalScopes()->firstOrFail()->statut);
    }

    public function test_un_refus_en_ajax_repond_422_avec_le_message(): void
    {
        $this->postJson(route('shop.avis.store', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
        ]), [
            'auteur_nom' => 'Awa Cliente',
            'contact' => 'awa@example.com',
            'note' => 5,
        ])->assertStatus(422)->assertJson([
            'ok' => false,
            'message' => 'Seuls les clients ayant acheté ce produit peuvent laisser un avis.',
        ]);

        $this->assertSame(0, AvisProduit::withoutGlobalScopes()->count());
    }

    public function test_un_avis_en_ajax_invalide_renvoie_les_erreurs_par_champ(): void
    {
        $this->commandeLivree();

        $this->postJson(route('shop.avis.store', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
        ]), [
            'contact' => 'awa@example.com',
            'note' => 9,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['auteur_nom', 'note'])
            ->assertJson(['ok' => false]);
    }

    public function test_le_formulaire_d_avis_est_branche_en_ajax(): void
    {
        $this->get(route('shop.produit', [
            'slug' => $this->owner->institut->slug,
            'id' => $this->produit->id,
        ]).'?avis=1')
            ->assertOk()
            ->assertSee('x-data="formulaireAvis()"', false)
            ->assertSee('@submit.prevent="soumettre($event)"', false)
            ->assertSee('x-show="envoye"', false);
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
