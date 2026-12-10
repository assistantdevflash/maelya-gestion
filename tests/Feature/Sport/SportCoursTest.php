<?php

namespace Tests\Feature\Sport;

use App\Models\EtablissementType;
use App\Models\SportAbonnement;
use App\Models\SportCours;
use App\Models\SportCoursInscription;
use App\Models\SportFormule;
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

    private function formule(User $user, bool $accesCours, int $prix = 25000): SportFormule
    {
        return SportFormule::create([
            'institut_id' => $user->institut_id,
            'nom' => $accesCours ? 'Formule cours' : 'Formule muscu',
            'type' => 'mois',
            'duree_jours' => 30,
            'nb_seances' => 10,
            'acces_cours' => $accesCours,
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

    private function abonnement(User $user, SportMembre $membre, SportFormule $formule): SportAbonnement
    {
        $this->actingAs($user)->post(route('dashboard.sport.abonnements.store'), [
            'membre_id' => $membre->id,
            'formule_id' => $formule->id,
            'paiement_mode' => 'comptant',
        ]);

        return SportAbonnement::where('membre_id', $membre->id)->orderByDesc('created_at')->first();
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
        $this->formuleSeance($user, 2000);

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

    public function test_une_formule_sans_cours_bloque_l_inscription(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user);
        $membre = $this->membre($user);
        $this->abonnement($user, $membre, $this->formule($user, false));

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), [
            'membre_id' => $membre->id,
            'date_seance' => now()->toDateString(),
        ])->assertSessionHas('error');

        $this->assertSame(0, SportCoursInscription::count());
    }

    public function test_une_formule_qui_ouvre_les_cours_couvre_la_seance(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user);
        $membre = $this->membre($user);
        $abonnement = $this->abonnement($user, $membre, $this->formule($user, true));

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), [
            'membre_id' => $membre->id,
            'date_seance' => now()->toDateString(),
        ])->assertSessionHas('success');

        $inscription = SportCoursInscription::first();

        $this->actingAs($user)->post(route('dashboard.sport.cours.presence', $inscription), [
            'statut' => 'present',
        ])->assertSessionHas('success');

        $passage = SportPassage::find($inscription->fresh()->passage_id);

        $this->assertSame('cours', $passage->type);
        $this->assertSame(0, (int) $passage->montant);
        $this->assertSame('sans_objet', $passage->statut_paiement);
        $this->assertSame(1, (int) $abonnement->fresh()->seances_utilisees);
    }

    public function test_une_inscription_forcee_facture_la_seance_a_l_unite(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user);
        $membre = $this->membre($user);
        $this->formuleSeance($user, 2000);
        $abonnement = $this->abonnement($user, $membre, $this->formule($user, false));

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), [
            'membre_id' => $membre->id,
            'date_seance' => now()->toDateString(),
            'forcer' => 1,
        ])->assertSessionHas('success');

        $inscription = SportCoursInscription::first();

        $this->actingAs($user)->post(route('dashboard.sport.cours.presence', $inscription), [
            'statut' => 'present',
        ])->assertSessionHas('success');

        $passage = SportPassage::find($inscription->fresh()->passage_id);

        $this->assertSame('cours', $passage->type);
        $this->assertSame(2000, (int) $passage->montant);
        $this->assertSame('impaye', $passage->statut_paiement);
        // La formule n'ouvre pas les cours : elle n'est pas décomptée.
        $this->assertSame(0, (int) $abonnement->fresh()->seances_utilisees);
    }

    public function test_l_accueil_affiche_les_cours_du_jour_et_leurs_places(): void
    {
        $user = $this->adminSport();
        $this->cours($user, 3);
        $membre = $this->membre($user);

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', SportCours::first()), [
            'membre_id' => $membre->id,
            'date_seance' => now()->toDateString(),
        ]);

        $this->actingAs($user)
            ->get(route('dashboard.sport.accueil'))
            ->assertOk()
            ->assertSee('Cours du jour')
            ->assertSee('Crossfit')
            ->assertSee('1/3 places');
    }

    public function test_on_peut_inscrire_le_membre_au_cours_du_jour_depuis_l_accueil(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user);
        $membre = $this->membre($user);

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire-rapide'), [
            'membre_id' => $membre->id,
            'cours_id' => $cours->id,
        ])->assertSessionHas('success');

        $inscription = SportCoursInscription::first();

        $this->assertSame($membre->id, $inscription->membre_id);
        $this->assertSame(now()->toDateString(), $inscription->date_seance->toDateString());
    }

    public function test_on_peut_inscrire_un_membre_depuis_sa_fiche_a_la_prochaine_seance(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user);
        $membre = $this->membre($user);

        $this->actingAs($user)
            ->get(route('dashboard.sport.membres.show', $membre))
            ->assertOk()
            ->assertSee('Inscrire à un cours');

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire-rapide'), [
            'membre_id' => $membre->id,
            'cours_id' => $cours->id,
            'date_seance' => $cours->prochaineDate()->toDateString(),
        ])->assertSessionHas('success');

        $this->assertSame(1, SportCoursInscription::where('membre_id', $membre->id)->count());
    }

    public function test_un_cours_peut_recevoir_un_coach_et_etre_modifie_sans_changer_de_statut(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user);

        $this->actingAs($user)->put(route('dashboard.sport.cours.update', $cours), [
            'nom' => 'Yoga',
            'coach_id' => $user->id,
            'jour_semaine' => $cours->jour_semaine,
            'heure_debut' => '19:30',
            'duree_minutes' => 60,
            'capacite' => 12,
            'salle' => 'Salle 2',
        ])->assertSessionHas('success');

        $cours->refresh();

        $this->assertSame('Yoga', $cours->nom);
        $this->assertSame('19:30', substr((string) $cours->heure_debut, 0, 5));
        $this->assertSame(12, (int) $cours->capacite);
        $this->assertSame($user->id, $cours->coach_id);
        $this->assertSame('Salle 2', $cours->salle);

        // Retiré du planning puis modifié : il reste retiré.
        $this->actingAs($user)->patch(route('dashboard.sport.cours.toggle', $cours));
        $this->assertFalse($cours->fresh()->actif);

        $this->actingAs($user)->put(route('dashboard.sport.cours.update', $cours), [
            'nom' => 'Yoga doux',
            'jour_semaine' => $cours->jour_semaine,
            'heure_debut' => '19:30',
            'capacite' => 12,
        ])->assertSessionHas('success');

        $this->assertFalse($cours->fresh()->actif);
    }

    public function test_une_presence_non_couverte_annonce_le_montant_a_encaisser(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user);
        $membre = $this->membre($user);
        $this->formuleSeance($user, 2000);

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), [
            'membre_id' => $membre->id,
            'date_seance' => now()->toDateString(),
        ])->assertSessionHas('success');

        $inscription = SportCoursInscription::first();

        $this->actingAs($user)->post(route('dashboard.sport.cours.presence', $inscription), [
            'statut' => 'present',
        ])->assertSessionHas('success', fn ($message) => str_contains($message, 'à encaisser')
            && str_contains($message, '2 000'));

        // La feuille de présence propose l'encaissement direct.
        $this->actingAs($user)
            ->get(route('dashboard.sport.cours.index'))
            ->assertOk()
            ->assertSee('2 000 F à encaisser')
            ->assertSee(route('dashboard.sport.passages.paiement', SportPassage::first()), false);
    }

    public function test_l_accueil_permet_d_inscrire_un_membre_sans_passage_par_le_pointage(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user, 5);

        $this->actingAs($user)
            ->get(route('dashboard.sport.accueil'))
            ->assertOk()
            ->assertSee('coursInscription(', false)
            ->assertSee('Membre à inscrire à « Crossfit »');
    }

    public function test_une_presence_sans_tarif_unitaire_est_signalee_et_non_facturee(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user);
        $membre = $this->membre($user);

        // Aucune formule « Séance à l'unité » : rien à facturer.
        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), [
            'membre_id' => $membre->id,
            'date_seance' => now()->toDateString(),
        ]);

        $inscription = SportCoursInscription::first();

        $this->actingAs($user)->post(route('dashboard.sport.cours.presence', $inscription), [
            'statut' => 'present',
        ])->assertSessionHas('warning', fn ($message) => str_contains($message, 'n’a pas été facturée'));

        $this->actingAs($user)
            ->get(route('dashboard.sport.cours.index'))
            ->assertOk()
            ->assertSee('non facturé')
            ->assertDontSee('· payé');
    }

    public function test_une_presence_couverte_annonce_l_abonnement(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user);
        $membre = $this->membre($user);
        $this->abonnement($user, $membre, $this->formule($user, true));

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), [
            'membre_id' => $membre->id,
            'date_seance' => now()->toDateString(),
        ]);

        $inscription = SportCoursInscription::first();

        $this->actingAs($user)->post(route('dashboard.sport.cours.presence', $inscription), [
            'statut' => 'present',
        ])->assertSessionHas('success', fn ($message) => str_contains($message, 'couverte par l’abonnement'));

        $this->actingAs($user)
            ->get(route('dashboard.sport.cours.index'))
            ->assertOk()
            ->assertSee('couvert par l’abonnement');
    }

    public function test_la_recherche_exclut_les_membres_deja_inscrits_au_cours(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user, 5);
        $inscrit = $this->membre($user, 'Awa');
        $libre = $this->membre($user, 'Koffi');

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), [
            'membre_id' => $inscrit->id,
            'date_seance' => now()->toDateString(),
        ]);

        $resultats = $this->actingAs($user)
            ->getJson(route('dashboard.sport.membres.recherche', [
                'q' => 'M-',
                'cours_id' => $cours->id,
                'date_seance' => now()->toDateString(),
            ]))
            ->assertOk()
            ->json();

        $ids = array_column($resultats, 'id');

        $this->assertContains($libre->id, $ids);
        $this->assertNotContains($inscrit->id, $ids);

        // Sans contexte de cours, la recherche reste complète.
        $tous = $this->actingAs($user)
            ->getJson(route('dashboard.sport.membres.recherche', ['q' => 'M-']))
            ->assertOk()
            ->json();

        $this->assertContains($inscrit->id, array_column($tous, 'id'));
    }

    public function test_le_planning_ne_propose_pas_un_membre_deja_inscrit(): void
    {
        $user = $this->adminSport();
        $cours = $this->cours($user, 5);
        $inscrit = $this->membre($user, 'Awa');

        $this->actingAs($user)->post(route('dashboard.sport.cours.inscrire', $cours), [
            'membre_id' => $inscrit->id,
            'date_seance' => now()->toDateString(),
        ]);

        $this->actingAs($user)
            ->get(route('dashboard.sport.cours.index'))
            ->assertOk()
            ->assertDontSee('value="'.$inscrit->id.'"', false)
            ->assertSee('Tous les membres actifs sont déjà inscrits à cette séance.');
    }

    public function test_la_page_des_cours_indique_ou_configurer_le_tarif_unitaire(): void
    {
        $user = $this->adminSport();
        $this->cours($user);

        $this->actingAs($user)
            ->get(route('dashboard.sport.cours.index'))
            ->assertOk()
            ->assertSee('Aucune formule « Séance à l’unité » active')
            ->assertSee(route('dashboard.sport.formules', ['type' => 'seance']), false);
    }

    public function test_la_page_des_cours_ne_signale_rien_quand_le_tarif_existe(): void
    {
        $user = $this->adminSport();
        $this->cours($user);
        $this->formuleSeance($user, 2000);

        $this->actingAs($user)
            ->get(route('dashboard.sport.cours.index'))
            ->assertOk()
            ->assertDontSee('Aucune formule « Séance à l’unité » active');
    }

    public function test_le_lien_de_configuration_prepare_la_formule_seance(): void
    {
        $user = $this->adminSport();

        $this->actingAs($user)
            ->get(route('dashboard.sport.formules', ['type' => 'seance']))
            ->assertOk()
            ->assertSee('creation: true', false)
            ->assertSee('value="seance"', false);
    }
}
