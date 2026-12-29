<?php

namespace Tests\Feature\Boutique;

use App\Mail\AlerteStockRetour;
use App\Models\Abonnement;
use App\Models\AlerteStock;
use App\Models\CategorieProduit;
use App\Models\PlanAbonnement;
use App\Models\Produit;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Alerte « prévenez-moi quand ce produit revient » : inscription unique,
 * un seul e-mail au retour en stock.
 */
class AlerteStockTest extends TestCase
{
    use RefreshDatabase;

    private Produit $produit;

    protected function setUp(): void
    {
        parent::setUp();

        $institut = $this->creerInstitut([
            'boutique_active' => true,
            'boutique_option_active' => true,
            'boutique_option_expire_le' => now()->addMonth()->toDateString(),
            'boutique_frais_livraison' => 0,
        ]);

        $owner = User::factory()->create([
            'prenom' => 'Awa', 'nom_famille' => 'Proprio', 'role' => 'admin',
            'actif' => true, 'institut_id' => $institut->id,
        ]);
        $institut->forceFill(['proprietaire_id' => $owner->id])->save();

        $plan = PlanAbonnement::create([
            'nom' => 'Premium', 'slug' => 'premium', 'duree_type' => 'mensuel',
            'duree_jours' => 30, 'prix' => 9900, 'actif' => true,
        ]);
        Abonnement::create([
            'user_id' => $owner->id, 'plan_id' => $plan->id, 'montant' => 0,
            'periode' => 'essai', 'statut' => 'actif',
            'debut_le' => now(), 'expire_le' => now()->addDays(30),
        ]);

        $categorie = CategorieProduit::create([
            'institut_id' => $institut->id,
            'nom' => 'Divers',
        ]);

        $this->produit = Produit::create([
            'institut_id' => $institut->id,
            'categorie_id' => $categorie->id,
            'nom' => 'Huile de coco',
            'prix_vente' => 5000,
            'prix_achat' => 2000,
            'stock' => 0,
            'seuil_alerte' => 1,
            'actif' => true,
            'visible_boutique' => true,
        ]);
    }

    private function slug(): string
    {
        return $this->produit->institut->slug;
    }

    private function inscrire(string $email = 'awa@example.com'): TestResponse
    {
        return $this->post(route('shop.alerte-stock', ['slug' => $this->slug(), 'id' => $this->produit->id]), [
            'email' => $email,
        ]);
    }

    public function test_l_inscription_enregistre_le_contact_normalise(): void
    {
        $this->inscrire('  AWA@Example.COM ')
            ->assertSessionMissing('error')
            ->assertSessionHas('success');

        $alerte = AlerteStock::withoutGlobalScopes()->firstOrFail();

        $this->assertSame('awa@example.com', $alerte->contact);
        $this->assertSame('awa@example.com', $alerte->email);
        $this->assertNull($alerte->envoye_le);
    }

    public function test_une_seconde_inscription_ne_cree_pas_de_doublon(): void
    {
        $this->inscrire('awa@example.com');
        $this->inscrire('awa@example.com')->assertSessionHas('success');

        $this->assertSame(1, AlerteStock::withoutGlobalScopes()->count());
    }

    public function test_un_e_mail_invalide_est_refuse(): void
    {
        $this->inscrire('pas-un-email')->assertSessionHasErrors('email');

        $this->assertSame(0, AlerteStock::withoutGlobalScopes()->count());
    }

    public function test_le_retour_en_stock_envoie_un_seul_e_mail(): void
    {
        Mail::fake();

        $this->inscrire('awa@example.com');
        $this->inscrire('kofi@example.com');

        app(StockService::class)->entrer($this->produit, 5);

        Mail::assertSent(AlerteStockRetour::class, 2);
        $this->assertSame(
            0,
            AlerteStock::withoutGlobalScopes()->whereNull('envoye_le')->count()
        );

        // Deuxième entrée : plus rien à envoyer
        Mail::fake();
        app(StockService::class)->entrer($this->produit->fresh(), 3);
        Mail::assertNothingSent();
    }

    public function test_aucun_envoi_tant_que_le_stock_n_est_pas_remonte(): void
    {
        Mail::fake();

        $this->inscrire('awa@example.com');

        // Sortie de stock (pas une entrée) : aucune alerte
        app(StockService::class)->sortir($this->produit->fresh(), 0);

        Mail::assertNothingSent();
    }

    public function test_le_formulaire_d_alerte_est_propose_sur_un_produit_en_rupture(): void
    {
        $this->get(route('shop.produit', ['slug' => $this->slug(), 'id' => $this->produit->id]))
            ->assertOk()
            ->assertSee('id="alerte-stock"', false)
            ->assertSee('Me prévenir');
    }
}
