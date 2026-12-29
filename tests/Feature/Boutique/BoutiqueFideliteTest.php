<?php

namespace Tests\Feature\Boutique;

use App\Models\Abonnement;
use App\Models\CategorieProduit;
use App\Models\Client;
use App\Models\Commande;
use App\Models\HistoriquePoints as Points;
use App\Models\Institut;
use App\Models\PlanAbonnement;
use App\Models\Produit;
use App\Models\ProgrammeFidelite;
use App\Models\User;
use App\Services\CommandeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fidélité de la boutique : les points sont crédités au client quand la
 * commande est encaissée, sur le montant réellement payé.
 */
class BoutiqueFideliteTest extends TestCase
{
    use RefreshDatabase;

    private Institut $institut;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institut = $this->creerInstitut([
            'boutique_active' => true,
            'boutique_option_active' => true,
            'boutique_option_expire_le' => now()->addMonth()->toDateString(),
            'boutique_frais_livraison' => 0,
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

        Produit::create([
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

    private function programme(array $attrs = []): ProgrammeFidelite
    {
        return ProgrammeFidelite::create(array_merge([
            'institut_id' => $this->institut->id,
            'actif' => true,
            'tranche_fcfa' => 1000,
            'points_par_tranche' => 1,
            'seuil_recompense' => 100,
        ], $attrs));
    }

    private function passerCommande(): Commande
    {
        $produit = Produit::withoutGlobalScopes()->firstOrFail();

        $this->post(route('shop.commander', $this->institut->slug), [
            'prenom' => 'Awa', 'nom' => 'Cliente', 'telephone' => '0701020304',
            'adresse' => 'Cocody',
            'panier' => [['produit_id' => $produit->id, 'quantite' => 1]],
        ])->assertSessionMissing('error');

        return Commande::withoutGlobalScopes()->firstOrFail();
    }

    public function test_l_encaissement_credite_les_points_du_client(): void
    {
        $this->programme();

        $commande = $this->passerCommande();
        $client = Client::withoutGlobalScopes()->findOrFail($commande->client_id);

        $this->assertSame(0, (int) $client->points_fidelite);

        app(CommandeService::class)->encaisser($commande);

        // 10 000 F / tranche de 1 000 F = 10 points
        $this->assertSame(10, (int) $client->fresh()->points_fidelite);
        $this->assertSame(1, Points::withoutGlobalScopes()->where('client_id', $client->id)->count());
    }

    public function test_sans_programme_actif_aucun_point_n_est_credite(): void
    {
        $this->programme(['actif' => false]);

        $commande = $this->passerCommande();
        app(CommandeService::class)->encaisser($commande);

        $client = Client::withoutGlobalScopes()->findOrFail($commande->client_id);
        $this->assertSame(0, (int) $client->points_fidelite);
    }

    public function test_les_points_sont_calcules_sur_le_montant_net_de_remise(): void
    {
        $this->programme();

        $commande = $this->passerCommande();
        $commande->update(['remise' => 4000, 'total' => 6000]);

        app(CommandeService::class)->encaisser($commande->fresh());

        $client = Client::withoutGlobalScopes()->findOrFail($commande->client_id);
        $this->assertSame(6, (int) $client->points_fidelite);
    }
}
