<?php

namespace Tests\Feature\Dashboard;

use App\Models\BonCommande;
use App\Models\CategorieProduit;
use App\Models\Commande;
use App\Models\Credit;
use App\Models\Echeance;
use App\Models\Fournisseur;
use App\Models\Institut;
use App\Models\Produit;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Optimisation AJAX — lot 1 : fiches avec actions fréquentes.
 *
 * Crédits, fiche vente, bons de commande, commandes boutique et fiche RDV :
 * chaque action renvoie, en JSON, la page re-rendue (fragment) ; sans en-tête
 * JSON, la redirection + flash historiques sont conservés.
 */
class OptimisationAjaxLot1Test extends TestCase
{
    use RefreshDatabase;

    private const JSON = ['Accept' => 'application/json'];

    protected User $admin;

    protected Institut $institut;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->creerAdmin(['role' => 'admin'], ['credit_plafond_defaut' => 100000]);
        $this->institut = Institut::findOrFail($this->admin->institut_id);
    }

    private function produit(int $stock = 10, string $nom = 'Riz 5 kg'): Produit
    {
        $categorie = CategorieProduit::create([
            'institut_id' => $this->institut->id,
            'nom' => 'Divers '.uniqid(),
        ]);

        return Produit::withoutGlobalScopes()->create([
            'institut_id' => $this->institut->id,
            'categorie_id' => $categorie->id,
            'nom' => $nom,
            'prix_vente' => 4500,
            'prix_achat' => 3000,
            'stock' => $stock,
            'seuil_alerte' => 1,
            'unite' => 'pièce',
            'actif' => true,
        ]);
    }

    private function credit(): Credit
    {
        $client = \App\Models\Client::create([
            'institut_id' => $this->institut->id,
            'type_client' => 'personne_physique',
            'prenom' => 'Awa',
            'nom' => 'Kone',
            'telephone' => '0701020304',
        ]);

        $vente = Vente::create([
            'institut_id' => $this->institut->id,
            'user_id' => $this->admin->id,
            'client_id' => $client->id,
            'numero' => 'V-'.uniqid(),
            'total' => 30000,
            'montant_paye' => 0,
            'mode_paiement' => 'credit',
            'credit_statut' => 'en_cours',
            'statut' => 'validee',
        ]);

        $credit = Credit::create([
            'institut_id' => $this->institut->id,
            'client_id' => $client->id,
            'vente_id' => $vente->id,
            'montant_total' => 30000,
            'apport_initial' => 0,
            'reste_a_payer' => 30000,
            'nb_echeances' => 3,
            'frequence' => 'mensuelle',
            'statut' => 'en_cours',
            'date_debut' => now(),
        ]);

        foreach ([1, 2, 3] as $numero) {
            Echeance::create([
                'credit_id' => $credit->id,
                'institut_id' => $this->institut->id,
                'numero' => $numero,
                'montant' => 10000,
                'montant_paye' => 0,
                'date_prevue' => now()->addMonths($numero),
                'statut' => 'en_attente',
            ]);
        }

        return $credit;
    }

    private function bon(): BonCommande
    {
        $fournisseur = Fournisseur::create([
            'institut_id' => $this->institut->id,
            'nom' => 'Grossiste Démo',
            'email' => 'grossiste@example.com',
            'actif' => true,
        ]);

        $produit = $this->produit(2, 'Huile');

        $bon = BonCommande::create([
            'institut_id' => $this->institut->id,
            'fournisseur_id' => $fournisseur->id,
            'user_id' => $this->admin->id,
            'numero' => 'BC-'.uniqid(),
            'date_commande' => now(),
            'date_livraison_prevue' => now()->addDays(7),
            'statut' => 'envoye',
            'total_ht' => 10000,
            'total_ttc' => 10000,
        ]);

        $bon->lignes()->create([
            'produit_id' => $produit->id,
            'libelle' => $produit->nom,
            'quantite_commandee' => 10,
            'quantite_recue' => 0,
            'prix_unitaire' => 1000,
            'sous_total' => 10000,
        ]);

        return $bon->fresh();
    }

    private function commande(array $attributs = []): Commande
    {
        $commande = Commande::create(array_merge([
            'institut_id' => $this->institut->id,
            'client_prenom' => 'Zaouri',
            'client_nom' => 'Basile',
            'client_telephone' => '0748606366',
            'client_email' => 'client@example.com',
            'client_adresse' => 'Bingerville, rue 12',
            'sous_total' => 5000,
            'frais_livraison' => 1500,
            'total' => 6500,
            'statut' => 'nouvelle',
            'mode_paiement' => 'cash',
            'payee' => false,
        ], $attributs));

        $produit = $this->produit(10, 'Riz 5 kg');

        $commande->items()->create([
            'produit_id' => $produit->id,
            'nom_snapshot' => $produit->nom,
            'prix_snapshot' => 4500,
            'quantite' => 1,
            'sous_total' => 4500,
        ]);

        return $commande->fresh();
    }

    // ── Crédits ───────────────────────────────────────────────────────────────

    public function test_credit_paiement_en_json_renvoie_la_fiche_avec_le_recu(): void
    {
        Mail::fake();
        $credit = $this->credit();
        $echeance = $credit->echeances()->orderBy('numero')->first();

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.credits.payer', $credit), [
                'echeance_id' => $echeance->id,
                'montant' => 10000,
                'mode_paiement' => 'cash',
            ], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Paiement de 10 000 FCFA enregistré.');

        $html = $reponse->json('html');
        $this->assertStringContainsString('Reçu de paiement', $html);
        $this->assertTrue($credit->fresh()->echeances()->where('statut', 'payee')->exists());
        $this->assertSame(20000, (int) $credit->fresh()->reste_a_payer);

        // Aucun flash : sans rechargement, le reçu s'afficherait plus tard.
        $this->assertFalse(session()->has('success'));
        $this->assertFalse(session()->has('recu_credit'));
    }

    public function test_credit_report_en_json_renvoie_la_fiche(): void
    {
        $credit = $this->credit();
        $echeance = $credit->echeances()->orderBy('numero')->first();

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.credits.echeances.reporter', [$credit, $echeance]), [
                'date_prevue' => now()->addDays(10)->toDateString(),
            ], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Échéance reportée au '.now()->addDays(10)->format('d/m/Y').'.');

        $this->assertStringContainsString('Échéancier', $reponse->json('html'));
    }

    public function test_credit_reechelonnement_et_suppression_en_json(): void
    {
        $credit = $this->credit();

        $this->actingAs($this->admin)
            ->post(route('dashboard.credits.reechelonner', $credit), [
                'nb_echeances' => 2,
                'frequence' => 'mensuelle',
            ], self::JSON)
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertSame(2, $credit->fresh()->nb_echeances);

        // Suppression : redirection vers la liste.
        $this->actingAs($this->admin)
            ->post(route('dashboard.credits.destroy', $credit), ['_method' => 'DELETE'], self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Crédit supprimé.')
            ->assertJsonPath('redirect', route('dashboard.credits.index'));

        $this->assertDatabaseMissing('credits', ['id' => $credit->id]);
    }

    public function test_credit_parametres_en_json_renvoie_un_message_sans_fragment(): void
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.credits.parametres.store'), [
                'credit_plafond_defaut' => 50000,
                'credit_relance_active' => 1,
            ], self::JSON)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Paramètres du module crédits enregistrés.')
            ->assertJsonMissingPath('html');

        $this->assertSame(50000, (int) $this->institut->fresh()->credit_plafond_defaut);
    }

    public function test_la_fiche_credit_expose_la_zone_ajax(): void
    {
        $credit = $this->credit();

        $reponse = $this->actingAs($this->admin)->get(route('dashboard.credits.show', $credit))->assertOk();

        $reponse->assertSee('data-credits-zone class="space-y-5"', false);
        $reponse->assertSee("maelyaAjax.page('[data-credits-zone]')", false);
        $reponse->assertDontSee('maelya-retour', false);
        $reponse->assertSee('data-ajax', false);
    }

    // ── Fiche vente ───────────────────────────────────────────────────────────

    public function test_vente_annulation_en_json_renvoie_la_fiche(): void
    {
        $vente = Vente::create([
            'institut_id' => $this->institut->id,
            'user_id' => $this->admin->id,
            'numero' => 'V-'.uniqid(),
            'total' => 5000,
            'montant_paye' => 5000,
            'mode_paiement' => 'cash',
            'statut' => 'validee',
        ]);

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.ventes.annuler', $vente), ['motif_annulation' => 'Erreur de caisse'], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Vente annulée : stock restauré et points reversés.');

        $this->assertStringContainsString('Vente annulée', $reponse->json('html'));
        $this->assertSame('annulee', $vente->fresh()->statut);
        $this->assertFalse(session()->has('success'));
    }

    public function test_vente_avoir_en_json_renvoie_la_fiche(): void
    {
        $vente = Vente::create([
            'institut_id' => $this->institut->id,
            'user_id' => $this->admin->id,
            'numero' => 'V-'.uniqid(),
            'total' => 5000,
            'montant_paye' => 5000,
            'mode_paiement' => 'cash',
            'statut' => 'validee',
        ]);

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.ventes.avoirs.store', $vente), [
                'montant' => 1000,
                'motif' => 'Geste commercial',
            ], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertStringContainsString('Avoir', $reponse->json('message'));
    }

    public function test_vente_avoir_en_json_refuse_un_depassement_en_422(): void
    {
        $vente = Vente::create([
            'institut_id' => $this->institut->id,
            'user_id' => $this->admin->id,
            'numero' => 'V-'.uniqid(),
            'total' => 5000,
            'montant_paye' => 5000,
            'mode_paiement' => 'cash',
            'statut' => 'validee',
        ]);

        $this->actingAs($this->admin)
            ->post(route('dashboard.ventes.avoirs.store', $vente), ['montant' => 20000], self::JSON)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['montant']);
    }

    public function test_la_fiche_vente_expose_la_zone_ajax(): void
    {
        $vente = Vente::create([
            'institut_id' => $this->institut->id,
            'user_id' => $this->admin->id,
            'numero' => 'V-'.uniqid(),
            'total' => 5000,
            'montant_paye' => 5000,
            'mode_paiement' => 'cash',
            'statut' => 'validee',
        ]);

        $reponse = $this->actingAs($this->admin)->get(route('dashboard.ventes.show', $vente))->assertOk();

        $reponse->assertSee('data-vente-zone class="max-w-5xl mx-auto space-y-6 px-3 sm:px-4"', false);
        $reponse->assertSee("maelyaAjax.page('[data-vente-zone]')", false);
        $reponse->assertDontSee('maelya-retour', false);
        $reponse->assertSee('data-ajax', false);
    }

    // ── Bons de commande ──────────────────────────────────────────────────────

    public function test_bon_reception_en_json_met_a_jour_le_stock_et_renvoie_la_fiche(): void
    {
        $bon = $this->bon();
        $ligne = $bon->lignes()->first();
        $stockAvant = $ligne->produit->stock;

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.bons-commande.recevoir', $bon), [
                'recus' => [$ligne->id => 5],
            ], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Réception enregistrée et stock mis à jour.');

        $this->assertSame('recu_partiel', $bon->fresh()->statut);
        $this->assertSame($stockAvant + 5, $ligne->produit->fresh()->stock);
        $this->assertStringContainsString('Reçu partiellement', $reponse->json('html'));
        $this->assertFalse(session()->has('success'));
    }

    public function test_bon_envoyer_annuler_et_supprimer_en_json(): void
    {
        $bon = $this->bon();

        $this->actingAs($this->admin)
            ->post(route('dashboard.bons-commande.annuler', $bon), [], self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Bon de commande annulé.');

        $this->assertSame('annule', $bon->fresh()->statut);

        // Suppression : redirection vers la liste (l'action n'existait pas).
        $this->actingAs($this->admin)
            ->post(route('dashboard.bons-commande.destroy', $bon), ['_method' => 'DELETE'], self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Bon de commande supprimé.')
            ->assertJsonPath('redirect', route('dashboard.bons-commande.index'));

        $this->assertDatabaseMissing('bons_commande', ['id' => $bon->id]);
    }

    public function test_la_fiche_bon_expose_la_zone_ajax(): void
    {
        $bon = $this->bon();

        $reponse = $this->actingAs($this->admin)->get(route('dashboard.bons-commande.show', $bon))->assertOk();

        $reponse->assertSee('data-bon-zone class="space-y-4"', false);
        $reponse->assertSee("maelyaAjax.page('[data-bon-zone]')", false);
        $reponse->assertDontSee('maelya-retour', false);
        $reponse->assertSee('data-ajax', false);
    }

    // ── Commandes boutique ────────────────────────────────────────────────────

    public function test_commande_statut_en_json_depuis_la_fiche_renvoie_la_fiche(): void
    {
        Mail::fake();
        $commande = $this->commande(['statut' => 'nouvelle']);

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.boutique.commandes.statut', $commande), ['statut' => 'acceptee'], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Statut de la commande mis à jour avec succès.');

        $this->assertSame('acceptee', $commande->fresh()->statut);
        $this->assertStringContainsString('Acceptée', $reponse->json('html'));
        $this->assertFalse(session()->has('success'));
    }

    public function test_commande_statut_en_json_depuis_la_liste_renvoie_la_liste(): void
    {
        Mail::fake();
        $commande = $this->commande(['statut' => 'nouvelle']);

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.boutique.commandes.statut', $commande).'?fragment=index', ['statut' => 'acceptee'], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('cible', ['type' => 'commande', 'id' => $commande->id, 'etat' => 'modifiee']);

        $html = $reponse->json('html');
        $this->assertStringContainsString('data-commande="'.$commande->id.'"', $html);
        $this->assertStringContainsString('Commandes boutique', $html);
    }

    public function test_actions_groupees_de_la_liste_renvoient_la_liste_et_le_bon_message(): void
    {
        Mail::fake();
        $commande = $this->commande(['statut' => 'nouvelle']);

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.boutique.commandes.actions-groupees'), [
                'ids' => [$commande->id],
                'action' => 'accepter',
            ], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            // `pluriel()` porte déjà le nombre : pas de « 1 1 commande traitée ».
            ->assertJsonPath('message', '1 commande traitée.');

        $this->assertSame('acceptee', $commande->fresh()->statut);
        $this->assertStringContainsString('data-commande="'.$commande->id.'"', $reponse->json('html'));
    }

    public function test_les_boutons_d_action_groupee_portent_le_champ_action(): void
    {
        $this->commande(['statut' => 'nouvelle']);

        $html = $this->actingAs($this->admin)
            ->get(route('dashboard.boutique.commandes.index'))
            ->assertOk()
            ->getContent();

        // `new FormData(form)` ignore le bouton de soumission : le helper JS le
        // transmet explicitement (`e.submitter`), encore faut-il qu'il soit nommé.
        $this->assertMatchesRegularExpression('/<button type="submit" name="action" value="accepter"/', $html);
        $this->assertMatchesRegularExpression('/<button type="submit" name="action" value="refuser"/', $html);
    }

    public function test_commande_transition_interdite_renvoie_422_en_json(): void
    {
        $commande = $this->commande(['statut' => 'nouvelle']);

        $this->actingAs($this->admin)
            ->post(route('dashboard.boutique.commandes.statut', $commande), ['statut' => 'livree'], self::JSON)
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'Cette transition de statut n\'est pas autorisée.');

        $this->assertSame('nouvelle', $commande->fresh()->statut);
    }

    public function test_commande_paiement_notes_et_suppression_en_json(): void
    {
        Mail::fake();
        $commande = $this->commande(['statut' => 'livree']);

        $this->actingAs($this->admin)
            ->post(route('dashboard.boutique.commandes.notes', $commande), ['notes_admin' => 'Client pressé'], self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Notes mises à jour avec succès.');

        $this->assertSame('Client pressé', $commande->fresh()->notes_admin);

        $this->actingAs($this->admin)
            ->post(route('dashboard.boutique.commandes.payer', $commande), [], self::JSON)
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertTrue((bool) $commande->fresh()->payee);

        $commande->update(['statut' => 'annulee']);

        $this->actingAs($this->admin)
            ->post(route('dashboard.boutique.commandes.destroy', $commande), ['_method' => 'DELETE'], self::JSON)
            ->assertOk()
            ->assertJsonPath('redirect', route('dashboard.boutique.commandes.index'));
    }

    public function test_les_ecrans_commandes_boutique_exposent_la_zone_ajax(): void
    {
        $commande = $this->commande(['statut' => 'nouvelle']);

        $liste = $this->actingAs($this->admin)->get(route('dashboard.boutique.commandes.index'))->assertOk();
        $liste->assertSee('data-commandes-zone class="space-y-8"', false);
        $liste->assertSee("maelyaAjax.page('[data-commandes-zone]', { apres:", false);
        $liste->assertDontSee('maelya-retour', false);
        $liste->assertSee('data-ajax', false);
        $liste->assertSee('data-fragment="index"', false);

        $fiche = $this->actingAs($this->admin)->get(route('dashboard.boutique.commandes.show', $commande))->assertOk();
        $fiche->assertSee('data-commande-zone class="space-y-8"', false);
        $fiche->assertSee("maelyaAjax.page('[data-commande-zone]')", false);
        $fiche->assertDontSee('maelya-retour', false);
        $fiche->assertSee('data-ajax', false);
    }

    // ── Fiche RDV ─────────────────────────────────────────────────────────────

    public function test_fiche_rdv_expose_la_zone_et_les_actions_ajax(): void
    {
        $rdv = \App\Models\RendezVous::create([
            'institut_id' => $this->institut->id,
            'client_nom' => 'Awa Test',
            'debut_le' => now()->addDay()->setHour(10)->setMinute(0)->setSecond(0),
            'duree_minutes' => 30,
            'statut' => 'en_attente',
        ]);

        $reponse = $this->actingAs($this->admin)->get(route('dashboard.rdv.show', $rdv))->assertOk();

        $reponse->assertSee('data-rdv-zone class="max-w-2xl mx-auto space-y-5"', false);
        $reponse->assertSee("maelyaAjax.page('[data-rdv-zone]')", false);
        $reponse->assertDontSee('maelya-retour', false);
        $reponse->assertSee('data-ajax', false);
    }
}
