<?php

namespace Tests\Feature\Sport;

use App\Models\EtablissementType;
use App\Models\SportCours;
use App\Models\SportCoursInscription;
use App\Models\SportMembre;
use App\Models\SportPassage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SportCoursTest extends TestCase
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

    private function membre(User $user, string $prenom = 'Awa'): SportMembre
    {
        $this->actingAs($user)->post(route('dashboard.sport.membres.store'), [
            'prenom' => $prenom,
            'telephone' => '0700'.random_int(100000, 999999),
        ]);

        return SportMembre::orderByDesc('numero')->first();
    }

    private function cours(User $user, int $capacite = 2): SportCours
    {
        $this->actingAs($user)->post(route('dashboard.sport.cours.store'), [
            'nom' => 'Crossfit',
            'jour_semaine' => now()->isoWeekday(),
            'heure_debut' => '18:00',
            'duree_minutes' => 45,
            'capacite' => $capacite,
        ]);

        return SportCours::orderByDesc('created_at')->orderByDesc('id')->first();
    }

    public function test_un_cours_peut_etre_cree_et_apparait_au_planning(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user);

        $this->assertSame('Crossfit', $cours->nom);
        $this->assertSame('18:00 – 18:45', $cours->horaires);

        $this->actingAs($user)
            ->get(route('dashboard.sport.cours.index'))
            ->assertOk()
            ->assertSee('Crossfit');
    }

    public function test_un_membre_peut_etre_inscrit_a_une_seance(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user);
        $membre = $this->membre($user);

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), [
            'membre_id' => $membre->id,
            'date_seance' => now()->toDateString(),
        ])->assertSessionHas('success');

        $inscription = SportCoursInscription::first();

        $this->assertSame('inscrit', $inscription->statut);
        $this->assertSame($cours->id, $inscription->cours_id);
        $this->assertSame($membre->id, $inscription->membre_id);
    }

    public function test_la_capacite_du_cours_est_respectee(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user, 1);
        $premier = $this->membre($user, 'Awa');
        $second = $this->membre($user, 'Koffi');

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), [
            'membre_id' => $premier->id,
            'date_seance' => now()->toDateString(),
        ]);

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), [
            'membre_id' => $second->id,
            'date_seance' => now()->toDateString(),
        ])->assertSessionHas('error');

        $this->assertSame(1, SportCoursInscription::count());
    }

    public function test_un_membre_ne_peut_pas_etre_inscrit_deux_fois_a_la_meme_seance(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user);
        $membre = $this->membre($user);

        $donnees = ['membre_id' => $membre->id, 'date_seance' => now()->toDateString()];

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), $donnees);
        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), $donnees)->assertSessionHas('error');

        $this->assertSame(1, SportCoursInscription::count());
    }

    public function test_marquer_present_cree_un_pointage_de_type_cours(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user);
        $membre = $this->membre($user);

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), [
            'membre_id' => $membre->id,
            'date_seance' => now()->toDateString(),
        ]);

        $inscription = SportCoursInscription::first();

        $this->actingAs($user)->post(route('dashboard.sport.cours.presence', $inscription), [
            'statut' => 'present',
        ])->assertSessionHas('success');

        $inscription->refresh();
        $passage = SportPassage::find($inscription->passage_id);

        $this->assertSame('present', $inscription->statut);
        $this->assertNotNull($passage);
        $this->assertSame('cours', $passage->type);
        $this->assertSame($membre->id, $passage->membre_id);
    }

    public function test_marquer_absent_libere_la_place(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user, 1);
        $premier = $this->membre($user, 'Awa');
        $second = $this->membre($user, 'Koffi');

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), [
            'membre_id' => $premier->id,
            'date_seance' => now()->toDateString(),
        ]);

        $inscription = SportCoursInscription::first();

        $this->actingAs($user)->post(route('dashboard.sport.cours.presence', $inscription), ['statut' => 'absent']);

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), [
            'membre_id' => $second->id,
            'date_seance' => now()->toDateString(),
        ])->assertSessionHas('success');

        $this->assertSame(2, SportCoursInscription::count());
        $this->assertSame('absent', $inscription->fresh()->statut);
    }
}
