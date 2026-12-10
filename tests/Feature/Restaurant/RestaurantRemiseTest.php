<?php

namespace Tests\Feature\Restaurant;

use App\Models\Avoir;
use App\Models\CategoriePrestation;
use App\Models\Client;
use App\Models\CodeReduction;
use App\Models\CodeReductionUtilisation;
use App\Models\EtablissementType;
use App\Models\Prestation;
use App\Models\RestaurantCommande;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Code de réduction (ou avoir client) appliqué à une commande de restaurant.
 *
 * Même règle que la caisse et le pressing : le code est vérifié côté serveur,
 * consommé une fois, tracé dans l'historique et libéré si la commande est
 * annulée.
 */
class RestaurantRemiseTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $institutId;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');

        EtablissementType::updateOrCreate(
            ['code' => 'restaurant'],
            ['libelle' => 'Restaurant', 'module_metier' => 'restaurant', 'actif' => true, 'position' => 30]
        );

        $this->admin = $this->creerAdmin([], ['type' => 'restaurant']);
        $this->institutId = $this->admin->institut_id;
    }

    private function plat(string $nom = 'Poulet braisé', int $prix = 3000): Prestation
    {
        $section = CategoriePrestation::firstOrCreate(
            ['institut_id' => $this->institutId, 'nom' => 'Plats'],
            ['ordre' => 0]
        );

        return Prestation::create([
            'institut_id' => $this->institutId,
            'categorie_id' => $section->id,
            'nom' => $nom,
            'prix' => $prix,
            'actif' => true,
        ]);
    }

    private function table(string $nom = 'T1'): RestaurantTable
    {
        return RestaurantTable::firstOrCreate(
            ['nom' => $nom],
            ['zone' => 'salle', 'capacite' => 4, 'position' => 1, 'active' => true]
        );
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

    /** Ouvre une commande de 2 × 3 000 F = 6 000 F. */
    private function ouvrir(array $surcharges = [])
    {
        $plat = $this->plat();

        return $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.store'), array_merge([
            'type_service' => 'sur_place',
            'table_id' => $this->table()->id,
            'couverts' => 2,
            'lignes' => [
                ['prestation_id' => $plat->id, 'quantite' => 2],
            ],
        ], $surcharges));
    }

    private function commande(): RestaurantCommande
    {
        return RestaurantCommande::latest('created_at')->firstOrFail();
    }

    public function test_un_code_en_pourcentage_reduit_le_total_de_la_commande(): void
    {
        $code = $this->creerCode(['code' => 'DIX', 'type' => 'pourcentage', 'valeur' => 10]);

        $this->ouvrir(['code_reduction' => 'dix'])->assertRedirect();

        $commande = $this->commande();

        $this->assertSame(6000, $commande->montant_brut);
        $this->assertSame(600, (int) $commande->remise);
        $this->assertSame(5400, (int) $commande->montant_total);
        $this->assertSame($code->id, $commande->code_reduction_id);

        // Compteur et historique
        $this->assertSame(1, (int) $code->fresh()->nb_utilisations);

        $utilisation = CodeReductionUtilisation::firstOrFail();
        $this->assertSame($commande->id, $utilisation->restaurant_commande_id);
        $this->assertSame(600, (int) $utilisation->montant_remise);
        $this->assertNull($utilisation->vente_id, 'La vente n\'existe qu\'à l\'encaissement.');
    }

    public function test_un_avoir_en_montant_fixe_reduit_le_total(): void
    {
        $this->creerCode(['code' => 'AVOIR-500', 'type' => 'montant_fixe', 'valeur' => 500]);

        $this->ouvrir(['code_reduction' => 'AVOIR-500'])->assertRedirect();

        $commande = $this->commande();

        $this->assertSame(500, (int) $commande->remise);
        $this->assertSame(5500, (int) $commande->montant_total);
    }

    public function test_un_code_inconnu_est_refuse_sans_creer_de_commande(): void
    {
        $this->ouvrir(['code_reduction' => 'NEXISTEPAS'])
            ->assertSessionHas('error');

        $this->assertSame(0, RestaurantCommande::count());
        $this->assertSame(0, CodeReductionUtilisation::count());
    }

    public function test_un_code_epuise_est_refuse(): void
    {
        $this->creerCode(['code' => 'FINI', 'limite_utilisation' => 1, 'nb_utilisations' => 1]);

        $this->ouvrir(['code_reduction' => 'FINI'])->assertSessionHas('error');

        $this->assertSame(0, RestaurantCommande::count());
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

        // Commande anonyme : refusée
        $this->ouvrir(['code_reduction' => 'PRIVE'])->assertSessionHas('error');
        $this->assertSame(0, RestaurantCommande::count());

        // La commande créée pour ce client (via son téléphone) est acceptée
        $plat = $this->plat();

        $this->actingAs($this->admin)->post(route('dashboard.restaurant.commandes.store'), [
            'type_service' => 'sur_place',
            'table_id' => $this->table('T2')->id,
            'couverts' => 2,
            'client_nom' => 'Awa Traoré',
            'client_telephone' => '0701020304',
            'code_reduction' => 'PRIVE',
            'lignes' => [['prestation_id' => $plat->id, 'quantite' => 2]],
        ])->assertRedirect();

        $this->assertSame(1000, (int) $this->commande()->remise);
    }

    public function test_un_avoir_lie_passe_en_utilise(): void
    {
        $code = $this->creerCode(['code' => 'AVOIR-XYZ', 'type' => 'montant_fixe', 'valeur' => 1000]);

        $avoir = Avoir::create([
            'institut_id' => $this->institutId,
            'code_reduction_id' => $code->id,
            'user_id' => $this->admin->id,
            'numero' => 'AV-2026-0100',
            'montant' => 1000,
            'motif' => 'Retour',
            'statut' => 'emis',
        ]);

        $this->ouvrir(['code_reduction' => 'AVOIR-XYZ'])->assertRedirect();

        $this->assertSame('utilise', $avoir->fresh()->statut);
    }

    public function test_l_encaissement_ne_peut_pas_depasser_le_total_apres_remise(): void
    {
        $this->creerCode(['code' => 'GROS', 'type' => 'montant_fixe', 'valeur' => 1000]);

        $this->ouvrir(['code_reduction' => 'GROS'])->assertRedirect();
        $commande = $this->commande();

        // 6 000 − 1 000 = 5 000 : encaisser 6 000 dépasse le reste à payer.
        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.paiement', $commande), [
                'montant' => 6000,
                'mode_paiement' => 'cash',
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, (int) $commande->fresh()->montant_paye);
    }

    public function test_l_utilisation_du_code_est_rattachee_a_la_vente_encaissee(): void
    {
        $this->creerCode(['code' => 'PROMO5', 'type' => 'montant_fixe', 'valeur' => 500]);

        $this->ouvrir(['code_reduction' => 'PROMO5'])->assertRedirect();
        $commande = $this->commande();

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.paiement', $commande), [
                'montant' => 5500,
                'mode_paiement' => 'cash',
            ])
            ->assertSessionHasNoErrors();

        $vente = $commande->fresh()->ventes()->firstOrFail();

        $this->assertSame(5500, (int) $vente->total, 'La vente enregistre le net encaissé.');
        $this->assertSame($vente->id, CodeReductionUtilisation::firstOrFail()->vente_id);
    }

    public function test_l_annulation_libere_le_code_et_l_avoir(): void
    {
        $code = $this->creerCode(['code' => 'AVOIR-LIBRE', 'type' => 'montant_fixe', 'valeur' => 500]);

        $avoir = Avoir::create([
            'institut_id' => $this->institutId,
            'code_reduction_id' => $code->id,
            'user_id' => $this->admin->id,
            'numero' => 'AV-2026-0101',
            'montant' => 500,
            'motif' => 'Retour',
            'statut' => 'emis',
        ]);

        $this->ouvrir(['code_reduction' => 'AVOIR-LIBRE'])->assertRedirect();
        $commande = $this->commande();

        $this->assertSame(1, (int) $code->fresh()->nb_utilisations);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.annuler', $commande), ['motif_annulation' => 'Erreur de saisie'])
            ->assertRedirect();

        $this->assertSame(0, (int) $code->fresh()->nb_utilisations);
        $this->assertSame(0, CodeReductionUtilisation::count());
        $this->assertSame('emis', $avoir->fresh()->statut);
    }

    public function test_une_commande_sans_code_n_a_pas_de_remise(): void
    {
        $this->ouvrir()->assertRedirect();

        $commande = $this->commande();

        $this->assertSame(0, (int) $commande->remise);
        $this->assertNull($commande->code_reduction_id);
        $this->assertSame(6000, (int) $commande->montant_total);
        $this->assertSame(0, CodeReductionUtilisation::count());
    }

    public function test_un_pourcentage_suit_l_ajout_d_un_plat(): void
    {
        $this->creerCode(['code' => 'DIX', 'type' => 'pourcentage', 'valeur' => 10]);

        $this->ouvrir(['code_reduction' => 'DIX'])->assertRedirect();
        $commande = $this->commande();

        $this->assertSame(5400, (int) $commande->montant_total);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.ligne.store', $commande), [
                'prestation_id' => $this->plat('Dessert', 2000)->id,
                'quantite' => 1,
            ])
            ->assertRedirect();

        $commande->refresh();

        // 6 000 + 2 000 = 8 000 → remise 800 → net 7 200
        $this->assertSame(8000, $commande->montant_brut);
        $this->assertSame(800, (int) $commande->remise);
        $this->assertSame(7200, (int) $commande->montant_total);
        $this->assertSame(800, (int) CodeReductionUtilisation::firstOrFail()->montant_remise);
    }

    public function test_un_montant_fixe_ne_change_pas_quand_on_ajoute_un_plat(): void
    {
        $this->creerCode(['code' => 'FIXE', 'type' => 'montant_fixe', 'valeur' => 1000]);

        $this->ouvrir(['code_reduction' => 'FIXE'])->assertRedirect();
        $commande = $this->commande();

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.ligne.store', $commande), [
                'prestation_id' => $this->plat('Dessert', 2000)->id,
                'quantite' => 1,
            ])
            ->assertRedirect();

        $commande->refresh();

        $this->assertSame(8000, $commande->montant_brut);
        $this->assertSame(1000, (int) $commande->remise);
        $this->assertSame(7000, (int) $commande->montant_total);
    }

    public function test_la_remise_ne_depasse_jamais_le_total_des_articles(): void
    {
        // Avoir de 9 000 F sur une addition de 6 000 F.
        $this->creerCode(['code' => 'TROP', 'type' => 'montant_fixe', 'valeur' => 9000]);

        $this->ouvrir(['code_reduction' => 'TROP'])->assertRedirect();

        $commande = $this->commande();

        $this->assertSame(6000, (int) $commande->remise);
        $this->assertSame(0, (int) $commande->montant_total);
        $this->assertSame('paye', $commande->statut_paiement, 'Une addition soldée par l\'avoir est réglée.');

        // Sans cette clôture, la table resterait occupée et il n'y aurait plus
        // rien à encaisser (l'encaissement refuse un montant nul).
        $this->assertSame('payee', $commande->statut);
        $this->assertNotNull($commande->encaissee_le);
        $this->assertFalse($commande->tableSalle->estOccupee(), 'La table est libérée : plus rien à encaisser.');
    }

    public function test_l_endpoint_de_verification_renvoie_la_remise_plafonnee(): void
    {
        $this->creerCode(['code' => 'VERIF10', 'type' => 'pourcentage', 'valeur' => 10, 'plafond_remise' => 400]);

        $this->actingAs($this->admin)
            ->postJson(route('dashboard.restaurant.commandes.code-reduction'), ['code' => 'verif10', 'total' => 5000])
            ->assertOk()
            ->assertJson([
                'code' => 'VERIF10',
                'remise' => 400,
                'total' => 4600,
                'type' => 'pourcentage',
            ]);
    }

    public function test_l_endpoint_refuse_un_code_invalide_avec_un_message(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('dashboard.restaurant.commandes.code-reduction'), ['code' => 'INCONNU', 'total' => 5000])
            ->assertStatus(422)
            ->assertJsonStructure(['error']);
    }

    public function test_le_formulaire_de_creation_propose_le_champ_code(): void
    {
        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.create'))
            ->assertOk()
            ->assertSee('Code de réduction ou avoir')
            ->assertSee('name="code_reduction"', false);
    }

    public function test_la_fiche_commande_affiche_la_remise_et_le_code(): void
    {
        $this->creerCode(['code' => 'FICHE10', 'type' => 'montant_fixe', 'valeur' => 1000]);

        $this->ouvrir(['code_reduction' => 'FICHE10'])->assertRedirect();
        $commande = $this->commande();

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.show', $commande))
            ->assertOk()
            ->assertSee('Remise')
            ->assertSee('FICHE10')
            ->assertSee('5 000 FCFA', false);
    }
}
