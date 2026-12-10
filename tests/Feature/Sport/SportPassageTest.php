<?php

namespace Tests\Feature\Sport;

use App\Models\EtablissementType;
use App\Models\SportAbonnement;
use App\Models\SportFormule;
use App\Models\SportMembre;
use App\Models\SportPassage;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SportPassageTest extends TestCase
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

    private function membre(User $user): SportMembre
    {
        $this->actingAs($user)->post(route('dashboard.sport.membres.store'), [
            'prenom' => 'Awa',
            'telephone' => '0700'.random_int(100000, 999999),
        ]);

        return SportMembre::latest('created_at')->first();
    }

    private function abonnement(User $user, SportMembre $membre, ?int $seances = null, int $prix = 25000): SportAbonnement
    {
        $formule = SportFormule::create([
            'institut_id' => $user->institut_id,
            'nom' => $seances === null ? 'Mensuel' : $seances.' séances',
            'type' => $seances === null ? 'mois' : 'carnet',
            'duree_jours' => 30,
            'nb_seances' => $seances,
            'prix' => $prix,
            'actif' => true,
        ]);

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'comptant',
        ]);

        return SportAbonnement::latest('created_at')->first();
    }

    private function formuleSeance(User $user, int $prix = 2000): SportFormule
    {
        return SportFormule::create([
            'institut_id' => $user->institut_id,
            'nom' => 'Séance à l’unité',
            'type' => 'seance',
            'duree_jours' => 1,
            'nb_seances' => 1,
            'prix' => $prix,
            'actif' => true,
        ]);
    }

    public function test_un_abonnement_valide_couvre_l_entree_sans_vente(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $abonnement = $this->abonnement($user, $membre, 10);
        $this->formuleSeance($user);

        $this->actingAs($user)->post(route('dashboard.sport.passages.store'), [
            'membre_id' => $membre->id,
        ])->assertSessionHas('success');

        $passage = SportPassage::first();

        $this->assertSame('abonnement', $passage->type);
        $this->assertSame(0, (int) $passage->montant);
        $this->assertSame('sans_objet', $passage->statut_paiement);
        $this->assertSame($abonnement->id, $passage->abonnement_id);
        $this->assertSame(1, (int) $abonnement->fresh()->seances_utilisees);
        $this->assertSame(0, Vente::where('sport_passage_id', $passage->id)->count(), 'Une entrée couverte ne crée pas de vente');
    }

    public function test_un_abonnement_epuise_bascule_en_seance_a_l_unite(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $abonnement = $this->abonnement($user, $membre, 1);
        $this->formuleSeance($user, 2000);

        $abonnement->update(['seances_utilisees' => 1]);

        $this->actingAs($user)->post(route('dashboard.sport.passages.store'), [
            'membre_id' => $membre->id,
        ]);

        $passage = SportPassage::first();

        $this->assertSame('seance', $passage->type);
        $this->assertSame(2000, (int) $passage->montant);
        $this->assertSame('impaye', $passage->statut_paiement);
        $this->assertSame(0, Vente::where('sport_passage_id', $passage->id)->count());
    }

    public function test_une_seance_a_l_unite_encaissee_cree_une_vente(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $this->formuleSeance($user, 3000);

        $this->actingAs($user)->post(route('dashboard.sport.passages.store'), [
            'membre_id' => $membre->id,
            'mode' => 'mobile_money',
        ])->assertSessionHas('success');

        $passage = SportPassage::first();
        $vente = Vente::where('sport_passage_id', $passage->id)->first();

        $this->assertNotNull($vente);
        $this->assertSame(3000, (int) $vente->total);
        $this->assertSame('mobile_money', $vente->mode_paiement);
        $this->assertSame('solde', $passage->fresh()->statut_paiement);
        $this->assertSame($vente->id, $passage->fresh()->vente_id);
    }

    public function test_le_reste_du_d_un_passage_peut_etre_encaisse_plus_tard(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $this->formuleSeance($user, 5000);

        $this->actingAs($user)->post(route('dashboard.sport.passages.store'), ['membre_id' => $membre->id]);
        $passage = SportPassage::first();

        $this->actingAs($user)->post(route('dashboard.sport.passages.paiement', $passage), [
            'montant' => 2000,
            'mode' => 'cash',
        ])->assertSessionHas('success');

        $this->assertSame('partiel', $passage->fresh()->statut_paiement);

        $this->actingAs($user)->post(route('dashboard.sport.passages.paiement', $passage), [
            'montant' => 3000,
            'mode' => 'cash',
        ]);

        $this->assertSame('solde', $passage->fresh()->statut_paiement);
        $this->assertSame(2, Vente::where('sport_passage_id', $passage->id)->count());
    }

    public function test_annuler_un_passage_recredite_la_seance(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $abonnement = $this->abonnement($user, $membre, 10);

        $this->actingAs($user)->post(route('dashboard.sport.passages.store'), ['membre_id' => $membre->id]);

        $passage = SportPassage::first();
        $this->assertSame(1, (int) $abonnement->fresh()->seances_utilisees);

        $this->actingAs($user)->post(route('dashboard.sport.passages.annuler', $passage))->assertSessionHas('success');

        $this->assertNotNull($passage->fresh()->annule_le);
        $this->assertSame(0, (int) $abonnement->fresh()->seances_utilisees);
    }

    public function test_un_passage_encaisse_ne_peut_pas_etre_annule(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $this->formuleSeance($user, 3000);

        $this->actingAs($user)->post(route('dashboard.sport.passages.store'), [
            'membre_id' => $membre->id,
            'mode' => 'cash',
        ]);

        $passage = SportPassage::first();

        $this->actingAs($user)
            ->post(route('dashboard.sport.passages.annuler', $passage))
            ->assertSessionHas('error');

        $this->assertNull($passage->fresh()->annule_le);
    }
}
