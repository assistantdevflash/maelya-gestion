<?php

namespace Tests\Feature\Pressing;

use App\Models\Avoir;
use App\Models\Client;
use App\Models\CodeReduction;
use App\Models\CodeReductionUtilisation;
use App\Models\EtablissementType;
use App\Models\PressingDepot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Codes de réduction et avoirs appliqués à un dépôt pressing.
 */
class PressingRemiseTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $institutId;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');

        EtablissementType::updateOrCreate(
            ['code' => 'pressing'],
            ['libelle' => 'Pressing / Laverie', 'module_metier' => 'pressing', 'actif' => true, 'position' => 12]
        );

        $this->admin = $this->creerAdmin([], ['type' => 'pressing']);
        $this->institutId = $this->admin->institut_id;
    }

    private function creerCode(array $attrs = []): CodeReduction
    {
        return CodeReduction::create(array_merge([
            'institut_id' => $this->institutId,
            'code' => 'PROMO10',
            'type' => 'pourcentage',
            'valeur' => 10,
            'actif' => true,
            'nb_utilisations' => 0,
        ], $attrs));
    }

    private function depot(array $surcharges = [])
    {
        return $this->actingAs($this->admin)->post(route('dashboard.pressing.depots.store'), array_merge([
            'client_nom' => 'Awa Traoré',
            'client_telephone' => '0701020304',
            'lignes' => [
                ['designation' => 'Chemise', 'quantite' => 2, 'prix_unitaire' => 1000],
                ['designation' => 'Pantalon', 'quantite' => 1, 'prix_unitaire' => 1000],
            ],
            'mode_paiement' => 'cash',
        ], $surcharges));
    }

    public function test_un_avoir_reduit_le_total_du_depot(): void
    {
        $code = $this->creerCode([
            'code' => 'AVOIR-TEST01',
            'type' => 'montant_fixe',
            'valeur' => 500,
        ]);

        $this->depot(['code_reduction' => 'AVOIR-TEST01'])->assertRedirect();

        $depot = PressingDepot::latest('created_at')->firstOrFail();

        $this->assertSame(3000, $depot->montant_brut);
        $this->assertSame(500, (int) $depot->remise);
        $this->assertSame(2500, (int) $depot->montant_total);
        $this->assertSame($code->id, $depot->code_reduction_id);

        // Compteur et historique
        $this->assertSame(1, (int) $code->fresh()->nb_utilisations);

        $utilisation = CodeReductionUtilisation::firstOrFail();
        $this->assertSame($depot->id, $utilisation->pressing_depot_id);
        $this->assertSame(500, (int) $utilisation->montant_remise);
    }

    public function test_un_code_en_pourcentage_calcule_la_remise(): void
    {
        $this->creerCode(['code' => 'DIX', 'type' => 'pourcentage', 'valeur' => 10]);

        $this->depot(['code_reduction' => 'dix'])->assertRedirect();

        $depot = PressingDepot::latest('created_at')->firstOrFail();

        $this->assertSame(300, (int) $depot->remise);
        $this->assertSame(2700, (int) $depot->montant_total);
    }

    public function test_un_code_inconnu_est_refuse_sans_creer_de_depot(): void
    {
        $this->depot(['code_reduction' => 'NEXISTEPAS'])
            ->assertSessionHasErrors('code_reduction');

        $this->assertSame(0, PressingDepot::count());
    }

    public function test_un_code_reserve_a_un_client_exige_ce_client(): void
    {
        $client = Client::create([
            'institut_id' => $this->institutId,
            'type_client' => 'personne_physique',
            'prenom' => 'Awa',
            'nom' => 'Traoré',
            'telephone' => '0701020304',
            'actif' => true,
            'points_fidelite' => 0,
        ]);

        $this->creerCode(['code' => 'PRIVE', 'type' => 'montant_fixe', 'valeur' => 1000, 'client_id' => $client->id]);

        // Dépôt anonyme : refusé
        $this->depot(['code_reduction' => 'PRIVE'])
            ->assertSessionHasErrors('code_reduction');

        // Dépôt du bon client : accepté
        $this->depot(['code_reduction' => 'PRIVE', 'client_id' => $client->id])
            ->assertSessionDoesntHaveErrors();

        $this->assertSame(1, PressingDepot::count());
    }

    public function test_un_avoir_lie_passe_en_utilise(): void
    {
        $code = $this->creerCode(['code' => 'AVOIR-XYZ', 'type' => 'montant_fixe', 'valeur' => 1000]);

        $avoir = Avoir::create([
            'institut_id' => $this->institutId,
            'code_reduction_id' => $code->id,
            'user_id' => $this->admin->id,
            'numero' => 'AV-2026-0001',
            'montant' => 1000,
            'motif' => 'Retour',
            'statut' => 'emis',
        ]);

        $this->depot(['code_reduction' => 'AVOIR-XYZ'])->assertRedirect();

        $this->assertSame('utilise', $avoir->fresh()->statut);
    }

    public function test_l_encaissement_ne_peut_pas_depasser_le_total_apres_remise(): void
    {
        $this->creerCode(['code' => 'GROS', 'type' => 'montant_fixe', 'valeur' => 1000]);

        // Total 3 000 → 2 000 après remise : 3 000 encaissés est refusé.
        $this->depot(['code_reduction' => 'GROS', 'montant_paye' => 3000])
            ->assertSessionHasErrors('montant_paye');

        $this->assertSame(0, PressingDepot::count());
    }

    public function test_l_encaissement_initial_est_rattache_a_l_utilisation_du_code(): void
    {
        $this->creerCode(['code' => 'PROMO5', 'type' => 'montant_fixe', 'valeur' => 500]);

        $this->depot(['code_reduction' => 'PROMO5', 'montant_paye' => 1000])->assertRedirect();

        $depot = PressingDepot::latest('created_at')->firstOrFail();
        $vente = $depot->ventes()->firstOrFail();

        $this->assertSame(1000, (int) $depot->montant_paye);
        $this->assertSame($vente->id, CodeReductionUtilisation::firstOrFail()->vente_id);
    }

    public function test_l_annulation_liberer_le_code_et_l_avoir(): void
    {
        $code = $this->creerCode(['code' => 'AVOIR-LIBRE', 'type' => 'montant_fixe', 'valeur' => 500]);

        $avoir = Avoir::create([
            'institut_id' => $this->institutId,
            'code_reduction_id' => $code->id,
            'user_id' => $this->admin->id,
            'numero' => 'AV-2026-0002',
            'montant' => 500,
            'motif' => 'Retour',
            'statut' => 'emis',
        ]);

        $this->depot(['code_reduction' => 'AVOIR-LIBRE'])->assertRedirect();
        $depot = PressingDepot::latest('created_at')->firstOrFail();

        $this->assertSame(1, (int) $code->fresh()->nb_utilisations);

        $this->actingAs($this->admin)
            ->post(route('dashboard.pressing.depots.annuler', $depot), ['motif' => 'Erreur de saisie'])
            ->assertRedirect();

        $this->assertSame(0, (int) $code->fresh()->nb_utilisations);
        $this->assertSame(0, CodeReductionUtilisation::count());
        $this->assertSame('emis', $avoir->fresh()->statut);
    }

    public function test_le_depot_sans_code_na_pas_de_remise(): void
    {
        $this->depot()->assertRedirect();

        $depot = PressingDepot::latest('created_at')->firstOrFail();

        $this->assertSame(0, (int) $depot->remise);
        $this->assertNull($depot->code_reduction_id);
        $this->assertSame(3000, (int) $depot->montant_total);
        $this->assertSame(0, CodeReductionUtilisation::count());
    }

    public function test_l_endpoint_de_verification_renvoie_la_remise(): void
    {
        $this->creerCode(['code' => 'VERIF10', 'type' => 'pourcentage', 'valeur' => 10, 'plafond_remise' => 400]);

        $this->actingAs($this->admin)
            ->postJson(route('dashboard.pressing.depots.code-reduction'), ['code' => 'verif10', 'total' => 5000])
            ->assertOk()
            ->assertJson([
                'code' => 'VERIF10',
                'remise' => 400,   // plafonnée
                'total' => 4600,
                'type' => 'pourcentage',
            ]);
    }

    public function test_l_endpoint_refuse_un_code_invalide_avec_un_message(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('dashboard.pressing.depots.code-reduction'), ['code' => 'INCONNU', 'total' => 5000])
            ->assertStatus(422)
            ->assertJsonStructure(['error']);
    }

    public function test_le_formulaire_propose_le_champ_code(): void
    {
        $this->actingAs($this->admin)
            ->get(route('dashboard.pressing.depots.create'))
            ->assertOk()
            ->assertSee('Code de réduction ou avoir')
            ->assertSee('name="code_reduction"', false);
    }

    public function test_le_total_affiche_tient_compte_de_la_remise_sur_la_fiche(): void
    {
        $this->creerCode(['code' => 'FICHE10', 'type' => 'montant_fixe', 'valeur' => 1000]);

        $this->depot(['code_reduction' => 'FICHE10'])->assertRedirect();

        $depot = PressingDepot::latest('created_at')->firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('dashboard.pressing.depots.show', $depot))
            ->assertOk()
            ->assertSee('FICHE10')
            ->assertSee('2 000 F');
    }
}
