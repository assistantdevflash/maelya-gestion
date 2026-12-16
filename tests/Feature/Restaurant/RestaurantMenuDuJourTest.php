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
 * Menu du jour (§3.13 de docs/MODULE-METIER-RESTAURANT.md).
 *
 * Un plat coché « menu du jour » apparaît en tête de la fiche de menu
 * publique, dans un bloc dédié ; le reste de la carte suit par section, sans
 * doublon.
 */
class RestaurantMenuDuJourTest extends TestCase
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

        $this->admin = $this->creerAdmin([], ['type' => 'restaurant', 'nom' => 'Chez Awa']);
        $this->institut = $this->admin->institut;

        $this->section = CategoriePrestation::create([
            'institut_id' => $this->institut->id,
            'nom' => 'Plats africains',
            'module_metier' => 'restaurant',
            'ordre' => 1,
        ]);
    }

    private function creerSection(string $nom, int $ordre = 2): CategoriePrestation
    {
        return CategoriePrestation::create([
            'institut_id' => $this->institut->id,
            'nom' => $nom,
            'module_metier' => 'restaurant',
            'ordre' => $ordre,
        ]);
    }

    private function creerPlat(string $nom, int $prix = 3000, array $attrs = [], ?CategoriePrestation $section = null): Prestation
    {
        return Prestation::create(array_merge([
            'institut_id' => $this->institut->id,
            'categorie_id' => ($section ?? $this->section)->id,
            'nom' => $nom,
            'prix' => $prix,
            'actif' => true,
        ], $attrs));
    }

    private function urlFiche(): string
    {
        return route('public.menu', $this->institut->slug);
    }

    // ── Dashboard : cocher / décocher ────────────────────────────────────────

    public function test_le_bouton_menu_du_jour_bascule_le_plat(): void
    {
        $plat = $this->creerPlat('Poulet braisé');

        $this->assertFalse($plat->fresh()->menu_du_jour);

        $this->actingAs($this->admin)
            ->patch(route('dashboard.restaurant.menu.plats.menu-du-jour', $plat))
            ->assertSessionHas('success');

        $this->assertTrue($plat->fresh()->menu_du_jour);

        $this->actingAs($this->admin)
            ->patch(route('dashboard.restaurant.menu.plats.menu-du-jour', $plat))
            ->assertSessionHas('success');

        $this->assertFalse($plat->fresh()->menu_du_jour);
    }

    public function test_la_bascule_menu_du_jour_repond_en_json_pour_l_ajax(): void
    {
        $plat = $this->creerPlat('Poulet braisé');

        $this->actingAs($this->admin)
            ->patchJson(route('dashboard.restaurant.menu.plats.menu-du-jour', $plat))
            ->assertOk()
            ->assertJson(['ok' => true, 'menu_du_jour' => true]);

        $this->assertTrue($plat->fresh()->menu_du_jour);

        $this->actingAs($this->admin)
            ->patchJson(route('dashboard.restaurant.menu.plats.menu-du-jour', $plat))
            ->assertOk()
            ->assertJson(['ok' => true, 'menu_du_jour' => false]);

        $this->assertFalse($plat->fresh()->menu_du_jour);
    }

    public function test_l_ecran_menu_affiche_l_etoile_menu_du_jour_sans_formulaire(): void
    {
        $plat = $this->creerPlat('Poulet braisé', 3000, ['menu_du_jour' => true]);
        $autre = $this->creerPlat('Sauce graine');

        $html = $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.menu'))
            ->assertOk()
            ->assertSee('platLigneMenu', false)
            ->assertSee('data-url-jour="'.route('dashboard.restaurant.menu.plats.menu-du-jour', $plat).'"', false)
            ->assertSee('basculerJour()', false)
            ->getContent();

        // Un badge par plat (Alpine l'affiche selon l'état « jour »).
        $this->assertSame(2, substr_count($html, '★ Menu du jour'));
        $this->assertStringContainsString('data-jour="1"', $html);
        $this->assertStringContainsString('data-jour="0"', $html);

        // Plus de formulaire de bascule : l'action passe par AJAX.
        $this->assertStringNotContainsString(
            '<form method="POST" action="'.route('dashboard.restaurant.menu.plats.menu-du-jour', $autre).'"',
            $html
        );
    }

    public function test_la_bascule_actif_repond_en_json_et_passe_par_l_ajax(): void
    {
        $plat = $this->creerPlat('Poulet braisé');

        $this->assertTrue($plat->fresh()->actif);

        $this->actingAs($this->admin)
            ->patchJson(route('dashboard.restaurant.menu.plats.toggle', $plat))
            ->assertOk()
            ->assertJson(['ok' => true, 'actif' => false, 'message' => 'Plat désactivé.']);

        $this->assertFalse($plat->fresh()->actif);

        $this->actingAs($this->admin)
            ->patchJson(route('dashboard.restaurant.menu.plats.toggle', $plat))
            ->assertOk()
            ->assertJson(['ok' => true, 'actif' => true, 'message' => 'Plat activé.']);

        $this->assertTrue($plat->fresh()->actif);

        $html = $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.menu'))
            ->assertOk()
            ->assertSee('data-url-actif="'.route('dashboard.restaurant.menu.plats.toggle', $plat).'"', false)
            ->assertSee('data-actif="1"', false)
            ->assertSee('basculerActif()', false)
            ->getContent();

        $this->assertStringNotContainsString(
            '<form method="POST" action="'.route('dashboard.restaurant.menu.plats.toggle', $plat).'"',
            $html
        );
    }

    public function test_le_plat_cree_ou_modifie_enregistre_le_menu_du_jour(): void
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.menu.plats.store'), [
                'nom' => 'Plat du jour',
                'prix' => 2000,
                'categorie_id' => $this->section->id,
                'menu_du_jour' => '1',
            ])
            ->assertSessionHas('success');

        $plat = Prestation::where('nom', 'Plat du jour')->firstOrFail();
        $this->assertTrue($plat->menu_du_jour);

        $this->actingAs($this->admin)
            ->put(route('dashboard.restaurant.menu.plats.update', $plat), [
                'nom' => 'Plat du jour',
                'prix' => 2000,
                'categorie_id' => $this->section->id,
                'menu_du_jour' => '0',
            ])
            ->assertSessionHas('success');

        $this->assertFalse($plat->fresh()->menu_du_jour);
    }

    // ── Fiche de menu publique ───────────────────────────────────────────────

    public function test_les_plats_du_jour_passent_en_tete_et_ne_sont_pas_repetes_dans_leur_section(): void
    {
        $this->creerPlat('Poulet braisé', 3000, ['menu_du_jour' => true]);
        $this->creerPlat('Sauce graine', 2500);

        $europeens = $this->creerSection('Plats européens', 2);
        $this->creerPlat('Jambon braisé', 5000, ['menu_du_jour' => true], $europeens);
        $this->creerPlat('Currywurst', 4500, [], $europeens);

        $html = $this->get($this->urlFiche())->assertOk()->getContent();

        $this->assertStringContainsString('Menu du jour', $html);

        $blocJour = strpos($html, 'id="menu-du-jour"');
        $posPoulet = strpos($html, 'Poulet braisé');
        $posJambon = strpos($html, 'Jambon braisé');
        $posSauce = strpos($html, 'Sauce graine');

        $this->assertNotFalse($blocJour);
        $this->assertLessThan($posSauce, $blocJour, 'Le bloc Menu du jour précède les sections.');
        $this->assertLessThan($posSauce, $posPoulet, 'Le plat du jour est en tête.');
        $this->assertLessThan($posSauce, $posJambon, 'Le plat du jour d\'une autre section est aussi en tête.');

        // Pas de doublon : chaque plat du jour n'apparaît qu'une fois sur la fiche.
        $this->assertSame(1, substr_count($html, 'Poulet braisé'));
        $this->assertSame(1, substr_count($html, 'Jambon braisé'));

        // Le reste de la carte suit, par section.
        $this->assertStringContainsString('Sauce graine', $html);
        $this->assertStringContainsString('Currywurst', $html);
        $this->assertGreaterThan($posPoulet, $posSauce);
    }

    public function test_les_plats_du_jour_affichent_le_nom_de_leur_categorie_en_petit(): void
    {
        $this->creerPlat('Poulet braisé', 3000, ['menu_du_jour' => true]);
        $this->creerPlat('Sauce graine', 2500);

        $html = $this->get($this->urlFiche())->assertOk()->getContent();

        $debut = strpos($html, 'id="menu-du-jour"');
        $fin = strpos($html, 'id="section-', $debut);
        $bloc = substr($html, $debut, $fin - $debut);

        // Le nom de la catégorie figure dans le bloc du jour, sous le nom du plat.
        $this->assertStringContainsString('Poulet braisé', $bloc);
        $this->assertStringContainsString('Plats africains', $bloc);
        $this->assertGreaterThan(strpos($bloc, 'Poulet braisé'), strpos($bloc, 'Plats africains'));
        $this->assertStringContainsString(
            'text-[10px] font-medium uppercase tracking-wider text-amber-600/80',
            $bloc
        );

        // Hors menu du jour, la section porte déjà le titre : pas de rappel en ligne.
        $this->assertSame(1, substr_count($html, 'text-[10px] font-medium uppercase tracking-wider text-amber-600/80'));
    }

    public function test_une_section_videe_par_le_menu_du_jour_est_masquee(): void
    {
        $this->creerPlat('Poulet braisé', 3000, ['menu_du_jour' => true]);
        $desserts = $this->creerSection('Desserts', 3);
        $this->creerPlat('Glace coco', 1500, ['menu_du_jour' => true], $desserts);

        $html = $this->get($this->urlFiche())->assertOk()->getContent();

        $this->assertStringContainsString('Glace coco', $html);
        $this->assertStringNotContainsString('id="section-'.$desserts->id.'"', $html);
    }

    public function test_un_plat_du_jour_desactive_n_apparait_pas_sur_la_fiche(): void
    {
        $this->creerPlat('Poulet braisé', 3000, ['menu_du_jour' => true, 'actif' => false]);
        $this->creerPlat('Sauce graine', 2500);

        $html = $this->get($this->urlFiche())->assertOk()->getContent();

        $this->assertStringNotContainsString('Poulet braisé', $html);
        $this->assertStringNotContainsString('id="menu-du-jour"', $html);
    }

    public function test_sans_plat_du_jour_la_fiche_reste_inchangee(): void
    {
        $this->creerPlat('Poulet braisé', 3000);
        $this->creerPlat('Sauce graine', 2500);

        $this->get($this->urlFiche())
            ->assertOk()
            ->assertDontSee('Menu du jour')
            ->assertDontSee('id="menu-du-jour"', false)
            ->assertSee('Plats africains');
    }

    public function test_une_fiche_entierement_au_menu_du_jour_reste_affichee(): void
    {
        $this->creerPlat('Poulet braisé', 3000, ['menu_du_jour' => true]);

        $this->get($this->urlFiche())
            ->assertOk()
            ->assertSee('Menu du jour')
            ->assertSee('Poulet braisé')
            ->assertDontSee('La carte est en cours de préparation.');
    }
}
