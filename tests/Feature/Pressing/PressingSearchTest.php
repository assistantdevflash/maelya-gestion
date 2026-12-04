<?php

namespace Tests\Feature\Pressing;

use App\Models\EtablissementType;
use App\Models\PressingDepot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PressingSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');
    }

    private function adminPressing(): User
    {
        EtablissementType::updateOrCreate(
            ['code' => 'pressing'],
            [
                'libelle' => 'Pressing / Laverie',
                'module_metier' => 'pressing',
                'actif' => true,
                'position' => 12,
            ]
        );

        return $this->creerAdmin([], ['type' => 'pressing']);
    }

    private function creerDepot(User $user, array $attributs = []): PressingDepot
    {
        return PressingDepot::create(array_merge([
            'institut_id' => $user->institut_id,
            'user_id' => $user->id,
            'numero' => 'P-261204-9999',
            'code_retrait' => 'AP3B7U',
            'statut' => 'depose',
            'statut_paiement' => 'impaye',
            'date_depot' => now(),
            'date_retrait_prevue' => now()->addDay(),
            'montant_total' => 2000,
            'montant_paye' => 1000,
        ], $attributs));
    }

    public function test_la_recherche_globale_trouve_un_depot_par_code_retrait(): void
    {
        $user = $this->adminPressing();
        $depot = $this->creerDepot($user);

        $this->actingAs($user)
            ->getJson(route('dashboard.search', ['q' => 'AP3B7U']))
            ->assertOk()
            ->assertJsonFragment([
                'cle' => 'pressings',
                'titre' => 'Dépôts pressing',
            ])
            ->assertJsonFragment([
                'id' => $depot->id,
                'label' => 'Dépôt #P-261204-9999 — AP3B7U',
                'url' => route('dashboard.pressing.depots.show', $depot),
            ]);
    }

    public function test_la_recherche_par_code_retrait_est_insensible_a_la_casse(): void
    {
        $user = $this->adminPressing();
        $this->creerDepot($user);

        $this->actingAs($user)
            ->getJson(route('dashboard.search', ['q' => 'ap3b7u']))
            ->assertOk()
            ->assertJsonFragment(['cle' => 'pressings']);
    }

    public function test_un_etablissement_sans_module_ne_recoit_pas_de_resultat_pressing(): void
    {
        $user = $this->creerAdmin(); // salon_coiffure

        $this->actingAs($user)
            ->getJson(route('dashboard.search', ['q' => 'AP3B7U']))
            ->assertOk()
            ->assertJsonMissing(['cle' => 'pressings']);
    }
}
