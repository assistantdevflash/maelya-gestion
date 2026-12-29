<?php
namespace Tests\Feature\Boutique;
use App\Models\Abonnement;
use App\Models\CategorieProduit;
use App\Models\Institut;
use App\Models\PlanAbonnement;
use App\Models\Produit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;
class DbgFiltreTest extends TestCase {
    use RefreshDatabase;
    public function test_dbg(): void {
        $institut = $this->creerInstitut(['boutique_active' => true, 'boutique_option_active' => true, 'boutique_option_expire_le' => now()->addMonth()->toDateString()]);
        $owner = User::factory()->create(['role' => 'admin', 'actif' => true, 'institut_id' => $institut->id]);
        $institut->forceFill(['proprietaire_id' => $owner->id])->save();
        $plan = PlanAbonnement::create(['nom' => 'Premium', 'slug' => 'premium', 'duree_type' => 'mensuel', 'duree_jours' => 30, 'prix' => 9900, 'actif' => true]);
        Abonnement::create(['user_id' => $owner->id, 'plan_id' => $plan->id, 'montant' => 0, 'periode' => 'essai', 'statut' => 'actif', 'debut_le' => now(), 'expire_le' => now()->addDays(30)]);
        $cat = CategorieProduit::create(['institut_id' => $institut->id, 'nom' => 'Divers']);
        foreach ([['Eco', 1000], ['Milieu', 5000], ['Luxe', 20000]] as [$n, $p]) {
            Produit::create(['institut_id' => $institut->id, 'categorie_id' => $cat->id, 'nom' => $n, 'prix_vente' => $p, 'prix_achat' => 100, 'stock' => 5, 'actif' => true, 'visible_boutique' => true]);
        }
        Cache::flush();
        $r = $this->get(route('shop.index', ['slug' => $institut->slug, 'prix_min' => 2000, 'prix_max' => 10000]))->assertOk();
        fwrite(STDERR, 'PRIX: ' . json_encode(collect($r->viewData('produits')->items())->pluck('nom')->all()) . "\n");
        $r2 = $this->get(route('shop.index', ['slug' => $institut->slug, 'tri' => 'nouveaute']))->assertOk();
        fwrite(STDERR, 'NOUVEAU: ' . json_encode($r2->viewData('tri')) . ' ' . json_encode(collect($r2->viewData('produits')->items())->pluck('nom')->all()) . "\n");
        fwrite(STDERR, 'ROBOTS: ' . (str_contains($r->getContent(), 'noindex') ? 'noindex' : 'index') . "\n");
        $this->assertTrue(true);
    }
}
