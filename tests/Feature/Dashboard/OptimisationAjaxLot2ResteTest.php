<?php

namespace Tests\Feature\Dashboard;

use App\Models\Client;
use App\Models\ClientPhoto;
use App\Models\CodeReduction;
use App\Models\Institut;
use App\Models\ProgrammeFidelite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Optimisation AJAX — lot 2 (dernière partie) : fiche client (photos, carte de
 * fidélité), fidélité, mes établissements et remises & avoirs.
 *
 * Chaque test frappe le chemin JSON : c'est lui qui re-rend les partiels
 * `_show` / `_index`, rendus seuls.
 */
class OptimisationAjaxLot2ResteTest extends TestCase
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

    private function client(string $prenom = 'Awa', string $nom = 'Kone'): Client
    {
        return Client::create([
            'institut_id' => $this->institut->id,
            'type_client' => 'personne_physique',
            'prenom' => $prenom,
            'nom' => $nom,
            'telephone' => '0700'.random_int(100000, 999999),
            'actif' => true,
            'points_fidelite' => 0,
        ]);
    }

    // ── Fiche client : photos et carte de fidélité ────────────────────────────

    public function test_fiche_client_ajout_puis_suppression_de_photo_en_json(): void
    {
        Storage::fake('public');

        $client = $this->client();

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.clients.photos.store', $client), [
                'photos' => [UploadedFile::fake()->image('avant.jpg')],
                'type' => 'autre',
            ], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true)->assertJsonPath('message', 'Fichier ajouté.');

        $photo = ClientPhoto::where('client_id', $client->id)->firstOrFail();
        $html = $reponse->json('html');
        $this->assertStringContainsString('data-client="'.$client->id.'"', $html);
        // La photo ajoutée est bien présente dans le fragment re-rendu.
        $this->assertStringContainsString($photo->url, $html);

        $suppression = $this->actingAs($this->admin)
            ->delete(route('dashboard.clients.photos.destroy', [$client, $photo]), [], self::JSON);

        $suppression->assertOk()->assertJsonPath('message', 'Fichier supprimé.');
        $this->assertStringNotContainsString($photo->url, $suppression->json('html'));
        $this->assertDatabaseMissing('client_photos', ['id' => $photo->id]);
    }

    public function test_fiche_client_regenerer_la_carte_de_fidelite_renvoie_la_fiche(): void
    {
        $client = $this->client('Koffi', 'Yao');
        $ancien = 'ancien-token-fidelite';
        $client->forceFill(['fidelite_token' => $ancien])->save();

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.clients.fidelite.regenerer', $client), [], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);

        $this->assertNotSame($ancien, $client->fresh()->fidelite_token);
        $this->assertStringContainsString('Koffi Yao', $reponse->json('html'));
        $this->assertStringContainsString('data-client="'.$client->id.'"', $reponse->json('html'));
    }

    // ── Programme de fidélité ─────────────────────────────────────────────────

    public function test_fidelite_enregistrer_le_programme_renvoie_la_page(): void
    {
        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.fidelite.configurer'), [
                'actif' => 1,
                'tranche_fcfa' => 1000,
                'points_par_tranche' => 1,
                'seuil_recompense' => 50,
                'type_recompense' => 'pourcentage',
                'valeur_recompense' => 10,
            ], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);

        $this->assertStringContainsString('Programme de fidélité', $reponse->json('html'));
        $this->assertStringContainsString('data-fidelite-zone', $this->actingAs($this->admin)->get(route('dashboard.fidelite.index'))->getContent());
    }

    public function test_fidelite_ajuster_les_points_d_un_client_en_json(): void
    {
        ProgrammeFidelite::create([
            'institut_id' => $this->institut->id,
            'actif' => true,
            'tranche_fcfa' => 1000,
            'points_par_tranche' => 1,
            'seuil_recompense' => 50,
            'type_recompense' => 'pourcentage',
            'valeur_recompense' => 10,
        ]);

        $client = $this->client();
        $client->forceFill(['points_fidelite' => 20])->save();

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.fidelite.ajuster', $client), [
                'points' => 10,
                'description' => 'Geste commercial',
            ], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('+10 points pour Awa Kone. Solde : 30 pts.', $reponse->json('message'));

        $this->assertStringContainsString('Awa Kone', $reponse->json('html'));
    }

    // ── Mes établissements ────────────────────────────────────────────────────

    public function test_mes_etablissements_basculer_la_vitrine_renvoie_la_liste(): void
    {
        $reponse = $this->actingAs($this->admin)
            ->patch(route('dashboard.mes-instituts.vitrine', $this->institut), [], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);

        $this->assertTrue((bool) $this->institut->fresh()->vitrine_active);
        $this->assertStringContainsString('data-institut="'.$this->institut->id.'"', $reponse->json('html'));
    }

    public function test_mes_etablissements_reservation_refusee_sans_vitrine(): void
    {
        $this->institut->forceFill(['vitrine_active' => false, 'reservation_en_ligne' => false])->save();

        $this->actingAs($this->admin)
            ->patch(route('dashboard.mes-instituts.reservation', $this->institut), [], self::JSON)
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        $this->assertFalse((bool) $this->institut->fresh()->reservation_en_ligne);
    }

    // ── Remises & Avoirs : codes de réduction ─────────────────────────────────

    private function payloadCode(string $code = 'PROMO10'): array
    {
        return [
            'code' => $code,
            'description' => 'Offre de lancement',
            'type' => 'pourcentage',
            'valeur' => 10,
            'limite_utilisation' => 50,
        ];
    }

    public function test_code_de_reduction_creation_puis_bascule_puis_suppression_en_json(): void
    {
        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.codes-reduction.store'), $this->payloadCode(), self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);

        $code = CodeReduction::where('code', 'PROMO10')->firstOrFail();

        $this->assertSame(['type' => 'code', 'id' => $code->id, 'etat' => 'nouvelle'], $reponse->json('cible'));
        $this->assertStringContainsString('data-code="'.$code->id.'"', $reponse->json('html'));
        // La carte des codes est renvoyée pour la modale d'édition (le bloc JSON n'est pas rejoué).
        $this->assertSame('PROMO10', $reponse->json('donnees.'.$code->id.'.code'));

        $this->actingAs($this->admin)
            ->patch(route('dashboard.codes-reduction.toggle', $code), [], self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Code désactivé.');

        $this->assertFalse((bool) $code->fresh()->actif);

        $this->actingAs($this->admin)
            ->delete(route('dashboard.codes-reduction.destroy', $code), [], self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Code supprimé.');

        $this->assertDatabaseMissing('codes_reduction', ['id' => $code->id]);
    }

    public function test_code_de_reduction_duplique_et_lot_en_json(): void
    {
        $code = CodeReduction::create([
            'institut_id' => $this->institut->id,
            'code' => 'PROMO20',
            'description' => 'Offre',
            'type' => 'montant_fixe',
            'valeur' => 500,
            'limite_utilisation' => 10,
            'nb_utilisations' => 0,
            'actif' => true,
        ]);

        $reponse = $this->actingAs($this->admin)
            ->post(route('dashboard.codes-reduction.dupliquer', $code), [], self::JSON);

        $reponse->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('PROMO20-COPIE', $reponse->json('html'));

        $lot = $this->actingAs($this->admin)
            ->post(route('dashboard.codes-reduction.generer'), [
                'quantite' => 3,
                'prefixe' => 'NOEL',
                'type' => 'pourcentage',
                'valeur' => 15,
                'limite_utilisation' => 1,
            ], self::JSON);

        $lot->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(3, CodeReduction::where('code', 'like', 'NOEL-%')->count());
        $this->assertStringContainsString('NOEL', $lot->json('html'));
    }
}
