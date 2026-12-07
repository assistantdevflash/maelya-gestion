<?php

namespace Tests\Feature\Lavage;

use App\Models\CategoriePrestation;
use App\Models\EtablissementType;
use App\Models\LavageCategorieVehicule;
use App\Models\LavagePassage;
use App\Models\LavageVehicule;
use App\Models\Prestation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Le prix d'une formule dépend de la catégorie de véhicule : grille par
 * formule, avec repli sur le prix de base.
 */
class LavageTarifCategorieTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');
    }

    private function adminLavage(): User
    {
        EtablissementType::updateOrCreate(
            ['code' => 'lavage_auto'],
            ['libelle' => 'Lavage auto', 'module_metier' => 'lavage_auto', 'actif' => true, 'position' => 11]
        );

        return $this->creerAdmin([], ['type' => 'lavage_auto']);
    }

    private function creerCategorie(User $user, string $nom = '4x4'): LavageCategorieVehicule
    {
        $this->actingAs($user)
            ->post(route('dashboard.lavage.categories-vehicules.store'), ['nom' => $nom])
            ->assertSessionHas('success');

        return LavageCategorieVehicule::where('nom', $nom)->firstOrFail();
    }

    private function creerFormule(User $user, array $prixCategories = [], int $prixBase = 1000): Prestation
    {
        $categoriePrestation = CategoriePrestation::firstOrCreate(
            ['institut_id' => $user->institut_id, 'nom' => 'Lavage auto'],
            ['ordre' => 0]
        );

        $this->actingAs($user)->post(route('dashboard.lavage.formules.store'), [
            'nom' => 'Lavage extérieur',
            'prix' => $prixBase,
            'prix_categories' => $prixCategories,
        ])->assertSessionHas('success');

        return Prestation::where('nom', 'Lavage extérieur')->firstOrFail();
    }

    public function test_le_prix_applique_est_celui_de_la_categorie_du_vehicule(): void
    {
        $user = $this->adminLavage();
        $categorie = $this->creerCategorie($user, '4x4');
        $formule = $this->creerFormule($user, [$categorie->id => 2500], 1000);

        $this->assertSame(2500, $formule->fresh('lavagePrix')->prixPourCategorie($categorie->id));
        $this->assertSame(1000, $formule->prixPourCategorie(null));

        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => 'AA 111 BB',
            'categorie_vehicule_id' => $categorie->id,
            'lignes' => [['prestation_id' => $formule->id, 'quantite' => 1]],
            'montant_paye' => 0,
        ])->assertRedirect();

        $passage = LavagePassage::latest('created_at')->firstOrFail();

        $this->assertSame(2500, $passage->montant_total);
        $this->assertSame(2500, $passage->lignes->first()->prix_unitaire);
        $this->assertSame($categorie->id, $passage->vehicule->categorie_vehicule_id);
    }

    public function test_sans_grille_la_formule_garde_son_prix_de_base(): void
    {
        $user = $this->adminLavage();
        $categorie = $this->creerCategorie($user, 'Tricycle');
        $formule = $this->creerFormule($user, [], 1500);

        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => 'CC 222 DD',
            'categorie_vehicule_id' => $categorie->id,
            'lignes' => [['prestation_id' => $formule->id, 'quantite' => 1]],
            'montant_paye' => 0,
        ])->assertRedirect();

        $this->assertSame(1500, LavagePassage::latest('created_at')->firstOrFail()->montant_total);
    }

    public function test_la_categorie_du_vehicule_existant_prime_sur_la_saisie(): void
    {
        $user = $this->adminLavage();
        $petit = $this->creerCategorie($user, 'Petit véhicule');
        $gros = $this->creerCategorie($user, '4x4');
        $formule = $this->creerFormule($user, [$petit->id => 800, $gros->id => 2000], 1000);

        // Véhicule connu en « Petit véhicule »
        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => 'EE 333 FF',
            'categorie_vehicule_id' => $petit->id,
            'lignes' => [['prestation_id' => $formule->id, 'quantite' => 1]],
            'montant_paye' => 0,
        ])->assertRedirect();

        // Deuxième passage : on tente de forcer 4x4 sur le même véhicule
        $vehicule = LavageVehicule::where('plaque', 'EE333FF')->firstOrFail();

        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_id' => $vehicule->id,
            'categorie_vehicule_id' => $gros->id,
            'lignes' => [['prestation_id' => $formule->id, 'quantite' => 1]],
            'montant_paye' => 0,
        ])->assertRedirect();

        $dernier = LavagePassage::latest('created_at')->firstOrFail();

        // La fiche véhicule fait foi : on reste sur le tarif petit véhicule.
        $this->assertSame(800, $dernier->montant_total);
    }

    public function test_un_employe_ne_peut_pas_forcer_le_prix(): void
    {
        $admin = $this->adminLavage();
        $categorie = $this->creerCategorie($admin, '4x4');
        $formule = $this->creerFormule($admin, [$categorie->id => 2500], 1000);

        $employe = User::factory()->create([
            'role' => 'employe',
            'actif' => true,
            'institut_id' => $admin->institut_id,
        ]);

        $this->actingAs($employe)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => 'GG 444 HH',
            'categorie_vehicule_id' => $categorie->id,
            'lignes' => [['prestation_id' => $formule->id, 'quantite' => 1, 'prix_unitaire' => 1]],
            'montant_paye' => 0,
        ])->assertRedirect();

        $this->assertSame(2500, LavagePassage::latest('created_at')->firstOrFail()->montant_total);
    }

    public function test_un_admin_peut_ajuster_le_prix_au_comptoir(): void
    {
        $user = $this->adminLavage();
        $categorie = $this->creerCategorie($user, '4x4');
        $formule = $this->creerFormule($user, [$categorie->id => 2500], 1000);

        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => 'II 555 JJ',
            'categorie_vehicule_id' => $categorie->id,
            'lignes' => [['prestation_id' => $formule->id, 'quantite' => 1, 'prix_unitaire' => 1800]],
            'montant_paye' => 0,
        ])->assertRedirect();

        $this->assertSame(1800, LavagePassage::latest('created_at')->firstOrFail()->montant_total);
    }

    public function test_une_categorie_utilisee_par_un_vehicule_ne_peut_pas_etre_supprimee(): void
    {
        $user = $this->adminLavage();
        $categorie = $this->creerCategorie($user, 'Utilitaire');
        $formule = $this->creerFormule($user);

        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => 'KK 666 LL',
            'categorie_vehicule_id' => $categorie->id,
            'lignes' => [['prestation_id' => $formule->id, 'quantite' => 1]],
            'montant_paye' => 0,
        ])->assertRedirect();

        $this->actingAs($user)
            ->delete(route('dashboard.lavage.categories-vehicules.destroy', $categorie))
            ->assertSessionHas('error');

        $this->assertNotSoftDeleted('lavage_categories_vehicules', ['id' => $categorie->id]);
    }

    public function test_une_categorie_peut_etre_renommee_desactivee_puis_supprimee(): void
    {
        $user = $this->adminLavage();
        $categorie = $this->creerCategorie($user, 'Obaka');
        $other = $this->creerCategorie($user, '4x4'); // garde au moins une catégorie active

        $this->actingAs($user)
            ->put(route('dashboard.lavage.categories-vehicules.update', $categorie), ['nom' => 'Obaka (taxi)'])
            ->assertSessionHas('success');

        $this->assertSame('Obaka (taxi)', $categorie->fresh()->nom);

        $this->actingAs($user)
            ->patch(route('dashboard.lavage.categories-vehicules.toggle', $categorie))
            ->assertSessionHas('success');

        $this->assertFalse($categorie->fresh()->actif);

        $this->actingAs($user)
            ->delete(route('dashboard.lavage.categories-vehicules.destroy', $categorie))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('lavage_categories_vehicules', ['id' => $categorie->id]);
    }

    public function test_les_anciennes_categories_sont_reprises_vers_la_nouvelle_liste(): void
    {
        $user = $this->adminLavage();
        $this->actingAs($user);

        $petit = LavageCategorieVehicule::create([
            'institut_id' => $user->institut_id,
            'nom' => 'Petit véhicule',
            'position' => 1,
            'actif' => true,
        ]);

        $utilitaire = LavageCategorieVehicule::create([
            'institut_id' => $user->institut_id,
            'nom' => 'Utilitaire',
            'position' => 4,
            'actif' => true,
        ]);

        $formule = $this->creerFormule($user, [$petit->id => 800]);

        LavageVehicule::create([
            'institut_id' => $user->institut_id,
            'plaque' => 'ZZ 111 AA',
            'categorie_vehicule_id' => $petit->id,
            'actif' => true,
        ]);

        /** @var object $migration */
        $migration = include database_path('migrations/2026_12_07_000002_renommer_categories_vehicules_defaut.php');
        $migration->up();

        // Renommages (véhicules et prix suivent l'identifiant, donc rien ne casse)
        $this->assertSame('Citadine', $petit->fresh()->nom);
        $this->assertSame('Fourgon', $utilitaire->fresh()->nom);
        $this->assertSame(800, $formule->fresh('lavagePrix')->prixPourCategorie($petit->id));

        // La liste de référence est complète
        $noms = LavageCategorieVehicule::orderBy('position')->pluck('nom')->all();

        foreach (LavageCategorieVehicule::DEFAUT as $categorie) {
            $this->assertContains($categorie['nom'], $noms);
        }

        $this->assertSame(count(LavageCategorieVehicule::DEFAUT), count($noms));
    }

    public function test_la_derniere_categorie_active_ne_peut_pas_etre_desactivee(): void
    {
        $user = $this->adminLavage();
        $categorie = $this->creerCategorie($user, 'Petit véhicule');

        $this->actingAs($user)
            ->patch(route('dashboard.lavage.categories-vehicules.toggle', $categorie))
            ->assertSessionHas('error');

        $this->assertTrue($categorie->fresh()->actif);
    }

    public function test_les_categories_standard_peuvent_etre_creees_en_un_clic(): void
    {
        $user = $this->adminLavage();

        $this->actingAs($user)
            ->post(route('dashboard.lavage.categories-vehicules.defaut'))
            ->assertSessionHas('success');

        $this->assertSame(
            count(LavageCategorieVehicule::DEFAUT),
            LavageCategorieVehicule::count()
        );

        // Idempotent
        $this->actingAs($user)
            ->post(route('dashboard.lavage.categories-vehicules.defaut'));

        $this->assertSame(count(LavageCategorieVehicule::DEFAUT), LavageCategorieVehicule::count());
    }

    public function test_la_page_formules_expose_la_grille_et_les_categories(): void
    {
        $user = $this->adminLavage();
        $categorie = $this->creerCategorie($user, '4x4');
        $formule = $this->creerFormule($user, [$categorie->id => 2500], 1000);

        $html = $this->actingAs($user)
            ->get(route('dashboard.lavage.formules'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Catégories de véhicule', $html);
        $this->assertStringContainsString('prix_categories['.$categorie->id.']', $html);
        $this->assertStringContainsString('1 tarif(s)', $html);
        $this->assertStringContainsString(route('dashboard.lavage.categories-vehicules.store'), $html);

        $this->assertSame(2500, $formule->fresh('lavagePrix')->prixPourCategorie($categorie->id));
    }
}
