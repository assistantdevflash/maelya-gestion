<?php

namespace Tests\Feature\Lavage;

use App\Models\CategoriePrestation;
use App\Models\Client;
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
 * Fiches véhicules : consultation, correction, archivage, suppression.
 */
class LavageVehiculeTest extends TestCase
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

    private function vehicule(User $user, string $plaque = 'VH 100 AA', array $attrs = []): LavageVehicule
    {
        $this->actingAs($user);

        return LavageVehicule::create(array_merge([
            'institut_id' => $user->institut_id,
            'plaque' => $plaque,
            'marque' => 'Toyota',
            'modele' => 'Corolla',
            'couleur' => 'Gris',
            'actif' => true,
        ], $attrs));
    }

    private function formule(User $user): Prestation
    {
        $categorie = CategoriePrestation::firstOrCreate(
            ['institut_id' => $user->institut_id, 'nom' => 'Lavage auto'],
            ['ordre' => 0]
        );

        return Prestation::create([
            'institut_id' => $user->institut_id,
            'categorie_id' => $categorie->id,
            'nom' => 'Lavage extérieur',
            'prix' => 1000,
            'actif' => true,
        ]);
    }

    public function test_l_ecran_liste_les_vehicules_et_est_dans_le_menu(): void
    {
        $user = $this->adminLavage();
        $vehicule = $this->vehicule($user, 'AB 123 CD');

        $html = $this->actingAs($user)
            ->get(route('dashboard.lavage.vehicules.index'))
            ->assertOk()
            ->assertSee('Véhicules')
            ->assertSee('AB-123-CD')
            ->getContent();

        $this->assertStringContainsString('ouvrirEdition(', $html);
        $this->assertStringContainsString(route('dashboard.lavage.vehicules.toggle', $vehicule), $html);

        $routes = array_column(config('modules-metier.lavage_auto.menu', []), 'route');
        $this->assertContains('dashboard.lavage.vehicules.index', $routes);
    }

    public function test_une_fiche_peut_etre_creee_depuis_l_ecran(): void
    {
        $user = $this->adminLavage();

        $categorie = LavageCategorieVehicule::create([
            'institut_id' => $user->institut_id,
            'nom' => 'Berline',
            'position' => 1,
            'actif' => true,
        ]);

        $client = Client::create([
            'institut_id' => $user->institut_id,
            'type_client' => 'personne_physique',
            'prenom' => 'Koffi',
            'nom' => 'Yao',
            'telephone' => '0700000111',
            'actif' => true,
            'points_fidelite' => 0,
        ]);

        $this->actingAs($user)
            ->post(route('dashboard.lavage.vehicules.store'), [
                'plaque' => 'ab 321 cd',
                'categorie_vehicule_id' => $categorie->id,
                'client_id' => $client->id,
                'marque' => 'Toyota',
                'modele' => 'Camry',
                'couleur' => 'Blanc',
                'notes' => 'Client fidèle',
            ])
            ->assertSessionHas('success');

        $vehicule = LavageVehicule::firstOrFail();

        $this->assertSame('AB321CD', $vehicule->plaque);
        $this->assertSame('AB-321-CD', $vehicule->plaque_formatee);
        $this->assertSame($categorie->id, $vehicule->categorie_vehicule_id);
        $this->assertSame($client->id, $vehicule->client_id);
        $this->assertTrue($vehicule->actif);
    }

    public function test_une_plaque_existante_ne_peut_pas_etre_recreee(): void
    {
        $user = $this->adminLavage();
        $this->vehicule($user, 'AB 123 CD');

        $this->actingAs($user)
            ->post(route('dashboard.lavage.vehicules.store'), ['plaque' => 'ab-123-cd'])
            ->assertSessionHasErrors('plaque');

        $this->assertSame(1, LavageVehicule::count());
    }

    public function test_un_employe_peut_creer_une_fiche(): void
    {
        $admin = $this->adminLavage();

        $employe = User::factory()->create([
            'role' => 'employe',
            'actif' => true,
            'institut_id' => $admin->institut_id,
        ]);

        $this->actingAs($employe)
            ->post(route('dashboard.lavage.vehicules.store'), ['plaque' => 'EM 900 PL', 'marque' => 'Kia'])
            ->assertSessionHas('success');

        $this->assertSame(1, LavageVehicule::count());
    }

    public function test_l_ecran_expose_le_formulaire_de_creation(): void
    {
        $user = $this->adminLavage();

        $html = $this->actingAs($user)
            ->get(route('dashboard.lavage.vehicules.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Nouveau véhicule', $html);
        $this->assertStringContainsString('x-show="creation"', $html);
        $this->assertStringContainsString('ouvrirCreation()', $html);
        $this->assertStringContainsString(route('dashboard.lavage.vehicules.store'), $html);
        $this->assertStringContainsString('data-plaque', $html);
    }

    public function test_le_client_se_choisit_par_autocompletion(): void
    {
        $user = $this->adminLavage();

        $html = $this->actingAs($user)
            ->get(route('dashboard.lavage.vehicules.index'))
            ->assertOk()
            ->getContent();

        // Même ergonomie qu'au comptoir : recherche + liste de suggestions.
        $this->assertSame(
            2,
            substr_count($html, 'x-data="clientPicker('),
            'Création et modale doivent utiliser le sélecteur client.'
        );
        $this->assertStringContainsString(route('dashboard.lavage.clients.recherche'), $html);
        $this->assertStringContainsString('name="client_id"', $html);
        $this->assertStringNotContainsString('<select name="client_id"', $html);
    }

    public function test_le_client_choisi_est_bien_enregistre(): void
    {
        $user = $this->adminLavage();

        $client = Client::create([
            'institut_id' => $user->institut_id,
            'type_client' => 'personne_physique',
            'prenom' => 'Awa',
            'nom' => 'Traoré',
            'telephone' => '0709999999',
            'actif' => true,
            'points_fidelite' => 0,
        ]);

        $this->actingAs($user)
            ->post(route('dashboard.lavage.vehicules.store'), [
                'plaque' => 'AC 999 ZZ',
                'client_id' => $client->id,
            ])
            ->assertSessionHas('success');

        $this->assertSame($client->id, LavageVehicule::firstOrFail()->client_id);

        // La recherche renvoie de quoi alimenter la liste de suggestions.
        $this->actingAs($user)
            ->getJson(route('dashboard.lavage.clients.recherche', ['q' => 'Awa']))
            ->assertOk()
            ->assertJsonFragment(['nom' => 'Awa Traoré']);
    }

    public function test_une_fiche_peut_etre_corrigee(): void
    {
        $user = $this->adminLavage();
        $vehicule = $this->vehicule($user, 'AB 123 CD');

        $categorie = LavageCategorieVehicule::create([
            'institut_id' => $user->institut_id,
            'nom' => 'Citadine',
            'position' => 1,
            'actif' => true,
        ]);

        $client = Client::create([
            'institut_id' => $user->institut_id,
            'type_client' => 'personne_physique',
            'prenom' => 'Fatou',
            'nom' => 'Ida',
            'telephone' => '0701020399',
            'actif' => true,
            'points_fidelite' => 0,
        ]);

        $this->actingAs($user)
            ->put(route('dashboard.lavage.vehicules.update', $vehicule), [
                'plaque' => 'cd-456-ef',
                'categorie_vehicule_id' => $categorie->id,
                'marque' => 'Hyundai',
                'modele' => 'Grand i10',
                'couleur' => 'Rouge',
                'client_id' => $client->id,
                'notes' => 'Rayure aile droite',
            ])
            ->assertSessionHas('success');

        $vehicule->refresh();

        $this->assertSame('CD456EF', $vehicule->plaque);
        $this->assertSame('CD-456-EF', $vehicule->plaque_formatee);
        $this->assertSame($categorie->id, $vehicule->categorie_vehicule_id);
        $this->assertSame($client->id, $vehicule->client_id);
        $this->assertSame('Hyundai', $vehicule->marque);
        $this->assertSame('Rayure aile droite', $vehicule->notes);
    }

    public function test_une_plaque_deja_utilisee_est_refusee(): void
    {
        $user = $this->adminLavage();
        $premier = $this->vehicule($user, 'AB 123 CD');
        $second = $this->vehicule($user, 'EF 789 GH');

        $this->actingAs($user)
            ->put(route('dashboard.lavage.vehicules.update', $second), ['plaque' => 'ab 123 cd'])
            ->assertSessionHasErrors('plaque');

        $this->assertSame('EF789GH', $second->fresh()->plaque);
        $this->assertSame('AB123CD', $premier->fresh()->plaque);
    }

    public function test_un_vehicule_peut_etre_archive_puis_reactive(): void
    {
        $user = $this->adminLavage();
        $vehicule = $this->vehicule($user);

        $this->actingAs($user)
            ->patch(route('dashboard.lavage.vehicules.toggle', $vehicule))
            ->assertSessionHas('success');

        $this->assertFalse($vehicule->fresh()->actif);

        $this->actingAs($user)
            ->patch(route('dashboard.lavage.vehicules.toggle', $vehicule))
            ->assertSessionHas('success');

        $this->assertTrue($vehicule->fresh()->actif);
    }

    public function test_un_vehicule_sans_historique_peut_etre_supprime(): void
    {
        $user = $this->adminLavage();
        $vehicule = $this->vehicule($user, 'SU 000 PP');

        $this->actingAs($user)
            ->delete(route('dashboard.lavage.vehicules.destroy', $vehicule))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('lavage_vehicules', ['id' => $vehicule->id]);
    }

    public function test_un_vehicule_avec_lavage_est_archive_et_non_supprime(): void
    {
        $user = $this->adminLavage();
        $vehicule = $this->vehicule($user, 'LA 500 VE');
        $formule = $this->formule($user);

        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => 'LA 500 VE',
            'lignes' => [['prestation_id' => $formule->id, 'quantite' => 1]],
            'montant_paye' => 0,
        ])->assertRedirect();

        $this->assertSame(1, LavagePassage::count());

        $this->actingAs($user)
            ->delete(route('dashboard.lavage.vehicules.destroy', $vehicule))
            ->assertSessionHas('error');

        $this->assertNotSoftDeleted('lavage_vehicules', ['id' => $vehicule->id]);
    }

    public function test_un_employe_peut_corriger_mais_pas_supprimer(): void
    {
        $admin = $this->adminLavage();
        $vehicule = $this->vehicule($admin, 'EM 200 PL');

        $employe = User::factory()->create([
            'role' => 'employe',
            'actif' => true,
            'institut_id' => $admin->institut_id,
        ]);

        $this->actingAs($employe)
            ->put(route('dashboard.lavage.vehicules.update', $vehicule), [
                'plaque' => 'EM 200 PL',
                'marque' => 'Peugeot',
            ])
            ->assertSessionHas('success');

        $this->assertSame('Peugeot', $vehicule->fresh()->marque);

        $this->actingAs($employe)
            ->delete(route('dashboard.lavage.vehicules.destroy', $vehicule))
            ->assertForbidden();
    }
}
