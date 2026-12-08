<?php

namespace Tests\Feature\Restaurant;

use App\Models\CategoriePrestation;
use App\Models\CategorieProduit;
use App\Models\EtablissementType;
use App\Models\MouvementStock;
use App\Models\Prestation;
use App\Models\Produit;
use App\Models\RestaurantCommande;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Couche « bar » du module restaurant : vendre un produit du catalogue dans
 * une commande, avec le stock qui suit (sortie à la saisie, retour en stock au
 * retrait ou à l'annulation).
 */
class RestaurantProduitTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');

        EtablissementType::updateOrCreate(
            ['code' => 'restaurant'],
            ['libelle' => 'Restaurant', 'module_metier' => 'restaurant', 'actif' => true, 'position' => 30]
        );

        $this->admin = $this->creerAdmin([], ['type' => 'restaurant']);
    }

    private function plat(string $nom = 'Poulet braisé', int $prix = 3000): Prestation
    {
        $section = CategoriePrestation::firstOrCreate(
            ['institut_id' => $this->admin->institut_id, 'nom' => 'Plats'],
            ['ordre' => 0]
        );

        return Prestation::create([
            'institut_id' => $this->admin->institut_id,
            'categorie_id' => $section->id,
            'nom' => $nom,
            'prix' => $prix,
            'actif' => true,
        ]);
    }

    private function vin(
        string $nom = 'Beaujolais',
        int $prix = 40000,
        int $stock = 40,
        ?int $prixPromo = null,
        bool $actif = true
    ): Produit {
        $categorie = CategorieProduit::firstOrCreate([
            'institut_id' => $this->admin->institut_id,
            'nom' => 'Vins',
        ]);

        return Produit::create([
            'institut_id' => $this->admin->institut_id,
            'categorie_id' => $categorie->id,
            'nom' => $nom,
            'prix_achat' => 25000,
            'prix_vente' => $prix,
            'prix_promo' => $prixPromo,
            'stock' => $stock,
            'actif' => $actif,
        ]);
    }

    /** Commande à emporter avec un plat : support des ajouts. */
    private function commande(): RestaurantCommande
    {
        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.store'), [
            'type_service' => 'emporter',
            'couverts' => 1,
            'lignes' => [['prestation_id' => $this->plat()->id, 'quantite' => 1]],
        ])->assertRedirect();

        return RestaurantCommande::latest('created_at')->firstOrFail();
    }

    private function ajouterProduit(RestaurantCommande $commande, Produit $produit, int $quantite = 1)
    {
        return $this->actingAs($this->admin)->post(
            route('dashboard.restaurant.commandes.ligne.store', $commande),
            ['produit_id' => $produit->id, 'quantite' => $quantite]
        );
    }

    public function test_un_produit_ajoute_a_une_commande_sort_du_stock(): void
    {
        $commande = $this->commande();
        $vin = $this->vin();

        $this->ajouterProduit($commande, $vin, 2)->assertSessionHas('success');

        $ligne = $commande->lignes()->where('produit_id', $vin->id)->firstOrFail();

        $this->assertSame('Beaujolais', $ligne->designation);
        $this->assertSame(40000, (int) $ligne->prix_unitaire);
        $this->assertSame(80000, (int) $ligne->sous_total);
        // Rien à préparer : la ligne naît servie, elle n'ira jamais en cuisine.
        $this->assertSame('servi', $ligne->statut);

        $this->assertSame(38, (int) $vin->fresh()->stock);
        $this->assertSame(83000, (int) $commande->fresh()->montant_total);

        $mouvement = MouvementStock::withoutGlobalScopes()
            ->where('produit_id', $vin->id)
            ->latest('created_at')
            ->firstOrFail();

        $this->assertSame('sortie_vente', $mouvement->type);
        $this->assertSame('commande_restaurant', $mouvement->motif);
        $this->assertSame(40, (int) $mouvement->stock_avant);
        $this->assertSame(38, (int) $mouvement->stock_apres);
        $this->assertSame(2, (int) $mouvement->quantite);
        $this->assertStringContainsString($commande->numero, (string) $mouvement->note);
    }

    public function test_le_prix_vient_de_la_base_et_la_promotion_est_appliquee(): void
    {
        $commande = $this->commande();
        $vin = $this->vin('Pinot Noir', 35000, 10, 30000);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.ligne.store', $commande), [
                'produit_id' => $vin->id,
                'quantite' => 1,
                'prix_unitaire' => 1,
            ]);

        $ligne = $commande->lignes()->where('produit_id', $vin->id)->firstOrFail();

        $this->assertSame(30000, (int) $ligne->prix_unitaire);
    }

    public function test_un_stock_insuffisant_refuse_l_ajout_sans_rien_ecrire(): void
    {
        $commande = $this->commande();
        $vin = $this->vin('Saint-Émilion', 25000, 1);

        $this->ajouterProduit($commande, $vin, 2)->assertSessionHas('error');

        $this->assertSame(0, $commande->lignes()->where('produit_id', $vin->id)->count());
        $this->assertSame(1, (int) $vin->fresh()->stock);
        $this->assertSame(0, MouvementStock::withoutGlobalScopes()->where('produit_id', $vin->id)->count());
    }

    public function test_un_produit_desactive_est_refuse(): void
    {
        $commande = $this->commande();
        $vin = $this->vin('Beaujolais', 40000, 10, null, false);

        $this->ajouterProduit($commande, $vin)
            ->assertSessionHas('error')
            ->assertSessionHasInput('produit_id', $vin->id);

        $this->assertSame(0, $commande->lignes()->where('produit_id', $vin->id)->count());
        $this->assertSame(10, (int) $vin->fresh()->stock);
    }

    public function test_le_produit_d_un_autre_etablissement_est_refuse(): void
    {
        $commande = $this->commande();

        $autre = $this->creerAdmin([], ['type' => 'restaurant']);
        $vinAutre = Produit::create([
            'institut_id' => $autre->institut_id,
            'nom' => 'Vin d\'ailleurs',
            'prix_vente' => 9000,
            'stock' => 5,
        ]);

        $this->ajouterProduit($commande, $vinAutre)->assertSessionHas('error');

        $this->assertSame(0, $commande->lignes()->where('produit_id', $vinAutre->id)->count());
        $this->assertSame(5, (int) $vinAutre->fresh()->stock);
    }

    public function test_un_produit_ne_part_pas_en_cuisine_et_ne_bloque_pas_le_service(): void
    {
        $commande = $this->commande();
        $vin = $this->vin();
        $this->ajouterProduit($commande, $vin);

        $plat = $commande->lignes()->whereNotNull('prestation_id')->firstOrFail();
        $produit = $commande->lignes()->where('produit_id', $vin->id)->firstOrFail();

        // Pas de bouton « Envoyer en cuisine » sur la ligne produit.
        $html = $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.show', $commande))
            ->assertOk()
            ->assertSee('Bar')
            ->getContent();

        $this->assertStringNotContainsString(
            route('dashboard.restaurant.commandes.ligne.cuisine', [$commande, $produit]),
            $html
        );
        $this->assertStringContainsString(
            route('dashboard.restaurant.commandes.ligne.cuisine', [$commande, $plat]),
            $html
        );

        // Le plat prêt suffit : le produit est déjà « servi ».
        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.cuisine', $commande));
        $this->actingAs($this->admin)
            ->patch(route('dashboard.restaurant.cuisine.ligne', $plat), ['statut' => 'pret']);

        $commande->refresh();

        $this->assertSame('servie', $commande->statut);
        // L'écran Cuisine n'a jamais listé le produit.
        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.cuisine'))
            ->assertOk()
            ->assertDontSee('Beaujolais');
    }

    public function test_l_encaissement_ne_touche_pas_une_seconde_fois_au_stock(): void
    {
        $commande = $this->commande();
        $vin = $this->vin();
        $this->ajouterProduit($commande, $vin, 2);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.paiement', $commande), [
                'montant' => 83000,
                'mode_paiement' => 'cash',
            ])
            ->assertSessionHas('success');

        $this->assertSame('payee', $commande->fresh()->statut);
        $this->assertSame(38, (int) $vin->fresh()->stock);
        $this->assertSame(1, MouvementStock::withoutGlobalScopes()->where('produit_id', $vin->id)->count());
    }

    public function test_retirer_la_ligne_remet_le_produit_en_stock(): void
    {
        $commande = $this->commande();
        $vin = $this->vin();
        $this->ajouterProduit($commande, $vin, 2);

        $ligne = $commande->lignes()->where('produit_id', $vin->id)->firstOrFail();

        $this->actingAs($this->admin)
            ->delete(route('dashboard.restaurant.commandes.ligne.destroy', [$commande, $ligne]))
            ->assertSessionHas('success');

        $this->assertSame(40, (int) $vin->fresh()->stock);
        $this->assertSame(0, $commande->lignes()->where('produit_id', $vin->id)->count());

        $mouvement = MouvementStock::withoutGlobalScopes()
            ->where('produit_id', $vin->id)
            ->where('type', 'annulation_vente')
            ->firstOrFail();
        $this->assertSame(2, (int) $mouvement->quantite);
    }

    public function test_annuler_la_commande_remet_les_produits_en_stock(): void
    {
        $commande = $this->commande();
        $vin = $this->vin();
        $this->ajouterProduit($commande, $vin, 3);

        $this->assertSame(37, (int) $vin->fresh()->stock);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.annuler', $commande), ['motif' => 'Erreur de saisie'])
            ->assertSessionHas('success');

        $this->assertSame('annulee', $commande->fresh()->statut);
        $this->assertSame(40, (int) $vin->fresh()->stock);
    }

    public function test_le_formulaire_propose_les_produits_et_grise_les_ruptures(): void
    {
        $this->vin('Beaujolais', 40000, 40);
        $this->vin('Pinot Noir', 35000, 0);

        $create = $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Beaujolais', $create);
        $this->assertStringContainsString('Pinot Noir', $create);
        // @js() encode les guillemets (JSON_HEX_QUOT) : \u0022 au lieu de ".
        $this->assertStringContainsString('\u0022stock\u0022:0', $create);

        // La fiche commande propose la recherche d'article, avec les mêmes
        // données de catalogue (le produit épuisé y est marqué rupture).
        $html = $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.show', $this->commande()))
            ->assertOk()
            ->assertSee('Rechercher un plat ou une boisson…')
            ->getContent();

        $this->assertStringContainsString('Pinot Noir', $html);
        $this->assertStringContainsString('\u0022stock\u0022:0', $html);
    }

    public function test_ouvrir_une_commande_avec_un_produit_sort_le_stock(): void
    {
        $vin = $this->vin();

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.store'), [
            'type_service' => 'emporter',
            'couverts' => 2,
            'lignes' => [
                ['prestation_id' => $this->plat()->id, 'quantite' => 1],
                ['produit_id' => $vin->id, 'quantite' => 1],
            ],
        ])->assertRedirect();

        $commande = RestaurantCommande::latest('created_at')->firstOrFail();

        $this->assertSame(43000, (int) $commande->montant_total);
        $this->assertSame(39, (int) $vin->fresh()->stock);
        $this->assertSame(2, $commande->lignes()->count());
    }
}
