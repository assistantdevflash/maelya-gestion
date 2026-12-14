<?php

namespace Tests\Feature\Restaurant;

use App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController;
use App\Models\CategoriePrestation;
use App\Models\EtablissementType;
use App\Models\Prestation;
use App\Models\RestaurantCommande;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Cadrage de la carte (sections marquées pour le module) et poste de prise de
 * commande (grille de tuiles à la place de la liste déroulante).
 */
class RestaurantSelecteurTest extends TestCase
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

    private function section(string $nom, ?string $module = null): CategoriePrestation
    {
        return CategoriePrestation::create([
            'institut_id' => $this->admin->institut_id,
            'nom' => $nom,
            'module_metier' => $module,
            'ordre' => 0,
        ]);
    }

    private function plat(CategoriePrestation $section, string $nom, int $prix = 3000): Prestation
    {
        return Prestation::create([
            'institut_id' => $this->admin->institut_id,
            'categorie_id' => $section->id,
            'nom' => $nom,
            'prix' => $prix,
            'actif' => true,
        ]);
    }

    private function htmlCreate(): string
    {
        return $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.create'))
            ->assertOk()
            ->getContent();
    }

    public function test_seules_les_sections_de_la_carte_sont_proposees(): void
    {
        $this->plat($this->section('Plats', RestaurantMenuController::MODULE), 'Poulet braisé');
        $this->plat($this->section('Salon'), 'Balayage');

        $html = $this->htmlCreate();

        $this->assertStringContainsString('Poulet brais', $html);
        $this->assertStringNotContainsString('Balayage', $html);
    }

    public function test_sans_section_marquee_tout_le_catalogue_reste_propose(): void
    {
        // Compatibilité : un établissement qui n'a rien rattaché garde son
        // comportement d'avant la mise à jour.
        $this->plat($this->section('Plats'), 'Poulet braisé');
        $this->plat($this->section('Salon'), 'Balayage');

        $html = $this->htmlCreate();

        $this->assertStringContainsString('Poulet brais', $html);
        $this->assertStringContainsString('Balayage', $html);
    }

    public function test_creer_une_section_la_rattache_a_la_carte(): void
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.menu.sections.store'), ['nom' => 'Grillades'])
            ->assertSessionHas('success');

        $section = CategoriePrestation::where('nom', 'Grillades')->firstOrFail();

        $this->assertSame(RestaurantMenuController::MODULE, $section->module_metier);
    }

    public function test_rattacher_une_section_existante_la_fait_entrer_dans_la_carte(): void
    {
        $plats = $this->section('Plats', RestaurantMenuController::MODULE);
        $this->plat($plats, 'Poulet braisé');

        $salon = $this->section('Salon');
        $this->plat($salon, 'Balayage');

        // Avant : la carte est cadrée, Balayage n'est pas proposé.
        $this->assertStringNotContainsString('Balayage', $this->htmlCreate());

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.menu.sections.rattacher'), ['categorie_id' => $salon->id])
            ->assertSessionHas('success');

        $this->assertSame(RestaurantMenuController::MODULE, $salon->fresh()->module_metier);
    }

    public function test_detacher_une_section_la_retire_de_la_carte(): void
    {
        $plats = $this->section('Plats', RestaurantMenuController::MODULE);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.menu.sections.detacher', $plats))
            ->assertSessionHas('success');

        $this->assertNull($plats->fresh()->module_metier);
        // La catégorie et ses plats sont conservés.
        $this->assertSame('Plats', $plats->fresh()->nom);
    }

    public function test_le_menu_ne_liste_que_les_sections_de_la_carte(): void
    {
        $this->section('Plats', RestaurantMenuController::MODULE);
        $this->section('Salon');

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.menu'))
            ->assertOk()
            // Le sélecteur de rattachement rappelle les sections hors carte.
            ->assertSee('Rattacher une section existante')
            ->assertSee('Salon');
    }

    public function test_la_grille_remplace_la_liste_deroulante_des_articles(): void
    {
        $this->plat($this->section('Plats', RestaurantMenuController::MODULE), 'Poulet braisé');

        $html = $this->htmlCreate();

        $this->assertStringContainsString('Rechercher un plat, une boisson…', $html);
        $this->assertStringContainsString('Bar', $html);
        $this->assertStringNotContainsString('— Choisir dans la carte ou au bar —', $html);
    }

    public function test_la_fiche_commande_propose_la_recherche_d_article(): void
    {
        $plat = $this->plat($this->section('Plats', RestaurantMenuController::MODULE), 'Poulet braisé');

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.store'), [
            'type_service' => 'emporter',
            'couverts' => 1,
            'lignes' => [['prestation_id' => $plat->id, 'quantite' => 1]],
        ])->assertRedirect();

        $commande = RestaurantCommande::firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.show', $commande))
            ->assertOk()
            ->assertSee('Rechercher un plat ou une boisson…')
            ->assertSee('Article sélectionné');
    }

    public function test_la_commande_s_enregistre_toujours_avec_les_memes_champs(): void
    {
        $plat = $this->plat($this->section('Plats', RestaurantMenuController::MODULE), 'Poulet braisé', 5000);

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.store'), [
            'type_service' => 'emporter',
            'couverts' => 2,
            'lignes' => [['prestation_id' => $plat->id, 'quantite' => 2, 'notes' => 'Bien cuit']],
        ])->assertRedirect();

        $commande = RestaurantCommande::firstOrFail();

        $this->assertSame(10000, (int) $commande->montant_total);
        $this->assertSame('Bien cuit', $commande->lignes()->first()->notes);
    }

    public function test_la_section_de_la_carte_affiche_un_bouton_retirer_lisible(): void
    {
        $this->section('Plats africains', RestaurantMenuController::MODULE);

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.menu'))
            ->assertOk()
            // Bouton libellé (et non un glyphe quasi invisible).
            ->assertSee('Retirer de la carte')
            ->assertSee('aria-label="Retirer « Plats africains » de la carte"', false)
            ->assertSee('Supprimer')
            ->assertDontSee('⤺');
    }

    public function test_les_formulaires_du_menu_sont_masques_derriere_des_modales(): void
    {
        $section = $this->section('Plats', RestaurantMenuController::MODULE);
        $this->plat($section, 'Poulet braisé');

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.menu'))
            ->assertOk()
            ->assertSee('Nouveau plat')
            ->assertSee('Ajouter une section')
            // Aucune modale ouverte au chargement : les champs ne sont pas affichés d'emblée.
            ->assertSee('modale: null', false)
            ->assertSee("modale === 'plat'", false)
            ->assertSee("modale === 'section'", false);
    }

    public function test_la_carte_vide_propose_de_creer_les_sections_standard(): void
    {
        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.menu'))
            ->assertOk()
            ->assertSee('Créer les sections standard')
            ->assertSee('Aucune section sur la carte');
    }

    public function test_une_erreur_de_validation_rouvre_la_modale_concernee(): void
    {
        $this->section('Plats', RestaurantMenuController::MODULE);

        $this->actingAs($this->admin)
            ->from(route('dashboard.restaurant.menu'))
            ->post(route('dashboard.restaurant.menu.sections.store'), ['nom' => '', '_formulaire' => 'section'])
            ->assertSessionHasErrors('nom');

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.menu'))
            ->assertOk()
            ->assertSee("modale: 'section'", false);
    }
}
