<?php

namespace Tests\Feature\Dashboard;

use App\Models\CategorieProduit;
use App\Models\EtablissementType;
use App\Models\Produit;
use App\Models\ProduitImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Visuels d'un produit fournis par URL (photo principale et galerie) et
 * réglage « Visible au bar » du module restaurant.
 */
class ProduitMediaEtBarTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        EtablissementType::updateOrCreate(
            ['code' => 'restaurant'],
            ['libelle' => 'Restaurant', 'module_metier' => 'restaurant', 'actif' => true, 'position' => 30]
        );
        Cache::forget('etablissement_type_modules');

        $this->admin = $this->creerAdmin(['role' => 'admin'], ['type' => 'restaurant']);
    }

    private function donnees(array $surcharge = []): array
    {
        $categorie = CategorieProduit::firstOrCreate([
            'institut_id' => $this->admin->institut_id,
            'nom' => 'Vins',
        ]);

        return array_merge([
            'institut_id' => $this->admin->institut_id,
            'categorie_id' => $categorie->id,
            'nom' => 'Beaujolais',
            'prix_vente' => 40000,
            'prix_achat' => 25000,
            'stock' => 10,
            'seuil_alerte' => 2,
            'unite' => 'pièce',
        ], $surcharge);
    }

    public function test_la_photo_principale_peut_etre_une_adresse_url(): void
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.produits.store'), $this->donnees([
                'photo_url' => 'https://images.example.com/beaujolais.jpg',
            ]))
            ->assertRedirect(route('dashboard.produits.index'))
            ->assertSessionHas('success');

        $produit = Produit::firstOrFail();

        $this->assertSame('https://images.example.com/beaujolais.jpg', $produit->photo);
        // L'accesseur renvoie l'URL telle quelle, sans préfixe /storage.
        $this->assertSame('https://images.example.com/beaujolais.jpg', $produit->photo_url);
    }

    public function test_une_adresse_invalide_est_refusee(): void
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.produits.store'), $this->donnees([
                'photo_url' => 'pas une url',
            ]))
            ->assertSessionHasErrors('photo_url');

        $this->assertSame(0, Produit::count());
    }

    public function test_un_fichier_televerse_reste_prioritaire_sur_l_adresse(): void
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.produits.store'), $this->donnees([
                'photo' => UploadedFile::fake()->image('photo.jpg'),
                'photo_url' => 'https://images.example.com/autre.jpg',
            ]))
            ->assertRedirect();

        $produit = Produit::firstOrFail();

        $this->assertStringStartsWith('produits/', (string) $produit->photo);
        Storage::disk('public')->assertExists($produit->photo);
    }

    public function test_la_photo_principale_peut_etre_remplacee_par_une_url(): void
    {
        $produit = Produit::create($this->donnees(['photo' => 'produits/ancienne.jpg']));
        Storage::disk('public')->put('produits/ancienne.jpg', 'contenu');

        $this->actingAs($this->admin)
            ->put(route('dashboard.produits.update', $produit), $this->donnees([
                'photo_url' => 'https://images.example.com/nouvelle.jpg',
            ]))
            ->assertRedirect(route('dashboard.produits.index'));

        $produit->refresh();

        $this->assertSame('https://images.example.com/nouvelle.jpg', $produit->photo);
        // L'ancien fichier local est bien supprimé, l'URL n'est pas touchée.
        Storage::disk('public')->assertMissing('produits/ancienne.jpg');
    }

    public function test_supprimer_une_photo_url_ne_touche_pas_au_disque(): void
    {
        $produit = Produit::create($this->donnees(['photo' => 'https://images.example.com/p.jpg']));

        $this->actingAs($this->admin)
            ->put(route('dashboard.produits.update', $produit), $this->donnees(['supprimer_photo' => '1']))
            ->assertRedirect();

        $this->assertNull($produit->fresh()->photo);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_une_image_de_galerie_peut_etre_ajoutee_par_url(): void
    {
        $produit = Produit::create($this->donnees());

        $this->actingAs($this->admin)
            ->postJson(route('dashboard.produits.images.store', $produit), [
                'urls' => ['https://images.example.com/g1.jpg'],
            ])
            ->assertOk()
            ->assertJsonPath('images.0.url', 'https://images.example.com/g1.jpg');

        $image = ProduitImage::firstOrFail();

        $this->assertSame('https://images.example.com/g1.jpg', $image->chemin);
        // Première image d'un produit sans photo : elle devient la couverture.
        $this->assertTrue($image->is_principale);
    }

    public function test_la_galerie_melange_fichiers_et_adresses_et_respecte_la_limite(): void
    {
        $produit = Produit::create($this->donnees());

        $this->actingAs($this->admin)
            ->postJson(route('dashboard.produits.images.store', $produit), [
                'images' => [UploadedFile::fake()->image('a.jpg')],
                'urls' => ['https://images.example.com/b.jpg'],
            ])
            ->assertOk();

        $this->assertSame(2, $produit->images()->count());

        // Au-delà de 5, refus explicite.
        $this->actingAs($this->admin)
            ->postJson(route('dashboard.produits.images.store', $produit), [
                'urls' => array_map(fn ($i) => "https://images.example.com/$i.jpg", range(1, 4)),
            ])
            ->assertStatus(422);

        $this->assertSame(2, $produit->images()->count());
    }

    public function test_une_adresse_de_galerie_invalide_est_refusee(): void
    {
        $produit = Produit::create($this->donnees());

        $this->actingAs($this->admin)
            ->postJson(route('dashboard.produits.images.store', $produit), [
                'urls' => ['javascript:alert(1)'],
            ])
            ->assertStatus(422);

        $this->assertSame(0, $produit->images()->count());
    }

    public function test_supprimer_une_image_url_ne_touche_pas_au_disque(): void
    {
        $produit = Produit::create($this->donnees());
        $image = ProduitImage::create([
            'produit_id' => $produit->id,
            'chemin' => 'https://images.example.com/g.jpg',
            'ordre' => 1,
            'is_principale' => true,
        ]);

        $this->actingAs($this->admin)
            ->deleteJson(route('dashboard.produits.images.destroy', [$produit, $image]))
            ->assertOk();

        $this->assertSame(0, ProduitImage::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_un_produit_peut_etre_masque_au_bar(): void
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.produits.store'), $this->donnees([
                'visible_restaurant' => '0',
            ]))
            ->assertRedirect();

        $this->assertFalse(Produit::firstOrFail()->visible_restaurant);
    }

    public function test_visible_au_bar_est_actif_par_defaut(): void
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.produits.store'), $this->donnees())
            ->assertRedirect();

        $this->assertTrue(Produit::firstOrFail()->visible_restaurant);
    }

    public function test_un_produit_masque_au_bar_est_absent_de_la_commande(): void
    {
        $visible = Produit::create($this->donnees(['nom' => 'Beaujolais']));
        $masque = Produit::create($this->donnees(['nom' => 'Pinot Noir', 'visible_restaurant' => false]));

        $html = $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString($visible->nom, $html);
        $this->assertStringNotContainsString($masque->nom, $html);

        // Le produit masqué reste au catalogue et dans le stock.
        $this->assertSame(10, (int) $masque->fresh()->stock);
        $this->actingAs($this->admin)->get(route('dashboard.produits.index'))->assertOk();
    }

    public function test_le_reglage_bar_se_modifie_depuis_la_fiche(): void
    {
        $produit = Produit::create($this->donnees(['visible_restaurant' => true]));

        $this->actingAs($this->admin)
            ->put(route('dashboard.produits.update', $produit), $this->donnees([
                'visible_restaurant' => '0',
            ]))
            ->assertRedirect(route('dashboard.produits.index'));

        $this->assertFalse($produit->fresh()->visible_restaurant);
    }

    public function test_la_liste_propose_la_bascule_du_bar_avec_le_module(): void
    {
        $produit = Produit::create($this->donnees());

        $html = $this->actingAs($this->admin)
            ->get(route('dashboard.produits.index'))
            ->assertOk()
            ->getContent();

        // L'URL est injectée en JSON : les « / » y sont échappés, on teste le nom
        // de la route plutôt que l'URL complète.
        $this->assertStringContainsString('toggle-bar', $html);
    }

    public function test_la_liste_masque_la_bascule_du_bar_sans_module(): void
    {
        $salon = $this->creerAdmin(['role' => 'admin'], ['type' => 'salon_coiffure']);
        $produit = Produit::create([
            'institut_id' => $salon->institut_id,
            'nom' => 'Shampoing',
            'prix_vente' => 3000,
            'stock' => 5,
            'seuil_alerte' => 1,
            'unite' => 'flacon',
        ]);

        $html = $this->actingAs($salon)
            ->get(route('dashboard.produits.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('toggle-bar', $html);
    }

    public function test_la_fiche_produit_masque_le_reglage_bar_sans_module(): void
    {
        $salon = $this->creerAdmin(['role' => 'admin'], ['type' => 'salon_coiffure']);
        $produit = Produit::create([
            'institut_id' => $salon->institut_id,
            'nom' => 'Shampoing',
            'prix_vente' => 3000,
            'stock' => 5,
            'seuil_alerte' => 1,
            'unite' => 'flacon',
        ]);

        $this->actingAs($salon)
            ->get(route('dashboard.produits.edit', $produit))
            ->assertOk()
            ->assertDontSee('Visible au bar');
    }

    public function test_la_bascule_du_bar_change_le_reglage(): void
    {
        $produit = Produit::create($this->donnees(['visible_restaurant' => true]));

        $this->actingAs($this->admin)
            ->postJson(route('dashboard.produits.toggle-bar', $produit))
            ->assertOk()
            ->assertJsonPath('visible_restaurant', false);

        $this->assertFalse($produit->fresh()->visible_restaurant);

        $this->actingAs($this->admin)
            ->postJson(route('dashboard.produits.toggle-bar', $produit))
            ->assertOk()
            ->assertJsonPath('visible_restaurant', true);

        $this->assertTrue($produit->fresh()->visible_restaurant);
    }

    public function test_la_bascule_du_bar_est_refusee_sans_module(): void
    {
        $salon = $this->creerAdmin(['role' => 'admin'], ['type' => 'salon_coiffure']);
        $produit = Produit::create([
            'institut_id' => $salon->institut_id,
            'nom' => 'Shampoing',
            'prix_vente' => 3000,
            'stock' => 5,
            'seuil_alerte' => 1,
            'unite' => 'flacon',
            'visible_restaurant' => true,
        ]);

        $this->actingAs($salon)
            ->postJson(route('dashboard.produits.toggle-bar', $produit))
            ->assertForbidden();

        $this->assertTrue($produit->fresh()->visible_restaurant);
    }
}
