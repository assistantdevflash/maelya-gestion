<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Présélection du pays du formulaire d'inscription d'après l'adresse IP.
 */
class InscriptionPaysIpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function demanderPaysAvecIp(string $ip)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->getJson(route('inscription.pays'));
    }

    public function test_le_pays_est_deduit_de_l_adresse_ip(): void
    {
        Http::fake([
            'get.geojs.io/*' => Http::response(['country' => 'SN', 'name' => 'Senegal']),
        ]);

        $this->demanderPaysAvecIp('41.82.0.1')
            ->assertOk()
            ->assertJson(['pays' => 'Sénégal']);

        Http::assertSent(fn ($requete) => str_contains($requete->url(), '/country/41.82.0.1.json'));
    }

    public function test_un_pays_hors_afrique_de_l_ouest_renvoie_autre(): void
    {
        Http::fake([
            'get.geojs.io/*' => Http::response(['country' => 'FR', 'name' => 'France']),
        ]);

        $this->demanderPaysAvecIp('8.8.8.8')
            ->assertOk()
            ->assertJson(['pays' => 'Autre']);
    }

    public function test_une_ip_privee_ne_fait_aucun_appel_externe(): void
    {
        Http::fake();

        $this->demanderPaysAvecIp('127.0.0.1')
            ->assertOk()
            ->assertJson(['pays' => null]);

        Http::assertNothingSent();
    }

    public function test_une_api_indisponible_renvoie_null_sans_erreur(): void
    {
        Http::fake([
            'get.geojs.io/*' => Http::response('Service indisponible', 503),
        ]);

        $this->demanderPaysAvecIp('41.82.0.1')
            ->assertOk()
            ->assertJson(['pays' => null]);
    }

    public function test_le_resultat_est_mis_en_cache_par_ip(): void
    {
        Http::fake([
            'get.geojs.io/*' => Http::response(['country' => 'CI']),
        ]);

        $this->demanderPaysAvecIp('41.207.10.10')->assertJson(['pays' => "Côte d'Ivoire"]);
        $this->demanderPaysAvecIp('41.207.10.10')->assertJson(['pays' => "Côte d'Ivoire"]);

        Http::assertSentCount(1);
    }

    public function test_la_page_inscription_charge_la_detection_par_ip(): void
    {
        $this->get(route('inscription'))
            ->assertOk()
            // @js() échappe les « / » en « \/ » dans la chaîne JavaScript.
            ->assertSee('inscription\/pays', false)
            ->assertSee('paysModifie', false);
    }

    public function test_un_pays_deja_saisi_desactive_la_detection_par_ip(): void
    {
        $this->from(route('inscription'))
            ->followingRedirects()
            ->post(route('inscription.store'), ['pays' => 'Sénégal'])
            ->assertOk()
            ->assertSee('paysModifie: true', false)
            ->assertSee('value="Sénégal" selected', false);
    }

    public function test_le_service_worker_ne_met_pas_en_cache_la_detection_par_ip(): void
    {
        $sw = file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString(
            "url.pathname === '/inscription/pays'",
            $sw,
            'La réponse dépend de l\'IP du visiteur : elle ne doit jamais être servie depuis le cache.'
        );
    }

    public function test_la_route_pays_est_reservee_aux_invites(): void
    {
        $admin = $this->creerAdmin();

        $this->actingAs($admin)
            ->getJson(route('inscription.pays'))
            ->assertRedirect();
    }
}
