<?php

namespace Tests\Feature\Boutique;

use App\Models\Abonnement;
use App\Models\CategorieProduit;
use App\Models\Institut;
use App\Models\PlanAbonnement;
use App\Models\Produit;
use App\Models\User;
use App\Models\Vente;
use App\Models\VenteItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Filtres (prix, stock, promotion) et tris étendus de la boutique.
 */
class BoutiqueFiltresTest extends TestCase
{
    use RefreshDatabase;

    private Institut $institut;

    private CategorieProduit $categorie;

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

        $this->categorie = CategorieProduit::create([
            'institut_id' => $this->institut->id,
            'nom' => 'Divers',
        ]);

        $this->produit('Économique', 1000);
        $this->produit('Milieu de gamme', 5000);
        $this->produit('Luxe', 20000);
    }

    private function produit(string $nom, int $prix, array $attrs = []): Produit
    {
        return Produit::create(array_merge([
            'institut_id' => $this->institut->id,
            'categorie_id' => $this->categorie->id,
            'nom' => $nom,
            'prix_vente' => $prix,
            'prix_achat' => (int) ($prix / 2),
            'stock' => 5,
            'seuil_alerte' => 1,
            'actif' => true,
            'visible_boutique' => true,
        ], $attrs));
    }

    /** @return array<int, string> */
    private function noms(array $params): array
    {
        Cache::flush();

        $reponse = $this->get(route('shop.index', array_merge(['slug' => $this->institut->slug], $params)))
            ->assertOk();

        return collect($reponse->viewData('produits')->items())->pluck('nom')->all();
    }

    public function test_le_filtre_de_prix_encadre_les_prix_factures(): void
    {
        $noms = $this->noms(['prix_min' => 2000, 'prix_max' => 10000]);

        $this->assertSame(['Milieu de gamme'], $noms);
    }

    public function test_le_filtre_promo_utilise_le_prix_promotionnel(): void
    {
        // 10 000 → 4 000 en promo : éligible à un plafond de 5 000
        $this->produit('En promo', 10000, ['prix_promo' => 4000]);

        $this->assertContains('En promo', $this->noms(['prix_max' => 5000]));
        $this->assertSame(['En promo'], $this->noms(['en_promo' => 1]));
    }

    public function test_le_tri_par_prix_croissant_utilise_le_prix_promotionnel(): void
    {
        $this->produit('Promo très chère', 50000, ['prix_promo' => 500]);

        $noms = $this->noms(['tri' => 'prix_asc']);

        $this->assertSame('Promo très chère', $noms[0]);
    }

    public function test_le_tri_nouveautes_place_le_plus_recent_en_tete(): void
    {
        // Les produits du setUp sont tous créés à la même seconde : sans
        // horodatage distinct, l'ordre relatif entre eux est indéterminé.
        Produit::whereIn('nom', ['Économique', 'Milieu de gamme', 'Luxe'])
            ->update(['created_at' => now()->subDays(30)]);

        $recent = $this->produit('Tout nouveau', 3000);
        $recent->forceFill(['created_at' => now()])->save();

        Cache::flush();

        $this->assertSame('Tout nouveau', $this->noms(['tri' => 'nouveaute'])[0]);
    }

    public function test_le_tri_meilleures_ventes_suit_les_quantites_vendues(): void
    {
        $vente = Vente::create([
            'institut_id' => $this->institut->id,
            'user_id' => User::first()->id,
            'reference' => 'V-'.uniqid(),
            'total' => 1000,
            'statut' => 'payee',
        ]);

        $luxe = Produit::where('nom', 'Luxe')->firstOrFail();

        VenteItem::create([
            'vente_id' => $vente->id,
            'type' => 'produit',
            'item_id' => $luxe->id,
            'nom_snapshot' => $luxe->nom,
            'prix_snapshot' => 20000,
            'quantite' => 7,
            'sous_total' => 140000,
        ]);

        Cache::flush();

        $this->assertSame('Luxe', $this->noms(['tri' => 'populaire'])[0]);
    }

    public function test_le_filtre_en_stock_ecarte_les_produits_en_rupture(): void
    {
        // Un produit ouvert à la vente mais sans stock (legacy autorisé)
        $this->produit('Sans stock', 4000, ['stock' => 0]);

        $noms = $this->noms(['en_stock' => 1]);

        $this->assertNotContains('Sans stock', $noms);
    }

    public function test_chaque_combinaison_de_filtres_a_sa_propre_cle_de_cache(): void
    {
        Cache::flush();
        $url = route('shop.index', ['slug' => $this->institut->slug]);

        $this->get($url)->assertOk();
        $this->get($url.'?en_promo=1')->assertOk();

        $this->assertNotSame(
            $this->get($url.'?prix_max=2000')->assertOk()->viewData('produits')->pluck('nom')->all(),
            $this->get($url)->assertOk()->viewData('produits')->pluck('nom')->all()
        );
    }

    public function test_les_filtres_et_le_tri_restent_non_indexes(): void
    {
        $this->get(route('shop.index', ['slug' => $this->institut->slug, 'en_promo' => 1]))
            ->assertOk()
            ->assertSee('name="robots" content="noindex, follow"', false);

        $this->get(route('shop.index', ['slug' => $this->institut->slug, 'tri' => 'nouveaute']))
            ->assertOk()
            ->assertSee('name="robots" content="noindex, follow"', false);
    }

    public function test_le_panneau_de_filtres_est_present_meme_sans_filtre_actif(): void
    {
        $this->get(route('shop.index', $this->institut->slug))
            ->assertOk()
            ->assertSee('id="boutique-filtres"', false)
            ->assertSee('name="prix_min"', false)
            ->assertSee('name="prix_max"', false)
            ->assertSee('name="en_promo"', false)
            ->assertSee('name="en_stock"', false);
    }
}
