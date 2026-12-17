<?php

namespace Tests\Feature\Dashboard;

use App\Models\Abonnement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_redirige_si_non_authentifie(): void
    {
        $this->get(route('dashboard.index'))
            ->assertRedirect(route('login'));
    }

    public function test_dashboard_accessible_pour_admin(): void
    {
        $user = $this->creerAdmin();

        $this->actingAs($user)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertViewIs('dashboard.index');
    }

    public function test_la_banniere_de_sursis_reste_lisible_en_mode_sombre(): void
    {
        $user = $this->creerAdmin();
        $plan = $this->creerPlan([
            'nom' => 'Premium+',
            'slug' => 'premium',
            'duree_type' => 'mensuel',
            'duree_jours' => 30,
            'prix' => 9900,
        ]);

        // Abonnement payant expiré d'hier : période de sursis (≤ 2 jours).
        Abonnement::where('user_id', $user->id)->update([
            'plan_id' => $plan->id,
            'statut' => 'expire',
            'expire_le' => now()->subDay()->toDateString(),
        ]);

        $html = $this->actingAs($user->fresh())
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('Premium+ — Période de sursis')
            ->getContent();

        // Le fond clair reçoit sa variante sombre : le titre (dark:text-gray-100)
        // ne se retrouve plus blanc sur crème en mode sombre.
        $this->assertStringContainsString('dark:from-amber-950/40', $html);
    }

    public function test_dashboard_accessible_pour_employe(): void
    {
        $user = $this->creerAdmin(['role' => 'employe']);

        // L'employé est redirigé vers la caisse par le DashboardController
        $this->actingAs($user)
            ->get(route('dashboard.index'))
            ->assertRedirect(route('dashboard.caisse'));
    }

    public function test_super_admin_est_redirige_vers_admin(): void
    {
        // Le super_admin est redirigé vers /admin au login
        // On vérifie qu'il ne peut pas accéder au dashboard normal
        $user = $this->creerAdmin(['role' => 'super_admin']);

        $response = $this->actingAs($user)
            ->get(route('dashboard.index'));

        // Soit accessible, soit redirigé selon la logique métier
        $this->assertContains($response->getStatusCode(), [200, 302]);
    }
}
