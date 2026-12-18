<?php

namespace Tests\Feature\Dashboard;

use App\Models\CategoriePrestation;
use App\Models\EtablissementType;
use App\Models\Institut;
use App\Models\LavageAbonnement;
use App\Models\LavageVehicule;
use App\Models\Prestation;
use App\Models\RestaurantCommande;
use App\Models\RestaurantCommandeLigne;
use App\Models\SportCours;
use App\Models\SportMembre;
use App\Models\SportPassage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Optimisation AJAX — lot 3 (dernière partie) : sport (pointage + cours),
 * lavage (formules, véhicules, carnets), pressing (tarifs) et restaurant (menu).
 *
 * Chaque test frappe le chemin JSON : c'est lui qui re-rend les partiels
 * `_accueil`, `_index`, `_formules`, `_vehicules`, `_abonnements`, `_tarifs`,
 * `_menu`, rendus seuls.
 */
class OptimisationAjaxLot3ResteTest extends TestCase
{
    use RefreshDatabase;

    private const JSON = ['Accept' => 'application/json'];

    protected User $admin;

    protected Institut $institut;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['restaurant' => 'restaurant', 'salle_de_sport' => 'salle_de_sport', 'lavage_auto' => 'lavage_auto', 'pressing' => 'pressing'] as $code => $module) {
            EtablissementType::updateOrCreate(
                ['code' => $code],
                ['libelle' => ucfirst($code), 'module_metier' => $module, 'actif' => true, 'position' => 1]
            );
        }
        Cache::forget('etablissement_type_modules');
    }

    /** Un établissement du type demandé (les écrans sont sous leur module métier). */
    private function adminDe(string $type): User
    {
        $this->admin = $this->creerAdmin(['role' => 'admin'], ['type' => $type]);
        $this->institut = Institut::findOrFail($this->admin->institut_id);

        return $this->admin;
    }

    // ── Sport : accueil / pointage ────────────────────────────────────────────

    public function test_sport_pointage_d_une_entree_en_json_renvoie_le_comptoir(): void
    {
        $admin = $this->adminDe('salle_de_sport');

        // Membre créé par l'écran habituel (formulaire complet).
        $this->actingAs($admin)->post(route('dashboard.sport.membres.store'), [
            'prenom' => 'Awa',
            'telephone' => '0700112233',
        ]);

        $membre = SportMembre::latest('created_at')->firstOrFail();

        $reponse = $this->actingAs($admin)
            ->post(route('dashboard.sport.passages.store'), [
                'membre_id' => $membre->id,
                'montant' => 2000,
            ], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);

        $passage = SportPassage::latest('created_at')->firstOrFail();
        $this->assertSame('seance', $passage->type);
        $this->assertSame('nouvelle', $reponse->json('cible.etat'));
        $this->assertStringContainsString('Accueil / pointage', $reponse->json('html'));
        $this->assertStringContainsString('data-passage="'.$passage->id.'"', $reponse->json('html'));
    }

    // ── Sport : planning des cours ────────────────────────────────────────────

    public function test_sport_cours_creation_en_json_renvoie_le_planning(): void
    {
        $reponse = $this->actingAs($this->adminDe('salle_de_sport'))
            ->post(route('dashboard.sport.cours.store'), [
                'nom' => 'Crossfit',
                'jour_semaine' => now()->isoWeekday(),
                'heure_debut' => '18:00',
                'capacite' => 12,
            ], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);

        $cours = SportCours::where('nom', 'Crossfit')->firstOrFail();
        $this->assertStringContainsString('Cours collectifs', $reponse->json('html'));
        $this->assertStringContainsString('data-cours="'.$cours->id.'"', $reponse->json('html'));
        $this->assertSame('nouvelle', $reponse->json('cible.etat'));
    }

    // ── Lavage : formules ─────────────────────────────────────────────────────

    public function test_lavage_formule_creation_puis_suppression_en_json(): void
    {
        $reponse = $this->actingAs($this->adminDe('lavage_auto'))
            ->post(route('dashboard.lavage.formules.store'), [
                'nom' => 'Lavage express',
                'prix' => 3000,
            ], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);

        $formule = Prestation::where('nom', 'Lavage express')->firstOrFail();
        $this->assertStringContainsString('Formules de lavage', $reponse->json('html'));
        $this->assertStringContainsString('data-formule="'.$formule->id.'"', $reponse->json('html'));
        $this->assertSame('nouvelle', $reponse->json('cible.etat'));

        $this->actingAs($this->admin)
            ->delete(route('dashboard.lavage.formules.destroy', $formule), [], self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Formule supprimée.');

        $this->assertSoftDeleted('prestations', ['id' => $formule->id]);
    }

    // ── Lavage : véhicules ────────────────────────────────────────────────────

    public function test_lavage_vehicule_creation_puis_archivage_en_json(): void
    {
        $reponse = $this->actingAs($this->adminDe('lavage_auto'))
            ->post(route('dashboard.lavage.vehicules.store'), [
                'plaque' => 'AB 123 CD',
                'marque' => 'Toyota',
            ], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);

        $vehicule = LavageVehicule::withoutGlobalScopes()->where('marque', 'Toyota')->firstOrFail();
        $this->assertStringContainsString('Véhicules', $reponse->json('html'));
        $this->assertStringContainsString('data-vehicule="'.$vehicule->id.'"', $reponse->json('html'));

        $this->actingAs($this->admin)
            ->patch(route('dashboard.lavage.vehicules.toggle', $vehicule), [], self::JSON)
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertFalse((bool) $vehicule->fresh()->actif);
    }

    // ── Lavage : carnets ──────────────────────────────────────────────────────

    public function test_lavage_carnet_suppression_en_json_renvoie_la_liste(): void
    {
        $admin = $this->adminDe('lavage_auto');

        $this->actingAs($admin)->post(route('dashboard.lavage.abonnements.store'), [
            'vehicule_plaque' => 'CR 100 NT',
            'libelle' => 'Carnet 10 lavages',
            'nb_lavages' => 10,
            'prix_total' => 20000,
            'mode_paiement' => 'cash',
        ]);

        $carnet = LavageAbonnement::latest('created_at')->firstOrFail();

        $reponse = $this->actingAs($admin)
            ->delete(route('dashboard.lavage.abonnements.destroy', $carnet), [], self::JSON);

        $reponse->assertOk()->assertJsonPath('message', 'Carnet supprimé.');
        $this->assertSoftDeleted('lavage_abonnements', ['id' => $carnet->id]);
        $this->assertStringContainsString('data-carnets-zone', $this->actingAs($admin)->get(route('dashboard.lavage.abonnements.index'))->getContent());
    }

    // ── Pressing : tarifs ─────────────────────────────────────────────────────

    public function test_pressing_tarif_creation_en_json_renvoie_la_page(): void
    {
        $reponse = $this->actingAs($this->adminDe('pressing'))
            ->post(route('dashboard.pressing.tarifs.store'), [
                'nom' => 'Chemise',
                'prix' => 1000,
            ], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);

        $tarif = Prestation::where('nom', 'Chemise')->firstOrFail();
        $this->assertStringContainsString('Chemise', $reponse->json('html'));
        $this->assertStringContainsString('data-tarif="'.$tarif->id.'"', $reponse->json('html'));
        $this->assertSame('nouvelle', $reponse->json('cible.etat'));
    }

    public function test_pressing_categorie_tarif_creation_en_json(): void
    {
        $reponse = $this->actingAs($this->adminDe('pressing'))
            ->post(route('dashboard.pressing.categories-tarif.store'), ['nom' => 'Repassage'], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('Repassage', $reponse->json('html'));
        $this->assertStringContainsString('data-categorie-tarif="', $reponse->json('html'));
    }

    // ── Restaurant : menu ─────────────────────────────────────────────────────

    public function test_restaurant_menu_section_puis_plat_en_json(): void
    {
        $admin = $this->adminDe('restaurant');

        $section = $this->actingAs($admin)
            ->post(route('dashboard.restaurant.menu.sections.store'), ['nom' => 'Grillades'], self::JSON);

        $section->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('Grillades', $section->json('html'));
        $categorie = CategoriePrestation::where('nom', 'Grillades')->firstOrFail();
        $this->assertStringContainsString('data-section="'.$categorie->id.'"', $section->json('html'));

        $plat = $this->actingAs($admin)
            ->post(route('dashboard.restaurant.menu.plats.store'), [
                'nom' => 'Poulet braisé',
                'categorie_id' => $categorie->id,
                'prix' => 5000,
            ], self::JSON);

        $plat->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('Poulet braisé', $plat->json('html'));

        $prestation = Prestation::where('nom', 'Poulet braisé')->firstOrFail();
        $this->assertStringContainsString('data-plat="'.$prestation->id.'"', $plat->json('html'));

        // Un plat déjà commandé ne se supprime pas : refus métier en 422.
        RestaurantCommandeLigne::create([
            'commande_id' => RestaurantCommande::create([
                'institut_id' => $this->institut->id,
                'user_id' => $admin->id,
                'numero' => 'R-1',
                'type_service' => 'sur_place',
                'couverts' => 2,
                'statut' => 'en_cours',
                'statut_paiement' => 'impaye',
                'montant_total' => 5000,
                'montant_paye' => 0,
                'ouverte_le' => now(),
            ])->id,
            'prestation_id' => $prestation->id,
            'designation' => 'Poulet braisé',
            'quantite' => 1,
            'prix_unitaire' => 5000,
            'sous_total' => 5000,
            'statut' => 'en_preparation',
        ]);

        $this->actingAs($admin)
            ->delete(route('dashboard.restaurant.menu.plats.destroy', $prestation), [], self::JSON)
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        $this->assertDatabaseHas('prestations', ['id' => $prestation->id]);
    }
}
