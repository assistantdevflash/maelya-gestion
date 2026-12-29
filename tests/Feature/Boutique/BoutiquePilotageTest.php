<?php

namespace Tests\Feature\Boutique;

use App\Models\Abonnement;
use App\Models\AvisProduit;
use App\Models\CategorieProduit;
use App\Models\Commande;
use App\Models\Institut;
use App\Models\PlanAbonnement;
use App\Models\Produit;
use App\Models\User;
use App\Services\CommandeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Pilotage propriétaire (lot 3) : tableau de bord boutique, kanban, motif de
 * refus obligatoire, livraison offerte au seuil, tournée du jour, WhatsApp et
 * reprise du stock à l'annulation.
 */
class BoutiquePilotageTest extends TestCase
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
            'boutique_frais_livraison' => 1500,
            'adresse' => 'Rue des Jardins',
            'ville' => 'Abidjan',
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
        $marqueur = $overrides['notes'] ?? 'cmd-'.uniqid();

        $this->post(route('shop.commander', $this->institut->slug), array_merge([
            'prenom' => 'Awa',
            'nom' => 'Cliente',
            'telephone' => '0701020304',
            'adresse' => 'Cocody',
            'panier' => [['produit_id' => $this->produit->id, 'quantite' => 1]],
            'notes' => $marqueur,
        ], $overrides))->assertSessionMissing('error');

        return Commande::withoutGlobalScopes()->where('notes_client', $marqueur)->firstOrFail();
    }

    // ── Tableau de bord ────────────────────────────────────────────────

    public function test_le_tableau_de_bord_boutique_est_accessible_au_proprietaire(): void
    {
        $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.dashboard'))
            ->assertOk()
            ->assertSee('Tableau de bord boutique')
            ->assertSee("Chiffre d'affaires encaissé", false);
    }

    public function test_le_tableau_de_bord_refuse_un_simple_utilisateur(): void
    {
        $employe = User::factory()->create([
            'role' => 'employe', 'actif' => true, 'institut_id' => $this->institut->id,
        ]);

        $this->actingAs($employe)
            ->get(route('dashboard.boutique.dashboard'))
            ->assertForbidden();
    }

    public function test_le_tableau_de_bord_compte_les_indicatifs_attendus(): void
    {
        $commande = $this->commande();
        $this->actingAs($this->owner)->post(route('dashboard.boutique.commandes.statut', $commande), [
            'statut' => 'acceptee',
        ]);

        // Une commande payée (l'encaissement crédite le CA du jour)
        app(CommandeService::class)->encaisser($commande->fresh());

        // Livrée : elle entre aussi dans les meilleures ventes
        $this->actingAs($this->owner)->post(route('dashboard.boutique.commandes.statut', $commande), [
            'statut' => 'en_preparation',
        ]);
        $this->actingAs($this->owner)->post(route('dashboard.boutique.commandes.statut', $commande), [
            'statut' => 'en_livraison',
        ]);
        $this->actingAs($this->owner)->post(route('dashboard.boutique.commandes.statut', $commande), [
            'statut' => 'livree',
        ]);

        $reponse = $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.dashboard'))
            ->assertOk();

        $this->assertSame(6500.0, (float) $reponse->viewData('caJour')); // 5 000 + 1 500 de livraison
        $this->assertSame(100, (int) $reponse->viewData('tauxAcceptation'));
        $this->assertSame('Huile de coco', $reponse->viewData('topProduits')->first()->nom ?? null);
    }

    // ── Kanban ─────────────────────────────────────────────────────────

    public function test_le_kanban_affiche_les_cinq_colonnes_et_les_commandes(): void
    {
        $commande = $this->commande();

        $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.commandes.kanban'))
            ->assertOk()
            ->assertSee('Nouvelles')
            ->assertSee('Acceptées')
            ->assertSee('En préparation')
            ->assertSee('En livraison')
            ->assertSee('Livrées')
            ->assertSee($commande->numero);
    }

    public function test_le_kanban_renvoie_le_fragment_apres_une_transition(): void
    {
        $commande = $this->commande();

        $this->actingAs($this->owner)
            ->postJson(route('dashboard.boutique.commandes.statut', $commande), [
                'statut' => 'acceptee',
                'fragment' => 'kanban',
            ])
            ->assertOk()
            ->assertJson(['ok' => true])
            ->assertJsonPath('html', fn ($html) => str_contains($html, 'Acceptées'));

        $this->assertSame('acceptee', $commande->fresh()->statut);
    }

    public function test_une_transition_invalide_est_refusee_en_json(): void
    {
        $commande = $this->commande();

        $this->actingAs($this->owner)
            ->postJson(route('dashboard.boutique.commandes.statut', $commande), ['statut' => 'livree'])
            ->assertStatus(422)
            ->assertJson(['ok' => false]);
    }

    // ── Motif de refus ─────────────────────────────────────────────────

    public function test_un_refus_sans_motif_est_refuse(): void
    {
        $commande = $this->commande();

        $this->actingAs($this->owner)
            ->postJson(route('dashboard.boutique.commandes.statut', $commande), ['statut' => 'refusee'])
            ->assertStatus(422);

        $this->assertSame('nouvelle', $commande->fresh()->statut);
    }

    public function test_un_refus_avec_motif_est_enregistre_et_visible_par_le_client(): void
    {
        $commande = $this->commande();

        $this->actingAs($this->owner)
            ->post(route('dashboard.boutique.commandes.statut', $commande), [
                'statut' => 'refusee',
                'motif' => 'Rupture de stock',
            ])
            ->assertSessionHas('success');

        $commande->refresh();
        $this->assertSame('refusee', $commande->statut);
        $this->assertSame('Rupture de stock', $commande->motif_annulation);
        $this->assertSame('admin', $commande->annulee_par);

        $this->get(URL::signedRoute('shop.suivi', [
            'slug' => $this->institut->slug,
            'numero' => $commande->numero,
        ]))
            ->assertOk()
            ->assertSee('Rupture de stock');

        $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.commandes.show', $commande))
            ->assertOk()
            ->assertSee('Rupture de stock');
    }

    // ── Seuil de livraison offerte ─────────────────────────────────────

    public function test_sous_le_seuil_les_frais_de_livraison_s_appliquent(): void
    {
        $this->institut->update(['boutique_seuil_livraison_gratuite' => 10000]);

        $commande = $this->commande();

        $this->assertSame(1500.0, (float) $commande->frais_livraison);
    }

    public function test_au_dessus_du_seuil_la_livraison_est_offerte(): void
    {
        $this->institut->update(['boutique_seuil_livraison_gratuite' => 5000]);

        $commande = $this->commande();

        $this->assertSame(0.0, (float) $commande->frais_livraison);
        $this->assertSame(5000.0, (float) $commande->total);
    }

    public function test_le_seuil_offre_la_livraison_meme_avec_une_zone_choisie(): void
    {
        // Zone à 2 000 F : le panier (5 000 F) atteint le seuil de 5 000 F,
        // les frais passent donc à 0 malgré la zone choisie.
        $this->institut->update([
            'boutique_seuil_livraison_gratuite' => 5000,
            'boutique_zones_livraison' => [['nom' => 'Cocody', 'frais' => 2000, 'delai' => '24h']],
        ]);

        $commande = $this->commande(['zone_index' => 0]);

        $this->assertSame(0.0, (float) $commande->frais_livraison);
        $this->assertSame(5000.0, (float) $commande->total);
    }

    public function test_le_seuil_est_annonce_sur_la_boutique(): void
    {
        $this->institut->update(['boutique_seuil_livraison_gratuite' => 25000]);
        Cache::flush();

        $this->get(route('shop.index', $this->institut->slug))
            ->assertOk()
            ->assertSee("Offerte dès 25 000 F d'achat", false);
    }

    // ── Tournée ────────────────────────────────────────────────────────

    public function test_la_tournee_groupe_les_commandes_par_creneau(): void
    {
        $matin = $this->commande([
            'date_livraison_prevue' => now()->toDateString(),
            'creneau_livraison' => 'Matin (8h-12h)',
        ]);
        $retrait = $this->commande([
            'mode_reception' => 'retrait',
            'date_livraison_prevue' => now()->toDateString(),
            'creneau_livraison' => 'Soir (16h-19h)',
        ]);

        foreach ([$matin, $retrait] as $cmd) {
            $this->actingAs($this->owner)->post(route('dashboard.boutique.commandes.statut', $cmd), [
                'statut' => 'acceptee',
            ]);
        }

        $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.commandes.tournee'))
            ->assertOk()
            ->assertSee('Matin (8h-12h)')
            ->assertSee('Retraits en boutique')
            ->assertSee($matin->numero)
            ->assertSee($retrait->numero);
    }

    public function test_la_tournee_n_inclut_pas_les_autres_jours(): void
    {
        $demain = $this->commande([
            'date_livraison_prevue' => now()->addDay()->toDateString(),
            'creneau_livraison' => 'Matin (8h-12h)',
        ]);

        $this->actingAs($this->owner)->post(route('dashboard.boutique.commandes.statut', $demain), [
            'statut' => 'acceptee',
        ]);

        $reponse = $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.commandes.tournee'))
            ->assertOk();

        // Le numéro peut apparaître dans la cloche de notifications : on
        // contrôle la tournée elle-même.
        $this->assertSame(0, $reponse->viewData('total'));
        $this->assertTrue($reponse->viewData('parCreneau')->flatten(1)->isEmpty());
    }

    // ── WhatsApp ───────────────────────────────────────────────────────

    public function test_la_fiche_commande_propose_un_lien_whatsapp_normalise(): void
    {
        $commande = $this->commande();

        $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.commandes.show', $commande))
            ->assertOk()
            ->assertSee('https://wa.me/2250701020304', false);
    }

    // ── Stock ──────────────────────────────────────────────────────────

    public function test_le_stock_est_reserve_a_l_acceptation_puis_libere_a_l_annulation(): void
    {
        $commande = $this->commande(); // quantité 1
        $this->assertSame(10, $this->produit->fresh()->stock);

        $this->actingAs($this->owner)->post(route('dashboard.boutique.commandes.statut', $commande), [
            'statut' => 'acceptee',
        ]);
        $this->assertSame(9, $this->produit->fresh()->stock);

        $this->actingAs($this->owner)->post(route('dashboard.boutique.commandes.statut', $commande), [
            'statut' => 'annulee',
            'motif' => 'Demande du client',
        ]);

        $this->assertSame(10, $this->produit->fresh()->stock);
        $this->assertFalse($commande->fresh()->stockReserve());
    }

    // ── Avis (lien du tableau de bord) ─────────────────────────────────

    public function test_le_tableau_de_bord_signale_les_avis_a_moderer(): void
    {
        AvisProduit::create([
            'institut_id' => $this->institut->id,
            'produit_id' => $this->produit->id,
            'auteur_nom' => 'Awa C',
            'note' => 5,
            'statut' => AvisProduit::STATUT_EN_ATTENTE,
        ]);

        $this->actingAs($this->owner)
            ->get(route('dashboard.boutique.dashboard'))
            ->assertOk()
            ->assertSee('Avis à modérer');
    }
}
