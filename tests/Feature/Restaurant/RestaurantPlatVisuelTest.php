<?php

namespace Tests\Feature\Restaurant;

use App\Models\CategoriePrestation;
use App\Models\EtablissementType;
use App\Models\Institut;
use App\Models\Prestation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Visuel et description d'un plat (carte en ligne, §3.11).
 *
 * Le visuel accepte un fichier téléversé ou une adresse `https://…`, comme
 * les produits ; la description saisie dans le menu s'affiche sur la carte de
 * la boutique publique.
 */
class RestaurantPlatVisuelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Institut $institut;

    private CategoriePrestation $section;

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
        ]);

        $this->institut = $this->admin->institut;

        $this->section = CategoriePrestation::create([
            'institut_id' => $this->institut->id,
            'nom' => 'Plats',
            'module_metier' => 'restaurant',
            'ordre' => 1,
        ]);
    }

    private function creerPlat(array $attrs = []): Prestation
    {
        return Prestation::create(array_merge([
            'institut_id' => $this->institut->id,
            'categorie_id' => $this->section->id,
            'nom' => 'Poulet braisé',
            'prix' => 4000,
            'actif' => true,
            'visible_boutique' => true,
        ], $attrs));
    }

    public function test_un_plat_accepte_une_description_et_une_photo_par_adresse(): void
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.menu.plats.store'), [
                'nom' => 'Attiéké poisson',
                'prix' => 3500,
                'categorie_id' => $this->section->id,
                'description' => 'Attiéké servi avec du poisson grillé et une sauce tomate relevée.',
                'photo_url' => 'https://images.exemple.com/attieke.jpg',
                'visible_boutique' => '1',
            ])
            ->assertSessionHas('success');

        $plat = Prestation::where('nom', 'Attiéké poisson')->firstOrFail();

        $this->assertSame('https://images.exemple.com/attieke.jpg', $plat->photo);
        $this->assertSame('https://images.exemple.com/attieke.jpg', $plat->photo_url);
        $this->assertStringContainsString('sauce tomate', $plat->description);

        // Le menu affiche la description et la vignette du plat.
        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.menu'))
            ->assertOk()
            ->assertSee('sauce tomate')
            ->assertSee('https://images.exemple.com/attieke.jpg');

        // La carte publique affiche la photo et la description.
        $this->get(route('shop.index', $this->institut->slug))
            ->assertOk()
            ->assertSee('Attiéké poisson')
            ->assertSee('https://images.exemple.com/attieke.jpg')
            ->assertSee('sauce tomate');
    }

    public function test_la_photo_du_plat_est_televersee_puis_remplacee_ou_retiree(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.menu.plats.store'), [
                'nom' => 'Poulet DG',
                'prix' => 5000,
                'categorie_id' => $this->section->id,
                'photo' => UploadedFile::fake()->image('poulet-dg.jpg', 600, 400),
            ])
            ->assertSessionHas('success');

        $plat = Prestation::where('nom', 'Poulet DG')->firstOrFail();
        $premiere = $plat->photo;

        $this->assertNotNull($premiere);
        $this->assertStringStartsWith('plats/', $premiere);
        Storage::disk('public')->assertExists($premiere);

        // Remplacement : le nouveau fichier arrive, l'ancien est effacé.
        $this->actingAs($this->admin)
            ->put(route('dashboard.restaurant.menu.plats.update', $plat), [
                'nom' => 'Poulet DG',
                'prix' => 5000,
                'categorie_id' => $this->section->id,
                'photo' => UploadedFile::fake()->image('poulet-dg-2.jpg', 600, 400),
            ])
            ->assertSessionHas('success');

        $plat->refresh();
        $seconde = $plat->photo;

        $this->assertNotSame($premiere, $seconde);
        Storage::disk('public')->assertMissing($premiere);
        Storage::disk('public')->assertExists($seconde);

        // Retrait explicite.
        $this->actingAs($this->admin)
            ->put(route('dashboard.restaurant.menu.plats.update', $plat), [
                'nom' => 'Poulet DG',
                'prix' => 5000,
                'categorie_id' => $this->section->id,
                'supprimer_photo' => '1',
            ])
            ->assertSessionHas('success');

        $this->assertNull($plat->fresh()->photo);
        Storage::disk('public')->assertMissing($seconde);
    }

    public function test_la_description_est_modifiable_sans_toucher_a_la_photo(): void
    {
        $plat = $this->creerPlat([
            'description' => 'Ancienne description',
            'photo' => 'https://images.exemple.com/poulet.jpg',
        ]);

        $this->actingAs($this->admin)
            ->put(route('dashboard.restaurant.menu.plats.update', $plat), [
                'nom' => $plat->nom,
                'prix' => $plat->prix,
                'categorie_id' => $this->section->id,
                'description' => 'Poulet mariné, grillé au feu de bois.',
            ])
            ->assertSessionHas('success');

        $plat->refresh();
        $this->assertSame('Poulet mariné, grillé au feu de bois.', $plat->description);
        $this->assertSame('https://images.exemple.com/poulet.jpg', $plat->photo);
    }

    public function test_une_adresse_de_photo_invalide_est_refusee(): void
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.menu.plats.store'), [
                'nom' => 'Poisson braisé',
                'prix' => 4000,
                'categorie_id' => $this->section->id,
                'photo_url' => 'javascript:alert(1)',
            ])
            ->assertSessionHasErrors('photo_url');

        $this->assertDatabaseMissing('prestations', ['nom' => 'Poisson braisé']);
    }

    public function test_un_plat_sans_photo_s_affiche_quand_meme_sur_la_carte(): void
    {
        $this->creerPlat(['nom' => 'Alloco', 'description' => 'Bananes plantains frites']);

        $this->get(route('shop.index', $this->institut->slug))
            ->assertOk()
            ->assertSee('Alloco')
            ->assertSee('Bananes plantains frites');
    }
}
