<?php

namespace Tests\Feature\Dashboard;

use App\Models\AvisClient;
use App\Models\Depense;
use App\Models\Fournisseur;
use App\Models\Inventaire;
use App\Models\Institut;
use App\Models\Produit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Optimisation AJAX — lot 2 (partie listes / modales) : fournisseurs,
 * employés, avis, stock, dépenses, finances, inventaire.
 */
class OptimisationAjaxLot2Test extends TestCase
{
    use RefreshDatabase;

    private const JSON = ['Accept' => 'application/json'];

    protected User $admin;

    protected Institut $institut;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->creerAdmin(['role' => 'admin']);
        $this->institut = Institut::findOrFail($this->admin->institut_id);
    }

    private function produit(int $stock = 5, string $nom = 'Shampoing'): Produit
    {
        return Produit::withoutGlobalScopes()->create([
            'institut_id' => $this->institut->id,
            'nom' => $nom,
            'prix_vente' => 2000,
            'prix_achat' => 1000,
            'stock' => $stock,
            'seuil_alerte' => 2,
            'unite' => 'flacon',
            'actif' => true,
        ]);
    }

    // ── Fournisseurs ──────────────────────────────────────────────────────────

    public function test_fournisseur_creation_et_suppression_en_json(): void
    {
        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.fournisseurs.store'), ['nom' => 'Grossiste Démo'], self::JSON);

        $reponse->assertOk()->assertJsonPath('message', 'Fournisseur créé.');

        $fournisseur = Fournisseur::firstOrFail();
        $this->assertSame(['type' => 'fournisseur', 'id' => $fournisseur->id, 'etat' => 'nouvelle'], $reponse->json('cible'));
        $this->assertStringContainsString('Grossiste Démo', $reponse->json('html'));
        $this->assertStringContainsString('data-fournisseur="'.$fournisseur->id.'"', $reponse->json('html'));

        $this->actingAs($this->admin)
            ->post(route('dashboard.fournisseurs.destroy', $fournisseur), ['_method' => 'DELETE'], self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Fournisseur supprimé.');

        $this->assertDatabaseMissing('fournisseurs', ['id' => $fournisseur->id]);
    }

    public function test_la_page_fournisseurs_expose_la_zone(): void
    {
        $this->actingAs($this->admin)->get(route('dashboard.fournisseurs.index'))
            ->assertOk()
            ->assertSee('data-fournisseurs-zone class="space-y-4"', false)
            ->assertSee('data-ajax', false);
    }

    // ── Employés ──────────────────────────────────────────────────────────────

    public function test_employe_creation_et_bascule_en_json(): void
    {
        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.employes.store'), [
                'prenom' => 'Awa',
                'nom_famille' => 'Kone',
                'email' => 'awa@example.com',
                'password' => 'MotDePasse1!',
                'password_confirmation' => 'MotDePasse1!',
            ], self::JSON);

        $reponse->assertOk()->assertJsonPath('message', 'Compte employé créé.');

        $employe = User::where('email', 'awa@example.com')->firstOrFail();
        $this->assertStringContainsString('data-employe="'.$employe->id.'"', $reponse->json('html'));

        $this->actingAs($this->admin)
            ->post(route('dashboard.employes.toggle', $employe), ['_method' => 'PATCH'], self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Compte désactivé.');

        $this->assertFalse((bool) $employe->fresh()->actif);
    }

    // ── Avis ──────────────────────────────────────────────────────────────────

    public function test_avis_autonome_renvoie_son_fragment(): void
    {
        $avis = AvisClient::create([
            'institut_id' => $this->institut->id,
            'client_nom_snap' => 'Awa Kone',
            'note' => 5,
            'commentaire' => 'Parfait',
            'statut' => 'en_attente',
            'repondu_le' => now(),
        ]);

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.avis.approuver', $avis), [], self::JSON);

        $reponse->assertOk()->assertJsonPath('message', 'Avis approuvé et publié sur la vitrine.');
        $this->assertStringContainsString('data-avis="'.$avis->id.'"', $reponse->json('html'));
    }

    // ── Stock ─────────────────────────────────────────────────────────────────

    public function test_stock_entree_et_correction_en_json(): void
    {
        $produit = $this->produit(5);

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.stock.entree', $produit), ['quantite' => 3], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('Stock mis à jour', $reponse->json('message'));
        $this->assertSame(8, $produit->fresh()->stock);
        $this->assertStringContainsString('data-produit-stock="'.$produit->id.'"', $reponse->json('html'));

        $this->actingAs($this->admin)
            ->post(route('dashboard.stock.correction', $produit), ['stock_corrige' => 4], self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Stock corrigé : 4 flacon.');

        $this->assertSame(4, $produit->fresh()->stock);
    }

    public function test_la_page_stock_expose_la_zone(): void
    {
        $this->actingAs($this->admin)->get(route('dashboard.stock.index'))
            ->assertOk()
            ->assertSee('data-stock-zone class="space-y-5"', false)
            ->assertSee('data-ajax', false);
    }

    // ── Dépenses / finances ───────────────────────────────────────────────────

    public function test_depense_creation_et_suppression_en_json(): void
    {
        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.depenses.store'), [
                'description' => 'Loyer boutique',
                'categorie' => 'loyer',
                'montant' => 50000,
                'date' => now()->toDateString(),
            ], self::JSON);

        $reponse->assertOk()->assertJsonPath('message', 'Dépense enregistrée.');

        $depense = Depense::firstOrFail();
        $this->assertSame(['type' => 'depense', 'id' => $depense->id, 'etat' => 'nouvelle'], $reponse->json('cible'));
        $this->assertStringContainsString('data-depense="'.$depense->id.'"', $reponse->json('html'));

        $this->actingAs($this->admin)
            ->post(route('dashboard.depenses.destroy', $depense), ['_method' => 'DELETE'], self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Dépense supprimée.');

        $this->assertDatabaseMissing('depenses', ['id' => $depense->id]);
    }

    public function test_la_page_finances_renvoie_la_page_avec_les_totaux(): void
    {
        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.depenses.store').'?fragment=finances', [
                'description' => 'Fournitures',
                'categorie' => 'fournitures',
                'montant' => 12000,
                'date' => now()->toDateString(),
            ], self::JSON);

        $reponse->assertOk();
        $html = $reponse->json('html');
        // Le fragment renvoyé est bien le contenu de la page finances.
        $this->assertStringContainsString('Suivi des revenus et dépenses', $html);
        $this->assertStringContainsString('Résultat', $html);
    }

    // ── Inventaire ────────────────────────────────────────────────────────────

    public function test_inventaire_validation_en_json_renvoie_la_fiche(): void
    {
        $produit = $this->produit(5);

        $inventaire = Inventaire::create([
            'institut_id' => $this->institut->id,
            'user_id' => $this->admin->id,
            'date_inventaire' => now(),
            'statut' => 'en_cours',
            'total_ecart_valeur' => 0,
        ]);
        $inventaire->lignes()->create([
            'produit_id' => $produit->id,
            'stock_theorique' => 5,
            'stock_compte' => 3,
            'ecart' => -2,
            'valeur_ecart' => -2000,
        ]);

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.inventaires.valider', $inventaire), [], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('valide', $inventaire->fresh()->statut);
        $this->assertSame(3, $produit->fresh()->stock);
        $this->assertStringContainsString('Valide', $reponse->json('html'));
    }
}
