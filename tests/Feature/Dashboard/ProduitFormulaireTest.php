<?php

namespace Tests\Feature\Dashboard;

use App\Models\CategorieProduit;
use App\Models\Institut;
use App\Models\Produit;
use App\Models\ProduitImage;
use App\Support\HtmlRiche;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Non-régressions de l'audit des pages de création / édition de produit :
 * éditeur riche, nettoyage HTML, unité conservée, galerie à la création,
 * code-barres unique.
 */
class ProduitFormulaireTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function contexte(): array
    {
        $admin = $this->creerAdmin(['role' => 'admin']);
        $categorie = CategorieProduit::create([
            'institut_id' => $admin->institut_id,
            'nom' => 'Vins',
        ]);

        return [$admin, $categorie];
    }

    private function donnees(CategorieProduit $categorie, array $surcharge = []): array
    {
        return array_merge([
            'nom' => 'Beaujolais',
            'categorie_id' => $categorie->id,
            'prix_vente' => 40000,
            'prix_achat' => 25000,
            'stock' => 10,
            'seuil_alerte' => 2,
            'unite' => 'bouteille',
        ], $surcharge);
    }

    public function test_la_description_riche_est_assainie_a_l_enregistrement(): void
    {
        [$admin, $categorie] = $this->contexte();

        $this->actingAs($admin)->post(route('dashboard.produits.store'), $this->donnees($categorie, [
            'description' => '<p>Un <strong>vin</strong> léger.</p><script>alert(1)</script>'
                .'<p onclick="voler()">Cliquez</p><a href="javascript:voler()">lien</a>',
        ]))->assertRedirect();

        $description = Produit::firstOrFail()->description;

        $this->assertStringContainsString('<strong>vin</strong>', $description);
        $this->assertStringNotContainsString('<script', $description);
        $this->assertStringNotContainsString('onclick', $description);
        $this->assertStringNotContainsString('javascript:', $description);
        $this->assertStringNotContainsString('voler()"', $description);
    }

    public function test_les_puces_de_quill_deviennent_une_vraie_liste_a_puces(): void
    {
        $nettoye = HtmlRiche::nettoyer(
            '<ol><li data-list="bullet"><span class="ql-ui" contenteditable="false"></span>Garde 5 ans</li></ol>'
        );

        $this->assertSame('<ul><li>Garde 5 ans</li></ul>', $nettoye);
    }

    public function test_une_description_en_texte_brut_reste_lisible(): void
    {
        $rendu = HtmlRiche::rendre("Ligne 1\nLigne 2");

        $this->assertStringContainsString('<br', $rendu);
        $this->assertStringContainsString('Ligne 1', $rendu);
        $this->assertStringNotContainsString('<script', $rendu);
    }

    public function test_le_formulaire_charge_l_editeur_riche(): void
    {
        [$admin, $categorie] = $this->contexte();

        $this->actingAs($admin)->post(route('dashboard.produits.store'), $this->donnees($categorie));
        $produit = Produit::firstOrFail();

        $html = $this->actingAs($admin)
            ->get(route('dashboard.produits.edit', $produit))
            ->assertOk()
            ->getContent();

        // Le moteur riche doit être réellement chargé (il ne l'était pas :
        // les @push étaient placés après le composant de layout).
        $this->assertStringContainsString('quill-editor', $html);
        $this->assertStringContainsString('desc-textarea', $html);
    }

    public function test_une_unite_hors_liste_est_conservee(): void
    {
        [$admin, $categorie] = $this->contexte();

        $this->actingAs($admin)->post(route('dashboard.produits.store'), $this->donnees($categorie, [
            'unite' => 'bouteille',
        ]))->assertRedirect();

        $produit = Produit::firstOrFail();

        $html = $this->actingAs($admin)
            ->get(route('dashboard.produits.edit', $produit))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/<option value="bouteille"\s+selected/', $html);

        // Un enregistrement sans changer l'unité ne doit pas la réécrire.
        $this->actingAs($admin)
            ->put(route('dashboard.produits.update', $produit), $this->donnees($categorie))
            ->assertRedirect();

        $this->assertSame('bouteille', $produit->fresh()->unite);
    }

    public function test_la_categorie_est_obligatoire(): void
    {
        [$admin, $categorie] = $this->contexte();

        $donnees = $this->donnees($categorie);
        unset($donnees['categorie_id']);

        $this->actingAs($admin)
            ->post(route('dashboard.produits.store'), $donnees)
            ->assertSessionHasErrors('categorie_id');

        $this->assertSame(0, Produit::count());
    }

    public function test_un_code_barres_deja_utilise_est_refuse(): void
    {
        [$admin, $categorie] = $this->contexte();

        $this->actingAs($admin)->post(route('dashboard.produits.store'), $this->donnees($categorie, [
            'code_barre' => '1234567890123',
        ]))->assertRedirect();

        $this->actingAs($admin)
            ->post(route('dashboard.produits.store'), $this->donnees($categorie, [
                'nom' => 'Autre vin',
                'code_barre' => '1234567890123',
            ]))
            ->assertSessionHasErrors('code_barre');

        $this->assertSame(1, Produit::count());

        // Le produit garde son propre code-barres : pas d'auto-conflit.
        $produit = Produit::firstOrFail();
        $this->actingAs($admin)
            ->put(route('dashboard.produits.update', $produit), $this->donnees($categorie, [
                'code_barre' => '1234567890123',
            ]))
            ->assertRedirect();
    }

    public function test_une_photo_de_3_mo_est_acceptee(): void
    {
        [$admin, $categorie] = $this->contexte();

        $this->actingAs($admin)->post(route('dashboard.produits.store'), $this->donnees($categorie, [
            'photo' => UploadedFile::fake()->image('photo.jpg', 800, 800)->size(3000),
        ]))->assertRedirect();

        $this->assertNotNull(Produit::firstOrFail()->photo);
    }

    public function test_la_galerie_peut_etre_fournie_a_la_creation(): void
    {
        [$admin, $categorie] = $this->contexte();

        $this->actingAs($admin)->post(route('dashboard.produits.store'), $this->donnees($categorie, [
            'photos' => [
                UploadedFile::fake()->image('a.jpg'),
                UploadedFile::fake()->image('b.jpg'),
            ],
            'image_urls' => "https://images.example.com/c.jpg\nhttps://images.example.com/d.jpg",
        ]))->assertRedirect();

        $produit = Produit::firstOrFail();

        $this->assertSame(4, $produit->images()->count());
        $this->assertSame(2, $produit->images()->where('chemin', 'like', 'https://%')->count());
        // Sans photo principale, la première image devient la couverture.
        $this->assertTrue((bool) $produit->images()->orderBy('ordre')->first()->is_principale);
    }

    public function test_la_boutique_affiche_la_description_riche_sans_script(): void
    {
        [$admin, $categorie] = $this->contexte();

        // La vitrine doit être ouverte pour afficher la fiche produit.
        Institut::whereKey($admin->institut_id)->update(['boutique_active' => true]);

        $this->actingAs($admin)->post(route('dashboard.produits.store'), $this->donnees($categorie, [
            'description' => '<p>Un <strong>vin</strong> léger.</p><script>alert(1)</script>',
            'photo' => UploadedFile::fake()->image('photo.jpg'),
            'visible_boutique' => '1',
        ]))->assertRedirect();

        $produit = Produit::firstOrFail()->fresh();
        $this->assertTrue((bool) $produit->visible_boutique);

        $institut = $produit->institut;

        $html = $this->get(route('shop.produit', [$institut->slug, $produit->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<strong>vin</strong>', $html);
        $this->assertStringNotContainsString('&lt;strong&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_supprimer_une_image_de_galerie_url_ne_touche_pas_au_disque(): void
    {
        [$admin, $categorie] = $this->contexte();

        $this->actingAs($admin)->post(route('dashboard.produits.store'), $this->donnees($categorie));
        $produit = Produit::firstOrFail();

        $image = ProduitImage::create([
            'produit_id' => $produit->id,
            'chemin' => 'https://images.example.com/x.jpg',
            'ordre' => 1,
            'is_principale' => false,
        ]);

        $this->actingAs($admin)
            ->deleteJson(route('dashboard.produits.images.destroy', [$produit, $image]))
            ->assertOk();

        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
