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
use Tests\TestCase;

/**
 * Créneaux de livraison / retrait : plages fixes proposées au client et
 * visibilité complète côté propriétaire (fiche, liste filtrable, export CSV).
 */
class BoutiqueCreneauTest extends TestCase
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

        Produit::create([
            'institut_id' => $this->institut->id,
            'categorie_id' => $categorie->id,
            'nom' => 'Huile de coco',
            'prix_vente' => 5000,
            'prix_achat' => 2000,
            'stock' => 10,
            'seuil_alerte' => 1,
            'actif' => true,
            'visible_boutique' => true,
        ]);
    }

    private function commande(array $overrides = []): Commande
    {
        $produit = Produit::withoutGlobalScopes()->firstOrFail();
        $marqueur = $overrides['notes'] ?? 'cmd-'.uniqid();

        $this->post(route('shop.commander', $this->institut->slug), array_merge([
            'prenom' => 'Awa',
            'nom' => 'Cliente',
            'telephone' => '0701020304',
            'adresse' => 'Cocody',
            'panier' => [['produit_id' => $produit->id, 'quantite' => 1]],
            'notes' => $marqueur,
        ], $overrides))->assertSessionMissing('error');

        return Commande::withoutGlobalScopes()->where('notes_client', $marqueur)->firstOrFail();
    }

    public function test_la_fiche_affiche_le_creneau_choisi(): void
    {
        $commande = $this->commande([
            'date_livraison_prevue' => now()->addDay()->toDateString(),
            'creneau_livraison' => 'Après-midi (12h-16h)',
        ]);

        $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.commandes.show', $commande))
            ->assertOk()
            ->assertSee('Créneau / plage horaire')
            ->assertSee('Après-midi (12h-16h)');
    }

    public function test_le_creneau_reste_visible_sans_date(): void
    {
        $commande = $this->commande(['creneau_livraison' => 'Soir (16h-19h)']);

        $this->assertNull($commande->date_livraison_prevue);

        $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.commandes.show', $commande))
            ->assertOk()
            ->assertSee('Soir (16h-19h)');
    }

    public function test_un_creneau_inconnu_est_refuse(): void
    {
        $produit = Produit::withoutGlobalScopes()->firstOrFail();

        $this->post(route('shop.commander', $this->institut->slug), [
            'prenom' => 'Awa', 'nom' => 'Cliente', 'telephone' => '0701020304',
            'adresse' => 'Cocody',
            'panier' => [['produit_id' => $produit->id, 'quantite' => 1]],
            'creneau_livraison' => '3h du matin',
        ])->assertSessionHasErrors('creneau_livraison');
    }

    public function test_le_creneau_est_la_plage_fixe_choisie(): void
    {
        $this->assertSame(
            ['Matin (8h-12h)', 'Après-midi (12h-16h)', 'Soir (16h-19h)'],
            Commande::CRENEAUX_LIVRAISON
        );
    }

    public function test_la_liste_filtre_par_creneau(): void
    {
        $matin = $this->commande(['creneau_livraison' => 'Matin (8h-12h)']);
        $soir = $this->commande(['creneau_livraison' => 'Soir (16h-19h)']);

        $reponse = $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.commandes.index', ['creneau' => 'Matin (8h-12h)']))
            ->assertOk();

        // On contrôle la liste elle-même : le numéro exclu peut apparaître
        // ailleurs sur la page (cloche de notifications du tableau de bord).
        $ids = collect($reponse->viewData('commandes')->items())->pluck('id');
        $this->assertTrue($ids->contains($matin->id));
        $this->assertFalse($ids->contains($soir->id));
    }

    public function test_la_liste_filtre_par_jour_de_livraison(): void
    {
        $aujourdhui = $this->commande(['date_livraison_prevue' => now()->toDateString()]);
        $demain = $this->commande(['date_livraison_prevue' => now()->addDay()->toDateString()]);

        $reponse = $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.commandes.index', ['date_livraison' => 'aujourd_hui']))
            ->assertOk();

        $ids = collect($reponse->viewData('commandes')->items())->pluck('id');
        $this->assertTrue($ids->contains($aujourdhui->id));
        $this->assertFalse($ids->contains($demain->id));
    }

    public function test_la_liste_filtre_par_mode_de_reception(): void
    {
        $retrait = $this->commande(['mode_reception' => 'retrait']);
        $livraison = $this->commande(['mode_reception' => 'livraison', 'adresse' => 'Cocody']);

        $reponse = $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.commandes.index', ['mode_reception' => 'retrait']))
            ->assertOk();

        $ids = collect($reponse->viewData('commandes')->items())->pluck('id');
        $this->assertTrue($ids->contains($retrait->id));
        $this->assertFalse($ids->contains($livraison->id));
    }

    public function test_la_liste_filtre_les_commandes_sans_creneau(): void
    {
        $sansCreneau = $this->commande();
        $avecCreneau = $this->commande(['creneau_livraison' => 'Matin (8h-12h)']);

        $reponse = $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.commandes.index', ['creneau' => 'aucun']))
            ->assertOk();

        $ids = collect($reponse->viewData('commandes')->items())->pluck('id');
        $this->assertTrue($ids->contains($sansCreneau->id));
        $this->assertFalse($ids->contains($avecCreneau->id));
    }

    public function test_l_export_csv_contient_date_creneau_et_mode(): void
    {
        $this->commande([
            'date_livraison_prevue' => now()->addDay()->toDateString(),
            'creneau_livraison' => 'Matin (8h-12h)',
            'mode_reception' => 'retrait',
        ]);

        $reponse = $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.commandes.export'))
            ->assertOk();

        $csv = $reponse->streamedContent();

        $this->assertStringContainsString('Mode de réception', $csv);
        $this->assertStringContainsString('Date livraison', $csv);
        $this->assertStringContainsString('Créneau', $csv);
        $this->assertStringContainsString('Matin (8h-12h)', $csv);
        $this->assertStringContainsString('Retrait en boutique', $csv);
    }
}
