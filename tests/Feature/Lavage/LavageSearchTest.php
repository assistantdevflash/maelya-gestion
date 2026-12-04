<?php

namespace Tests\Feature\Lavage;

use App\Models\CategoriePrestation;
use App\Models\EtablissementType;
use App\Models\LavagePassage;
use App\Models\Prestation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LavageSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');
    }

    private function adminLavage(): User
    {
        EtablissementType::updateOrCreate(
            ['code' => 'lavage_auto'],
            ['libelle' => 'Lavage auto', 'module_metier' => 'lavage_auto', 'actif' => true, 'position' => 11]
        );

        return $this->creerAdmin([], ['type' => 'lavage_auto']);
    }

    private function creerPassage(User $user, string $plaque = 'AB 123 CD'): LavagePassage
    {
        $categorie = CategoriePrestation::firstOrCreate(
            ['institut_id' => $user->institut_id, 'nom' => 'Lavage auto'],
            ['ordre' => 0]
        );

        $prestation = Prestation::create([
            'institut_id' => $user->institut_id,
            'categorie_id' => $categorie->id,
            'nom' => 'Lavage complet',
            'prix' => 2500,
            'actif' => true,
        ]);

        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => $plaque,
            'lignes' => [['prestation_id' => $prestation->id, 'quantite' => 1]],
            'montant_paye' => 0,
        ])->assertRedirect();

        return LavagePassage::latest('created_at')->firstOrFail();
    }

    public function test_la_recherche_globale_trouve_un_lavage_par_plaque(): void
    {
        $user = $this->adminLavage();
        $passage = $this->creerPassage($user, 'AB 123 CD');

        $this->actingAs($user)
            ->getJson(route('dashboard.search', ['q' => 'AB123']))
            ->assertOk()
            ->assertJsonFragment(['cle' => 'lavages'])
            ->assertSee($passage->numero);
    }

    public function test_la_recherche_par_plaque_est_insensible_a_la_casse(): void
    {
        $user = $this->adminLavage();
        $this->creerPassage($user, 'AB 123 CD');

        $this->actingAs($user)
            ->getJson(route('dashboard.search', ['q' => 'ab123cd']))
            ->assertOk()
            ->assertJsonFragment(['cle' => 'lavages']);
    }

    public function test_un_etablissement_sans_module_ne_recoit_pas_de_resultat_lavage(): void
    {
        $user = $this->creerAdmin(); // salon

        $this->actingAs($user)
            ->getJson(route('dashboard.search', ['q' => 'AB123']))
            ->assertOk()
            ->assertJsonMissing(['cle' => 'lavages']);
    }
}
