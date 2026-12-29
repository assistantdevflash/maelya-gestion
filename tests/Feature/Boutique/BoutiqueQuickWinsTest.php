<?php

namespace Tests\Feature\Boutique;

use App\Models\Abonnement;
use App\Models\CategoriePrestation;
use App\Models\CategorieProduit;
use App\Models\EtablissementType;
use App\Models\PlanAbonnement;
use App\Models\Prestation;
use App\Models\Produit;
use App\Models\ProduitImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Lot 0 de l'évolution de la boutique : socle commun (layout unique, panier
 * partagé, toasts), badges promotionnels, page de conditions de commande et
 * visuel des plats transmis au panier.
 */
class BoutiqueQuickWinsTest extends TestCase
{
    use RefreshDatabase;

    private function boutique(int $nbProduits = 2): array
    {
        $institut = $this->creerInstitut([
            'boutique_active' => true,
            'boutique_option_active' => true,
            'boutique_option_expire_le' => now()->addMonth()->toDateString(),
            'boutique_frais_livraison' => 1000,
            'boutique_conditions' => "Paiement à la livraison.\nAucun retour après 48h.",
        ]);

        $owner = User::factory()->create([
            'prenom' => 'Awa', 'nom_famille' => 'Proprio', 'role' => 'admin',
            'actif' => true, 'institut_id' => $institut->id,
        ]);
        $institut->forceFill(['proprietaire_id' => $owner->id])->save();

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
            'institut_id' => $institut->id,
            'nom' => 'Divers',
        ]);

        for ($i = 1; $i <= $nbProduits; $i++) {
            $produit = Produit::create([
                'institut_id' => $institut->id,
                'categorie_id' => $categorie->id,
                'nom' => 'Produit '.$i,
                'prix_vente' => 10000,
                'prix_achat' => 500,
                'stock' => 10,
                'seuil_alerte' => 1,
                'actif' => true,
                'visible_boutique' => true,
            ]);

            ProduitImage::create([
                'produit_id' => $produit->id,
                'chemin' => 'produits/img'.$i.'.jpg',
                'principale' => true,
                'ordre' => 0,
            ]);
        }

        return [$institut, $owner];
    }

    public function test_l_accueil_partage_le_meme_layout_et_le_panier_global(): void
    {
        [$institut] = $this->boutique();

        $this->get(route('shop.index', $institut->slug))
            ->assertOk()
            // En-tête et pied de page communs
            ->assertSee('aria-label="Navigation boutique"', false)
            ->assertSee(route('shop.commandes.form', $institut->slug), false)
            ->assertSee(route('shop.conditions', $institut->slug), false)
            // Configuration du store panier (institut + frais)
            ->assertSee('window.boutiqueConfig', false)
            ->assertSee('window.formatFcfa', false)
            // Un seul jeu d'assets pour toute la boutique (Alpine local, pas de CDN)
            ->assertSee('js/public-', false)
            ->assertDontSee('cdn.jsdelivr.net', false);
    }

    public function test_la_fiche_produit_partage_le_meme_layout_sans_header_en_double(): void
    {
        [$institut] = $this->boutique(1);
        $produit = Produit::first();

        $html = $this->get(route('shop.produit', [$institut->slug, $produit->id]))
            ->assertOk()
            ->assertSee('aria-label="Ouvrir mon panier"', false)
            ->assertSee('window.boutiqueConfig', false)
            ->getContent();

        // Un seul en-tête par page : l'ancien header de la fiche produit a été retiré.
        $this->assertSame(1, substr_count($html, 'aria-label="Navigation boutique"'));
    }

    public function test_une_promotion_affiche_le_pourcentage_de_remise(): void
    {
        [$institut] = $this->boutique(1);
        $produit = Produit::first();
        $produit->update(['prix_vente' => 10000, 'prix_promo' => 7500]);

        $this->get(route('shop.index', $institut->slug))
            ->assertOk()
            ->assertSee('-25 %');

        $this->get(route('shop.produit', [$institut->slug, $produit->id]))
            ->assertOk()
            ->assertSee('-25 %');
    }

    public function test_sans_promotion_aucun_badge_de_remise_n_est_affiche(): void
    {
        [$institut] = $this->boutique(1);

        $html = $this->get(route('shop.index', $institut->slug))
            ->assertOk()
            ->assertSee('Produit 1')
            ->getContent();

        $this->assertStringNotContainsString(' %</div>', $html);
    }

    public function test_la_page_des_conditions_affiche_le_texte_de_l_etablissement(): void
    {
        [$institut] = $this->boutique();

        $this->get(route('shop.conditions', $institut->slug))
            ->assertOk()
            ->assertSee('Conditions de commande')
            ->assertSee('Aucun retour après 48h.')
            // Les retours à la ligne du gérant sont conservés
            ->assertSee('<br />', false)
            // Page de service : pas d'indexation
            ->assertSee('name="robots" content="noindex, follow"', false);
    }

    public function test_les_conditions_restent_utiles_quand_le_gerant_n_a_rien_saisi(): void
    {
        [$institut] = $this->boutique();
        $institut->update(['boutique_conditions' => null]);

        $this->get(route('shop.conditions', $institut->slug))
            ->assertOk()
            ->assertSee('Livraison et paiement')
            ->assertSee('1 000 F CFA');
    }

    public function test_le_lien_vers_les_conditions_est_present_sur_le_checkout(): void
    {
        [$institut] = $this->boutique();

        $this->get(route('shop.commander.form', $institut->slug))
            ->assertOk()
            ->assertSee(route('shop.conditions', $institut->slug), false)
            ->assertSee('conditions de commande');
    }

    public function test_le_panier_recoit_le_visuel_du_plat(): void
    {
        Cache::forget('etablissement_type_modules');

        EtablissementType::updateOrCreate(
            ['code' => 'restaurant'],
            ['libelle' => 'Restaurant', 'module_metier' => 'restaurant', 'actif' => true, 'position' => 30]
        );

        $admin = $this->creerAdmin([], [
            'type' => 'restaurant',
            'boutique_active' => true,
            'boutique_option_active' => true,
            'boutique_option_expire_le' => now()->addMonth()->toDateString(),
        ]);
        $institut = $admin->institut;

        $section = CategoriePrestation::create([
            'institut_id' => $institut->id,
            'nom' => 'Plats',
            'module_metier' => 'restaurant',
            'ordre' => 1,
        ]);

        Prestation::create([
            'institut_id' => $institut->id,
            'categorie_id' => $section->id,
            'nom' => 'Attiéké poisson',
            'prix' => 3500,
            'photo' => 'https://images.exemple.com/attieke.jpg',
            'actif' => true,
            'visible_boutique' => true,
        ]);

        $reponse = $this->get(route('shop.index', $institut->slug))->assertOk();
        $plat = collect($reponse->viewData('platsJson'))->firstWhere('nom', 'Attiéké poisson');

        // Sans visuel dans le panier, le client ne distinguait pas ses plats.
        $this->assertSame('https://images.exemple.com/attieke.jpg', $plat['photo']);
    }
}
