<?php

namespace Tests\Feature\Lavage;

use App\Models\CategoriePrestation;
use App\Models\EtablissementType;
use App\Models\LavageAbonnement;
use App\Models\LavageAbonnementUtilisation;
use App\Models\LavagePassage;
use App\Models\LavageVehicule;
use App\Models\Prestation;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class LavagePassageTest extends TestCase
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
            [
                'libelle' => 'Lavage auto',
                'module_metier' => 'lavage_auto',
                'actif' => true,
                'position' => 11,
            ]
        );

        return $this->creerAdmin([], ['type' => 'lavage_auto']);
    }

    private function formule(User $user, string $nom = 'Lavage complet', int $prix = 2500): Prestation
    {
        $categorie = CategoriePrestation::firstOrCreate(
            ['institut_id' => $user->institut_id, 'nom' => 'Lavage auto'],
            ['ordre' => 0]
        );

        return Prestation::create([
            'institut_id' => $user->institut_id,
            'categorie_id' => $categorie->id,
            'nom' => $nom,
            'prix' => $prix,
            'actif' => true,
        ]);
    }

    private function creerPassage(User $user, array $surcharges = []): LavagePassage
    {
        $prestation = $surcharges['prestation'] ?? $this->formule($user);
        unset($surcharges['prestation']);

        $payload = array_merge([
            'client_nom' => 'Koffi Yao',
            'client_telephone' => '0701020304',
            'vehicule_plaque' => 'AB 123 CD',
            'vehicule_marque' => 'Toyota',
            'vehicule_modele' => 'Corolla',
            'vehicule_type' => 'berline',
            'lignes' => [
                ['prestation_id' => $prestation->id, 'quantite' => 1],
            ],
            'montant_paye' => 0,
            'mode_paiement' => 'cash',
        ], $surcharges);

        $this->actingAs($user)
            ->post(route('dashboard.lavage.passages.store'), $payload)
            ->assertRedirect();

        return LavagePassage::latest('created_at')->firstOrFail();
    }

    private function creerCarnet(User $user, array $surcharges = []): LavageAbonnement
    {
        $this->actingAs($user)->post(route('dashboard.lavage.abonnements.store'), array_merge([
            'vehicule_plaque' => 'CR 100 NT',
            'libelle' => 'Carnet 10 lavages',
            'nb_lavages' => 10,
            'prix_total' => 20000,
            'mode_paiement' => 'cash',
        ], $surcharges))->assertSessionHas('success');

        return LavageAbonnement::latest('created_at')->firstOrFail();
    }

    public function test_creation_d_un_lavage_cree_vehicule_client_et_numero(): void
    {
        $user = $this->adminLavage();
        $passage = $this->creerPassage($user);

        $this->assertSame('en_attente', $passage->statut);
        $this->assertSame(2500, $passage->montant_total);
        $this->assertSame('impaye', $passage->statut_paiement);
        $this->assertStringStartsWith('L-'.now()->format('ymd').'-', $passage->numero);
        $this->assertNotNull($passage->code_suivi);

        $vehicule = LavageVehicule::firstOrFail();
        $this->assertSame('AB123CD', $vehicule->plaque);
        $this->assertSame('Toyota', $vehicule->marque);
        $this->assertSame($user->institut_id, $vehicule->institut_id);
        $this->assertSame($vehicule->id, $passage->vehicule_id);

        $this->assertNotNull($passage->client);
        $this->assertSame('Koffi Yao', $passage->client->nom_affichage);
    }

    public function test_le_prix_est_relu_en_base_et_non_depuis_le_formulaire(): void
    {
        $user = $this->adminLavage();
        $prestation = $this->formule($user, 'Lavage extérieur', 1500);

        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => 'XY 999 ZZ',
            'lignes' => [
                ['prestation_id' => $prestation->id, 'quantite' => 2],
            ],
            'montant_paye' => 0,
        ])->assertRedirect();

        $passage = LavagePassage::latest('created_at')->firstOrFail();

        $this->assertSame(3000, $passage->montant_total);
        $this->assertSame(1500, $passage->lignes->first()->prix_unitaire);
    }

    public function test_encaissement_initial_cree_une_vente_et_un_paiement_partiel(): void
    {
        $user = $this->adminLavage();
        $passage = $this->creerPassage($user, ['montant_paye' => 1000, 'mode_paiement' => 'mobile_money']);

        $this->assertSame(1000, $passage->montant_paye);
        $this->assertSame('partiel', $passage->statut_paiement);
        $this->assertSame(1500, $passage->montant_restant);

        $vente = Vente::where('lavage_passage_id', $passage->id)->firstOrFail();
        $this->assertSame(1000, $vente->total);
        $this->assertSame('mobile_money', $vente->mode_paiement);
        $this->assertSame(1000, $vente->montant_mobile);
    }

    public function test_le_solde_peut_etre_encaisse_sur_la_fiche(): void
    {
        $user = $this->adminLavage();
        $passage = $this->creerPassage($user, ['montant_paye' => 1000]);

        $this->actingAs($user)
            ->post(route('dashboard.lavage.passages.paiement', $passage), [
                'montant' => 1500,
                'mode_paiement' => 'cash',
            ])
            ->assertRedirect();

        $passage->refresh();
        $this->assertSame('paye', $passage->statut_paiement);
        $this->assertSame(0, $passage->montant_restant);
    }

    public function test_les_transitions_de_statut_sont_controlees(): void
    {
        $user = $this->adminLavage();
        $passage = $this->creerPassage($user);

        // Saut direct en_attente → termine refusé
        $this->actingAs($user)
            ->post(route('dashboard.lavage.passages.statut', $passage), ['statut' => 'termine'])
            ->assertSessionHas('error');

        $this->assertSame('en_attente', $passage->fresh()->statut);

        $this->actingAs($user)
            ->post(route('dashboard.lavage.passages.statut', $passage), ['statut' => 'en_cours'])
            ->assertSessionHas('success');

        $this->assertSame('en_cours', $passage->fresh()->statut);

        $this->actingAs($user)
            ->post(route('dashboard.lavage.passages.statut', $passage), ['statut' => 'termine'])
            ->assertSessionHas('success');

        $passage->refresh();
        $this->assertSame('termine', $passage->statut);
        $this->assertNotNull($passage->termine_le);
    }

    public function test_un_lavage_termine_ne_peut_plus_etre_annule(): void
    {
        $user = $this->adminLavage();
        $passage = $this->creerPassage($user);

        $this->actingAs($user)->post(route('dashboard.lavage.passages.statut', $passage), ['statut' => 'en_cours']);
        $this->actingAs($user)->post(route('dashboard.lavage.passages.statut', $passage), ['statut' => 'termine']);

        $this->actingAs($user)
            ->post(route('dashboard.lavage.passages.annuler', $passage))
            ->assertSessionHas('error');

        $this->assertSame('termine', $passage->fresh()->statut);
    }

    public function test_annulation_avec_paiement_cree_un_avoir(): void
    {
        $user = $this->adminLavage();
        $passage = $this->creerPassage($user, ['montant_paye' => 2500]);

        $this->actingAs($user)
            ->post(route('dashboard.lavage.passages.annuler', $passage), ['motif_annulation' => 'Erreur de saisie'])
            ->assertSessionHas('success');

        $passage->refresh();
        $this->assertSame('annule', $passage->statut);
        $this->assertSame('annulee', Vente::where('lavage_passage_id', $passage->id)->firstOrFail()->statut);
        $this->assertDatabaseCount('avoirs', 1);
    }

    public function test_vente_d_un_carnet_cree_une_vente_et_un_solde(): void
    {
        $user = $this->adminLavage();
        $formule = $this->formule($user);

        $this->actingAs($user)
            ->post(route('dashboard.lavage.abonnements.store'), [
                'vehicule_plaque' => 'CD 456 EF',
                'client_nom' => 'Awa Traoré',
                'client_telephone' => '0709090909',
                'prestation_id' => $formule->id,
                'libelle' => 'Carnet 10 lavages',
                'nb_lavages' => 10,
                'prix_total' => 20000,
                'mode_paiement' => 'cash',
            ])
            ->assertSessionHas('success');

        $abonnement = LavageAbonnement::firstOrFail();

        $this->assertSame(10, $abonnement->solde);
        $this->assertSame('actif', $abonnement->statut);
        $this->assertNotNull($abonnement->vehicule);

        $vente = Vente::where('lavage_abonnement_id', $abonnement->id)->firstOrFail();
        $this->assertSame(20000, $vente->total);
        $this->assertSame($vente->id, $abonnement->vente_id);
    }

    public function test_un_lavage_consomme_le_carnet_sans_nouvelle_vente(): void
    {
        $user = $this->adminLavage();
        $formule = $this->formule($user);

        $this->actingAs($user)->post(route('dashboard.lavage.abonnements.store'), [
            'vehicule_plaque' => 'CD 456 EF',
            'libelle' => 'Carnet 2 lavages',
            'nb_lavages' => 2,
            'prix_total' => 4000,
            'mode_paiement' => 'cash',
        ]);

        $abonnement = LavageAbonnement::firstOrFail();

        $passage = $this->creerPassage($user, [
            'vehicule_plaque' => 'CD456EF',
            'abonnement_id' => $abonnement->id,
            'prestation' => $formule,
        ]);

        $passage->refresh();
        $abonnement->refresh();

        $this->assertSame($abonnement->id, $passage->abonnement_id);
        $this->assertSame('paye', $passage->statut_paiement);
        $this->assertSame(1, $abonnement->lavages_utilises);
        $this->assertSame(1, $abonnement->solde);

        // Seule la vente du carnet existe : le lavage est prépayé.
        $this->assertSame(1, Vente::count());
        $this->assertSame(1, $abonnement->utilisations()->count());
    }

    public function test_un_carnet_epuise_ne_peut_plus_etre_utilise(): void
    {
        $user = $this->adminLavage();

        $this->actingAs($user)->post(route('dashboard.lavage.abonnements.store'), [
            'vehicule_plaque' => 'EF 789 GH',
            'libelle' => 'Carnet 1 lavage',
            'nb_lavages' => 1,
            'prix_total' => 2000,
            'mode_paiement' => 'cash',
        ]);

        $abonnement = LavageAbonnement::firstOrFail();

        $this->creerPassage($user, ['vehicule_plaque' => 'EF789GH', 'abonnement_id' => $abonnement->id]);
        $this->assertSame('epuise', $abonnement->fresh()->statut);

        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => 'EF789GH',
            'abonnement_id' => $abonnement->id,
            'lignes' => [['prestation_id' => $this->formule($user)->id, 'quantite' => 1]],
            'montant_paye' => 0,
        ])->assertSessionHas('error');

        // La création est annulée en bloc : aucun passage orphelin n'est créé.
        $this->assertSame(1, LavagePassage::count());
    }

    public function test_un_lavage_regle_par_carnet_ne_demande_aucune_formule(): void
    {
        $user = $this->adminLavage();
        $formule = $this->formule($user, 'Lavage complet', 2500);

        $this->actingAs($user)->post(route('dashboard.lavage.abonnements.store'), [
            'vehicule_plaque' => 'CV 400 AB',
            'prestation_id' => $formule->id,
            'libelle' => 'Carnet 5 lavages',
            'nb_lavages' => 5,
            'prix_total' => 10000,
            'mode_paiement' => 'cash',
        ])->assertSessionHas('success');

        $abonnement = LavageAbonnement::firstOrFail();

        // Aucune ligne envoyée : elle est déduite du carnet (formule + prix).
        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => 'CV 400 AB',
            'abonnement_id' => $abonnement->id,
        ])->assertRedirect();

        $passage = LavagePassage::latest('created_at')->firstOrFail();

        $this->assertSame('paye', $passage->statut_paiement);
        $this->assertSame(2500, $passage->montant_total);
        $this->assertCount(1, $passage->lignes);
        $this->assertSame($formule->id, $passage->lignes->first()->prestation_id);
        $this->assertSame(1, $abonnement->fresh()->lavages_utilises);
        $this->assertSame(1, Vente::count()); // uniquement la vente du carnet
    }

    public function test_un_lavage_sans_formule_ni_carnet_est_refuse(): void
    {
        $user = $this->adminLavage();

        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => 'CV 500 CD',
        ])->assertSessionHasErrors('lignes');

        $this->assertSame(0, LavagePassage::count());
    }

    public function test_l_annulation_d_un_lavage_au_carnet_recrdite_le_carnet(): void
    {
        $user = $this->adminLavage();
        $formule = $this->formule($user, 'Lavage corps', 1000);

        $this->actingAs($user)->post(route('dashboard.lavage.abonnements.store'), [
            'vehicule_plaque' => 'RE 700 ST',
            'prestation_id' => $formule->id,
            'libelle' => 'Carnet de 10 lavages',
            'nb_lavages' => 10,
            'prix_total' => 8000,
            'mode_paiement' => 'cash',
        ])->assertSessionHas('success');

        $abonnement = LavageAbonnement::firstOrFail();

        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => 'RE 700 ST',
            'abonnement_id' => $abonnement->id,
        ])->assertRedirect();

        $passage = LavagePassage::latest('created_at')->firstOrFail();

        $this->assertSame(1, $abonnement->fresh()->lavages_utilises);
        $this->assertSame(9, $abonnement->fresh()->solde);

        // Le lavage passe en cours puis est annulé avant d'être terminé.
        $this->actingAs($user)->post(route('dashboard.lavage.passages.statut', $passage), ['statut' => 'en_cours']);

        $this->actingAs($user)
            ->post(route('dashboard.lavage.passages.annuler', $passage), ['motif_annulation' => 'Erreur de saisie'])
            ->assertSessionHas('success');

        $passage->refresh();
        $abonnement->refresh();

        $this->assertSame('annule', $passage->statut);
        $this->assertSame(0, $abonnement->lavages_utilises, 'Le carnet doit être recrédité.');
        $this->assertSame(10, $abonnement->solde);
        $this->assertSame(0, LavageAbonnementUtilisation::count());
        $this->assertFalse($passage->est_impaye);
        $this->assertTrue($passage->est_annule);
    }

    public function test_un_lavage_annule_n_affiche_plus_de_paiement(): void
    {
        $user = $this->adminLavage();
        $formule = $this->formule($user, 'Lavage corps', 1000);

        $this->actingAs($user)->post(route('dashboard.lavage.abonnements.store'), [
            'vehicule_plaque' => 'AN 800 NU',
            'prestation_id' => $formule->id,
            'libelle' => 'Carnet 3 lavages',
            'nb_lavages' => 3,
            'prix_total' => 3000,
            'mode_paiement' => 'cash',
        ]);

        $abonnement = LavageAbonnement::firstOrFail();

        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => 'AN 800 NU',
            'abonnement_id' => $abonnement->id,
        ]);

        $passage = LavagePassage::latest('created_at')->firstOrFail();

        $this->actingAs($user)->post(route('dashboard.lavage.passages.annuler', $passage));

        $html = $this->actingAs($user)
            ->get(route('dashboard.lavage.passages.show', $passage))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Lavage annulé', $html);
        $this->assertStringContainsString('carnet recrédité', $html);
        $this->assertStringContainsString('Aucun montant dû', $html);
        $this->assertStringNotContainsString('Payé (carnet)', $html);
    }

    public function test_la_page_carnets_affiche_le_bouton_nouveau_carnet_et_les_actions(): void
    {
        $user = $this->adminLavage();
        $this->creerCarnet($user);

        $html = $this->actingAs($user)
            ->get(route('dashboard.lavage.abonnements.index'))
            ->assertOk()
            ->getContent();

        // Le formulaire est replié derrière le bouton, pas affiché d'emblée.
        $this->assertStringContainsString('...carnetsPage(', $html);
        $this->assertStringContainsString("maelyaAjax.page('[data-carnets-zone]'", $html);
        $this->assertStringContainsString('ouvrirCreation()', $html);
        $this->assertStringContainsString('x-show="creation"', $html);

        // Actions de ligne
        $this->assertStringContainsString('ouvrirEdition(', $html);
        $this->assertStringContainsString('Désactiver', $html);
        $this->assertStringContainsString('Supprimer', $html);
        $this->assertStringContainsString(route('dashboard.lavage.abonnements.toggle', LavageAbonnement::firstOrFail()), $html);
        $this->assertStringContainsString(route('dashboard.lavage.abonnements.destroy', LavageAbonnement::firstOrFail()), $html);
    }

    public function test_un_carnet_peut_etre_suspendu_puis_reactive(): void
    {
        $user = $this->adminLavage();
        $abonnement = $this->creerCarnet($user);

        $this->actingAs($user)
            ->patch(route('dashboard.lavage.abonnements.toggle', $abonnement))
            ->assertSessionHas('success');

        $this->assertSame('suspendu', $abonnement->fresh()->statut);

        // Un carnet suspendu ne peut pas être consommé
        $this->actingAs($user)->post(route('dashboard.lavage.passages.store'), [
            'vehicule_plaque' => 'CR 100 NT',
            'abonnement_id' => $abonnement->id,
            'lignes' => [['prestation_id' => $this->formule($user)->id, 'quantite' => 1]],
            'montant_paye' => 0,
        ])->assertSessionHas('error');

        $this->assertSame(0, LavagePassage::count());

        $this->actingAs($user)
            ->patch(route('dashboard.lavage.abonnements.toggle', $abonnement))
            ->assertSessionHas('success');

        $this->assertSame('actif', $abonnement->fresh()->statut);
    }

    public function test_un_carnet_peut_etre_modifie(): void
    {
        $user = $this->adminLavage();
        $abonnement = $this->creerCarnet($user);
        $formule = $this->formule($user);

        $this->actingAs($user)
            ->put(route('dashboard.lavage.abonnements.update', $abonnement), [
                'libelle' => 'Carnet 12 lavages',
                'nb_lavages' => 12,
                'prestation_id' => $formule->id,
                'expire_le' => now()->addYear()->toDateString(),
            ])
            ->assertSessionHas('success');

        $abonnement->refresh();

        $this->assertSame('Carnet 12 lavages', $abonnement->libelle);
        $this->assertSame(12, $abonnement->nb_lavages);
        $this->assertSame($formule->id, $abonnement->prestation_id);
        $this->assertSame(12, $abonnement->solde);
        $this->assertSame($abonnement->prix_total, 20000);
    }

    public function test_modifier_un_carnet_sous_les_lavages_deja_utilises_est_refuse(): void
    {
        $user = $this->adminLavage();
        $abonnement = $this->creerCarnet($user, ['vehicule_plaque' => 'MN 200 OP', 'nb_lavages' => 3]);

        $this->creerPassage($user, ['vehicule_plaque' => 'MN200OP', 'abonnement_id' => $abonnement->id]);

        $this->actingAs($user)
            ->put(route('dashboard.lavage.abonnements.update', $abonnement), [
                'libelle' => 'Trop petit',
                'nb_lavages' => 0,
            ])
            ->assertSessionHasErrors('nb_lavages');

        $this->assertSame(3, $abonnement->fresh()->nb_lavages);
    }

    public function test_un_carnet_jamais_utilise_peut_etre_supprime(): void
    {
        $user = $this->adminLavage();
        $abonnement = $this->creerCarnet($user);

        $this->actingAs($user)
            ->delete(route('dashboard.lavage.abonnements.destroy', $abonnement))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('lavage_abonnements', ['id' => $abonnement->id]);
    }

    public function test_un_carnet_deja_utilise_ne_peut_pas_etre_supprime(): void
    {
        $user = $this->adminLavage();
        $abonnement = $this->creerCarnet($user, ['vehicule_plaque' => 'QR 300 ST']);

        $this->creerPassage($user, ['vehicule_plaque' => 'QR300ST', 'abonnement_id' => $abonnement->id]);

        $this->actingAs($user)
            ->delete(route('dashboard.lavage.abonnements.destroy', $abonnement))
            ->assertSessionHas('error');

        $this->assertNotSoftDeleted('lavage_abonnements', ['id' => $abonnement->id]);
    }

    public function test_le_ticket_et_le_suivi_publics_sont_acceptes_par_lien_signe(): void
    {
        $user = $this->adminLavage();
        $passage = $this->creerPassage($user);

        $this->get(URL::signedRoute('lavage.suivi.public', ['passage' => $passage->id]))
            ->assertOk()
            ->assertSee($passage->numero);

        $this->get(URL::signedRoute('lavage.ticket.public', ['passage' => $passage->id]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->get(route('lavage.suivi.public', ['passage' => $passage->id]))
            ->assertForbidden();
    }

    public function test_les_ecrans_du_module_s_affichent_sans_erreur(): void
    {
        $user = $this->adminLavage();
        $passage = $this->creerPassage($user);

        $this->actingAs($user)->post(route('dashboard.lavage.abonnements.store'), [
            'vehicule_plaque' => 'ZZ 111 AA',
            'libelle' => 'Carnet 5 lavages',
            'nb_lavages' => 5,
            'prix_total' => 10000,
            'mode_paiement' => 'cash',
        ]);
        $abonnement = LavageAbonnement::firstOrFail();

        $this->actingAs($user)->get(route('dashboard.lavage.passages.index'))->assertOk()->assertSee('Lavages');
        $this->actingAs($user)->get(route('dashboard.lavage.passages.create'))->assertOk()->assertSee('Nouveau lavage');
        $this->actingAs($user)->get(route('dashboard.lavage.passages.show', $passage))->assertOk()->assertSee($passage->numero);
        $this->actingAs($user)->get(route('dashboard.lavage.file'))->assertOk()->assertSee("File d'attente");
        $this->actingAs($user)->get(route('dashboard.lavage.abonnements.index'))->assertOk()->assertSee('Carnets de lavages');
        $this->actingAs($user)->get(route('dashboard.lavage.abonnements.show', $abonnement))->assertOk()->assertSee('Carnet 5 lavages');
        $this->actingAs($user)->get(route('dashboard.lavage.formules'))->assertOk()->assertSee('Formules de lavage');
        $this->actingAs($user)->get(route('dashboard.lavage.statistiques'))->assertOk()->assertSee('Statistiques lavage');
    }

    public function test_les_listes_de_suggestions_ne_sont_pas_rognees_par_la_carte(): void
    {
        $user = $this->adminLavage();
        $this->formule($user);

        $html = $this->actingAs($user)
            ->get(route('dashboard.lavage.passages.create'))
            ->assertOk()
            ->getContent();

        // `.card` rogne son contenu : les cartes contenant une liste déroulante
        // doivent laisser déborder le menu.
        $this->assertStringContainsString('card p-5 space-y-4 overflow-visible', $html);
        $this->assertSame(2, substr_count($html, 'overflow-visible'), 'Les cartes véhicule et client doivent être en overflow-visible.');
        $this->assertSame(2, substr_count($html, 'max-h-64 overflow-y-auto'), 'Les listes de suggestions doivent être bornées.');
    }

    public function test_la_recherche_de_vehicule_ne_rouvre_pas_la_liste_apres_selection(): void
    {
        $user = $this->adminLavage();
        $this->formule($user);

        $html = $this->actingAs($user)
            ->get(route('dashboard.lavage.passages.create'))
            ->assertOk()
            ->getContent();

        // Le `change` du champ relance une recherche après le clic : elle doit
        // être ignorée si le véhicule est déjà sélectionné (sinon la liste
        // reste affichée et il faut cliquer deux fois).
        $this->assertStringContainsString('this.selection && this.selection.plaque === saisie', $html);
        $this->assertStringContainsString('requeteVehicule', $html);
        $this->assertStringContainsString('requeteClient', $html);
    }

    public function test_le_formulaire_adapte_l_affichage_au_vehicule_reconnu_et_au_carnet(): void
    {
        $user = $this->adminLavage();
        $this->formule($user);

        $html = $this->actingAs($user)
            ->get(route('dashboard.lavage.passages.create'))
            ->assertOk()
            ->getContent();

        // Véhicule reconnu : la fiche de saisie laisse place au récapitulatif.
        $this->assertStringContainsString('x-if="selection"', $html);
        $this->assertStringContainsString('x-if="!selection"', $html);
        $this->assertStringContainsString('effacerVehicule()', $html);
        $this->assertStringContainsString('Véhicule reconnu', $html);

        // Carnet utilisé : ni carte Formules, ni champs d'encaissement.
        $this->assertSame(2, substr_count($html, 'x-if="!carnetActif"'), 'La carte Formules et les champs d\'encaissement doivent être conditionnés au carnet.');
        $this->assertStringContainsString('Réglé par le carnet', $html);
    }

    public function test_le_formulaire_propose_la_recherche_de_vehicule_et_du_carnet(): void
    {
        $user = $this->adminLavage();
        $this->formule($user);

        $html = $this->actingAs($user)
            ->get(route('dashboard.lavage.passages.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('x-data="lavagePassageForm(', $html);
        $this->assertStringContainsString('name="vehicule_plaque"', $html);
        $this->assertStringContainsString('vehicules/recherche', $html);
        $this->assertStringContainsString('name="abonnement_id"', $html);
        $this->assertStringContainsString('prestationsDisponibles', $html);
    }

    public function test_ajout_d_une_formule_cree_la_categorie_lavage(): void
    {
        $user = $this->adminLavage();

        $this->actingAs($user)
            ->post(route('dashboard.lavage.formules.store'), [
                'nom' => 'Lavage express',
                'prix' => 1000,
            ])
            ->assertSessionHas('success');

        $categorie = CategoriePrestation::where('nom', 'Lavage auto')->firstOrFail();
        $this->assertSame(1, $categorie->prestations()->count());
    }

    public function test_la_page_formules_affiche_le_bouton_nouvelle_formule_et_les_actions(): void
    {
        $user = $this->adminLavage();
        $formule = $this->formule($user);

        $html = $this->actingAs($user)
            ->get(route('dashboard.lavage.formules'))
            ->assertOk()
            ->getContent();

        // Le formulaire est replié derrière le bouton, pas affiché d'emblée.
        $this->assertStringContainsString('...formulesPage(', $html);
        $this->assertStringContainsString("maelyaAjax.page('[data-formules-zone]'", $html);
        $this->assertStringContainsString('ouvrirCreation()', $html);
        $this->assertStringContainsString('x-show="creation"', $html);

        $this->assertStringContainsString('ouvrirEdition(', $html);
        $this->assertStringContainsString(route('dashboard.lavage.formules.toggle', $formule), $html);
        $this->assertStringContainsString(route('dashboard.lavage.formules.destroy', $formule), $html);
    }

    public function test_une_formule_peut_etre_modifiee_desactivee_puis_supprimee(): void
    {
        $user = $this->adminLavage();
        $formule = $this->formule($user, 'Lavage simple', 1000);

        $this->actingAs($user)
            ->put(route('dashboard.lavage.formules.update', $formule), [
                'nom' => 'Lavage simple + séchage',
                'prix' => 1500,
                'duree' => 30,
            ])
            ->assertSessionHas('success');

        $formule->refresh();
        $this->assertSame('Lavage simple + séchage', $formule->nom);
        $this->assertSame(1500, $formule->prix);
        $this->assertSame(30, $formule->duree);

        $this->actingAs($user)
            ->patch(route('dashboard.lavage.formules.toggle', $formule))
            ->assertSessionHas('success');

        $this->assertFalse($formule->fresh()->actif);

        $this->actingAs($user)
            ->patch(route('dashboard.lavage.formules.toggle', $formule))
            ->assertSessionHas('success');

        $this->assertTrue($formule->fresh()->actif);

        $this->actingAs($user)
            ->delete(route('dashboard.lavage.formules.destroy', $formule))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('prestations', ['id' => $formule->id]);
    }

    public function test_un_employe_ne_peut_pas_gerer_les_formules(): void
    {
        $admin = $this->adminLavage();
        $this->formule($admin);

        $employe = User::factory()->create([
            'role' => 'employe',
            'actif' => true,
            'institut_id' => $admin->institut_id,
        ]);

        $this->actingAs($employe)
            ->get(route('dashboard.lavage.formules'))
            ->assertForbidden();
    }

    public function test_la_fiche_client_affiche_les_lavages(): void
    {
        $user = $this->adminLavage();
        $passage = $this->creerPassage($user);

        $this->actingAs($user)
            ->get(route('dashboard.clients.show', $passage->client_id))
            ->assertOk()
            ->assertSee('Lavages auto')
            ->assertSee('#'.$passage->numero);
    }

    public function test_la_recherche_de_vehicule_renvoie_le_carnet_utilisable(): void
    {
        $user = $this->adminLavage();

        $this->actingAs($user)->post(route('dashboard.lavage.abonnements.store'), [
            'vehicule_plaque' => 'GH 321 IJ',
            'libelle' => 'Carnet 5 lavages',
            'nb_lavages' => 5,
            'prix_total' => 10000,
            'mode_paiement' => 'cash',
        ]);

        $this->actingAs($user)
            ->getJson(route('dashboard.lavage.vehicules.recherche', ['q' => 'GH321']))
            ->assertOk()
            ->assertJsonPath('0.plaque', 'GH321IJ')
            ->assertJsonPath('0.abonnement.solde', 5);
    }
}
