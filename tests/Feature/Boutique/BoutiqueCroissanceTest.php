<?php

namespace Tests\Feature\Boutique;

use App\Mail\LienCompteClient;
use App\Mail\PanierAbandonneClient;
use App\Models\Abonnement;
use App\Models\AbonneNewsletter;
use App\Models\CategorieProduit;
use App\Models\Client;
use App\Models\Commande;
use App\Models\Institut;
use App\Models\PanierBoutique;
use App\Models\PlanAbonnement;
use App\Models\Produit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Lot 4 — croissance : compte client par lien magique, panier abandonné,
 * newsletter, slugs/SEO, sitemap et bannière d'accueil.
 */
class BoutiqueCroissanceTest extends TestCase
{
    use RefreshDatabase;

    private Institut $institut;

    private User $owner;

    private Produit $produit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institut = $this->creerInstitut([
            'boutique_active' => true,
            'boutique_option_active' => true,
            'boutique_option_expire_le' => now()->addMonth()->toDateString(),
            'boutique_frais_livraison' => 1000,
        ]);

        $this->owner = User::factory()->create([
            'prenom' => 'Awa', 'nom_famille' => 'Proprio', 'role' => 'admin',
            'actif' => true, 'institut_id' => $this->institut->id,
        ]);
        $this->institut->forceFill(['proprietaire_id' => $this->owner->id])->save();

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
            'institut_id' => $this->institut->id,
            'nom' => 'Soins du corps',
        ]);

        $this->produit = Produit::create([
            'institut_id' => $this->institut->id,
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

    private function commander(array $overrides = []): TestResponse
    {
        return $this->post(route('shop.commander', $this->institut->slug), array_merge([
            'prenom' => 'Awa',
            'nom' => 'Cliente',
            'telephone' => '0701020304',
            'email' => 'awa@example.com',
            'adresse' => 'Cocody',
            'panier' => [['produit_id' => $this->produit->id, 'quantite' => 1]],
        ], $overrides));
    }

    // ── Compte client (lien magique) ──────────────────────────────────

    public function test_un_e_mail_inconnu_recoit_le_meme_message_sans_e_mail(): void
    {
        Mail::fake();

        $this->post(route('shop.compte.lien', $this->institut->slug), ['email' => 'inconnu@example.com'])
            ->assertSessionHas('success', "Si un compte existe avec cet e-mail, un lien de connexion vient d'être envoyé.");

        Mail::assertNothingSent();
    }

    public function test_un_e_mail_connu_recoit_un_lien_signe(): void
    {
        Mail::fake();
        $this->commander();

        $this->post(route('shop.compte.lien', $this->institut->slug), ['email' => 'awa@example.com'])
            ->assertSessionHas('success');

        Mail::assertSent(LienCompteClient::class, fn ($mail) => str_contains($mail->lien, 'signature='));
    }

    public function test_le_lien_signe_ouvre_la_session_et_l_acces_aux_commandes(): void
    {
        $this->commander();
        $client = Client::withoutGlobalScopes()->firstOrFail();

        $lien = URL::temporarySignedRoute('shop.compte.entrer', now()->addMinutes(30), [
            'slug' => $this->institut->slug,
            'client' => $client->id,
        ]);

        $this->get($lien)->assertRedirect(route('shop.compte.index', $this->institut->slug));

        $this->assertSame($client->id, session('boutique_client_'.$this->institut->id));

        $this->get(route('shop.compte.index', $this->institut->slug))
            ->assertOk()
            ->assertSee('Awa')
            ->assertSee('Mes commandes');
    }

    public function test_un_lien_falsifie_est_refuse(): void
    {
        $this->commander();
        $client = Client::withoutGlobalScopes()->firstOrFail();

        $this->get(route('shop.compte.entrer', [
            'slug' => $this->institut->slug,
            'client' => $client->id,
        ]))->assertForbidden();

        $this->assertNull(session('boutique_client_'.$this->institut->id));
    }

    public function test_la_deconnexion_oublie_la_session(): void
    {
        $this->commander();
        $client = Client::withoutGlobalScopes()->firstOrFail();

        $this->get(URL::temporarySignedRoute('shop.compte.entrer', now()->addMinutes(30), [
            'slug' => $this->institut->slug,
            'client' => $client->id,
        ]));

        $this->post(route('shop.compte.deconnexion', $this->institut->slug))
            ->assertRedirect(route('shop.compte.index', $this->institut->slug));

        $this->assertNull(session('boutique_client_'.$this->institut->id));
    }

    public function test_le_checkout_est_prefill_quand_le_client_est_connecte(): void
    {
        $this->commander();
        $client = Client::withoutGlobalScopes()->firstOrFail();

        $this->withSession(['boutique_client_'.$this->institut->id => $client->id])
            ->get(route('shop.commander.form', $this->institut->slug))
            ->assertOk()
            ->assertSee('value="Awa"', false)
            ->assertSee('value="awa@example.com"', false);
    }

    // ── Panier abandonné ──────────────────────────────────────────────

    public function test_la_capture_d_un_panier_abandonne_est_idempotente(): void
    {
        $payload = [
            'contact' => 'awa@example.com',
            'panier' => [['id' => $this->produit->id, 'nom' => 'Huile de coco', 'prix' => 5000, 'quantite' => 2]],
        ];

        $this->postJson(route('shop.panier-abandonne', $this->institut->slug), $payload)->assertOk();
        $this->postJson(route('shop.panier-abandonne', $this->institut->slug), $payload)->assertOk();

        $this->assertSame(1, PanierBoutique::count());
        $this->assertSame(10000.0, (float) PanierBoutique::first()->total);
    }

    public function test_le_panier_abandonne_est_relance_une_seule_fois(): void
    {
        Mail::fake();

        $this->postJson(route('shop.panier-abandonne', $this->institut->slug), [
            'contact' => 'awa@example.com',
            'panier' => [['id' => $this->produit->id, 'nom' => 'Huile de coco', 'prix' => 5000, 'quantite' => 1]],
        ])->assertOk();

        $panier = PanierBoutique::first();
        DB::table('paniers_boutique')
            ->where('id', $panier->id)
            ->update(['updated_at' => now()->subHours(3)]);

        $this->artisan('commandes:relances-paniers')->assertSuccessful();
        Mail::assertSent(PanierAbandonneClient::class, 1);
        $this->assertNotNull($panier->fresh()->relance_envoyee_at);

        $this->artisan('commandes:relances-paniers')->assertSuccessful();
        Mail::assertSent(PanierAbandonneClient::class, 1);
    }

    public function test_une_commande_marque_le_panier_comme_converti(): void
    {
        $this->postJson(route('shop.panier-abandonne', $this->institut->slug), [
            'contact' => 'awa@example.com',
            'panier' => [['id' => $this->produit->id, 'nom' => 'Huile de coco', 'prix' => 5000, 'quantite' => 1]],
        ])->assertOk();

        $this->commander()->assertSessionMissing('error');

        $commande = Commande::withoutGlobalScopes()->firstOrFail();

        $this->assertSame($commande->id, PanierBoutique::first()->converti_commande_id);
    }

    // ── Newsletter ────────────────────────────────────────────────────

    public function test_l_inscription_a_la_newsletter_est_idempotente(): void
    {
        $this->post(route('shop.newsletter.inscrire', $this->institut->slug), ['email' => 'AWA@example.com'])
            ->assertSessionHas('success');
        $this->post(route('shop.newsletter.inscrire', $this->institut->slug), ['email' => 'awa@example.com'])
            ->assertSessionHas('success');

        $this->assertSame(1, AbonneNewsletter::count());
        $this->assertSame('awa@example.com', AbonneNewsletter::first()->email);
    }

    public function test_la_desinscription_passe_par_un_lien_signe(): void
    {
        $this->post(route('shop.newsletter.inscrire', $this->institut->slug), ['email' => 'awa@example.com']);

        $this->get(route('shop.newsletter.desinscrire', [
            'slug' => $this->institut->slug,
            'email' => 'awa@example.com',
        ]))->assertForbidden();

        $this->get(URL::signedRoute('shop.newsletter.desinscrire', [
            'slug' => $this->institut->slug,
            'email' => 'awa@example.com',
        ]))->assertRedirect();

        $this->assertNotNull(AbonneNewsletter::first()->desinscrit_le);
    }

    public function test_l_export_des_abonnes_est_reserve_au_proprietaire(): void
    {
        $this->post(route('shop.newsletter.inscrire', $this->institut->slug), ['email' => 'awa@example.com']);

        $reponse = $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.newsletter.export'))
            ->assertOk();

        $this->assertStringContainsString('awa@example.com', $reponse->streamedContent());
    }

    public function test_la_case_newsletter_du_checkout_inscrit_le_client(): void
    {
        $this->commander(['newsletter' => 1])->assertSessionMissing('error');

        $this->assertSame(1, AbonneNewsletter::count());
    }

    // ── SEO : slugs, catégorie, sitemap ───────────────────────────────

    public function test_les_slugs_sont_generes_et_uniques(): void
    {
        $this->assertSame('huile-de-coco', $this->produit->fresh()->slug);

        $doublon = Produit::create([
            'institut_id' => $this->institut->id,
            'categorie_id' => $this->produit->categorie_id,
            'nom' => 'Huile de coco',
            'prix_vente' => 4000,
            'prix_achat' => 1500,
            'stock' => 5,
            'actif' => true,
            'visible_boutique' => true,
        ]);

        $this->assertSame('huile-de-coco-2', $doublon->fresh()->slug);
    }

    public function test_la_fiche_produit_reste_accessible_par_id_et_par_slug(): void
    {
        Cache::flush();

        $this->get(route('shop.produit', ['slug' => $this->institut->slug, 'id' => $this->produit->id]))
            ->assertOk()
            ->assertSee('Huile de coco');

        $this->get(route('shop.produit', ['slug' => $this->institut->slug, 'id' => $this->produit->slug]))
            ->assertOk()
            ->assertSee('Huile de coco')
            ->assertSee('rel="canonical"', false)
            ->assertSee('/produit/huile-de-coco', false);
    }

    public function test_les_categories_ont_une_url_propre(): void
    {
        Cache::flush();
        $categorie = $this->produit->categorie;

        $this->get(route('shop.categorie', ['slug' => $this->institut->slug, 'categorieSlug' => $categorie->slug]))
            ->assertOk()
            ->assertSee('Huile de coco')
            ->assertSee('Soins du corps');
    }

    public function test_le_sitemap_liste_uniquement_les_produits_visibles(): void
    {
        $masque = Produit::create([
            'institut_id' => $this->institut->id,
            'categorie_id' => $this->produit->categorie_id,
            'nom' => 'Produit caché',
            'prix_vente' => 3000,
            'prix_achat' => 1000,
            'stock' => 5,
            'actif' => true,
            'visible_boutique' => false,
        ]);

        $reponse = $this->get(route('shop.sitemap', $this->institut->slug))->assertOk();

        $xml = $reponse->getContent();

        $this->assertStringContainsString('<urlset', $xml);
        $this->assertStringContainsString('/produit/huile-de-coco', $xml);
        $this->assertStringNotContainsString($masque->fresh()->slug, $xml);
    }

    // ── Bannière ──────────────────────────────────────────────────────

    public function test_la_banniere_accepte_une_url_d_image_longue(): void
    {
        // Production MySQL strict : la colonne était un varchar(120) et
        // l'enregistrement échouait sur une URL de CDN un peu longue.
        $this->assertSame(
            'text',
            Schema::getColumnType('instituts', 'boutique_banniere_image')
        );
        $this->assertSame(
            'text',
            Schema::getColumnType('instituts', 'boutique_banniere_lien')
        );

        $image = 'https://static.vecteezy.com/ti/vecteur-libre/p1/1072499-orange-feuilles-automne-soldes-promo-banniere-gratuit-vectoriel.jpg';

        $this->actingAs($this->owner)
            ->post(route('dashboard.boutique.config.update'), [
                'boutique_active' => 1,
                'boutique_banniere_titre' => '20% sur toute la boutique',
                'boutique_banniere_texte' => "Jusqu'à dimanche seulement",
                'boutique_banniere_image' => $image,
                'boutique_banniere_lien' => 'https://exemple.com/promotions?utm_source=boutique&utm_medium=banniere',
            ])
            ->assertSessionMissing('errors');

        $this->institut->refresh();

        $this->assertSame($image, $this->institut->boutique_banniere_image);
        $this->assertSame(
            'https://exemple.com/promotions?utm_source=boutique&utm_medium=banniere',
            $this->institut->boutique_banniere_lien
        );
    }

    public function test_la_banniere_accepte_une_image_choisie_sur_l_appareil(): void
    {
        Storage::fake('public');

        $this->actingAs($this->owner)
            ->post(route('dashboard.boutique.config.update'), [
                'boutique_active' => 1,
                'boutique_banniere_titre' => 'Soldes',
                'boutique_banniere_image_fichier' => UploadedFile::fake()->image('promo.jpg', 1200, 400),
            ])
            ->assertSessionMissing('errors');

        $this->institut->refresh();

        $this->assertStringStartsWith('bannieres/', $this->institut->boutique_banniere_image);
        Storage::disk('public')->assertExists($this->institut->boutique_banniere_image);

        // Remplacer l'image supprime le fichier précédent
        $ancienne = $this->institut->boutique_banniere_image;

        $this->actingAs($this->owner)
            ->post(route('dashboard.boutique.config.update'), [
                'boutique_active' => 1,
                'boutique_banniere_image_fichier' => UploadedFile::fake()->image('nouvelle.jpg', 1200, 400),
            ])
            ->assertSessionMissing('errors');

        $this->institut->refresh();

        $this->assertNotSame($ancienne, $this->institut->boutique_banniere_image);
        Storage::disk('public')->assertMissing($ancienne);
        Storage::disk('public')->assertExists($this->institut->boutique_banniere_image);
    }

    public function test_enregistrer_la_configuration_sans_toucher_a_l_image_la_conserve(): void
    {
        Storage::fake('public');

        $this->actingAs($this->owner)->post(route('dashboard.boutique.config.update'), [
            'boutique_active' => 1,
            'boutique_banniere_titre' => 'Soldes',
            'boutique_banniere_image_fichier' => UploadedFile::fake()->image('promo.jpg', 1200, 400),
        ]);

        $chemin = $this->institut->fresh()->boutique_banniere_image;
        $this->assertNotNull($chemin);

        // Le champ « adresse » est vide (l'image est un fichier de la boutique) :
        // un simple changement de titre ne doit pas effacer la bannière.
        $this->actingAs($this->owner)
            ->post(route('dashboard.boutique.config.update'), [
                'boutique_active' => 1,
                'boutique_banniere_titre' => 'Soldes prolongées',
                'boutique_banniere_image' => '',
            ])
            ->assertSessionMissing('errors');

        $this->assertSame($chemin, $this->institut->fresh()->boutique_banniere_image);
        Storage::disk('public')->assertExists($chemin);
    }

    public function test_la_configuration_affiche_la_dimension_recommandee(): void
    {
        $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.config.index'))
            ->assertOk()
            ->assertSee('1600 × 400 px')
            ->assertSee('format 4:1');
    }

    public function test_une_image_trop_petite_declenche_un_avertissement(): void
    {
        Storage::fake('public');

        $this->actingAs($this->owner)
            ->post(route('dashboard.boutique.config.update'), [
                'boutique_active' => 1,
                'boutique_banniere_image_fichier' => UploadedFile::fake()->image('petite.jpg', 800, 200),
            ])
            ->assertSessionHas('warning');

        $this->assertStringContainsString(
            '1600 × 400 px',
            (string) session('warning')
        );
    }

    public function test_une_image_a_la_bonne_dimension_ne_declenche_aucun_avertissement(): void
    {
        Storage::fake('public');

        $this->actingAs($this->owner)
            ->post(route('dashboard.boutique.config.update'), [
                'boutique_active' => 1,
                'boutique_banniere_image_fichier' => UploadedFile::fake()->image('banniere.jpg', 1600, 400),
            ])
            ->assertSessionMissing('warning')
            ->assertSessionHas('success');
    }

    public function test_la_banniere_est_servie_en_grand_format_et_ratio_4_pour_1(): void
    {
        Storage::fake('public');
        Cache::flush();

        $this->actingAs($this->owner)->post(route('dashboard.boutique.config.update'), [
            'boutique_active' => 1,
            'boutique_banniere_titre' => 'Soldes',
            'boutique_banniere_image_fichier' => UploadedFile::fake()->image('banniere.jpg', 1600, 400),
        ]);

        Cache::flush();

        $chemin = $this->institut->fresh()->boutique_banniere_image;
        $variante = pathinfo($chemin, PATHINFO_FILENAME).'-1600.jpg';

        // La variante 1600 px est servie (une variante 800 px paraîtrait floue
        // sur un bandeau pleine largeur) et l'image garde son ratio 4:1.
        $this->get(route('shop.index', $this->institut->slug))
            ->assertOk()
            ->assertSee($variante, false)
            ->assertSee('aspect-[4/1]', false);
    }

    public function test_l_image_de_banniere_peut_etre_retiree(): void
    {
        Storage::fake('public');

        $this->actingAs($this->owner)->post(route('dashboard.boutique.config.update'), [
            'boutique_active' => 1,
            'boutique_banniere_titre' => 'Soldes',
            'boutique_banniere_image_fichier' => UploadedFile::fake()->image('promo.jpg', 1200, 400),
        ]);

        $chemin = $this->institut->fresh()->boutique_banniere_image;

        $this->actingAs($this->owner)
            ->post(route('dashboard.boutique.config.update'), [
                'boutique_active' => 1,
                'boutique_banniere_titre' => 'Soldes',
                'boutique_banniere_supprimer_image' => 1,
            ])
            ->assertSessionMissing('errors');

        $this->assertNull($this->institut->fresh()->boutique_banniere_image);
        Storage::disk('public')->assertMissing($chemin);
    }

    public function test_le_fichier_invalide_est_refuse_et_l_apercu_est_propose(): void
    {
        Storage::fake('public');

        $this->actingAs($this->owner)
            ->post(route('dashboard.boutique.config.update'), [
                'boutique_active' => 1,
                'boutique_banniere_image_fichier' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('boutique_banniere_image_fichier');

        $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.config.index'))
            ->assertOk()
            ->assertSee('name="boutique_banniere_image_fichier"', false)
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('Image depuis votre appareil');
    }

    public function test_la_banniere_s_affiche_quand_elle_est_configuree(): void
    {
        Cache::flush();

        $this->get(route('shop.index', $this->institut->slug))
            ->assertOk()
            ->assertDontSee('-20 % sur toute la boutique');

        $this->institut->update([
            'boutique_banniere_titre' => '-20 % sur toute la boutique',
            'boutique_banniere_texte' => "Jusqu'à dimanche",
        ]);

        Cache::flush();

        $this->get(route('shop.index', $this->institut->slug))
            ->assertOk()
            ->assertSee('-20 % sur toute la boutique')
            ->assertSee("Jusqu'à dimanche");
    }
}
