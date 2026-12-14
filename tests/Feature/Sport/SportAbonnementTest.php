<?php

namespace Tests\Feature\Sport;

use App\Models\Abonnement;
use App\Models\Credit;
use App\Models\EtablissementType;
use App\Models\PlanAbonnement;
use App\Models\SportAbonnement;
use App\Models\SportFormule;
use App\Models\SportMembre;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SportAbonnementTest extends TestCase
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

        return SportMembre::latest('created_at')->first();
    }

    private function formule(User $user, array $attrs = []): SportFormule
    {
        return SportFormule::create(array_merge([
            'institut_id' => $user->institut_id,
            'nom' => 'Abonnement mensuel',
            'type' => 'mois',
            'duree_jours' => 30,
            'nb_seances' => null,
            'prix' => 25000,
            'actif' => true,
        ], $attrs));
    }

    public function test_le_bouton_nouvelle_souscription_ouvre_l_ecran_de_souscription(): void
    {
        $user = $this->adminSport();
        $this->formule($user);

        $this->actingAs($user)
            ->get(route('dashboard.sport.abonnements.index'))
            ->assertOk()
            ->assertSee(route('dashboard.sport.abonnements.create'), false);

        $this->actingAs($user)
            ->get(route('dashboard.sport.abonnements.create'))
            ->assertOk()
            ->assertSee('Nouvelle souscription')
            ->assertSee('Abonnement mensuel');
    }

    public function test_l_ecran_de_souscription_preselectionne_le_membre(): void
    {
        $user = $this->adminSport();
        $this->formule($user);
        $membre = $this->membre($user, 'Awa');

        $this->actingAs($user)
            ->get(route('dashboard.sport.abonnements.create', ['membre' => $membre->id]))
            ->assertOk()
            ->assertSee('Awa')
            ->assertSee($membre->numero);
    }

    public function test_la_preselection_ignore_un_membre_d_un_autre_etablissement(): void
    {
        $user = $this->adminSport();
        $this->formule($user);
        $membre = $this->membre($user, 'Awa');

        $autre = $this->adminSport();

        $this->actingAs($autre)
            ->get(route('dashboard.sport.abonnements.create', ['membre' => $membre->id]))
            ->assertOk()
            ->assertDontSee('Awa');
    }

    public function test_l_ecran_de_souscription_propose_d_ajouter_un_membre(): void
    {
        $user = $this->adminSport();
        $this->formule($user);

        $this->actingAs($user)
            ->get(route('dashboard.sport.abonnements.create'))
            ->assertOk()
            ->assertSee('Ajouter nouveau membre')
            ->assertSee('Créer et sélectionner');
    }

    public function test_un_membre_cree_depuis_la_souscription_est_renvoye_en_json(): void
    {
        $user = $this->adminSport();
        $this->formule($user);

        $reponse = $this->actingAs($user)
            ->postJson(route('dashboard.sport.membres.rapide'), [
                'prenom' => 'Awa',
                'nom' => 'Traoré',
                'telephone' => '0701020304',
            ])
            ->assertCreated()
            ->assertJsonPath('numero', 'M-0001')
            ->assertJsonPath('nom', 'Awa Traoré')
            ->assertJsonPath('telephone', '0701020304');

        $membre = SportMembre::first();

        $this->assertNotNull($membre);
        $this->assertSame($membre->id, $reponse->json('id'));
    }

    public function test_la_creation_rapide_refuse_un_doublon(): void
    {
        $user = $this->adminSport();
        $donnees = ['prenom' => 'Awa', 'telephone' => '0701020304'];

        $this->actingAs($user)->postJson(route('dashboard.sport.membres.rapide'), $donnees)->assertCreated();

        $this->actingAs($user)
            ->postJson(route('dashboard.sport.membres.rapide'), $donnees)
            ->assertStatus(422)
            ->assertJsonPath('message', fn ($message) => str_contains($message, 'déjà membre'));

        $this->assertSame(1, SportMembre::count());
    }

    public function test_la_creation_rapide_exige_un_prenom(): void
    {
        $user = $this->adminSport();

        $this->actingAs($user)
            ->postJson(route('dashboard.sport.membres.rapide'), ['nom' => 'Traoré'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('prenom');

        $this->assertSame(0, SportMembre::count());
    }

    public function test_la_fiche_d_abonnement_est_imprimable_en_pdf(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user, 'Awa');
        $formule = $this->formule($user);

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'comptant',
        ]);

        $abonnement = SportAbonnement::first();

        $reponse = $this->actingAs($user)->get(route('dashboard.sport.abonnements.fiche', $abonnement));

        $reponse->assertOk();
        $this->assertSame('application/pdf', $reponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $reponse->getContent());
    }

    public function test_la_fiche_contient_les_informations_du_membre_et_de_la_formule(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user, 'Awa');
        $formule = $this->formule($user);

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'partiel',
            'montant_verse' => 10000,
        ]);

        $abonnement = SportAbonnement::first();

        // Le rendu HTML de la fiche porte toutes les informations remises au client.
        $html = view('pdf.sport-abonnement', ['abonnement' => $abonnement->fresh()])->render();

        $this->assertStringContainsString('Fiche d’abonnement', $html);
        $this->assertStringContainsString('Awa', $html);
        $this->assertStringContainsString('M-0001', $html);
        $this->assertStringContainsString('Abonnement mensuel', $html);
        $this->assertStringContainsString('25 000 F', $html);
        $this->assertStringContainsString('15 000 F', $html);
        $this->assertStringContainsString('Conditions d’utilisation', $html);
    }

    public function test_la_fiche_d_un_abonnement_d_un_autre_etablissement_est_introuvable(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user, 'Awa');
        $formule = $this->formule($user);

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'comptant',
        ]);

        $abonnement = SportAbonnement::first();
        $autre = $this->adminSport();

        $this->actingAs($autre)
            ->get(route('dashboard.sport.abonnements.fiche', $abonnement))
            ->assertNotFound();
    }

    public function test_la_fiche_propose_le_bouton_d_impression(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user, 'Awa');
        $formule = $this->formule($user);

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'comptant',
        ]);

        $abonnement = SportAbonnement::first();

        $this->actingAs($user)
            ->get(route('dashboard.sport.abonnements.show', $abonnement))
            ->assertOk()
            ->assertSee('Imprimer la fiche')
            ->assertSee(route('dashboard.sport.abonnements.fiche', $abonnement), false);
    }

    public function test_une_souscription_comptant_cree_l_abonnement_et_la_vente(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $formule = $this->formule($user);

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'comptant',
            'mode' => 'cash',
        ])->assertRedirect();

        $abonnement = SportAbonnement::first();

        $this->assertNotNull($abonnement);
        $this->assertSame(25000, (int) $abonnement->montant_paye);
        $this->assertSame('solde', $abonnement->statut_paiement);
        $this->assertSame('actif', $abonnement->statut);

        $vente = Vente::where('sport_abonnement_id', $abonnement->id)->first();

        $this->assertNotNull($vente, 'La souscription doit créer une vente réelle');
        $this->assertSame(25000, (int) $vente->total);
        $this->assertSame('cash', $vente->mode_paiement);
        $this->assertSame($vente->id, $abonnement->vente_id);
    }

    public function test_la_date_de_fin_est_calculee_d_apres_la_duree_de_la_formule(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $formule = $this->formule($user, ['duree_jours' => 30]);

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'comptant',
            'date_debut' => '2026-03-01',
        ]);

        $abonnement = SportAbonnement::first();

        $this->assertSame('2026-03-01', $abonnement->date_debut->toDateString());
        $this->assertSame('2026-03-30', $abonnement->date_fin->toDateString());
    }

    public function test_un_paiement_partiel_puis_le_solde_mettent_a_jour_le_statut(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $formule = $this->formule($user);

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'partiel',
            'montant_verse' => 10000,
            'mode' => 'mobile_money',
        ]);

        $abonnement = SportAbonnement::first();

        $this->assertSame(10000, (int) $abonnement->montant_paye);
        $this->assertSame('partiel', $abonnement->statut_paiement);
        $this->assertSame(15000, $abonnement->montant_restant);

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.paiement', $abonnement), [
            'montant' => 15000,
            'mode' => 'cash',
        ])->assertSessionHas('success');

        $abonnement->refresh();

        $this->assertSame(25000, (int) $abonnement->montant_paye);
        $this->assertSame('solde', $abonnement->statut_paiement);
        $this->assertSame(2, Vente::where('sport_abonnement_id', $abonnement->id)->count());
    }

    public function test_on_ne_peut_pas_encaisser_plus_que_le_reste_du(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $formule = $this->formule($user);

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'partiel',
            'montant_verse' => 20000,
        ]);

        $abonnement = SportAbonnement::first();

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.paiement', $abonnement), [
            'montant' => 9000,
            'mode' => 'cash',
        ])->assertSessionHas('error');
    }

    public function test_le_renouvellement_demarre_apres_la_periode_en_cours(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $formule = $this->formule($user);

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'comptant',
        ]);

        $premier = SportAbonnement::first();

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.renouveler', $premier), [
            'paiement_mode' => 'comptant',
        ])->assertRedirect();

        $second = SportAbonnement::where('id', '!=', $premier->id)->first();

        $this->assertNotSame($premier->id, $second->id);
        $this->assertSame(
            $premier->date_fin->copy()->addDay()->toDateString(),
            $second->date_debut->toDateString()
        );
    }

    public function test_un_abonnement_peut_etre_suspendu_puis_annule(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $formule = $this->formule($user);

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'comptant',
        ]);

        $abonnement = SportAbonnement::first();

        $this->actingAs($user)->patch(route('dashboard.sport.abonnements.basculer', $abonnement))->assertSessionHas('success');
        $this->assertSame('suspendu', $abonnement->fresh()->statut);

        $this->actingAs($user)->patch(route('dashboard.sport.abonnements.basculer', $abonnement));
        $this->assertSame('actif', $abonnement->fresh()->statut);

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.annuler', $abonnement))->assertSessionHas('success');
        $this->assertSame('annule', $abonnement->fresh()->statut);
    }

    public function test_le_paiement_echelonne_cree_un_credit_avec_echeancier(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $formule = $this->formule($user);

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'echelonne',
            'montant_verse' => 5000,
            'nb_echeances' => 4,
            'frequence' => 'mensuelle',
        ])->assertRedirect();

        $abonnement = SportAbonnement::first();
        $credit = Credit::first();

        $this->assertNotNull($credit, 'Le paiement échelonné doit créer un crédit');
        $this->assertSame($credit->id, $abonnement->credit_id);
        $this->assertSame('credit', $abonnement->statut_paiement);
        $this->assertSame(5000, (int) $abonnement->montant_paye);
        $this->assertSame(20000, (int) $credit->reste_a_payer);
        $this->assertSame(4, $credit->echeances()->count());
        $this->assertSame('credit', Vente::where('sport_abonnement_id', $abonnement->id)->value('mode_paiement'));
    }

    public function test_le_paiement_echelonne_est_refuse_sans_la_fonctionnalite_credits(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $formule = $this->formule($user);

        // Plan sans aucune fonctionnalité : `credits` indisponible.
        $plan = PlanAbonnement::create([
            'nom' => 'Basique',
            'slug' => 'basique-sport',
            'duree_type' => 'mensuel',
            'duree_jours' => 30,
            'prix' => 5000,
            'actif' => true,
        ]);

        Abonnement::where('user_id', $user->id)->update(['plan_id' => $plan->id]);
        $user->refresh();

        $this->assertFalse($user->aFonctionnalite('credits'));

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'echelonne',
            'montant_verse' => 5000,
            'nb_echeances' => 3,
        ])->assertSessionHas('error');

        $this->assertSame(0, Credit::count());
        $this->assertSame(0, SportAbonnement::count());
    }

    private function souscrireAvecDates(User $user, SportMembre $membre, SportFormule $formule, string $debut): SportAbonnement
    {
        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'comptant',
            'mode' => 'cash',
            'date_debut' => $debut,
        ])->assertRedirect();

        return SportAbonnement::where('membre_id', $membre->id)
            ->where('formule_id', $formule->id)
            ->whereDate('date_debut', $debut)
            ->firstOrFail();
    }

    private function formuleSeances(User $user, string $nom, int $duree, int $seances): SportFormule
    {
        return $this->formule($user, [
            'nom' => $nom,
            'duree_jours' => $duree,
            'nb_seances' => $seances,
            'prix' => 30000,
        ]);
    }

    public function test_avec_plusieurs_abonnements_celui_qui_expire_le_plus_tot_est_consomme(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);

        $mensuel = $this->formuleSeances($user, 'Abonnement mensuel', 30, 8);
        $trimestriel = $this->formuleSeances($user, 'Abonnement trimestriel', 90, 24);

        // L'ancien abonnement expire dans 10 jours ; le nouveau dans 3 mois.
        $ancien = $this->souscrireAvecDates($user, $membre, $mensuel, now()->subDays(20)->toDateString());
        $nouveau = $this->souscrireAvecDates($user, $membre, $trimestriel, now()->toDateString());

        $this->assertTrue($ancien->date_fin->lt($nouveau->date_fin));

        $valide = $membre->fresh()->abonnementValide();

        $this->assertSame($ancien->id, $valide->id);
        $this->assertSame(2, $membre->abonnementsValides()->count());
    }

    public function test_le_pointage_decompte_un_seul_abonnement_a_la_fois(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);

        $mensuel = $this->formuleSeances($user, 'Abonnement mensuel', 30, 8);
        $trimestriel = $this->formuleSeances($user, 'Abonnement trimestriel', 90, 24);

        $ancien = $this->souscrireAvecDates($user, $membre, $mensuel, now()->subDays(20)->toDateString());
        $nouveau = $this->souscrireAvecDates($user, $membre, $trimestriel, now()->toDateString());

        $this->actingAs($user)->post(route('dashboard.sport.passages.store'), [
            'membre_id' => $membre->id,
        ])->assertSessionHas('success');

        $this->assertSame(1, (int) $ancien->fresh()->seances_utilisees);
        $this->assertSame(0, (int) $nouveau->fresh()->seances_utilisees);
    }

    public function test_un_abonnement_epuise_laisse_la_main_au_suivant(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);

        $mensuel = $this->formuleSeances($user, 'Abonnement mensuel', 30, 1);
        $trimestriel = $this->formuleSeances($user, 'Abonnement trimestriel', 90, 24);

        $ancien = $this->souscrireAvecDates($user, $membre, $mensuel, now()->subDays(20)->toDateString());
        $nouveau = $this->souscrireAvecDates($user, $membre, $trimestriel, now()->toDateString());

        $this->actingAs($user)->post(route('dashboard.sport.passages.store'), ['membre_id' => $membre->id]);
        $this->assertSame(1, (int) $ancien->fresh()->seances_utilisees);

        $this->assertSame($nouveau->id, $membre->fresh()->abonnementValide()->id);

        $this->actingAs($user)->post(route('dashboard.sport.passages.store'), ['membre_id' => $membre->id]);
        $this->assertSame(1, (int) $nouveau->fresh()->seances_utilisees);
    }

    public function test_a_echeance_egale_le_choix_reste_deterministe(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);

        $a = $this->formuleSeances($user, 'Formule A', 30, 8);
        $b = $this->formuleSeances($user, 'Formule B', 30, 8);

        $premier = $this->souscrireAvecDates($user, $membre, $a, now()->toDateString());
        $second = $this->souscrireAvecDates($user, $membre, $b, now()->toDateString());

        $this->assertSame($premier->date_fin->toDateString(), $second->date_fin->toDateString());

        // Le plus ancien passe d'abord, et le résultat ne varie pas d'un appel à l'autre.
        $this->assertSame($premier->id, $membre->fresh()->abonnementValide()->id);
        $this->assertSame($premier->id, $membre->fresh()->abonnementValide()->id);
    }

    public function test_un_abonnement_sans_echeance_passe_apres_ceux_qui_expirent(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);

        $annuel = $this->formuleSeances($user, 'Annuel', 30, 8);
        $sansFin = $this->formule($user, [
            'nom' => 'Illimité', 'duree_jours' => null, 'nb_seances' => null, 'prix' => 30000,
        ]);

        $date = $this->souscrireAvecDates($user, $membre, $annuel, now()->toDateString());
        $illimite = $this->souscrireAvecDates($user, $membre, $sansFin, now()->toDateString());

        $this->assertNull($illimite->fresh()->date_fin);
        $this->assertSame($date->id, $membre->fresh()->abonnementValide()->id);
    }

    public function test_la_fiche_membre_signale_le_plusieurs_abonnements_et_le_prioritaire(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);

        $mensuel = $this->formuleSeances($user, 'Abonnement mensuel', 30, 8);
        $trimestriel = $this->formuleSeances($user, 'Abonnement trimestriel', 90, 24);

        $this->souscrireAvecDates($user, $membre, $mensuel, now()->subDays(20)->toDateString());
        $this->souscrireAvecDates($user, $membre, $trimestriel, now()->toDateString());

        $this->actingAs($user)
            ->get(route('dashboard.sport.membres.show', $membre))
            ->assertOk()
            ->assertSee('2 abonnements en cours')
            ->assertSee('utilisé en priorité')
            ->assertSee('d’abord');
    }

    public function test_l_accueil_signale_l_autre_abonnement_en_cours(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);

        $mensuel = $this->formuleSeances($user, 'Abonnement mensuel', 30, 8);
        $trimestriel = $this->formuleSeances($user, 'Abonnement trimestriel', 90, 24);

        $this->souscrireAvecDates($user, $membre, $mensuel, now()->subDays(20)->toDateString());
        $this->souscrireAvecDates($user, $membre, $trimestriel, now()->toDateString());

        $this->actingAs($user)
            ->get(route('dashboard.sport.accueil', ['membre' => $membre->id]))
            ->assertOk()
            ->assertSee('autre abonnement en cours')
            ->assertSee('autresAbonnements > 0', false);

        $this->actingAs($user)
            ->getJson(route('dashboard.sport.membres.recherche', ['q' => $membre->numero]))
            ->assertOk()
            ->assertJsonPath('0.abonnements', ['Abonnement mensuel', 'Abonnement trimestriel']);
    }

    public function test_l_ecran_de_souscription_liste_les_abonnements_en_cours(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);

        $mensuel = $this->formuleSeances($user, 'Abonnement mensuel', 30, 8);
        $trimestriel = $this->formuleSeances($user, 'Abonnement trimestriel', 90, 24);

        $this->souscrireAvecDates($user, $membre, $mensuel, now()->subDays(20)->toDateString());
        $this->souscrireAvecDates($user, $membre, $trimestriel, now()->toDateString());

        $this->actingAs($user)
            ->get(route('dashboard.sport.abonnements.create', ['membre' => $membre->id]))
            ->assertOk()
            ->assertSee('abonnementsEnCours', false);
    }

    public function test_le_renouvellement_anticipe_attend_la_fin_du_precedent(): void
    {
        $user = $this->adminSport();
        $membre = $this->membre($user);
        $formule = $this->formule($user, ['nom' => 'Mensuel', 'duree_jours' => 30, 'nb_seances' => 8]);

        $courant = $this->souscrireAvecDates($user, $membre, $formule, now()->subDays(10)->toDateString());

        $this->actingAs($user)->post(route('dashboard.sport.abonnements.renouveler', $courant), [
            'paiement_mode' => 'comptant',
            'mode' => 'cash',
        ])->assertRedirect();

        $suivant = SportAbonnement::where('membre_id', $membre->id)
            ->where('id', '!=', $courant->id)
            ->first();

        $this->assertNotNull($suivant);
        $this->assertSame($courant->date_fin->copy()->addDay()->toDateString(), $suivant->date_debut->toDateString());

        // Tant que le courant court, c'est lui qui est consommé.
        $this->assertSame($courant->id, $membre->fresh()->abonnementValide()->id);
    }
}
