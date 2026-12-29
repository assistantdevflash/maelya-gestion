<?php

namespace Tests\Feature\Boutique;

use App\Models\Abonnement;
use App\Models\CategorieProduit;
use App\Models\Client;
use App\Models\CodeReduction;
use App\Models\CodeReductionUtilisation;
use App\Models\Commande;
use App\Models\Institut;
use App\Models\PlanAbonnement;
use App\Models\Produit;
use App\Models\User;
use App\Services\CommandeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Code promo de la boutique : validation serveur, remise, consommation à la
 * commande, libération à l'annulation et report sur la vente encaissée.
 */
class BoutiqueCodePromoTest extends TestCase
{
    use RefreshDatabase;

    private Institut $institut;

    private User $owner;

    private Produit $produit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institut = $this->creerInstitut([
            'boutique_active' => true,
            'boutique_option_active' => true,
            'boutique_option_expire_le' => now()->addMonth()->toDateString(),
            'boutique_frais_livraison' => 1000,
        ]);

        $this->owner = User::factory()->create([
            'prenom' => 'Awa', 'nom_famille' => 'Proprio', 'role' => 'admin',
            'actif' => true, 'institut_id' => $this->institut->id,
        ]);
        $this->institut->forceFill(['proprietaire_id' => $this->owner->id])->save();

        $plan = PlanAbonnement::create([
            'nom' => 'Premium', 'slug' => 'premium', 'duree_type' => 'mensuel',
            'duree_jours' => 30, 'prix' => 9900, 'actif' => true,
        ]);
        Abonnement::create([
            'user_id' => $this->owner->id, 'plan_id' => $plan->id, 'montant' => 0,
            'periode' => 'essai', 'statut' => 'actif',
            'debut_le' => now(), 'expire_le' => now()->addDays(30),
        ]);

        $categorie = CategorieProduit::create([
            'institut_id' => $this->institut->id,
            'nom' => 'Divers',
        ]);

