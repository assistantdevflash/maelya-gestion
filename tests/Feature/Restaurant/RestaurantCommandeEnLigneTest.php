<?php

namespace Tests\Feature\Restaurant;

use App\Models\CategoriePrestation;
use App\Models\Commande;
use App\Models\EtablissementType;
use App\Models\Institut;
use App\Models\Prestation;
use App\Models\Produit;
use App\Models\RestaurantCommande;
use App\Models\User;
use App\Services\CommandeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Commandes en ligne du restaurant (§3.11 de docs/MODULE-METIER-RESTAURANT.md).
 *
 * Un plat publié sur la boutique publique crée, à la commande, un miroir
 * `restaurant_commandes` : le restaurant suit le parcours (accepter, cuisine,
 * expédition, livraison) et la commande boutique du client reflète chaque
 * étape.
 */
class RestaurantCommandeEnLigneTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Institut $institut;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');

        EtablissementType::updateOrCreate(
            ['code' => 'restaurant'],
            ['libelle' => 'Restaurant', 'module_metier' => 'restaurant', 'actif' => true, 'position' => 30]
        );

        $this->admin = $this->creerAdmin([], [
            'type' => 'restaurant',
            'boutique_active' => true,
            'boutique_option_active' => true,
            'boutique_option_expire_le' => now()->addMonth()->toDateString(),
            'boutique_frais_livraison' => 1000,
        ]);

        $this->institut = $this->admin->institut;
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function creerSection(string $nom = 'Plats'): CategoriePrestation
    {
        return CategoriePrestation::create([
            'institut_id' => $this->institut->id,
            'nom' => $nom,
            'module_metier' => 'restaurant',
            'ordre' => 1,
        ]);
    }

    private function creerPlat(array $attrs = []): Prestation
    {
        $section = $attrs['categorie_id'] ?? $this->creerSection('Plats '.uniqid())->id;

        return Prestation::create(array_merge([
            'institut_id' => $this->institut->id,
            'categorie_id' => $section,
            'nom' => 'Poulet braisé',
            'prix' => 3000,
            'actif' => true,
        ], $attrs));
    }

    private function creerProduit(array $attrs = []): Produit
    {
        return Produit::create(array_merge([
            'institut_id' => $this->institut->id,
            'nom' => 'Coca 1L',
            'prix_vente' => 1000,
            'stock' => 10,
            'actif' => true,
            'visible_boutique' => true,
        ], $attrs));
    }

    /**
     * Passe une commande sur la boutique publique et retourne la commande créée.
     *
     * @param  array<int, array<string, mixed>>  $panier
     * @param  array<string, mixed>  $overrides
     */
    private function commander(array $panier, array $overrides = []): Commande
    {
        $marqueur = $overrides['notes'] ?? 'Commande test '.uniqid();

        $reponse = $this->post(route('shop.commander', $this->institut->slug), array_merge([
            'prenom' => 'Awa',
            'nom' => 'Client',
            'telephone' => '0701020304',
            'email' => 'awa@example.com',
            'adresse' => 'Cocody, Abidjan',
            'panier' => $panier,
            'notes' => $marqueur,
        ], $overrides));

        $reponse->assertSessionMissing('error');

        $commande = Commande::withoutGlobalScopes()
            ->where('institut_id', $this->institut->id)
            ->where('notes_client', $marqueur)
            ->first();

        $this->assertNotNull($commande, 'La commande boutique aurait dû être créée.');

        return $commande;
    }

    private function miroirDe(Commande $commande): RestaurantCommande
    {
        return RestaurantCommande::withoutGlobalScopes()
            ->where('commande_id', $commande->id)
            ->firstOrFail();
    }

    /**
     * Valeur visible du badge « Commandes » de la sidebar (null s'il est
     * absent ou masqué).
     */
    private function badgeCommandes(string $html): ?string
    {
        if (! preg_match('/<span data-sidebar-badge-commandes\s+class="([^"]*)"[^>]*>\s*([^<]*?)\s*<\/span>/', $html, $m)) {
            return null;
        }

        return str_contains($m[1], 'hidden') ? null : trim($m[2]);
    }

    private function pageDashboard(User $user): string
    {
        return $this->actingAs($user)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->getContent();
    }

    // ── Menu : publication d'un plat ─────────────────────────────────────────

    public function test_le_bouton_en_ligne_bascule_la_visibilite_du_plat(): void
    {
        $plat = $this->creerPlat();

        $this->assertFalse((bool) $plat->fresh()->visible_boutique);

        $this->actingAs($this->admin)
            ->patch(route('dashboard.restaurant.menu.plats.en-ligne', $plat))
            ->assertSessionHas('success');

        $this->assertTrue($plat->fresh()->visible_boutique);

        $this->actingAs($this->admin)
            ->patch(route('dashboard.restaurant.menu.plats.en-ligne', $plat))
            ->assertSessionHas('success');

        $this->assertFalse($plat->fresh()->visible_boutique);
    }

    public function test_un_plat_peut_recevoir_un_prix_en_ligne_avec_repli_sur_le_prix_carte(): void
    {
        $section = $this->creerSection();

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.menu.plats.store'), [
                'nom' => 'Attiéké poisson',
                'prix' => 3000,
                'prix_boutique' => 4500,
                'categorie_id' => $section->id,
                'visible_boutique' => '1',
            ])
            ->assertSessionHas('success');

        $avecPrix = Prestation::where('nom', 'Attiéké poisson')->firstOrFail();
        $this->assertTrue($avecPrix->visible_boutique);
        $this->assertSame(4500, $avecPrix->prixBoutique());

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.menu.plats.store'), [
                'nom' => 'Alloco',
                'prix' => 1500,
                'categorie_id' => $section->id,
            ])
            ->assertSessionHas('success');

        $sansPrix = Prestation::where('nom', 'Alloco')->firstOrFail();
        $this->assertFalse($sansPrix->visible_boutique);
        $this->assertSame(1500, $sansPrix->prixBoutique());
    }

    public function test_le_menu_restaurant_affiche_les_reglages_en_ligne(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.menu'))
            ->assertOk()
            ->assertSee('En ligne')
            ->assertSee('Prix en ligne')
            ->assertSee(route('dashboard.restaurant.menu.plats.en-ligne', $plat), false);
    }

    // ── Boutique publique ────────────────────────────────────────────────────

    public function test_seul_un_plat_publie_apparait_sur_la_boutique(): void
    {
        $publie = $this->creerPlat(['nom' => 'Poulet DG', 'visible_boutique' => true, 'prix_boutique' => 5000]);
        $cache = $this->creerPlat(['nom' => 'Plat secret', 'visible_boutique' => false]);

        $html = $this->get(route('shop.index', $this->institut->slug))
            ->assertOk()
            ->assertSee('Notre carte')
            ->assertSee('Poulet DG')
            ->assertSee('5 000')
            ->getContent();

        $this->assertStringNotContainsString('Plat secret', $html);
    }

    public function test_un_plat_non_publie_n_est_pas_commandable(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => false]);

        $this->post(route('shop.commander', $this->institut->slug), [
            'prenom' => 'Awa', 'nom' => 'Client', 'telephone' => '0701020304',
            'adresse' => 'Cocody',
            'panier' => [['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1]],
        ])->assertSessionHas('error', 'Plat non trouvé ou indisponible.');

        $this->assertSame(0, Commande::withoutGlobalScopes()->count());
    }

    public function test_un_plat_desactive_n_est_pas_commandable_meme_s_il_est_publie(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true, 'actif' => false]);

        $this->post(route('shop.commander', $this->institut->slug), [
            'prenom' => 'Awa', 'nom' => 'Client', 'telephone' => '0701020304',
            'adresse' => 'Cocody',
            'panier' => [['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1]],
        ])->assertSessionHas('error', 'Plat non trouvé ou indisponible.');

        $this->assertSame(0, Commande::withoutGlobalScopes()->count());
    }

    // ── Commande en ligne : création du miroir restaurant ────────────────────

    public function test_commander_un_plat_cree_le_miroir_restaurant_avec_frais_de_livraison(): void
    {
        $plat = $this->creerPlat(['prix' => 3000, 'prix_boutique' => 4500, 'visible_boutique' => true]);

        $commande = $this->commander([
            ['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 2],
        ]);

        $item = $commande->items()->firstOrFail();
        $this->assertSame($plat->id, $item->prestation_id);
        $this->assertNull($item->produit_id);
        // Prix relu en base (prix boutique), jamais celui du navigateur.
        $this->assertSame(4500.0, (float) $item->prix_snapshot);
        $this->assertSame(10000.0, (float) $commande->total);

        $miroir = $this->miroirDe($commande);
        $this->assertSame('livraison', $miroir->type_service);
        $this->assertSame('en_cours', $miroir->statut);
        $this->assertSame('impaye', $miroir->statut_paiement);
        $this->assertSame(10000, $miroir->montant_total);
        $this->assertNotNull($miroir->user_id);

        $platLigne = $miroir->lignes()->whereNotNull('prestation_id')->firstOrFail();
        $this->assertSame('en_attente', $platLigne->statut);
        $this->assertSame(2, $platLigne->quantite);
        $this->assertSame(4500, $platLigne->prix_unitaire);

        $frais = $miroir->lignes()->where('designation', 'Frais de livraison')->firstOrFail();
        $this->assertSame('servi', $frais->statut);
        $this->assertSame(1000, $frais->prix_unitaire);
    }

    public function test_un_prix_falsifie_dans_le_panier_est_ignore(): void
    {
        $plat = $this->creerPlat(['prix' => 3000, 'prix_boutique' => 4500, 'visible_boutique' => true]);

        $commande = $this->commander([
            ['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1, 'prix' => 1],
        ]);

        $this->assertSame(4500.0, (float) $commande->items()->firstOrFail()->prix_snapshot);
        $this->assertSame(5500.0, (float) $commande->total);
    }

    public function test_un_panier_mixte_plat_et_produit_cree_les_deux_lignes(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);
        $produit = $this->creerProduit();

        $commande = $this->commander([
            ['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1],
            ['type' => 'produit', 'produit_id' => $produit->id, 'quantite' => 2],
        ]);

        $this->assertSame(2, $commande->items()->count());

        $miroir = $this->miroirDe($commande);

        $ligneProduit = $miroir->lignes()->whereNotNull('produit_id')->firstOrFail();
        $this->assertSame('servi', $ligneProduit->statut, 'Un produit du bar ne part pas en cuisine.');

        $lignePlat = $miroir->lignes()->whereNotNull('prestation_id')->firstOrFail();
        $this->assertSame('en_attente', $lignePlat->statut);

        // Le stock est réservé par la boutique à l'acceptation, pas à la commande.
        $this->assertSame(10, $produit->fresh()->stock);
    }

    // ── Parcours de livraison ────────────────────────────────────────────────

    public function test_accepter_la_commande_reserve_le_stock_et_met_a_jour_la_boutique(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);
        $produit = $this->creerProduit(['stock' => 10]);

        $commande = $this->commander([
            ['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1],
            ['type' => 'produit', 'produit_id' => $produit->id, 'quantite' => 3],
        ]);

        $miroir = $this->miroirDe($commande);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.en-ligne.accepter', $miroir))
            ->assertSessionHas('success');

        $commande->refresh();
        $this->assertSame('acceptee', $commande->statut);
        $this->assertNotNull($commande->acceptee_at);
        $this->assertSame(7, $produit->fresh()->stock);
    }

    public function test_envoyer_en_cuisine_met_la_commande_boutique_en_preparation(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);
        $commande = $this->commander([['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1]]);
        $miroir = $this->miroirDe($commande);

        // « Envoyer en cuisine » accepte d'abord implicitement la commande.
        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.cuisine', $miroir))
            ->assertSessionHas('success');

        $commande->refresh();
        $this->assertSame('en_preparation', $commande->statut);
        $this->assertNotNull($commande->acceptee_at);
        $this->assertNotNull($commande->en_preparation_at);

        $ligne = $miroir->lignes()->whereNotNull('prestation_id')->firstOrFail();
        $this->assertSame('en_preparation', $ligne->statut);
    }

    public function test_expedier_puis_livrer_une_commande_en_ligne(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);
        $commande = $this->commander([['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1]]);
        $miroir = $this->miroirDe($commande);

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.cuisine', $miroir));

        $ligne = $miroir->lignes()->whereNotNull('prestation_id')->firstOrFail();

        $this->actingAs($this->admin)
            ->patch(route('dashboard.restaurant.cuisine.ligne', $ligne), ['statut' => 'pret']);
        $this->assertSame('servie', $miroir->fresh()->statut);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.en-ligne.expedier', $miroir))
            ->assertSessionHas('success');

        $this->assertSame('en_livraison', $commande->fresh()->statut);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.en-ligne.livrer', $miroir))
            ->assertSessionHas('success');

        $commande->refresh();
        $this->assertSame('livree', $commande->statut);
        $this->assertNotNull($commande->livree_at);
    }

    public function test_expedier_est_refuse_tant_que_les_plats_ne_sont_pas_prets(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);
        $commande = $this->commander([['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1]]);
        $miroir = $this->miroirDe($commande);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.en-ligne.expedier', $miroir))
            ->assertSessionHas('error');

        $this->assertSame('nouvelle', $commande->fresh()->statut);
    }

    public function test_l_encaissement_au_restaurant_solde_la_commande_boutique(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);
        $commande = $this->commander([['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1]]);
        $miroir = $this->miroirDe($commande);

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.cuisine', $miroir));
        $ligne = $miroir->lignes()->whereNotNull('prestation_id')->firstOrFail();
        $this->actingAs($this->admin)->patch(route('dashboard.restaurant.cuisine.ligne', $ligne), ['statut' => 'pret']);
        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.en-ligne.expedier', $miroir));
        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.en-ligne.livrer', $miroir));

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.paiement', $miroir), [
                'montant' => $miroir->montant_total,
                'mode_paiement' => 'cash',
            ])
            ->assertSessionHas('success');

        $miroir->refresh();
        $this->assertSame('payee', $miroir->statut);
        $this->assertSame('paye', $miroir->statut_paiement);

        $commande->refresh();
        $this->assertTrue($commande->payee);
        $this->assertNotNull($commande->payee_at);
        $this->assertNotNull($commande->vente_id);

        $vente = $miroir->ventes()->firstOrFail();
        $this->assertSame($vente->id, $commande->vente_id);
    }

    // ── Paiement en ligne (GeniusPay) ────────────────────────────────────────

    public function test_un_paiement_en_ligne_solde_le_miroir_sans_seconde_vente(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);
        $commande = $this->commander([['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1]]);
        $miroir = $this->miroirDe($commande);

        // Ce que fait GeniusPay à la confirmation du paiement.
        $vente = app(CommandeService::class)->encaisser($commande->fresh(), 'mobile_money');

        $miroir->refresh();
        $this->assertSame('paye', $miroir->statut_paiement);
        $this->assertSame($miroir->montant_total, $miroir->montant_paye);
        $this->assertSame('en_cours', $miroir->statut, 'La cuisine doit toujours voir la commande.');
        $this->assertSame($miroir->id, $vente->fresh()->restaurant_commande_id);
        $this->assertSame(1, $miroir->ventes()->count());

        // Une fois livrée, la commande est soldée (payée).
        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.cuisine', $miroir));
        $ligne = $miroir->lignes()->whereNotNull('prestation_id')->firstOrFail();
        $this->actingAs($this->admin)->patch(route('dashboard.restaurant.cuisine.ligne', $ligne), ['statut' => 'pret']);
        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.en-ligne.expedier', $miroir));
        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.en-ligne.livrer', $miroir));

        $this->assertSame('payee', $miroir->fresh()->statut);
    }

    // ── Annulations ──────────────────────────────────────────────────────────

    public function test_l_annulation_depuis_le_restaurant_annule_la_commande_boutique_et_libere_le_stock(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);
        $produit = $this->creerProduit(['stock' => 10]);

        $commande = $this->commander([
            ['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1],
            ['type' => 'produit', 'produit_id' => $produit->id, 'quantite' => 4],
        ]);
        $miroir = $this->miroirDe($commande);

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.en-ligne.accepter', $miroir));
        $this->assertSame(6, $produit->fresh()->stock);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.annuler', $miroir), ['motif_annulation' => 'Client absent'])
            ->assertSessionHas('success');

        $commande->refresh();
        $this->assertSame('annulee', $commande->statut);
        $this->assertSame(10, $produit->fresh()->stock, 'Le stock réservé doit revenir une seule fois.');
        $this->assertSame('annulee', $miroir->fresh()->statut);
    }

    public function test_l_annulation_par_le_client_annule_le_miroir_restaurant(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);
        $commande = $this->commander([['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1]]);
        $miroir = $this->miroirDe($commande);

        $url = URL::signedRoute('shop.annuler', [
            'slug' => $this->institut->slug,
            'numero' => $commande->numero,
        ]);

        $this->post($url)->assertSessionHas('success');

        $this->assertSame('annulee', $commande->fresh()->statut);
        $this->assertSame('annulee', $miroir->fresh()->statut);
    }

    // ── Fiche et liste ───────────────────────────────────────────────────────

    public function test_la_fiche_commande_affiche_le_client_et_les_actions_de_livraison(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);
        $commande = $this->commander([['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1]], [
            'notes' => 'Sonner à l\'interphone',
        ]);
        $miroir = $this->miroirDe($commande);

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.show', $miroir))
            ->assertOk()
            ->assertSee('En ligne')
            ->assertSee($commande->numero)
            ->assertSee('Cocody, Abidjan')
            ->assertSee('0701020304')
            ->assertSee('Accepter la commande')
            ->assertSee('ne peut pas être modifiée');
    }

    public function test_une_commande_en_ligne_non_acceptee_ne_propose_que_d_accepter(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);
        $commande = $this->commander([['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1]]);
        $miroir = $this->miroirDe($commande);

        // Tant que le client n'est pas confirmé, seule l'acceptation est
        // proposée : ni envoi en cuisine, ni « Commande prête ».
        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.show', $miroir))
            ->assertOk()
            ->assertSee('Accepter la commande')
            ->assertDontSee('Envoyer en cuisine')
            ->assertDontSee('Commande prête');

        // Acceptée : l'envoi en cuisine arrive, « Commande prête » attend que
        // les plats soient partis (ils sont encore « en attente »).
        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.en-ligne.accepter', $miroir));

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.show', $miroir->fresh()))
            ->assertOk()
            ->assertSee('Envoyer en cuisine')
            ->assertDontSee('Commande prête');

        // Envoyés en cuisine : « Commande prête » remplace l'envoi en cuisine.
        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.cuisine', $miroir));

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.show', $miroir->fresh()))
            ->assertOk()
            ->assertSee('Commande prête')
            ->assertDontSee('Envoyer en cuisine');
    }

    public function test_la_liste_des_commandes_signale_les_commandes_en_ligne_et_se_cherche_par_numero_boutique(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);
        $commande = $this->commander([['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1]]);
        $miroir = $this->miroirDe($commande);

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.index'))
            ->assertOk()
            ->assertSee('En ligne')
            ->assertSee('Livraison en ligne');

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.index', ['q' => $commande->numero]))
            ->assertOk()
            ->assertSee('#'.$miroir->numero);
    }

    public function test_une_commande_en_ligne_ne_peut_pas_etre_modifiee(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);
        $autrePlat = $this->creerPlat(['nom' => 'Poisson braisé', 'visible_boutique' => true]);
        $commande = $this->commander([['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1]]);
        $miroir = $this->miroirDe($commande);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.ligne.store', $miroir), [
                'prestation_id' => $autrePlat->id,
                'quantite' => 1,
            ])
            ->assertSessionHas('error');

        $ligne = $miroir->lignes()->whereNotNull('prestation_id')->firstOrFail();

        $this->actingAs($this->admin)
            ->delete(route('dashboard.restaurant.commandes.ligne.destroy', [$miroir, $ligne]))
            ->assertSessionHas('error');

        $this->assertSame(1, $miroir->lignes()->whereNotNull('prestation_id')->count());
    }

    // ── Non-régression ───────────────────────────────────────────────────────

    public function test_un_produit_seul_dans_un_restaurant_cree_le_miroir_sans_ligne_en_cuisine(): void
    {
        $produit = $this->creerProduit();

        $commande = $this->commander([
            ['produit_id' => $produit->id, 'quantite' => 1],
        ]);

        $miroir = $this->miroirDe($commande);
        $this->assertSame(0, $miroir->lignes()->where('statut', 'en_attente')->count());
        $this->assertSame(1, $miroir->lignes()->whereNotNull('produit_id')->count());
        $this->assertSame($miroir->montant_total, (int) $commande->total);
    }

    public function test_un_etablissement_sans_module_restaurant_ne_cree_pas_de_miroir(): void
    {
        EtablissementType::updateOrCreate(
            ['code' => 'salon_coiffure'],
            ['libelle' => 'Salon', 'module_metier' => null, 'actif' => true, 'position' => 1]
        );

        $adminSalon = $this->creerAdmin([], [
            'type' => 'salon_coiffure',
            'boutique_active' => true,
            'boutique_option_active' => true,
            'boutique_option_expire_le' => now()->addMonth()->toDateString(),
        ]);

        $produit = Produit::create([
            'institut_id' => $adminSalon->institut_id,
            'nom' => 'Shampoing',
            'prix_vente' => 2500,
            'stock' => 5,
            'actif' => true,
            'visible_boutique' => true,
        ]);

        $this->post(route('shop.commander', $adminSalon->institut->slug), [
            'prenom' => 'Awa', 'nom' => 'Cliente', 'telephone' => '0701020305',
            'adresse' => 'Yopougon',
            'panier' => [['produit_id' => $produit->id, 'quantite' => 1]],
        ])->assertSessionMissing('error');

        $commande = Commande::withoutGlobalScopes()
            ->where('institut_id', $adminSalon->institut_id)
            ->firstOrFail();

        $this->assertNotNull($commande);
        $this->assertSame(0, RestaurantCommande::withoutGlobalScopes()->where('commande_id', $commande->id)->count());
    }

    // ── Badge « Commandes » de la sidebar ────────────────────────────────────

    public function test_le_badge_commandes_de_la_sidebar_compte_les_commandes_en_ligne_a_accepter(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);

        $this->assertNull($this->badgeCommandes($this->pageDashboard($this->admin)));

        $premiere = $this->commander([['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1]]);
        $this->commander([['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 2]]);

        $this->assertSame('2', $this->badgeCommandes($this->pageDashboard($this->admin)));

        // L'acceptation purge le cache du badge : le compteur redescend aussitôt.
        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.en-ligne.accepter', $this->miroirDe($premiere)))
            ->assertSessionHas('success');

        $this->assertSame('1', $this->badgeCommandes($this->pageDashboard($this->admin)));
    }

    public function test_le_compteur_des_nouvelles_commandes_expose_le_total_du_restaurant_au_polling(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);
        $commande = $this->commander([['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1]]);

        $this->actingAs($this->admin)
            ->getJson(route('dashboard.boutique.commandes.count-nouvelles'))
            ->assertOk()
            ->assertJson(['count' => 1, 'restaurant' => 1]);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.en-ligne.accepter', $this->miroirDe($commande)));

        $this->actingAs($this->admin)
            ->getJson(route('dashboard.boutique.commandes.count-nouvelles'))
            ->assertOk()
            ->assertJson(['count' => 0, 'restaurant' => 0]);
    }

    public function test_une_commande_boutique_sans_miroir_ne_gonfle_pas_le_badge_commandes(): void
    {
        $plat = $this->creerPlat(['visible_boutique' => true]);
        $commande = $this->commander([['type' => 'plat', 'prestation_id' => $plat->id, 'quantite' => 1]]);

        // Commande antérieure au module (ou saisie hors boutique) : pas de miroir.
        RestaurantCommande::withoutGlobalScopes()->where('commande_id', $commande->id)->forceDelete();
        Cache::forget('sidebar_restaurant_commandes_'.$this->institut->id);

        $this->assertNull($this->badgeCommandes($this->pageDashboard($this->admin)));

        $this->actingAs($this->admin)
            ->getJson(route('dashboard.boutique.commandes.count-nouvelles'))
            ->assertOk()
            ->assertJson(['count' => 1, 'restaurant' => 0]);
    }

    public function test_un_etablissement_sans_module_restaurant_n_a_pas_de_badge_commandes(): void
    {
        EtablissementType::updateOrCreate(
            ['code' => 'salon_coiffure'],
            ['libelle' => 'Salon', 'module_metier' => null, 'actif' => true, 'position' => 1]
        );

        $adminSalon = $this->creerAdmin([], [
            'type' => 'salon_coiffure',
            'boutique_active' => true,
            'boutique_option_active' => true,
            'boutique_option_expire_le' => now()->addMonth()->toDateString(),
        ]);

        $produit = Produit::create([
            'institut_id' => $adminSalon->institut_id,
            'nom' => 'Shampoing',
            'prix_vente' => 2500,
            'stock' => 5,
            'actif' => true,
            'visible_boutique' => true,
        ]);

        $this->post(route('shop.commander', $adminSalon->institut->slug), [
            'prenom' => 'Awa', 'nom' => 'Cliente', 'telephone' => '0701020305',
            'adresse' => 'Yopougon',
            'panier' => [['produit_id' => $produit->id, 'quantite' => 1]],
        ])->assertSessionMissing('error');

        $this->assertNull($this->badgeCommandes($this->pageDashboard($adminSalon)));

        $this->actingAs($adminSalon)
            ->getJson(route('dashboard.boutique.commandes.count-nouvelles'))
            ->assertOk()
            ->assertJson(['count' => 1, 'restaurant' => null]);
    }
}
