<?php

namespace Tests\Feature\Lavage;

use App\Mail\LavageCarnetSuivi;
use App\Models\CategoriePrestation;
use App\Models\EtablissementType;
use App\Models\LavageAbonnement;
use App\Models\LavagePassage;
use App\Models\Prestation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Fiche PDF d'un carnet de lavage et envoi du lien de suivi au client.
 */
class LavageCarnetFicheTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');

        EtablissementType::updateOrCreate(
            ['code' => 'lavage_auto'],
            ['libelle' => 'Lavage auto', 'module_metier' => 'lavage_auto', 'actif' => true, 'position' => 11]
        );

        $this->admin = $this->creerAdmin([], ['type' => 'lavage_auto']);
    }

    private function creerCarnet(array $surcharges = []): LavageAbonnement
    {
        $this->actingAs($this->admin)->post(route('dashboard.lavage.abonnements.store'), array_merge([
            'vehicule_plaque' => 'CR 100 NT',
            'client_nom' => 'Awa Traoré',
            'client_telephone' => '0709090909',
            'libelle' => 'Carnet 10 lavages',
            'nb_lavages' => 10,
            'prix_total' => 20000,
            'mode_paiement' => 'cash',
        ], $surcharges))->assertSessionHas('success');

        return LavageAbonnement::latest('created_at')->firstOrFail();
    }

    private function consommer(User $user, LavageAbonnement $abonnement): LavagePassage
    {
        $formule = Prestation::create([
            'institut_id' => $user->institut_id,
            'categorie_id' => CategoriePrestation::firstOrCreate(
                ['institut_id' => $user->institut_id, 'nom' => 'Lavage auto'],
                ['ordre' => 0]
            )->id,
            'nom' => 'Lavage complet',
            'prix' => 2500,
            'actif' => true,
        ]);

        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => $abonnement->vehicule->plaque,
            'lignes' => [['prestation_id' => $formule->id, 'quantite' => 1]],
            'abonnement_id' => $abonnement->id,
            'mode_paiement' => 'cash',
        ])->assertRedirect();

        return LavagePassage::latest('created_at')->firstOrFail();
    }

    public function test_la_fiche_carnet_est_generee_en_pdf(): void
    {
        $abonnement = $this->creerCarnet();
        $this->consommer($this->admin, $abonnement);

        $reponse = $this->actingAs($this->admin)
            ->get(route('dashboard.lavage.abonnements.fiche', $abonnement));

        $reponse->assertOk();
        $reponse->assertHeader('content-type', 'application/pdf');

        $contenu = $reponse->streamedContent() ?: $reponse->getContent();
        $this->assertStringStartsWith('%PDF', $contenu);
    }

    public function test_la_fiche_contient_l_historique_de_consommation(): void
    {
        $abonnement = $this->creerCarnet();
        $passage = $this->consommer($this->admin, $abonnement);

        $html = view('pdf.lavage-carnet', ['abonnement' => $abonnement->fresh([
            'client', 'vehicule', 'prestation', 'institut',
            'utilisations.passage.lignes', 'utilisations.user',
        ])])->render();

        $this->assertStringContainsString('Carnet 10 lavages', $html);
        $this->assertStringContainsString('Historique de consommation (1)', $html);
        $this->assertStringContainsString('#'.$passage->numero, $html);
        $this->assertStringContainsString('CR-100-NT', $html);
        $this->assertStringContainsString('9', $html); // solde restant
    }

    public function test_la_fiche_reste_valide_sans_aucune_consommation(): void
    {
        $abonnement = $this->creerCarnet();

        $this->actingAs($this->admin)
            ->get(route('dashboard.lavage.abonnements.fiche', $abonnement))
            ->assertOk();
    }

    public function test_la_page_carnet_propose_l_impression_et_l_envoi_du_lien(): void
    {
        $abonnement = $this->creerCarnet();

        $this->actingAs($this->admin)
            ->get(route('dashboard.lavage.abonnements.show', $abonnement))
            ->assertOk()
            ->assertSee('Imprimer la fiche')
            ->assertSee('Lien de suivi client')
            ->assertSee('Envoyer le lien')
            ->assertSee(route('dashboard.lavage.abonnements.fiche', $abonnement));
    }

    public function test_le_lien_public_signe_affiche_le_solde_et_l_historique(): void
    {
        $abonnement = $this->creerCarnet();
        $passage = $this->consommer($this->admin, $abonnement);

        $url = URL::signedRoute('lavage.carnet.public', ['abonnement' => $abonnement->id]);

        $this->get($url)
            ->assertOk()
            ->assertSee('Carnet 10 lavages')
            ->assertSee('Lavages restants')
            ->assertSee('#'.$passage->numero);
    }

    public function test_le_lien_public_sans_signature_est_refuse(): void
    {
        $abonnement = $this->creerCarnet();

        $this->get(route('lavage.carnet.public', ['abonnement' => $abonnement->id]))
            ->assertForbidden();
    }

    public function test_le_lien_de_suivi_est_envoye_par_email(): void
    {
        Mail::fake();

        $abonnement = $this->creerCarnet();

        $this->actingAs($this->admin)
            ->post(route('dashboard.lavage.abonnements.envoyer-lien', $abonnement), [
                'email' => 'client@exemple.ci',
            ])
            ->assertSessionHas('success');

        Mail::assertSent(LavageCarnetSuivi::class, function (LavageCarnetSuivi $mail) use ($abonnement) {
            return $mail->hasTo('client@exemple.ci')
                && $mail->abonnement->id === $abonnement->id
                && str_contains($mail->lien, '/lavage/carnet/'.$abonnement->id)
                && str_contains($mail->lien, 'signature=');
        });
    }

    public function test_l_envoi_exige_une_adresse_valide(): void
    {
        Mail::fake();

        $abonnement = $this->creerCarnet();

        $this->actingAs($this->admin)
            ->post(route('dashboard.lavage.abonnements.envoyer-lien', $abonnement), ['email' => 'pas-un-email'])
            ->assertSessionHasErrors('email');

        Mail::assertNothingSent();
    }

    public function test_l_adresse_utilisee_est_memorisee_sur_la_fiche_client(): void
    {
        Mail::fake();

        $abonnement = $this->creerCarnet();

        $this->actingAs($this->admin)
            ->post(route('dashboard.lavage.abonnements.envoyer-lien', $abonnement), [
                'email' => 'awa@exemple.ci',
            ])
            ->assertSessionHas('success');

        $this->assertSame('awa@exemple.ci', $abonnement->client->fresh()->email);

        // Le champ est pré-rempli au prochain affichage.
        $this->actingAs($this->admin)
            ->get(route('dashboard.lavage.abonnements.show', $abonnement))
            ->assertOk()
            ->assertSee('awa@exemple.ci');
    }

    public function test_un_utilisateur_sans_module_ne_peut_pas_envoyer_le_lien(): void
    {
        $abonnement = $this->creerCarnet();

        $autre = $this->creerAdmin([], ['type' => 'salon_coiffure']);

        $this->actingAs($autre)
            ->post(route('dashboard.lavage.abonnements.envoyer-lien', $abonnement), ['email' => 'x@exemple.ci'])
            ->assertNotFound();
    }
}
