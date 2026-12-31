<?php

namespace Tests\Feature;

use App\Mail\VoeuxNouvelAn;
use App\Models\Institut;
use App\Support\VoeuxNouvelAn as Voeux;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Vœux de nouvel an : bannière dans le tableau de bord (1er → 7 janvier) et
 * e-mail envoyé une seule fois par établissement à partir du 1er janvier.
 */
class VoeuxNouvelAnTest extends TestCase
{
    use RefreshDatabase;

    // ── Fenêtre d'affichage de la bannière ──────────────────────────────────

    public function test_la_periode_des_voeux_va_du_1er_au_7_janvier(): void
    {
        $this->assertFalse(Voeux::estActif(Carbon::parse('2026-12-31 23:59:59')));
        $this->assertTrue(Voeux::estActif(Carbon::parse('2027-01-01 00:00:00')));
        $this->assertTrue(Voeux::estActif(Carbon::parse('2027-01-07 23:59:59')));
        $this->assertFalse(Voeux::estActif(Carbon::parse('2027-01-08 00:00:00')));
    }

    public function test_la_banniere_s_affiche_dans_le_tableau_de_bord_le_1er_janvier(): void
    {
        $admin = $this->creerAdmin([], ['nom' => 'Salon Beauté Awa']);

        $this->travelTo(Carbon::parse('2027-01-01 09:00:00'));

        $this->actingAs($admin)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('Bonne année 2027')
            ->assertSee('Très bonne année')
            ->assertSee('Salon Beauté Awa')
            ->assertSee('maelya-voeux-2027-'.$admin->id, false);
    }

    public function test_la_banniere_est_absente_avant_et_apres_la_periode(): void
    {
        $admin = $this->creerAdmin();

        $this->travelTo(Carbon::parse('2026-12-31 12:00:00'));
        $this->actingAs($admin)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertDontSee('Bonne année 2027');

        $this->travelTo(Carbon::parse('2027-01-08 09:00:00'));
        $this->actingAs($admin)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertDontSee('Bonne année 2027');
    }

    // ── E-mail de vœux ───────────────────────────────────────────────────────

    public function test_l_email_contient_les_voeux_et_le_nom_de_l_etablissement(): void
    {
        $admin = $this->creerAdmin(['prenom' => 'Awa'], ['nom' => 'Salon Beauté Awa']);
        $institut = Institut::findOrFail($admin->institut_id);

        $mail = new VoeuxNouvelAn($admin, $institut, 2027);

        $this->assertSame("🎉 Bonne année 2027 — toute l'équipe de Maëlya Gestion", $mail->envelope()->subject);

        $html = $mail->render();
        $this->assertStringContainsString('Bonne année 2027', $html);
        $this->assertStringContainsString('Awa', $html);
        $this->assertStringContainsString('Salon Beauté Awa', $html);
        $this->assertStringContainsString('Accéder à mon espace', $html);
    }

