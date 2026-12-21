<?php

namespace Tests\Feature\Dashboard;

use App\Models\Devis;
use App\Models\Facture;
use App\Models\PlanAbonnement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Lot AJAX — fiches « Devis » et « Facture ».
 *
 * Chaque action de la fiche (statut, email, transformation, suppression,
 * paiement, relance, pied de page, annulation) renvoie, en JSON, la fiche
 * re-rendue par la même vue partielle que le rendu initial. Sans en-tête JSON,
 * la redirection + flash historiques sont conservés.
 */
class DevisFacturesAjaxTest extends TestCase
{
    use RefreshDatabase;

    private const JSON = ['Accept' => 'application/json'];

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->creerAdmin(['role' => 'admin']);

        // Le module devis/factures est une fonctionnalité payante : on aligne
        // l'abonnement sur un plan qui la porte (comme en production).
        $plan = PlanAbonnement::create([
            'nom' => 'Ultra', 'slug' => 'ultra', 'duree_type' => 'mensuel',
            'duree_jours' => 30, 'prix' => 10000, 'actif' => true,
        ]);
        $this->admin->abonnements()->update(['plan_id' => $plan->id]);
    }

    private function creerDevis(array $payload = []): Devis
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.devis.store'), array_merge([
                'client_prenom' => 'Awa',
                'client_nom' => 'Traoré',
                'client_telephone' => '0701020304',
                'client_email' => 'awa@example.com',
                'date_creation' => now()->toDateString(),
                'date_expiration' => now()->addDays(30)->toDateString(),
                'lignes' => json_encode([[
                    'designation' => 'Coupe homme',
                    'quantite' => 2,
                    'prix_unitaire' => 5000,
                ]]),
                'tva_applicable' => 0,
            ], $payload))
            ->assertRedirect();

        return Devis::withoutGlobalScopes()->orderByDesc('numero')->firstOrFail();
    }

    private function creerFacture(array $payload = []): Facture
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.factures.store'), array_merge([
                'client_prenom' => 'Awa',
                'client_nom' => 'Traoré',
                'client_telephone' => '0701020304',
                'client_email' => 'awa@example.com',
                'date_emission' => now()->toDateString(),
                'date_echeance' => now()->addDays(30)->toDateString(),
                'lignes' => json_encode([[
                    'designation' => 'Coupe homme',
                    'quantite' => 2,
                    'prix_unitaire' => 5000,
                ]]),
                'tva_applicable' => 0,
            ], $payload))
            ->assertRedirect();

        return Facture::withoutGlobalScopes()->orderByDesc('numero')->firstOrFail();
    }

    // ── Devis ─────────────────────────────────────────────────────────────────

    public function test_devis_statut_en_json_renvoie_la_fiche_et_le_message(): void
    {
        $devis = $this->creerDevis();

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.devis.statut', $devis), ['statut' => 'accepte'], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Devis marqué comme accepté.');

        $this->assertSame('accepte', $devis->fresh()->statut);
        $this->assertNotNull($devis->fresh()->date_acceptation);

        // La fiche re-rendue porte le nouveau statut et plus les boutons de décision.
        $html = $reponse->json('html');
        $this->assertStringContainsString('Accepté', $html);
        $this->assertStringNotContainsString('Marquer accepté', $html);
        $this->assertStringContainsString($devis->numero, $html);

        // Aucun flash : sans rechargement, il s'afficherait plus tard.
        $this->assertFalse(session()->has('success'));
    }

    public function test_devis_statut_en_json_refuse_un_devis_deja_facture(): void
    {
        $devis = $this->creerDevis();
        $this->actingAs($this->admin)->post(route('dashboard.devis.transformer', $devis))->assertRedirect();
        $devis->refresh();

        $this->actingAs($this->admin)
            ->post(route('dashboard.devis.statut', $devis), ['statut' => 'refuse'], self::JSON)
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'Ce devis a déjà été transformé en facture.')
            ->assertJsonMissingPath('html');

        $this->assertSame('accepte', $devis->fresh()->statut);
    }

    public function test_devis_transformer_en_json_renvoie_la_redirection_vers_la_facture(): void
    {
        $devis = $this->creerDevis();

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.devis.transformer', $devis), [], self::JSON);

        $facture = Facture::withoutGlobalScopes()->where('devis_id', $devis->id)->firstOrFail();

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Facture créée à partir du devis.')
            ->assertJsonPath('redirect', route('dashboard.factures.show', ['facture' => $facture->id]))
            ->assertJsonMissingPath('html');
    }

    public function test_devis_envoyer_email_en_json_renvoie_la_fiche(): void
    {
        Mail::fake();
        $devis = $this->creerDevis();

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.devis.envoyer-email', $devis), [], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Devis envoyé par email à Awa Traoré.');

        // Un brouillon envoyé par email passe au statut « envoyé ».
        $this->assertSame('envoye', $devis->fresh()->statut);
        $this->assertStringContainsString('Envoyé', $reponse->json('html'));
    }

    public function test_devis_envoyer_email_sans_adresse_renvoie_un_refus(): void
    {
        $devis = $this->creerDevis(['client_email' => null]);
        $devis->update(['client_email' => null]);

        $this->actingAs($this->admin)
            ->post(route('dashboard.devis.envoyer-email', $devis), [], self::JSON)
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'Aucune adresse email pour ce client.');
    }

    public function test_devis_destroy_en_json_renvoie_la_redirection_vers_la_liste(): void
    {
        $devis = $this->creerDevis();

        $this->actingAs($this->admin)
            ->post(route('dashboard.devis.destroy', $devis), ['_method' => 'DELETE'], self::JSON)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Devis supprimé.')
            ->assertJsonPath('redirect', route('dashboard.devis.index'));

        $this->assertDatabaseMissing('devis', ['id' => $devis->id]);
    }

    // ── Facture ───────────────────────────────────────────────────────────────

    public function test_facture_paiement_en_json_renvoie_la_fiche_a_jour(): void
    {
        $facture = $this->creerFacture();

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.factures.payer', $facture), [
                'montant' => 4000,
                'mode_paiement' => 'especes',
                'date_paiement' => now()->toDateString(),
            ], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Paiement enregistré.');

        $this->assertSame('partiellement_payee', $facture->fresh()->statut);
        $this->assertSame(4000, (int) $facture->fresh()->montant_paye);

        // Le reste à payer de la modale de paiement suit le paiement enregistré.
        $html = $reponse->json('html');
        $this->assertStringContainsString('Partiel', $html);
        $this->assertStringContainsString('max="6000"', $html);
        $this->assertFalse(session()->has('success'));
    }

    public function test_facture_paiement_en_json_renvoie_422_si_le_montant_depasse_le_reste(): void
    {
        $facture = $this->creerFacture();

        $this->actingAs($this->admin)
            ->post(route('dashboard.factures.payer', $facture), [
                'montant' => 999999,
                'mode_paiement' => 'especes',
                'date_paiement' => now()->toDateString(),
            ], self::JSON)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['montant'])
            ->assertJsonMissingPath('html');

        $this->assertSame(0, (int) $facture->fresh()->montant_paye);
    }

    public function test_facture_paiement_en_json_refuse_une_facture_annulee(): void
    {
        $facture = $this->creerFacture();
        $facture->update(['statut' => 'annulee']);

        $this->actingAs($this->admin)
            ->post(route('dashboard.factures.payer', $facture), [
                'montant' => 1000,
                'mode_paiement' => 'especes',
                'date_paiement' => now()->toDateString(),
            ], self::JSON)
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'Cette facture est annulée : aucun paiement ne peut y être ajouté.');
    }

    public function test_facture_marquer_payee_en_json_renvoie_la_fiche(): void
    {
        $facture = $this->creerFacture();

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.factures.marquer-payee', $facture), [], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Facture marquée payée. Vente créée.');

        $this->assertSame('payee', $facture->fresh()->statut);
        $this->assertStringContainsString('Payée', $reponse->json('html'));
    }

    public function test_facture_marquer_payee_en_json_refuse_une_facture_deja_payee(): void
    {
        $facture = $this->creerFacture();
        $this->actingAs($this->admin)->post(route('dashboard.factures.marquer-payee', $facture))->assertRedirect();

        $this->actingAs($this->admin)
            ->post(route('dashboard.factures.marquer-payee', $facture), [], self::JSON)
            ->assertStatus(422)
            ->assertJsonPath('message', 'Cette facture est déjà payée.');
    }

    public function test_facture_annuler_en_json_renvoie_la_fiche(): void
    {
        $facture = $this->creerFacture();

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.factures.annuler', $facture), [], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Facture annulée.');

        $this->assertSame('annulee', $facture->fresh()->statut);
        $html = $reponse->json('html');
        $this->assertStringContainsString('Annulée', $html);
        $this->assertStringNotContainsString('Enregistrer un paiement', $html);
    }

    public function test_facture_relancer_en_json_renvoie_la_fiche(): void
    {
        Mail::fake();
        $facture = $this->creerFacture();

        $this->actingAs($this->admin)
            ->post(route('dashboard.factures.relancer', $facture), [], self::JSON)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Relance envoyée à awa@example.com.');

        $this->assertDatabaseHas('facture_relances', ['facture_id' => $facture->id, 'palier' => 'manuel']);
    }

    public function test_facture_envoyer_email_sans_adresse_renvoie_un_refus(): void
    {
        $facture = $this->creerFacture();
        $facture->update(['client_email' => null]);
        $facture->client->update(['email' => null]);

        $this->actingAs($this->admin)
            ->post(route('dashboard.factures.envoyer-email', $facture), [], self::JSON)
            ->assertStatus(422)
            ->assertJsonPath('message', 'Aucune adresse email pour ce client.');
    }

    public function test_facture_pied_page_en_json_renvoie_la_fiche(): void
    {
        $facture = $this->creerFacture();

        $reponse = $this->actingAs($this->admin)
            ->patch(route('dashboard.factures.pied-page', $facture), [
                'pied_page_afficher' => 1,
                'pied_page_texte' => 'Merci de votre confiance',
            ], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Pied de page mis à jour.');

        $this->assertSame('Merci de votre confiance', $facture->fresh()->pied_page_texte);
        $this->assertStringContainsString('Merci de votre confiance', $reponse->json('html'));
    }

    // ── Repli sans JavaScript ─────────────────────────────────────────────────

    public function test_sans_javascript_les_actions_redirigent_toujours(): void
    {
        Mail::fake();
        $devis = $this->creerDevis();
        $facture = $this->creerFacture();

        $this->actingAs($this->admin)
            ->post(route('dashboard.devis.statut', $devis), ['statut' => 'accepte'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($this->admin)
            ->post(route('dashboard.factures.payer', $facture), [
                'montant' => 1000,
                'mode_paiement' => 'especes',
                'date_paiement' => now()->toDateString(),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($this->admin)
            ->post(route('dashboard.factures.annuler', $facture))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($this->admin)
            ->patch(route('dashboard.factures.pied-page', $facture), ['pied_page_afficher' => 0])
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    // ── Pages ─────────────────────────────────────────────────────────────────

    public function test_la_fiche_devis_expose_la_zone_et_les_actions_ajax(): void
    {
        $devis = $this->creerDevis();

        $reponse = $this->actingAs($this->admin)->get(route('dashboard.devis.show', $devis))->assertOk();

        $reponse->assertSee('data-devis-zone class="space-y-6"', false);
        $reponse->assertDontSee('maelya-retour', false);
        $reponse->assertSee('maelyaAjax.toast(', false);
        $reponse->assertSee('x-data="devisPage"', false);
        $reponse->assertSee('data-ajax', false);
        // Les actions qui changent de page partent par la même modale.
        $reponse->assertSee('data-fermer="#modal-transformer"', false);
        $reponse->assertSee('data-fermer="#modal-supprimer"', false);
        $reponse->assertSee('function openModal', false);
    }

    public function test_la_fiche_facture_expose_la_zone_et_les_actions_ajax(): void
    {
        $facture = $this->creerFacture();

        $reponse = $this->actingAs($this->admin)->get(route('dashboard.factures.show', $facture))->assertOk();

        $reponse->assertSee('data-facture-zone class="space-y-6"', false);
        $reponse->assertDontSee('maelya-retour', false);
        $reponse->assertSee('maelyaAjax.toast(', false);
        $reponse->assertSee('x-data="facturePage"', false);
        $reponse->assertSee('data-ajax', false);
        // La modale de paiement se referme d'elle-même une fois le paiement pris.
        $reponse->assertSee('data-fermer="#modal-paiement"', false);
        $reponse->assertSee('data-fermer="#modal-annuler"', false);
        $reponse->assertSee('data-fermer="#modal-marquer-payee"', false);
        $reponse->assertSee('function openModal', false);
    }
}
