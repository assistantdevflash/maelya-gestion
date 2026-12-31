<?php

namespace Tests\Feature\Auth;

use App\Models\Institut;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Le nom d'établissement saisi à l'inscription est contrôlé : un nom de test
 * (« Test », « azerty »…) ou le libellé du type d'activité seul est refusé,
 * aucun compte n'est créé.
 */
class InscriptionNomEtablissementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTypesEtablissement();
        Mail::fake();
    }

    private function donnees(array $surcharge = []): array
    {
        return array_merge([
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
        ], $surcharge);
    }

    public function test_un_nom_de_test_est_refuse_a_l_inscription(): void
    {
        $this->post(route('inscription.store'), $this->donnees(['nom_institut' => 'Test']))
            ->assertSessionHasErrors([
                'nom_institut' => 'Ce nom semble être un nom de test. Indiquez le nom réel de votre établissement (ex. « Salon Beauté Awa »).',
            ]);

        $this->assertSame(0, Institut::count());
        $this->assertSame(0, User::count());
    }

    public function test_le_libelle_du_type_seul_est_refuse(): void
    {
        $this->post(route('inscription.store'), $this->donnees(['nom_institut' => 'Salon de coiffure']))
            ->assertSessionHasErrors('nom_institut');

        $this->assertSame(0, Institut::count());
    }

    public function test_un_nom_trop_court_ou_sans_voyelle_est_refuse(): void
    {
        $this->post(route('inscription.store'), $this->donnees(['nom_institut' => 'Al']))
            ->assertSessionHasErrors('nom_institut');

        $this->post(route('inscription.store'), $this->donnees(['nom_institut' => 'bcd']))
            ->assertSessionHasErrors('nom_institut');

        $this->assertSame(0, Institut::count());
    }

    public function test_un_vrai_nom_passe_toujours(): void
    {
        $this->post(route('inscription.store'), $this->donnees())
            ->assertSessionMissing('errors')
            ->assertRedirect(route('dashboard.index'));

        $this->assertSame('Salon Beauté Awa', Institut::firstOrFail()->nom);
    }
}
