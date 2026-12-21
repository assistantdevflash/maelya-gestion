<?php

namespace Tests\Feature\Dashboard;

use App\Models\Abonnement;
use App\Models\RendezVous;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Lot AJAX — page « Rendez-vous ».
 *
 * Les actions rapides de la liste (confirmer, terminer, annuler) renvoient, en
 * JSON et avec `fragment=index`, le fragment `_contenu` re-rendu + la cible à
 * mettre en évidence. Sans ces conditions (fiche du RDV, sans JavaScript), la
 * redirection + flash historiques sont conservés.
 */
class RdvAjaxTest extends TestCase
{
    use RefreshDatabase;

    private const JSON = ['Accept' => 'application/json'];

    private function creerAdminAvecRdv(): User
    {
        $user = $this->creerAdmin();

        // Expire le plan actuel (slug aléatoire sans rdv)
        $user->abonnements()->update(['statut' => 'expire']);

        $plan = $this->creerPlan(['slug' => 'premium', 'nom' => 'Premium']);

        Abonnement::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'montant' => 10000,
            'periode' => 'mensuel',
            'statut' => 'actif',
            'debut_le' => now(),
            'expire_le' => now()->addDays(30),
        ]);

        return $user->fresh();
    }

    private function creerRdv(User $user, array $attrs = []): RendezVous
    {
        $this->actingAs($user);

        return RendezVous::create(array_merge([
            'client_nom' => 'Awa Test',
            'debut_le' => now()->addDay()->setHour(10)->setMinute(0)->setSecond(0),
            'duree_minutes' => 30,
            'statut' => 'en_attente',
        ], $attrs));
    }

    private function poster(User $user, RendezVous $rdv, string $route): TestResponse
    {
        return $this->actingAs($user)->post(
            route($route, $rdv).'?fragment=index',
            [],
            self::JSON
        );
    }

    // ── Confirmer ─────────────────────────────────────────────────────────────

    public function test_confirmer_en_json_renvoie_le_fragment_et_la_cible(): void
    {
        Mail::fake();
        $user = $this->creerAdminAvecRdv();
        $rdv = $this->creerRdv($user, ['client_email' => 'awa@test.com']);

        $reponse = $this->poster($user, $rdv, 'dashboard.rdv.confirmer');

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Rendez-vous confirmé. Le client a été prévenu par e-mail.');

        $this->assertSame('confirme', $rdv->fresh()->statut);
        $this->assertSame(
            ['type' => 'rdv', 'id' => $rdv->id, 'etat' => 'modifiee'],
            $reponse->json('cible')
        );
        $this->assertStringContainsString('data-rdv="'.$rdv->id.'"', $reponse->json('html'));
        $this->assertStringContainsString('Confirmé', $reponse->json('html'));
        // Aucun flash : sans rechargement, il s'afficherait plus tard.
        $this->assertFalse(session()->has('success'));
    }

    public function test_confirmer_en_json_refuse_un_rdv_annule(): void
    {
        $user = $this->creerAdminAvecRdv();
        $rdv = $this->creerRdv($user, ['statut' => 'annule']);

        $this->poster($user, $rdv, 'dashboard.rdv.confirmer')
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'Un rendez-vous annulé ne peut pas être confirmé.');

        $this->assertSame('annule', $rdv->fresh()->statut);
    }

    // ── Terminer ──────────────────────────────────────────────────────────────

    public function test_terminer_en_json_renvoie_le_fragment(): void
    {
        Mail::fake();
        $user = $this->creerAdminAvecRdv();
        $rdv = $this->creerRdv($user, ['statut' => 'confirme']);

        $reponse = $this->poster($user, $rdv, 'dashboard.rdv.terminer');

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Rendez-vous marqué comme terminé.');

        $this->assertSame('termine', $rdv->fresh()->statut);
        $this->assertSame(
            ['type' => 'rdv', 'id' => $rdv->id, 'etat' => 'modifiee'],
            $reponse->json('cible')
        );
        // Le badge « Terminé » apparaît et les actions disparaissent.
        $html = $reponse->json('html');
        $this->assertStringContainsString('Terminé', $html);
        $this->assertStringNotContainsString(route('dashboard.rdv.annuler', $rdv), $html);
    }

    // ── Annuler ───────────────────────────────────────────────────────────────

    public function test_annuler_en_json_renvoie_le_fragment(): void
    {
        Mail::fake();
        $user = $this->creerAdminAvecRdv();
        $rdv = $this->creerRdv($user, ['client_email' => null]);

        $reponse = $this->poster($user, $rdv, 'dashboard.rdv.annuler');

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Rendez-vous annulé.');

        $this->assertSame('annule', $rdv->fresh()->statut);
        $this->assertStringContainsString('Annulé', $reponse->json('html'));
    }

    // ── Filtres & cloisonnement ───────────────────────────────────────────────

    public function test_le_fragment_respecte_les_filtres_de_la_page(): void
    {
        Mail::fake();
        $user = $this->creerAdminAvecRdv();
        $rdv = $this->creerRdv($user, ['client_nom' => 'Awa Filtrée', 'statut' => 'en_attente']);
        $this->creerRdv($user, [
            'client_nom' => 'Zoro Hors Filtre',
            'debut_le' => now()->addDays(3)->setHour(11)->setMinute(0)->setSecond(0),
            'statut' => 'en_attente',
        ]);

        // La page est filtrée sur « awa » et la période « tous » : la réponse
        // reste filtrée et la période est conservée.
        $reponse = $this->actingAs($user)->post(
            route('dashboard.rdv.confirmer', $rdv).'?fragment=index&filtre=tous&q=awa',
            [],
            self::JSON
        );

        $reponse->assertOk();
        $html = $reponse->json('html');
        $this->assertStringContainsString('Awa Filtrée', $html);
        $this->assertStringNotContainsString('Zoro Hors Filtre', $html);
        $this->assertStringContainsString('name="filtre" value="tous"', $html);
        $this->assertStringContainsString('name="q" value="awa"', $html);
    }

    public function test_le_fragment_ne_contient_que_l_etablissement_courant(): void
    {
        Mail::fake();
        $user = $this->creerAdminAvecRdv();
        $autre = $this->creerAdminAvecRdv();

        $this->creerRdv($autre, ['client_nom' => 'RDV Autre Institut']);
        $rdv = $this->creerRdv($user, ['client_nom' => 'RDV Ici']);

        $reponse = $this->actingAs($user)->post(
            route('dashboard.rdv.confirmer', $rdv).'?fragment=index&filtre=tous',
            [],
            self::JSON
        );

        $reponse->assertOk();
        $html = $reponse->json('html');
        $this->assertStringContainsString('RDV Ici', $html);
        $this->assertStringNotContainsString('RDV Autre Institut', $html);
    }

    // ── Fiche du RDV : son propre fragment ────────────────────────────────────

    public function test_sans_fragment_index_la_fiche_rdv_renvoie_son_fragment(): void
    {
        Mail::fake();
        $user = $this->creerAdminAvecRdv();
        $rdv = $this->creerRdv($user, ['client_email' => null]);

        // Fiche du RDV en AJAX : le fragment est celui de la fiche (`_show`).
        $reponse = $this->actingAs($user)
            ->post(route('dashboard.rdv.annuler', $rdv), [], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Rendez-vous annulé.');

        // Fragment de la fiche (et non celui de la liste).
        $this->assertStringContainsString('Retour aux RDV', $reponse->json('html'));
        // Le RDV annulé n'affiche plus le bloc d'actions.
        $this->assertStringNotContainsString('Confirmer le rendez-vous', $reponse->json('html'));
        $this->assertSame('annule', $rdv->fresh()->statut);
    }

    public function test_sans_javascript_les_actions_redirigent_toujours(): void
    {
        Mail::fake();
        $user = $this->creerAdminAvecRdv();
        $rdv = $this->creerRdv($user, ['client_email' => null]);

        $this->actingAs($user)
            ->post(route('dashboard.rdv.annuler', $rdv))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($user)
            ->post(route('dashboard.rdv.terminer', $rdv))
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    // ── Page ──────────────────────────────────────────────────────────────────

    public function test_la_page_expose_la_zone_et_les_formulaires_ajax(): void
    {
        $user = $this->creerAdminAvecRdv();
        $rdv = $this->creerRdv($user);

        $reponse = $this->actingAs($user)->get(route('dashboard.rdv.index', ['filtre' => 'tous']))->assertOk();

        // La zone porte l'espacement des sections (sinon tout s'affiche collé).
        $reponse->assertSee('data-rdv-zone class="space-y-5"', false);
        // Les retours d'action passent par le toast global (pas de bandeau en tête de page).
        $reponse->assertDontSee('maelya-retour', false);
        $reponse->assertSee('maelyaAjax.toast(', false);
        $reponse->assertSee('x-data="rdvPage"', false);
        $reponse->assertSee('data-ajax data-fragment="index"', false);
        $reponse->assertSee('data-rdv="'.$rdv->id.'"', false);
    }
}
