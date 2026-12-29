<?php

namespace Tests\Feature\Boutique;

use App\Models\CategoriePrestation;
use App\Models\EtablissementType;
use App\Models\Institut;
use App\Models\Prestation;
use App\Models\Produit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Onglets « Boutique » / « Carte » de la boutique en ligne.
 *
 * Un restaurant qui ne vend que des plats ne doit pas afficher d'onglets :
 * la carte s'affiche directement, sans message « boutique vide ».
 */
class BoutiqueOngletsTest extends TestCase
{
    use RefreshDatabase;

    private Institut $institut;

    protected function setUp(): void
    {
        parent::setUp();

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
            'boutique_frais_livraison' => 1000,
        ]);

        $this->institut = $admin->institut;
    }

    private function plat(string $nom = 'Poulet braisé'): Prestation
    {
        $section = CategoriePrestation::create([
            'institut_id' => $this->institut->id,
            'nom' => 'Plats',
            'module_metier' => 'restaurant',
            'ordre' => 1,
        ]);

        return Prestation::create([
            'institut_id' => $this->institut->id,
            'categorie_id' => $section->id,
            'nom' => $nom,
            'prix' => 3000,
            'actif' => true,
            'visible_boutique' => true,
        ]);
    }

    private function produit(string $nom = 'Coca 1L'): Produit
    {
        return Produit::create([
            'institut_id' => $this->institut->id,
            'nom' => $nom,
            'prix_vente' => 1000,
            'prix_achat' => 500,
            'stock' => 10,
            'seuil_alerte' => 1,
            'actif' => true,
            'visible_boutique' => true,
        ]);
    }

    public function test_une_carte_seule_affiche_la_carte_sans_onglets(): void
    {
        $this->plat();

        $reponse = $this->get(route('shop.index', $this->institut->slug))->assertOk();

        $reponse->assertSee('Notre carte')
            ->assertSee('Poulet braisé')
            // Aucun onglet : inutile de proposer une boutique vide
            ->assertDontSee('aria-label="Boutique ou carte"', false)
            // Pas de message « boutique en cours de mise en ligne »
            ->assertDontSee('Boutique en cours de mise en ligne')
            // Le compteur parle de plats, pas de produits
            ->assertSee('1 plat à la carte');

        $this->assertSame('carte', $reponse->viewData('vueActive'));
    }

    public function test_une_carte_et_des_produits_affichent_les_onglets(): void
    {
        $this->plat();
        $this->produit();

        $reponse = $this->get(route('shop.index', $this->institut->slug))->assertOk();

        $reponse->assertSee('aria-label="Boutique ou carte"', false)
            ->assertSee('Coca 1L')
            // Par défaut : la boutique (produits)
            ->assertDontSee('Notre carte');

        $this->assertSame('produits', $reponse->viewData('vueActive'));

        // L'onglet Carte bascule sur les plats (le catalogue du panier reste
        // chargé en JSON : on contrôle la vue affichée, pas la présence du nom).
        $carte = $this->get(route('shop.index', ['slug' => $this->institut->slug, 'vue' => 'carte']))
            ->assertOk()
            ->assertSee('Notre carte')
            ->assertSee('Poulet braisé')
            ->assertSee('1 plat à la carte');

        $this->assertSame('carte', $carte->viewData('vueActive'));
    }

    public function test_une_vue_produits_sans_produit_bascule_sur_la_carte(): void
    {
        $this->plat();

        $reponse = $this->get(route('shop.index', ['slug' => $this->institut->slug, 'vue' => 'produits']))
            ->assertOk()
            ->assertSee('Notre carte')
            ->assertDontSee('Boutique en cours de mise en ligne');

        $this->assertSame('carte', $reponse->viewData('vueActive'));
    }

    public function test_une_vue_carte_sans_plat_bascule_sur_la_boutique(): void
    {
        $this->produit();

        $reponse = $this->get(route('shop.index', ['slug' => $this->institut->slug, 'vue' => 'carte']))
            ->assertOk()
            ->assertSee('Coca 1L');

        $this->assertSame('produits', $reponse->viewData('vueActive'));
    }

    public function test_sans_produit_ni_plat_le_message_de_boutique_vide_reste(): void
    {
        $this->get(route('shop.index', $this->institut->slug))
            ->assertOk()
            ->assertSee('Boutique en cours de mise en ligne')
            ->assertDontSee('aria-label="Boutique ou carte"', false);
    }
}
