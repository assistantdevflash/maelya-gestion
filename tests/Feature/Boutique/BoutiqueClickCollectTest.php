<?php

namespace Tests\Feature\Boutique;

use App\Models\Abonnement;
use App\Models\CategorieProduit;
use App\Models\Commande;
use App\Models\Institut;
use App\Models\PlanAbonnement;
use App\Models\Produit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Retrait en boutique (click & collect) : commande sans adresse ni frais de
 * livraison, affichages public, propriétaire et bon de retrait.
 */
class BoutiqueClickCollectTest extends TestCase
{
    use RefreshDatabase;

    private function boutique(): array
    {
        $institut = $this->creerInstitut([
            'boutique_active' => true,
            'boutique_option_active' => true,
            'boutique_option_expire_le' => now()->addMonth()->toDateString(),
            'boutique_frais_livraison' => 1500,
            'adresse' => 'Rue des Jardins, Cocody',
            'ville' => 'Abidjan',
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

        Produit::create([
            'institut_id' => $institut->id,
            'categorie_id' => $categorie->id,
            'nom' => 'Huile de coco',
            'prix_vente' => 5000,
            'prix_achat' => 2000,
            'stock' => 10,
            'seuil_alerte' => 1,
            'actif' => true,
            'visible_boutique' => true,
        ]);

        return [$institut, $owner];
    }

    private function commander(Institut $institut, array $overrides = []): TestResponse
    {
        $produit = Produit::withoutGlobalScopes()->firstOrFail();

        return $this->post(route('shop.commander', $institut->slug), array_merge([
            'prenom' => 'Awa',
            'nom' => 'Cliente',
            'telephone' => '0701020304',
            'email' => 'awa@example.com',
            'panier' => [['produit_id' => $produit->id, 'quantite' => 1]],
        ], $overrides));
    }

    public function test_une_commande_en_retrait_n_a_ni_adresse_ni_frais_de_livraison(): void
    {
        [$institut] = $this->boutique();

        $this->commander($institut, [
            'mode_reception' => 'retrait',
            'zone_index' => 0,
        ])->assertSessionMissing('error');

        $commande = Commande::withoutGlobalScopes()->firstOrFail();

        $this->assertSame('retrait', $commande->mode_reception);
        $this->assertTrue($commande->estRetrait());
        // Aucune adresse n'est exigée pour un retrait
        $this->assertNull($commande->client_adresse);
        $this->assertSame(0.0, (float) $commande->frais_livraison);
        $this->assertSame(5000.0, (float) $commande->total);
    }

    public function test_une_commande_en_livraison_exige_toujours_l_adresse(): void
    {
        [$institut] = $this->boutique();

        $this->commander($institut, ['mode_reception' => 'livraison'])
            ->assertSessionHasErrors('adresse');

        $this->assertSame(0, Commande::withoutGlobalScopes()->count());
    }

    public function test_un_mode_de_reception_inconnu_est_refuse(): void
    {
        [$institut] = $this->boutique();

        $this->commander($institut, ['mode_reception' => 'drone'])
            ->assertSessionHasErrors('mode_reception');

        $this->assertSame(0, Commande::withoutGlobalScopes()->count());
    }

    public function test_sans_mode_reception_la_commande_reste_une_livraison(): void
    {
        [$institut] = $this->boutique();

        $this->commander($institut, ['adresse' => 'Yopougon'])->assertSessionMissing('error');

        $commande = Commande::withoutGlobalScopes()->firstOrFail();

        $this->assertSame('livraison', $commande->mode_reception);
        $this->assertFalse($commande->estRetrait());
        $this->assertSame(1500.0, (float) $commande->frais_livraison);
    }

    public function test_le_suivi_public_affiche_le_retrait_en_boutique(): void
    {
        [$institut] = $this->boutique();
        $this->commander($institut, ['mode_reception' => 'retrait'])->assertSessionMissing('error');
        $commande = Commande::withoutGlobalScopes()->firstOrFail();

        $this->get(URL::signedRoute('shop.suivi', [
            'slug' => $institut->slug, 'numero' => $commande->numero,
        ]))
            ->assertOk()
            ->assertSee('Retrait en boutique')
            ->assertSee('Rue des Jardins, Cocody')
            ->assertSee('Gratuit');
    }

    public function test_la_fiche_proprietaire_montre_le_mode_de_reception(): void
    {
        [$institut, $owner] = $this->boutique();
        $this->commander($institut, ['mode_reception' => 'retrait'])->assertSessionMissing('error');
        $commande = Commande::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($owner)
            ->get(route('dashboard.boutique.commandes.show', $commande))
            ->assertOk()
            ->assertSee('Mode de réception')
            ->assertSee('Retrait en boutique')
            ->assertSee('Rue des Jardins, Cocody')
            // Le libellé du document suit le mode de réception
            ->assertSee('Bon de retrait');
    }

    public function test_le_bon_de_retrait_remplace_le_bon_de_livraison(): void
    {
        [$institut, $owner] = $this->boutique();
        $this->commander($institut, ['mode_reception' => 'retrait'])->assertSessionMissing('error');
        $commande = Commande::withoutGlobalScopes()->firstOrFail();

        // Le bon est un PDF (contenu compressé) : on vérifie le rendu de la vue.
        $html = view('pdf.bon-livraison', ['commande' => $commande->load(['items', 'institut'])])->render();

        $this->assertStringContainsString('Bon de retrait', $html);
        $this->assertStringNotContainsString('Bon de livraison', $html);

        $this->actingAs($owner)
            ->get(route('dashboard.boutique.commandes.bon-livraison', $commande))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_le_checkout_propose_le_retrait_quand_l_adresse_est_connue(): void
    {
        [$institut] = $this->boutique();

        $this->get(route('shop.commander.form', $institut->slug))
            ->assertOk()
            ->assertSee('Retrait en boutique')
            ->assertSee('name="mode_reception"', false)
            ->assertSee('Rue des Jardins, Cocody');
    }

    public function test_le_checkout_ne_propose_pas_le_retrait_sans_adresse_d_etablissement(): void
    {
        [$institut] = $this->boutique();
        $institut->update(['adresse' => null, 'ville' => null]);

        $this->get(route('shop.commander.form', $institut->slug))
            ->assertOk()
            ->assertDontSee('name="mode_reception"', false);
    }
}