        $this->produit = Produit::create([
            'institut_id' => $this->institut->id,
            'categorie_id' => $categorie->id,
            'nom' => 'Huile de coco',
            'prix_vente' => 10000,
            'prix_achat' => 4000,
            'stock' => 10,
            'seuil_alerte' => 1,
            'actif' => true,
            'visible_boutique' => true,
        ]);
    }

    private function code(array $attrs = []): CodeReduction
    {
        return CodeReduction::create(array_merge([
            'institut_id' => $this->institut->id,
            'code' => 'BIENVENUE10',
            'type' => 'pourcentage',
            'valeur' => 10,
            'actif' => true,
        ], $attrs));
    }

    private function panier(): array
    {
        return [['produit_id' => $this->produit->id, 'quantite' => 1]];
    }

    private function appliquer(string $code): TestResponse
    {
        return $this->postJson(route('shop.code-promo', $this->institut->slug), [
            'code' => $code,
            'panier' => $this->panier(),
        ]);
    }

    public function test_un_code_pourcentage_reduit_le_total(): void
    {
        $this->code();

        $this->appliquer('bienvenue10')
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'code' => 'BIENVENUE10',
                'remise' => 1000,
                'sous_total' => 10000,
                'total' => 9000,
            ]);
    }

    public function test_un_code_montant_fixe_respecte_le_total(): void
    {
        $this->code(['code' => 'CINQMILLE', 'type' => 'montant_fixe', 'valeur' => 5000]);

        $this->appliquer('CINQMILLE')
            ->assertOk()
            ->assertJson(['remise' => 5000, 'total' => 5000]);
    }

    public function test_un_code_inconnu_est_refuse(): void
    {
        $this->appliquer('NEXISTEPAS')
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'message' => 'Code de réduction inconnu.']);
    }

    public function test_un_code_expire_ou_epuise_est_refuse(): void
    {
        $this->code(['code' => 'EXPIRE', 'date_fin' => now()->subDay()->toDateString()]);
        $this->code(['code' => 'EPUISE', 'limite_utilisation' => 1, 'nb_utilisations' => 1]);

        $this->appliquer('EXPIRE')->assertStatus(422)->assertJson(['ok' => false]);
        $this->appliquer('EPUISE')->assertStatus(422)->assertJson(['ok' => false]);
    }

    public function test_un_minimum_non_atteint_est_refuse(): void
    {
        $this->code(['montant_minimum' => 50000]);

        $this->appliquer('BIENVENUE10')->assertStatus(422)->assertJson(['ok' => false]);
    }

    public function test_un_code_reserve_a_un_autre_client_est_refuse(): void
    {
        $autre = Client::create([
            'institut_id' => $this->institut->id,
            'type_client' => 'personne_physique',
            'prenom' => 'Autre', 'nom' => 'Client', 'telephone' => '0100000000',
        ]);

        $this->code(['client_id' => $autre->id]);

        $this->appliquer('BIENVENUE10')->assertStatus(422)->assertJson(['ok' => false]);
    }

    public function test_le_sous_total_est_recalcule_par_le_serveur(): void
    {
        $this->code();

        // Le navigateur annonce un sous-total fantaisiste : il est ignoré.
        $this->postJson(route('shop.code-promo', $this->institut->slug), [
            'code' => 'BIENVENUE10',
            'brut' => 999999,
            'sous_total' => 999999,
            'panier' => $this->panier(),
        ])
            ->assertOk()
            ->assertJson(['sous_total' => 10000, 'remise' => 1000]);
    }

    public function test_la_commande_applique_la_remise_et_consomme_le_code(): void
    {
        $code = $this->code();

        $this->post(route('shop.commander', $this->institut->slug), [
            'prenom' => 'Awa', 'nom' => 'Cliente', 'telephone' => '0701020304',
            'adresse' => 'Cocody',
            'panier' => $this->panier(),
            'code_promo' => 'bienvenue10',
        ])->assertSessionMissing('error');

        $commande = Commande::withoutGlobalScopes()->firstOrFail();

        $this->assertSame('BIENVENUE10', $commande->code_promo);
        $this->assertSame($code->id, $commande->code_reduction_id);
        $this->assertSame(1000.0, (float) $commande->remise);
        $this->assertSame(10000.0, (float) $commande->total); // 10 000 - 1 000 + 1 000 de livraison

        $this->assertSame(1, $code->fresh()->nb_utilisations);
        $this->assertSame(1, CodeReductionUtilisation::withoutGlobalScopes()->where('commande_id', $commande->id)->count());
    }

    public function test_un_code_invalide_bloque_la_commande(): void
    {
        $this->post(route('shop.commander', $this->institut->slug), [
            'prenom' => 'Awa', 'nom' => 'Cliente', 'telephone' => '0701020304',
            'adresse' => 'Cocody',
            'panier' => $this->panier(),
            'code_promo' => 'NEXISTEPAS',
        ])->assertSessionHas('error');

        $this->assertSame(0, Commande::withoutGlobalScopes()->count());
    }

    public function test_l_annulation_libere_le_code(): void
    {
        $code = $this->code();

        $this->post(route('shop.commander', $this->institut->slug), [
            'prenom' => 'Awa', 'nom' => 'Cliente', 'telephone' => '0701020304',
            'adresse' => 'Cocody',
            'panier' => $this->panier(),
            'code_promo' => 'BIENVENUE10',
        ]);

        $commande = Commande::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(1, $code->fresh()->nb_utilisations);

        app(CommandeService::class)->annuler($commande, 'annulee', 'Test');

        $this->assertSame(0, $code->fresh()->nb_utilisations);
        $this->assertSame(0, CodeReductionUtilisation::withoutGlobalScopes()->where('commande_id', $commande->id)->count());
    }

    public function test_l_encaissement_report_la_remise_sur_la_vente(): void
    {
        $this->code();

        $this->post(route('shop.commander', $this->institut->slug), [
            'prenom' => 'Awa', 'nom' => 'Cliente', 'telephone' => '0701020304',
            'adresse' => 'Cocody',
            'panier' => $this->panier(),
            'code_promo' => 'BIENVENUE10',
        ]);

        $commande = Commande::withoutGlobalScopes()->firstOrFail();
        $vente = app(CommandeService::class)->encaisser($commande);

        $this->assertSame(1000.0, (float) $vente->fresh()->remise);

        $utilisation = CodeReductionUtilisation::withoutGlobalScopes()
            ->where('commande_id', $commande->id)
            ->firstOrFail();
        $this->assertSame($vente->id, $utilisation->vente_id);
    }
}
