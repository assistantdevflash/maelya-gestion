<?php

namespace Tests\Feature\Restaurant;

use App\Models\CategoriePrestation;
use App\Models\EtablissementType;
use App\Models\Institut;
use App\Models\Prestation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Fiche de menu publique et QR code (§3.12 de docs/MODULE-METIER-RESTAURANT.md).
 *
 * La carte d'un restaurant s'ouvre sur le téléphone d'un client via
 * `/menu/{slug}` (QR code de l'écran Menu et de la fiche établissement) :
 * sections et plats actifs, sans compte ni boutique en ligne.
 */
class FicheMenuPubliqueTest extends TestCase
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

        $this->admin = $this->creerAdmin([], ['type' => 'restaurant', 'nom' => 'Chez Awa']);
        $this->institut = $this->admin->institut;
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function creerSection(string $nom, array $attrs = []): CategoriePrestation
    {
        return CategoriePrestation::create(array_merge([
            'institut_id' => $this->institut->id,
            'nom' => $nom,
            'module_metier' => 'restaurant',
            'ordre' => 1,
        ], $attrs));
    }

    private function creerPlat(CategoriePrestation $section, string $nom, int $prix, array $attrs = []): Prestation
    {
        return Prestation::create(array_merge([
            'institut_id' => $this->institut->id,
            'categorie_id' => $section->id,
            'nom' => $nom,
            'prix' => $prix,
            'actif' => true,
        ], $attrs));
    }

    private function urlFiche(?Institut $institut = null): string
    {
        return route('public.menu', ($institut ?? $this->institut)->slug);
    }

    // ── Page publique ────────────────────────────────────────────────────────

    public function test_la_fiche_publique_affiche_les_sections_les_plats_et_les_prix(): void
    {
        $section = $this->creerSection('Plats');
        $this->creerPlat($section, 'Poulet braisé', 3000, ['description' => 'Poulet grillé, attiéké']);
        $this->creerPlat($section, 'Sauce graine', 2500);

        $this->get($this->urlFiche())
            ->assertOk()
            ->assertSee('Chez Awa')
            ->assertSee('Plats')
            ->assertSee('Poulet braisé')
            ->assertSee('Poulet grillé, attiéké')
            ->assertSee('3 000')
            ->assertSee('Sauce graine')
            ->assertSee('2 500');
    }

    public function test_un_plat_desactive_et_une_section_vide_sont_masques(): void
    {
        $section = $this->creerSection('Plats');
        $this->creerPlat($section, 'Poulet braisé', 3000);
        $this->creerPlat($section, 'Plat Retiré', 4000, ['actif' => false]);

        $this->creerSection('Desserts', ['ordre' => 2]);

        $this->get($this->urlFiche())
            ->assertOk()
            ->assertSee('Poulet braisé')
            ->assertDontSee('Plat Retiré')
            ->assertDontSee('4 000')
            ->assertDontSee('Desserts');
    }

    public function test_la_fiche_publique_respecte_l_ordre_des_sections_et_le_cadrage_du_module(): void
    {
        $plats = $this->creerSection('Plats', ['ordre' => 2]);
        $entrees = $this->creerSection('Entrées', ['ordre' => 1]);
        // Section d'un autre module : elle ne doit jamais apparaître sur la carte.
        $pressing = $this->creerSection('Pressing', ['module_metier' => 'pressing', 'ordre' => 0]);

        $this->creerPlat($entrees, 'Salade', 1500);
        $this->creerPlat($plats, 'Poulet braisé', 3000);
        $this->creerPlat($pressing, 'Nettoyage costume', 5000);

        $html = $this->get($this->urlFiche())->assertOk()->getContent();

        $this->assertStringContainsString('Salade', $html);
        $this->assertStringContainsString('Poulet braisé', $html);
        $this->assertStringNotContainsString('Nettoyage costume', $html);
        $this->assertStringNotContainsString('Pressing', $html);
        $this->assertLessThan(
            strpos($html, 'Poulet braisé'),
            strpos($html, 'Salade'),
            'La section Entrées (ordre 1) doit précéder Plats (ordre 2).'
        );
    }

    public function test_une_carte_non_cadree_publie_tout_le_catalogue(): void
    {
        $section = $this->creerSection('Grillades', ['module_metier' => null]);
        $this->creerPlat($section, 'Brochettes', 2000);

        $this->get($this->urlFiche())
            ->assertOk()
            ->assertSee('Grillades')
            ->assertSee('Brochettes');
    }

    public function test_une_carte_vide_affiche_un_message_sans_erreur(): void
    {
        $this->get($this->urlFiche())
            ->assertOk()
            ->assertSee('La carte est en cours de préparation.');
    }

    public function test_la_fiche_publique_est_introuvable_hors_module_restaurant(): void
    {
        EtablissementType::updateOrCreate(
            ['code' => 'salon_coiffure'],
            ['libelle' => 'Salon', 'module_metier' => null, 'actif' => true, 'position' => 1]
        );

        $adminSalon = $this->creerAdmin([], ['type' => 'salon_coiffure']);

        $this->get($this->urlFiche($adminSalon->institut))->assertNotFound();
        $this->get(route('public.menu', 'slug-inconnu'))->assertNotFound();

        $this->institut->update(['actif' => false]);
        $this->get($this->urlFiche())->assertNotFound();
    }

    public function test_la_fiche_publique_ignore_le_multi_etablissement_d_un_gestionnaire_connecte(): void
    {
        $section = $this->creerSection('Plats');
        $this->creerPlat($section, 'Poulet braisé', 3000);

        // Un autre établissement choisi en session ne doit pas vider la carte publique.
        session(['current_institut_id' => $this->creerInstitut(['nom' => 'Autre'])->id]);

        $this->actingAs($this->admin)
            ->get($this->urlFiche())
            ->assertOk()
            ->assertSee('Poulet braisé');
    }

    // ── Bouton « Commander en ligne » ────────────────────────────────────────

    public function test_le_bouton_commander_en_ligne_apparait_si_la_boutique_est_ouverte_et_un_plat_publie(): void
    {
        $this->institut->update([
            'boutique_active' => true,
            'boutique_option_active' => true,
            'boutique_option_expire_le' => now()->addMonth()->toDateString(),
        ]);

        $section = $this->creerSection('Plats');
        $this->creerPlat($section, 'Poulet braisé', 3000, ['visible_boutique' => true]);

        $this->get($this->urlFiche())
            ->assertOk()
            ->assertSee('Commander en ligne')
            ->assertSee(route('shop.index', $this->institut->slug));
    }

    public function test_le_bouton_commander_en_ligne_est_absent_sans_plat_publie_ou_sans_boutique(): void
    {
        $this->institut->update([
            'boutique_active' => true,
            'boutique_option_active' => true,
            'boutique_option_expire_le' => now()->addMonth()->toDateString(),
        ]);

        $section = $this->creerSection('Plats');
        $this->creerPlat($section, 'Poulet braisé', 3000, ['visible_boutique' => false]);

        $this->get($this->urlFiche())
            ->assertOk()
            ->assertSee('Poulet braisé')
            ->assertDontSee('Commander en ligne');

        // Boutique fermée : un plat publié ne suffit pas.
        $this->creerPlat($section, 'Attiéké poisson', 3500, ['visible_boutique' => true]);
        $this->institut->update(['boutique_active' => false]);

        $this->get($this->urlFiche())
            ->assertOk()
            ->assertDontSee('Commander en ligne');
    }

    public function test_le_bouton_commander_en_ligne_exige_l_option_boutique_active(): void
    {
        $section = $this->creerSection('Plats');
        $this->creerPlat($section, 'Poulet braisé', 3000, ['visible_boutique' => true]);

        // Compte en essai : la boutique répond, mais l'option n'est pas souscrite.
        $this->institut->update([
            'boutique_active' => true,
            'boutique_option_active' => false,
            'boutique_option_expire_le' => null,
        ]);

        $this->get($this->urlFiche())
            ->assertOk()
            ->assertSee('Poulet braisé')
            ->assertDontSee('Commander en ligne');

        // Option expirée : le bouton reste masqué.
        $this->institut->update([
            'boutique_option_active' => true,
            'boutique_option_expire_le' => now()->subDay()->toDateString(),
        ]);

        $this->get($this->urlFiche())
            ->assertOk()
            ->assertDontSee('Commander en ligne');

        // Option active et non expirée : le bouton apparaît.
        $this->institut->update([
            'boutique_option_expire_le' => now()->addMonth()->toDateString(),
        ]);

        $this->get($this->urlFiche())
            ->assertOk()
            ->assertSee('Commander en ligne');
    }

    // ── QR code dans le dashboard ────────────────────────────────────────────

    public function test_l_ecran_menu_affiche_le_lien_et_le_qr_code_de_la_fiche(): void
    {
        $section = $this->creerSection('Plats');
        $this->creerPlat($section, 'Poulet braisé', 3000);

        $menuUrl = $this->urlFiche();

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.menu'))
            ->assertOk()
            ->assertSee('data-fiche-menu', false)
            ->assertSee('Fiche de menu')
            ->assertSee($menuUrl)
            ->assertSee('api.qrserver.com', false)
            ->assertSee('data='.urlencode($menuUrl), false)
            ->assertSee('Copier le lien');
    }

    public function test_la_fiche_etablissement_affiche_le_qr_code_de_la_fiche_de_menu_pour_un_restaurant(): void
    {
        $menuUrl = $this->urlFiche();

        $this->actingAs($this->admin)
            ->get(route('dashboard.mes-instituts.show', $this->institut))
            ->assertOk()
            ->assertSee('Fiche de menu')
            ->assertSee($menuUrl)
            ->assertSee('data='.urlencode($menuUrl), false);
    }

    public function test_l_ecran_menu_propose_le_telechargement_du_qr_en_png(): void
    {
        $section = $this->creerSection('Plats');
        $this->creerPlat($section, 'Poulet braisé', 3000);

        $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?'.http_build_query([
            'size' => '600x600',
            'data' => $this->urlFiche(),
            'bgcolor' => 'ffffff',
            'color' => '1a1a1a',
            'margin' => 20,
        ]);

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.menu'))
            ->assertOk()
            ->assertSee('Télécharger')
            ->assertSee('href="'.e($qrUrl).'"', false)
            ->assertSee('download="qr-menu-chez-awa.png"', false)
            ->assertSee('maelyaTelechargerQr', false);
    }

    public function test_la_fiche_etablissement_propose_le_telechargement_du_qr_en_png(): void
    {
        $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?'.http_build_query([
            'size' => '600x600',
            'data' => $this->urlFiche(),
            'bgcolor' => 'ffffff',
            'color' => '1a1a1a',
            'margin' => 20,
        ]);

        $this->actingAs($this->admin)
            ->get(route('dashboard.mes-instituts.show', $this->institut))
            ->assertOk()
            ->assertSee('Télécharger PNG')
            ->assertSee('href="'.e($qrUrl).'"', false)
            ->assertSee('download="qr-menu-chez-awa.png"', false)
            ->assertSee('maelyaTelechargerQr', false);
    }

    public function test_la_fiche_etablissement_n_affiche_pas_de_qr_de_menu_hors_restaurant(): void
    {
        EtablissementType::updateOrCreate(
            ['code' => 'salon_coiffure'],
            ['libelle' => 'Salon', 'module_metier' => null, 'actif' => true, 'position' => 1]
        );

        $adminSalon = $this->creerAdmin([], ['type' => 'salon_coiffure']);

        $this->actingAs($adminSalon)
            ->get(route('dashboard.mes-instituts.show', $adminSalon->institut))
            ->assertOk()
            ->assertDontSee('Fiche de menu')
            ->assertDontSee(route('public.menu', $adminSalon->institut->slug));
    }
}
