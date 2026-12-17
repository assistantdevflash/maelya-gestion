<?php

namespace Tests\Feature\Auth;

use App\Mail\BienvenueMaelya;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTypesEtablissement();
    }

    private array $donneesValides = [
        'nom_institut' => 'Salon Beauté Awa',
        'type_institut' => 'salon_coiffure',
        'pays' => "Côte d'Ivoire",
        'ville' => 'Abidjan',
        'telephone_institut' => '0102030405',
        'prenom' => 'Awa',
        'nom_famille' => 'Koné',
        'email' => 'awa@example.com',
        'telephone' => '0707070707',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'cgu' => '1',
    ];

    public function test_page_inscription_est_accessible(): void
    {
        $this->get(route('inscription'))
            ->assertOk();
    }

    public function test_les_champs_ville_et_telephone_sont_empiles_sur_mobile(): void
    {
        $this->get(route('inscription'))
            ->assertOk()
            ->assertSee('grid grid-cols-1 sm:grid-cols-2 gap-3', false);
    }

    public function test_le_passage_d_etape_anime_la_hauteur_sans_glissement_lateral(): void
    {
        $this->get(route('inscription'))
            ->assertOk()
            ->assertSee('hauteurEtapes', false)
            ->assertSee('col-start-1 row-start-1 self-start', false)
            ->assertDontSee('-translate-x-4', false);
    }

    public function test_la_carte_du_formulaire_est_elargie(): void
    {
        $this->get(route('inscription'))
            ->assertOk()
            ->assertSee('w-full max-w-xl', false);
    }

    public function test_inscription_cree_user_et_institut(): void
    {
        Mail::fake();

        $this->post(route('inscription.store'), $this->donneesValides)
            ->assertRedirect(route('dashboard.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'awa@example.com',
            'prenom' => 'Awa',
            'nom_famille' => 'Koné',
            'role' => 'admin',
        ]);

        $this->assertDatabaseHas('instituts', [
            'nom' => 'Salon Beauté Awa',
            'ville' => 'Abidjan',
        ]);
    }

    public function test_inscription_cree_abonnement_essai_14_jours(): void
    {
        Mail::fake();

        $this->creerPlan(['slug' => 'essai', 'duree_jours' => 14]);

        $this->post(route('inscription.store'), $this->donneesValides);

        $user = User::where('email', 'awa@example.com')->first();

        $this->assertNotNull($user);
        $this->assertDatabaseHas('abonnements', [
            'user_id' => $user->id,
            'statut' => 'actif',
        ]);
    }

    public function test_inscription_connecte_automatiquement(): void
    {
        Mail::fake();

        $this->post(route('inscription.store'), $this->donneesValides);

        $user = User::where('email', 'awa@example.com')->first();
        $this->assertAuthenticatedAs($user);
    }

    public function test_inscription_envoie_email_bienvenue(): void
    {
        Mail::fake();

        $this->post(route('inscription.store'), $this->donneesValides);

        Mail::assertSent(BienvenueMaelya::class, function ($mail) {
            return $mail->hasTo('awa@example.com');
        });
    }

    public function test_inscription_echoue_si_email_deja_pris(): void
    {
        Mail::fake();

        // Créer un utilisateur avec cet email d'abord
        $this->creerAdmin(['email' => 'awa@example.com']);

        $this->post(route('inscription.store'), $this->donneesValides)
            ->assertSessionHasErrors(['email']);
    }

    public function test_inscription_echoue_si_champs_requis_manquants(): void
    {
        $this->post(route('inscription.store'), [])
            ->assertSessionHasErrors(['nom_institut', 'type_institut', 'ville', 'prenom', 'nom_famille', 'email', 'password', 'cgu']);
    }

    public function test_inscription_echoue_si_cgu_non_acceptees(): void
    {
        $data = $this->donneesValides;
        unset($data['cgu']);

        $this->post(route('inscription.store'), $data)
            ->assertSessionHasErrors(['cgu']);
    }

    public function test_inscription_echoue_si_mots_de_passe_differents(): void
    {
        $data = array_merge($this->donneesValides, ['password_confirmation' => 'AutreMotDePasse!']);

        $this->post(route('inscription.store'), $data)
            ->assertSessionHasErrors(['password']);
    }

    public function test_ancienne_route_register_redirige_vers_inscription(): void
    {
        $this->get('/register')->assertRedirect(route('inscription'));
        $this->post('/register')->assertRedirect(route('inscription'));
    }

    public function test_inscription_refuse_un_remplissage_du_honeypot(): void
    {
        Mail::fake();

        $this->post(route('inscription.store'), array_merge($this->donneesValides, [
            'website' => 'https://spam.example',
        ]))->assertSessionHasErrors(['website']);

        $this->assertDatabaseMissing('users', ['email' => 'awa@example.com']);
    }

    public function test_inscription_sans_plan_essai_ne_promet_pas_d_essai(): void
    {
        Mail::fake();

        $this->post(route('inscription.store'), $this->donneesValides)
            ->assertRedirect(route('dashboard.index'));

        $user = User::where('email', 'awa@example.com')->first();
        $this->assertNotNull($user);
        $this->assertDatabaseMissing('abonnements', ['user_id' => $user->id]);
        $this->assertStringNotContainsString('essai', (string) session('success'));
    }

    public function test_inscription_essai_annonce_la_duree_du_plan(): void
    {
        Mail::fake();
        $this->creerPlan(['slug' => 'essai', 'duree_jours' => 14]);

        $this->post(route('inscription.store'), $this->donneesValides)
            ->assertRedirect(route('dashboard.index'));

        $user = User::where('email', 'awa@example.com')->first();
        $this->assertSame(14, $user->abonnementActif?->joursRestants());
        $this->assertStringContainsString('14 jours', (string) session('success'));
    }

    public function test_inscription_trouve_le_plan_essai_par_son_type(): void
    {
        Mail::fake();
        $this->creerPlan(['slug' => 'decouverte', 'duree_type' => 'essai', 'duree_jours' => 7]);

        $this->post(route('inscription.store'), $this->donneesValides)
            ->assertRedirect(route('dashboard.index'));

        $user = User::where('email', 'awa@example.com')->first();
        $this->assertSame(7, $user->abonnementActif?->joursRestants());
    }

    public function test_inscription_reussit_meme_si_l_envoi_des_emails_echoue(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP indisponible'));

        $this->post(route('inscription.store'), $this->donneesValides)
            ->assertRedirect(route('dashboard.index'));

        $this->assertDatabaseHas('users', ['email' => 'awa@example.com']);
    }

    public function test_erreur_de_code_parrainage_reste_sur_l_etape_2(): void
    {
        Mail::fake();

        $response = $this->from(route('inscription'))
            ->followingRedirects()
            ->post(route('inscription.store'), array_merge($this->donneesValides, [
                'code_parrainage' => 'ZZZZZ',
            ]));

        $response->assertOk()
            ->assertSee('Ce code est invalide ou n\'existe pas.')
            ->assertSee('step: 2', false);
    }

    public function test_lien_de_parrainage_ouvre_le_champ_code(): void
    {
        $this->get(route('inscription', ['ref' => 'ABC123']))
            ->assertOk()
            ->assertSee('showParrain: true', false);
    }

    public function test_inscription_exige_le_pays_et_le_telephone(): void
    {
        $donnees = $this->donneesValides;
        unset($donnees['pays'], $donnees['telephone_institut']);

        $this->post(route('inscription.store'), $donnees)
            ->assertSessionHasErrors(['pays', 'telephone_institut']);

        $this->assertDatabaseMissing('users', ['email' => 'awa@example.com']);
    }

    public function test_inscription_refuse_un_pays_hors_liste(): void
    {
        $this->post(route('inscription.store'), array_merge($this->donneesValides, ['pays' => 'France']))
            ->assertSessionHasErrors(['pays']);

        $this->assertDatabaseMissing('users', ['email' => 'awa@example.com']);
    }

    public function test_inscription_refuse_un_telephone_invalide(): void
    {
        $this->post(route('inscription.store'), array_merge($this->donneesValides, ['telephone_institut' => 'abc']))
            ->assertSessionHasErrors(['telephone_institut']);

        $this->assertDatabaseMissing('users', ['email' => 'awa@example.com']);
    }

    public function test_inscription_enregistre_le_pays_et_prefixe_le_telephone(): void
    {
        Mail::fake();

        $this->post(route('inscription.store'), array_merge($this->donneesValides, [
            'pays' => 'Sénégal',
            'telephone_institut' => '77 123 45 67',
        ]))->assertRedirect(route('dashboard.index'));

        $this->assertDatabaseHas('instituts', [
            'nom' => 'Salon Beauté Awa',
            'pays' => 'Sénégal',
            'telephone' => '+221 77 123 45 67',
        ]);
    }

    public function test_inscription_convertit_un_numero_deja_international(): void
    {
        Mail::fake();

        $this->post(route('inscription.store'), array_merge($this->donneesValides, [
            'pays' => 'Bénin',
            'telephone_institut' => '0022991234567',
        ]))->assertRedirect(route('dashboard.index'));

        $this->assertDatabaseHas('instituts', ['telephone' => '+22991234567']);
    }

    public function test_inscription_pays_autre_conserve_le_numero_saisi(): void
    {
        Mail::fake();

        $this->post(route('inscription.store'), array_merge($this->donneesValides, [
            'pays' => 'Autre',
            'telephone_institut' => '+33 6 12 34 56 78',
        ]))->assertRedirect(route('dashboard.index'));

        $this->assertDatabaseHas('instituts', [
            'pays' => 'Autre',
            'telephone' => '+33 6 12 34 56 78',
        ]);
    }

    public function test_page_inscription_liste_les_pays_dans_l_ordre(): void
    {
        $this->get(route('inscription'))
            ->assertOk()
            ->assertSeeInOrder([
                'Bénin',
                'Burkina Faso',
                'Cap-Vert',
                "Côte d'Ivoire",
                'Gambie',
                'Ghana',
                'Guinée',
                'Guinée-Bissau',
                'Liberia',
                'Mali',
                'Niger',
                'Nigeria',
                'Sénégal',
                'Sierra Leone',
                'Togo',
                'Autre',
            ]);
    }
}