    public function test_la_commande_refuse_d_envoyer_avant_le_1er_janvier(): void
    {
        Mail::fake();
        $this->creerAdmin();

        $this->travelTo(Carbon::parse('2026-12-31 10:00:00'));

        $this->artisan('voeux:nouvel-an --annee=2027')
            ->expectsOutputToContain('à partir du 1er janvier 2027')
            ->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('voeux_envoyes')->count());
    }

    public function test_la_commande_envoie_un_email_par_etablissement_le_1er_janvier(): void
    {
        Mail::fake();

        $adminA = $this->creerAdmin(['prenom' => 'Awa', 'email' => 'awa@example.com'], ['nom' => 'Salon Awa']);
        $adminB = $this->creerAdmin(['prenom' => 'Kofi', 'email' => 'kofi@example.com'], ['nom' => 'Pressing Kofi']);
        // Établissement suspendu : il ne reçoit pas les vœux.
        $inactif = $this->creerInstitut(['nom' => 'Institut Fermé', 'actif' => false]);

        $this->travelTo(Carbon::parse('2027-01-01 08:00:00'));

        $this->artisan('voeux:nouvel-an')->assertSuccessful();

        Mail::assertSent(VoeuxNouvelAn::class, 2);
        Mail::assertSent(VoeuxNouvelAn::class, fn ($mail) => $mail->hasTo('awa@example.com') && $mail->annee === 2027);
        Mail::assertSent(VoeuxNouvelAn::class, fn ($mail) => $mail->hasTo('kofi@example.com'));
        Mail::assertNotSent(VoeuxNouvelAn::class, fn ($mail) => $mail->annee !== 2027);

        $this->assertDatabaseHas('voeux_envoyes', ['institut_id' => $adminA->institut_id, 'annee' => 2027, 'user_id' => $adminA->id]);
        $this->assertDatabaseHas('voeux_envoyes', ['institut_id' => $adminB->institut_id, 'annee' => 2027, 'user_id' => $adminB->id]);
        $this->assertDatabaseMissing('voeux_envoyes', ['institut_id' => $inactif->id]);
    }

    public function test_la_commande_ne_renvoie_pas_les_voeux_une_seconde_fois(): void
    {
        Mail::fake();
        $this->creerAdmin(['email' => 'awa@example.com']);

        $this->travelTo(Carbon::parse('2027-01-01 08:00:00'));
        $this->artisan('voeux:nouvel-an')->assertSuccessful();
        Mail::assertSent(VoeuxNouvelAn::class, 1);

        // Relance le lendemain (le planificateur la lance chaque jour de janvier)
        $this->travelTo(Carbon::parse('2027-01-02 08:00:00'));
        $this->artisan('voeux:nouvel-an')->assertSuccessful();

        Mail::assertSent(VoeuxNouvelAn::class, 1);
        $this->assertSame(1, DB::table('voeux_envoyes')->count());
    }

    public function test_l_option_institut_limite_l_envoi_a_un_etablissement(): void
    {
        Mail::fake();
        $cible = $this->creerAdmin(['email' => 'cible@example.com'], ['nom' => 'Salon Cible']);
        $this->creerAdmin(['email' => 'autre@example.com'], ['nom' => 'Salon Autre']);

        $this->travelTo(Carbon::parse('2027-01-01 08:00:00'));

        $this->artisan('voeux:nouvel-an --institut='.$cible->institut_id)->assertSuccessful();

        Mail::assertSent(VoeuxNouvelAn::class, 1);
        Mail::assertSent(VoeuxNouvelAn::class, fn ($mail) => $mail->hasTo('cible@example.com'));
    }

    public function test_le_mode_simulation_n_envoie_rien_et_n_inscrit_aucune_trace(): void
    {
        Mail::fake();
        $this->creerAdmin(['email' => 'awa@example.com']);

        $this->travelTo(Carbon::parse('2027-01-01 08:00:00'));

        $this->artisan('voeux:nouvel-an --dry-run')
            ->expectsOutputToContain('[Simulation]')
            ->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('voeux_envoyes')->count());
    }

    public function test_l_option_force_permet_un_envoi_anticipe(): void
    {
        Mail::fake();
        $this->creerAdmin(['email' => 'awa@example.com']);

        $this->travelTo(Carbon::parse('2026-12-31 10:00:00'));

        $this->artisan('voeux:nouvel-an --annee=2027 --force')->assertSuccessful();

        Mail::assertSent(VoeuxNouvelAn::class, 1);
        $this->assertDatabaseHas('voeux_envoyes', ['annee' => 2027]);
    }

    public function test_un_etablissement_sans_proprietaire_est_ignore(): void
    {
        Mail::fake();

        $this->creerAdmin(['email' => 'awa@example.com']);
        // Établissement orphelin : aucun utilisateur rattaché, donc aucun destinataire.
        $orphelin = $this->creerInstitut(['nom' => 'Sans Proprio']);

        $this->travelTo(Carbon::parse('2027-01-01 08:00:00'));

        $this->artisan('voeux:nouvel-an')->assertSuccessful();

        Mail::assertSent(VoeuxNouvelAn::class, 1);
        $this->assertDatabaseMissing('voeux_envoyes', ['institut_id' => $orphelin->id]);
    }

    public function test_la_commande_est_bien_planifiee(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('voeux:nouvel-an')
            ->assertSuccessful();
    }
}
