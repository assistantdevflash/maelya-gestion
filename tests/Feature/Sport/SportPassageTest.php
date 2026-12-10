<?php

namespace Tests\Feature\Sport;

use App\Models\EtablissementType;
use App\Models\SportAbonnement;
use App\Models\SportFormule;
use App\Models\SportMembre;
use App\Models\SportPassage;
use App\Models\User;
use App\Models\Vente;
use App\Services\SportService;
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

    private function formule(User $user, int $prix = 25000, ?int $seances = null): SportFormule
    {
        return SportFormule::create([
            'institut_id' => $user->institut_id,
            'nom' => 'Abonnement '.$prix,
            'type' => 'mois',
            'duree_jours' => 30,
            'nb_seances' => $seances,
            'prix' => $prix,
            'actif' => true,
        ]);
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

    public function test_la_recette_compte_les_versements_des_ventes_a_credit(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $formule = $this->formule($user, 40000);

        // Vente comptant : compte pour le total.
        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'comptant',
        ]);

        // Vente échelonnée : seul l'apport est encaissé.
        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'echelonne',
            'montant_verse' => 10000,
            'nb_echeances' => 3,
        ]);

        $recette = app(SportService::class)->recette($user->institut_id, now(), now());

        $this->assertSame(50000, $recette, 'Comptant 40 000 + apport 10 000, pas les 80 000 facturés');
    }

    public function test_accueil_et_statistiques_affichent_la_meme_recette(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $formule = $this->formule($user, 30000);

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'echelonne',
            'montant_verse' => 12000,
            'nb_echeances' => 3,
        ]);

        $accueil = $this->actingAs($user)->get(route('dashboard.sport.accueil'))->assertOk();
        $stats = $this->actingAs($user)->get(route('dashboard.sport.statistiques'))->assertOk();

        $attendu = number_format(12000, 0, ',', ' ').' F';

        $accueil->assertSee($attendu);
        $stats->assertSee($attendu);
    }

    public function test_un_pointage_sans_abonnement_exige_un_montant(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);

        $this->actingAs($user)
            ->post(route('dashboard.sport.passages.store'), ['membre_id' => $membre->id])
            ->assertSessionHas('error');

        $this->assertSame(0, SportPassage::count());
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

    public function test_le_bouton_pointage_de_la_fiche_membre_preselectionne_le_membre(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);

        $this->actingAs($user)
            ->get(route('dashboard.sport.membres.show', $membre))
            ->assertOk()
            ->assertSee(route('dashboard.sport.accueil', ['membre' => $membre->id]), false);
    }

    public function test_l_accueil_preselectionne_le_membre_demande(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $this->abonnement($user, $membre);

        $this->actingAs($user)
            ->get(route('dashboard.sport.accueil', ['membre' => $membre->id]))
            ->assertOk()
            ->assertSee('sportPointage(')
            ->assertSee($membre->numero)
            ->assertSee($membre->nom_complet);
    }

    public function test_l_accueil_ignore_un_membre_d_un_autre_etablissement(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);

        $autre = $this->creerAdmin([], ['type' => 'salle_de_sport']);
        Cache::forget('etablissement_type_modules');

        $this->actingAs($autre)
            ->get(route('dashboard.sport.accueil', ['membre' => $membre->id]))
            ->assertOk()
            ->assertSee('sportPointage(null)', false)
            ->assertDontSee('sportPointage({"id"', false);
    }

    public function test_la_moins_chere_des_seances_a_l_unite_est_appliquee(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);

        SportFormule::create([
            'institut_id' => $user->institut_id, 'nom' => 'Cours collectif', 'type' => 'seance',
            'duree_jours' => 1, 'prix' => 2000, 'actif' => true,
        ]);
        SportFormule::create([
            'institut_id' => $user->institut_id, 'nom' => 'Cours collectif 2', 'type' => 'seance',
            'duree_jours' => 1, 'prix' => 3000, 'actif' => true,
        ]);

        $service = app(SportService::class);

        $this->assertSame(2000, $service->prixSeanceUnite((string) $user->institut_id));
        $this->assertSame('Cours collectif', $service->formuleSeanceUnite((string) $user->institut_id)?->nom);

        // Le passage d'un membre sans abonnement est bien facturé 2 000 F.
        $this->actingAs($user)->post(route('dashboard.sport.passages.store'), [
            'membre_id' => $membre->id,
        ]);

        $this->assertSame(2000, (int) SportPassage::orderByDesc('date_entree')->first()->montant);
    }

    public function test_la_page_formules_signale_le_tarif_applique_et_les_doublons(): void
    {
        $user = $this->adminSport();

        SportFormule::create([
            'institut_id' => $user->institut_id, 'nom' => 'Cours collectif', 'type' => 'seance',
            'duree_jours' => 1, 'prix' => 2000, 'actif' => true,
        ]);
        SportFormule::create([
            'institut_id' => $user->institut_id, 'nom' => 'Cours collectif 2', 'type' => 'seance',
            'duree_jours' => 1, 'prix' => 3000, 'actif' => true,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard.sport.formules'))
            ->assertOk()
            ->assertSee('2 formules « Séance à l’unité » sont actives')
            ->assertSee('2 000 F · Cours collectif')
            ->assertSee('Tarif appliqué');
    }

    public function test_une_seule_seance_a_l_unite_n_affiche_aucun_avertissement(): void
    {
        $user = $this->adminSport();
        $this->formuleSeance($user, 2000);

        $this->actingAs($user)
            ->get(route('dashboard.sport.formules'))
            ->assertOk()
            ->assertDontSee('sont actives')
            ->assertSee('Tarif appliqué');
    }
}
