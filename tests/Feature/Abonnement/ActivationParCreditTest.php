<?php

namespace Tests\Feature\Abonnement;

use App\Models\Abonnement;
use App\Models\Notif;
use App\Models\PlanAbonnement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Mise à niveau payée par le crédit des jours restants.
 *
 * Quand le crédit couvre tout le prix, il n'y a rien à encaisser : envoyer le
 * client vers un moyen de paiement puis attendre une validation manuelle
 * reviendrait à bloquer quelqu'un qui a déjà payé. L'activation est immédiate.
 */
class ActivationParCreditTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private PlanAbonnement $premium;
    private PlanAbonnement $premiumPlus;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->owner = $this->creerAdmin();

        // `creerAdmin()` pose un abonnement d'essai : les périodes du test
        // doivent être les seules à décider.
        Abonnement::withoutGlobalScopes()->where('user_id', $this->owner->id)->delete();

        $this->premium = $this->creerPlan([
            'nom'        => 'Premium',
            'slug'       => 'premium',
            'duree_type' => 'mensuel',
            'ordre'      => 1,
            'prix'       => 4900,
        ]);

        $this->premiumPlus = $this->creerPlan([
            'nom'        => 'Premium+',
            'slug'       => 'premium-plus',
            'duree_type' => 'mensuel',
            'ordre'      => 2,
            'prix'       => 9900,
        ]);
    }

    /**
     * Abonnement Premium en cours. `$joursRestants` et `$joursPeriode` pilotent
     * la valeur du crédit : montant / joursPeriode × joursRestants.
     */
    private function abonnementEnCours(int $joursPeriode, int $joursRestants): Abonnement
    {
        return Abonnement::create([
            'user_id'   => $this->owner->id,
            'plan_id'   => $this->premium->id,
            'montant'   => 14700,
            'periode'   => 'trimestre',
            'statut'    => 'actif',
            'debut_le'  => now()->subDays($joursPeriode - $joursRestants)->toDateString(),
            'expire_le' => now()->addDays($joursRestants)->toDateString(),
        ]);
    }

    private function souscrire(array $payload = [])
    {
        return $this->actingAs($this->owner)
            ->from(route('abonnement.souscrire.show', $this->premiumPlus))
            ->post(route('abonnement.souscrire', $this->premiumPlus), array_merge([
                'periode' => 'mensuel',
            ], $payload));
    }

    public function test_un_credit_superieur_au_prix_active_immediatement(): void
    {
        // 14 700 F pour 90 jours, 88 jours restants → crédit 14 373 F > 9 900 F.
        $ancien = $this->abonnementEnCours(90, 88);

        $this->souscrire()
            ->assertRedirect(route('abonnement.plans'))
            ->assertSessionHas('success');

        $nouveau = Abonnement::withoutGlobalScopes()
            ->where('user_id', $this->owner->id)
            ->where('plan_id', $this->premiumPlus->id)
            ->first();

        $this->assertNotNull($nouveau, 'L\'abonnement Premium+ doit être créé.');
        $this->assertSame('actif', $nouveau->statut);
        $this->assertSame(now()->toDateString(), $nouveau->debut_le->toDateString());
        $this->assertSame(now()->addDays(30)->toDateString(), $nouveau->expire_le->toDateString());
        $this->assertSame(0, $nouveau->montant, 'Rien n\'a été encaissé.');
        $this->assertNull($nouveau->valide_par, 'Activation automatique, sans administrateur.');
        $this->assertTrue($nouveau->metadata['activation_immediate']);
        $this->assertTrue($nouveau->metadata['mise_a_niveau']);
        $this->assertSame(88, $nouveau->metadata['credit_mise_a_niveau']['jours']);
        $this->assertSame(9900, $nouveau->metadata['credit_mise_a_niveau']['montant'], 'Crédit plafonné au prix dû.');
        $this->assertSame(9900, $nouveau->metadata['credit_mise_a_niveau']['prix_brut']);

        $this->assertSame('expire', $ancien->fresh()->statut, 'L\'ancien plan est remplacé tout de suite.');
    }

    public function test_aucune_demande_en_attente_n_est_laissee(): void
    {
        $this->abonnementEnCours(90, 88);

        $this->souscrire()->assertRedirect(route('abonnement.plans'));

        $this->assertSame(
            0,
            Abonnement::withoutGlobalScopes()
                ->where('user_id', $this->owner->id)
                ->where('statut', 'en_attente')
                ->count(),
            'Le client ne doit pas laisser une demande à valider derrière lui.'
        );
    }

    public function test_le_client_voit_son_nouveau_plan_sans_recharger_la_page(): void
    {
        $this->abonnementEnCours(90, 88);

        $this->souscrire();

        $this->assertSame('premium-plus', $this->owner->fresh()->abonnementActif?->plan?->slug);
    }

    public function test_une_notification_confirme_l_activation(): void
    {
        $this->abonnementEnCours(90, 88);

        $this->souscrire();

        $this->assertDatabaseHas('notifs', [
            'user_id' => $this->owner->id,
            'type'    => 'abonnement_valide',
        ]);
        $this->assertSame(
            1,
            Notif::where('user_id', $this->owner->id)->where('type', 'abonnement_valide')->count()
        );
    }

    public function test_l_option_boutique_cochee_est_ouverte_pour_la_nouvelle_periode(): void
    {
        $this->abonnementEnCours(90, 88); // crédit 14 373 F : couvre 9 900 + 3 900

        $institut = $this->owner->mesInstituts()->first();
        $this->assertNotNull($institut);

        $this->souscrire(['boutiques' => [$institut->id]])
            ->assertRedirect(route('abonnement.plans'));

        $nouveau = Abonnement::withoutGlobalScopes()
            ->where('user_id', $this->owner->id)
            ->where('plan_id', $this->premiumPlus->id)
            ->first();

        $this->assertSame(0, $nouveau->montant);
        $this->assertSame(
            $nouveau->expire_le->toDateString(),
            $institut->fresh()->boutique_option_expire_le->toDateString(),
            'La boutique suit la nouvelle échéance.'
        );
        $this->assertTrue($institut->fresh()->hasBoutiqueOption());
    }

    public function test_un_credit_insuffisant_reste_une_demande_a_valider(): void
    {
        // 60 jours restants sur 90 → crédit 9 800 F, il reste 100 F à payer.
        $ancien = $this->abonnementEnCours(90, 60);

        $this->souscrire()->assertSessionHas('error');

        $this->assertSame(
            0,
            Abonnement::withoutGlobalScopes()->where('statut', 'en_attente')->count(),
            'Sans justificatif, aucune demande n\'est créée.'
        );
        $this->assertSame('actif', $ancien->fresh()->statut, 'L\'ancien plan reste actif tant que rien n\'est payé.');
    }

    public function test_un_credit_partiel_conserve_le_net_a_payer(): void
    {
        $this->abonnementEnCours(90, 60);

        $this->souscrire(['reference_transfert' => 'OM-123456'])->assertRedirect(route('abonnement.plans'));

        $demande = Abonnement::withoutGlobalScopes()
            ->where('user_id', $this->owner->id)
            ->where('statut', 'en_attente')
            ->first();

        $this->assertNotNull($demande);
        $this->assertSame(100, $demande->montant, '9 900 − 9 800 de crédit.');
        $this->assertSame(9800, $demande->metadata['credit_mise_a_niveau']['montant']);
        $this->assertArrayNotHasKey('activation_immediate', $demande->metadata);
    }

    public function test_une_demande_deja_en_attente_bloque_l_activation_automatique(): void
    {
        $this->abonnementEnCours(90, 88);

        Abonnement::create([
            'user_id' => $this->owner->id,
            'plan_id' => $this->premiumPlus->id,
            'montant' => 9900,
            'periode' => 'mensuel',
            'statut'  => 'en_attente',
        ]);

        $this->souscrire()->assertSessionHas('error');

        $this->assertSame(
            1,
            Abonnement::withoutGlobalScopes()
                ->where('user_id', $this->owner->id)
                ->where('statut', 'en_attente')
                ->count(),
            'La demande existante n\'est ni validée ni dupliquée.'
        );
    }

    public function test_la_page_de_souscription_expose_le_credit_de_mise_a_niveau(): void
    {
        $this->abonnementEnCours(90, 88);

        $this->actingAs($this->owner)
            ->get(route('abonnement.souscrire.show', $this->premiumPlus) . '?periode=mensuel')
            ->assertOk()
            ->assertSee('Activer maintenant')
            ->assertSee('14373')
            ->assertSee('88');
    }
}
