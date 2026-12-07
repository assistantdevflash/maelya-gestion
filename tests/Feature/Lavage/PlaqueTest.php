<?php

namespace Tests\Feature\Lavage;

use App\Models\CategoriePrestation;
use App\Models\EtablissementType;
use App\Models\LavageVehicule;
use App\Models\Prestation;
use App\Models\User;
use App\Support\PlaqueCiv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Immatriculations ivoiriennes : masque de saisie, stockage normalisé et
 * affichage lisible.
 */
class PlaqueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');
    }

    public static function plaques(): array
    {
        return [
            'nouveau format' => ['AB 123 CD', 'AB-123-CD'],
            'nouveau format minuscule' => ['ab-123-cd', 'AB-123-CD'],
            'nouveau format + zone' => ['AB123CD01', 'AB-123-CD-01'],
            'ancien format' => ['4550 EG 01', '4550-EG-01'],
            'gouvernementale' => ['D10700', 'D-10-700'],
            'diplomatique CMD' => ['135CMD01', '135-CMD-01'],
            'diplomatique CD' => ['413CD519', '413-CD-519'],
            'consulaire CC' => ['128CC29', '128-CC-29'],
            'coopération TT' => ['128TT29', '128-TT-29'],
            'étudiant TTE' => ['128TTE29', '128-TTE-29'],
            'institution' => ['BAD0000', 'BAD-0000'],
            'provisoire W' => ['W1234', 'W-1234'],
            'provisoire WW' => ['WW1234', 'WW-1234'],
            'temporaire IT' => ['123IT01', '123-IT-01'],
            'inconnue' => ['xyz42', 'XYZ42'],
            'vide' => ['', ''],
        ];
    }

    #[DataProvider('plaques')]
    public function test_l_affichage_suit_les_formats_ivoiriens(string $saisie, string $attendu): void
    {
        $this->assertSame($attendu, PlaqueCiv::formater($saisie));
        $this->assertSame(
            preg_replace('/[^A-Z0-9]/', '', strtoupper($saisie)),
            PlaqueCiv::normaliser($saisie)
        );
    }

    private function adminLavage(): User
    {
        EtablissementType::updateOrCreate(
            ['code' => 'lavage_auto'],
            ['libelle' => 'Lavage auto', 'module_metier' => 'lavage_auto', 'actif' => true, 'position' => 11]
        );

        return $this->creerAdmin([], ['type' => 'lavage_auto']);
    }

    public function test_la_plaque_est_stockee_normalisee_et_affichee_formatee(): void
    {
        $user = $this->adminLavage();

        $vehicule = LavageVehicule::create([
            'institut_id' => $user->institut_id,
            'plaque' => 'ab-123-cd',
            'actif' => true,
        ]);

        $this->assertSame('AB123CD', $vehicule->fresh()->plaque);
        $this->assertSame('AB-123-CD', $vehicule->fresh()->plaque_formatee);
    }

    public function test_deux_saisies_equivalentes_ne_creent_qu_un_seul_vehicule(): void
    {
        $user = $this->adminLavage();

        $categorie = CategoriePrestation::create([
            'institut_id' => $user->institut_id,
            'nom' => 'Lavage auto',
            'ordre' => 0,
        ]);

        $formule = Prestation::create([
            'institut_id' => $user->institut_id,
            'categorie_id' => $categorie->id,
            'nom' => 'Lavage extérieur',
            'prix' => 1000,
            'actif' => true,
        ]);

        foreach (['AB 123 CD', 'ab-123-cd', 'AB123CD'] as $plaque) {
            $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
                'vehicule_plaque' => $plaque,
                'lignes' => [['prestation_id' => $formule->id, 'quantite' => 1]],
                'montant_paye' => 0,
            ])->assertRedirect();
        }

        $this->assertSame(1, LavageVehicule::count());
        $this->assertSame('AB-123-CD', LavageVehicule::firstOrFail()->plaque_formatee);
    }

    public function test_la_recherche_accepte_une_plaque_formatee(): void
    {
        $user = $this->adminLavage();

        LavageVehicule::create([
            'institut_id' => $user->institut_id,
            'plaque' => 'AB123CD',
            'actif' => true,
        ]);

        $this->actingAs($user)
            ->getJson(route('dashboard.lavage.vehicules.recherche', ['q' => 'AB-123']))
            ->assertOk()
            ->assertJsonPath('0.plaque', 'AB123CD')
            ->assertJsonPath('0.plaque_formatee', 'AB-123-CD');
    }

    public function test_les_champs_plaque_portent_le_masque_et_le_helper_js(): void
    {
        $user = $this->adminLavage();

        $html = $this->actingAs($user)
            ->get(route('dashboard.lavage.passages.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-plaque', $html);
        $this->assertStringContainsString('Ex : AB-123-CD', $html);

        $abonnements = $this->actingAs($user)
            ->get(route('dashboard.lavage.abonnements.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-plaque', $abonnements);
    }
}
