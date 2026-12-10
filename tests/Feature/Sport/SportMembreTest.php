<?php

namespace Tests\Feature\Sport;

use App\Models\Client;
use App\Models\EtablissementType;
use App\Models\SportMembre;
use App\Models\User;
use App\Services\SportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SportMembreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');
    }

    private function adminSport(): User
    {
        EtablissementType::updateOrCreate(
            ['code' => 'salle_de_sport'],
            ['libelle' => 'Salle de sport', 'module_metier' => 'salle_de_sport', 'actif' => true, 'position' => 18]
        );

        return $this->creerAdmin([], ['type' => 'salle_de_sport']);
    }

    public function test_l_inscription_cree_le_client_et_le_numero_de_membre(): void
    {
        $user = $this->adminSport();

        $this->actingAs($user)
            ->post(route('dashboard.sport.membres.store'), [
                'prenom' => 'Awa',
                'nom' => 'Traoré',
                'telephone' => '0701020304',
                'objectif' => 'remise_en_forme',
            ])
            ->assertRedirect();

        $membre = SportMembre::first();

        $this->assertNotNull($membre);
        $this->assertSame('M-0001', $membre->numero);
        $this->assertSame('Awa', $membre->client->prenom);
        $this->assertSame('0701020304', $membre->client->telephone);
        $this->assertSame('remise_en_forme', $membre->objectif);
    }

    public function test_un_client_existant_est_reutilise_et_non_duplique(): void
    {
        $user = $this->adminSport();

        $client = Client::create([
            'institut_id' => $user->institut_id,
            'prenom' => 'Koffi',
            'nom' => 'Yao',
            'telephone' => '0505060708',
            'actif' => true,
        ]);

        $this->actingAs($user)->post(route('dashboard.sport.membres.store'), [
            'prenom' => 'Koffi',
            'nom' => 'Yao',
            'telephone' => '0505060708',
        ])->assertRedirect();

        $this->assertSame(1, Client::count());
        $this->assertSame($client->id, SportMembre::first()->client_id);
    }

    public function test_on_ne_peut_pas_inscrire_deux_fois_la_meme_personne(): void
    {
        $user = $this->adminSport();

        $donnees = ['prenom' => 'Ali', 'telephone' => '0102030405'];

        $this->actingAs($user)->post(route('dashboard.sport.membres.store'), $donnees);
        $this->actingAs($user)
            ->post(route('dashboard.sport.membres.store'), $donnees)
            ->assertSessionHas('error');

        $this->assertSame(1, SportMembre::count());
    }

    public function test_la_fiche_d_un_membre_d_un_autre_etablissement_est_introuvable(): void
    {
        $user = $this->adminSport();

        $this->actingAs($user)->post(route('dashboard.sport.membres.store'), ['prenom' => 'Awa', 'telephone' => '0700']);
        $membre = SportMembre::first();

        $autre = $this->adminSport();

        $this->actingAs($autre)
            ->get(route('dashboard.sport.membres.show', $membre))
            ->assertNotFound();
    }

    public function test_la_fiche_membre_s_affiche_avec_ses_informations(): void
    {
        $user = $this->adminSport();

        $this->actingAs($user)->post(route('dashboard.sport.membres.store'), [
            'prenom' => 'Fatou',
            'nom' => 'Bamba',
            'telephone' => '0777888999',
            'niveau' => 'debutant',
        ]);

        $membre = SportMembre::first();

        $this->actingAs($user)
            ->get(route('dashboard.sport.membres.show', $membre))
            ->assertOk()
            ->assertSee('Fatou')
            ->assertSee('M-0001')
            ->assertSee('Débutant');
    }

    public function test_la_recherche_ajax_renvoie_les_membres_actifs(): void
    {
        $user = $this->adminSport();

        $this->actingAs($user)->post(route('dashboard.sport.membres.store'), [
            'prenom' => 'Moussa',
            'telephone' => '0555444333',
        ]);

        $this->actingAs($user)
            ->getJson(route('dashboard.sport.membres.recherche', ['q' => 'Mous']))
            ->assertOk()
            ->assertJsonFragment(['nom' => 'Moussa', 'numero' => 'M-0001'])
            ->assertJsonFragment(['telephone' => '0555444333']);
    }

    public function test_un_membre_ne_peut_pas_etre_cree_sans_telephone(): void
    {
        $user = $this->adminSport();

        $this->actingAs($user)
            ->post(route('dashboard.sport.membres.store'), [
                'prenom' => 'Franck',
                'nom' => 'Vlehi',
            ])
            ->assertSessionHasErrors('telephone');

        $this->assertSame(0, SportMembre::count());
        $this->assertSame(0, Client::count());
    }

    public function test_la_creation_rapide_refuse_un_membre_sans_telephone(): void
    {
        $user = $this->adminSport();

        $this->actingAs($user)
            ->postJson(route('dashboard.sport.membres.rapide'), [
                'prenom' => 'Franck',
                'nom' => 'Vlehi',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('telephone');

        $this->assertSame(0, Client::count());
    }

    public function test_le_service_refuse_un_membre_sans_telephone(): void
    {
        $user = $this->adminSport();

        $this->expectException(\InvalidArgumentException::class);

        app(SportService::class)->creerMembre(['prenom' => 'Franck'], $user);
    }
}
