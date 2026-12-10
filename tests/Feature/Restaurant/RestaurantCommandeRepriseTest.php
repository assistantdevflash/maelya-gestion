<?php

namespace Tests\Feature\Restaurant;

use App\Models\CategoriePrestation;
use App\Models\Client;
use App\Models\CodeReduction;
use App\Models\EtablissementType;
use App\Models\Prestation;
use App\Models\RestaurantCommande;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Reprise de la saisie après une erreur de validation.
 *
 * La composition d'une commande vit dans le navigateur (Alpine) : sans
 * restitution explicite, oublier une table faisait perdre tous les plats
 * saisis et le serveur devait tout retaper. Les lignes, le type de service,
 * le client et le code de réduction sont donc rechargés depuis `old()`.
 */
class RestaurantCommandeRepriseTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $institutId;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');

        EtablissementType::updateOrCreate(
            ['code' => 'restaurant'],
            ['libelle' => 'Restaurant', 'module_metier' => 'restaurant', 'actif' => true, 'position' => 30]
        );

        $this->admin = $this->creerAdmin([], ['type' => 'restaurant']);
        $this->institutId = $this->admin->institut_id;
    }

    private function plat(string $nom = 'Poulet braisé', int $prix = 3000): Prestation
    {
        $section = CategoriePrestation::firstOrCreate(
            ['institut_id' => $this->institutId, 'nom' => 'Plats'],
            ['ordre' => 0]
        );

        return Prestation::create([
            'institut_id' => $this->institutId,
            'categorie_id' => $section->id,
            'nom' => $nom,
            'prix' => $prix,
            'actif' => true,
        ]);
    }

    private function table(string $nom = 'T1'): RestaurantTable
    {
        return RestaurantTable::firstOrCreate(
            ['institut_id' => $this->institutId, 'nom' => $nom],
            ['zone' => 'salle', 'capacite' => 4, 'position' => 1, 'active' => true]
        );
    }

    public function test_oublier_la_table_conserve_les_plats_saisis(): void
    {
        $plat = $this->plat();

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.store'), [
                'type_service' => 'sur_place',
                'couverts' => 3,
                'notes' => 'Anniversaire',
                // table_id volontairement absent
                'lignes' => [
                    ['prestation_id' => $plat->id, 'quantite' => 2, 'notes' => 'sans piment'],
                ],
            ])
            ->assertSessionHasErrors('table_id');

        $this->assertSame(0, RestaurantCommande::count(), 'Aucune commande n\'est créée.');

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.create'))
            ->assertOk()
            ->assertSee('Anniversaire')
            ->assertSee('sans piment')
            // Les lignes sont bien transmises au navigateur pour restauration.
            ->assertViewHas('lignesOld', fn ($lignes) => is_array($lignes)
                && count($lignes) === 1
                && $lignes[0]['prestation_id'] === $plat->id
                && (int) $lignes[0]['quantite'] === 2)
            ->assertSee('restaurerLignes');
    }

    public function test_le_type_de_service_est_repris(): void
    {
        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.store'), [
                'type_service' => 'emporter',
                'couverts' => 1,
                // un service à emporter n'a pas de table : erreur sur les lignes
                'lignes' => [],
            ])
            ->assertSessionHasErrors('lignes');

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.create'))
            ->assertOk()
            ->assertViewHas('typeServiceOld', 'emporter');
    }

    public function test_le_client_selectionne_est_repris(): void
    {
        $client = Client::create([
            'institut_id' => $this->institutId,
            'type_client' => 'personne_physique',
            'prenom' => 'Awa',
            'nom' => 'Traoré',
            'telephone' => '0701020304',
            'actif' => true,
            'points_fidelite' => 0,
        ]);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.store'), [
                'type_service' => 'sur_place',
                'client_id' => $client->id,
                'lignes' => [],
            ])
            ->assertSessionHasErrors();

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.create'))
            ->assertOk()
            ->assertViewHas('clientOld', fn ($old) => ($old['id'] ?? null) === $client->id
                && str_contains($old['nom'] ?? '', 'Awa'));
    }

    public function test_un_code_valide_est_recharge_avec_sa_remise(): void
    {
        $plat = $this->plat();

        CodeReduction::create([
            'institut_id' => $this->institutId,
            'code' => 'RESTO10',
            'type' => 'pourcentage',
            'valeur' => 10,
            'actif' => true,
            'nb_utilisations' => 0,
        ]);

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.store'), [
                'type_service' => 'sur_place',
                'code_reduction' => 'RESTO10',
                'lignes' => [
                    ['prestation_id' => $plat->id, 'quantite' => 2],
                ],
            ])
            ->assertSessionHasErrors('table_id');

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.create'))
            ->assertOk()
            ->assertViewHas('codeInitial', fn ($code) => ($code['code'] ?? null) === 'RESTO10'
                && (int) $code['remise'] === 600
                && (int) $code['total'] === 5400);
    }

    public function test_un_code_devenu_invalide_n_est_pas_recharge(): void
    {
        $plat = $this->plat();

        CodeReduction::create([
            'institut_id' => $this->institutId,
            'code' => 'EXPIRE',
            'type' => 'montant_fixe',
            'valeur' => 500,
            'actif' => true,
            'date_fin' => now()->subDay(),
            'nb_utilisations' => 0,
        ]);

        // Le code est refusé par le service : la commande n'est pas créée.
        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.store'), [
                'type_service' => 'sur_place',
                'table_id' => $this->table()->id,
                'code_reduction' => 'EXPIRE',
                'lignes' => [
                    ['prestation_id' => $plat->id, 'quantite' => 1],
                ],
            ])
            ->assertSessionHas('error');

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.create'))
            ->assertOk()
            ->assertViewHas('codeInitial', null);
    }

    public function test_le_formulaire_bloque_l_envoi_sans_table_cote_navigateur(): void
    {
        // Le contrôle doit exister dans la page : c'est lui qui affiche le
        // message sans attendre un aller-retour serveur (lent sur mobile).
        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.create'))
            ->assertOk()
            ->assertSee('@submit.prevent="soumettre()"', false)
            ->assertSee('tableErreur', false)
            ->assertSee('Choisissez une table pour un service sur place.');
    }

    public function test_la_table_choisie_est_reprise(): void
    {
        $table = $this->table();

        $this->actingAs($this->admin)
            ->post(route('dashboard.restaurant.commandes.store'), [
                'type_service' => 'sur_place',
                'table_id' => $table->id,
                // Aucune ligne : erreur, mais la table reste choisie.
                'lignes' => [],
            ])
            ->assertSessionHasErrors('lignes');

        $this->actingAs($this->admin)
            ->get(route('dashboard.restaurant.commandes.create'))
            ->assertOk()
            ->assertViewHas('tablePreselectionnee', $table->id);
    }
}
