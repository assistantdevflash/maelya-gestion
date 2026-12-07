<?php

namespace Tests\Feature\Pressing;

use App\Models\EtablissementType;
use App\Models\PressingCategorieTarif;
use App\Models\PressingDepotLigne;
use App\Models\PressingTarifPrix;
use App\Models\Prestation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Tarifs pressing par catégorie de prestation (lavage, séchage, repassage,
 * détachage…), sur le modèle des formules du module lavage auto.
 */
class PressingTarifCategorieTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');
    }

    private function adminPressing(): User
    {
        EtablissementType::updateOrCreate(
            ['code' => 'pressing'],
            ['libelle' => 'Pressing / Laverie', 'module_metier' => 'pressing', 'actif' => true, 'position' => 12]
        );

        return $this->creerAdmin([], ['type' => 'pressing']);
    }

    private function categorie(User $user, string $nom): PressingCategorieTarif
    {
        $this->actingAs($user)
            ->post(route('dashboard.pressing.categories-tarif.store'), ['nom' => $nom])
            ->assertSessionHas('success');

        return PressingCategorieTarif::where('nom', $nom)->firstOrFail();
    }

    private function tarif(User $user, array $prixCategories = [], int $prixBase = 2000): Prestation
    {
        $this->actingAs($user)->post(route('dashboard.pressing.tarifs.store'), [
            'nom' => 'Chemise',
            'prix' => $prixBase,
            'prix_categories' => $prixCategories,
        ])->assertSessionHas('success');

        return Prestation::where('nom', 'Chemise')->firstOrFail();
    }

    public function test_les_categories_standard_sont_creees_en_un_clic(): void
    {
        $user = $this->adminPressing();

        $this->actingAs($user)
            ->post(route('dashboard.pressing.categories-tarif.defaut'))
            ->assertSessionHas('success');

        $codes = PressingCategorieTarif::orderBy('position')->pluck('code')->all();

        $this->assertSame(['lavage', 'sechage', 'repassage', 'detachage'], $codes);

        // Idempotent
        $this->actingAs($user)->post(route('dashboard.pressing.categories-tarif.defaut'));
        $this->assertSame(4, PressingCategorieTarif::count());
    }

    public function test_la_grille_de_prix_est_enregistree_avec_le_tarif(): void
    {
        $user = $this->adminPressing();
        $lavage = $this->categorie($user, 'Lavage');
        $repassage = $this->categorie($user, 'Repassage');

        $prestation = $this->tarif($user, [
            $lavage->id => 1500,
            $repassage->id => 2500,
        ], 2000);

        $this->assertSame('Chemise', $prestation->nom);
        $this->assertSame(2, PressingTarifPrix::count());
        $this->assertSame(2500, (int) PressingTarifPrix::where('categorie_tarif_id', $repassage->id)->value('prix'));

        // Un prix vidé supprime la ligne : retour au prix de base
        $this->actingAs($user)->put(route('dashboard.pressing.tarifs.update', $prestation), [
            'nom' => 'Chemise',
            'prix' => 2000,
            'prix_categories' => [$lavage->id => 1500, $repassage->id => ''],
        ])->assertSessionHas('success');

        $this->assertSame(1, PressingTarifPrix::count());
    }

    public function test_la_page_tarifs_propose_la_meme_ergonomie_que_les_formules(): void
    {
        $user = $this->adminPressing();
        $lavage = $this->categorie($user, 'Lavage');
        $prestation = $this->tarif($user, [$lavage->id => 1500]);

        $html = $this->actingAs($user)
            ->get(route('dashboard.pressing.tarifs'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Nouveau tarif', $html);
        $this->assertStringContainsString('x-data="pressingTarifsPage(', $html);
        $this->assertStringContainsString('x-show="creation"', $html);
        $this->assertStringContainsString('ouvrirCreation()', $html);
        $this->assertStringContainsString('Catégories de prestation', $html);
        $this->assertStringContainsString('prix_categories['.$lavage->id.']', $html);
        $this->assertStringContainsString('1 prix', $html);

        $this->assertStringContainsString('ouvrirEdition(', $html);
        $this->assertStringContainsString(route('dashboard.pressing.tarifs.toggle', $prestation), $html);
        $this->assertStringContainsString(route('dashboard.pressing.tarifs.destroy', $prestation), $html);
        $this->assertStringContainsString(route('dashboard.pressing.categories-tarif.store'), $html);
    }

    public function test_une_categorie_peut_etre_renommee_desactivee_puis_supprimee(): void
    {
        $user = $this->adminPressing();
        $categorie = $this->categorie($user, 'Detachage');
        $this->categorie($user, 'Lavage'); // garde au moins une catégorie active

        $this->actingAs($user)
            ->put(route('dashboard.pressing.categories-tarif.update', $categorie), ['nom' => 'Détachage'])
            ->assertSessionHas('success');

        $this->assertSame('Détachage', $categorie->fresh()->nom);
        $this->assertSame('detachage', $categorie->fresh()->code, 'Le code reste stable pour les dépôts existants.');

        $this->actingAs($user)
            ->patch(route('dashboard.pressing.categories-tarif.toggle', $categorie))
            ->assertSessionHas('success');

        $this->assertFalse($categorie->fresh()->actif);

        $this->actingAs($user)
            ->delete(route('dashboard.pressing.categories-tarif.destroy', $categorie))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('pressing_categories_tarif', ['id' => $categorie->id]);
    }

    public function test_une_categorie_utilisee_par_un_prix_ne_peut_pas_etre_supprimee(): void
    {
        $user = $this->adminPressing();
        $lavage = $this->categorie($user, 'Lavage');
        $this->tarif($user, [$lavage->id => 1500]);

        $this->actingAs($user)
            ->delete(route('dashboard.pressing.categories-tarif.destroy', $lavage))
            ->assertSessionHas('error');

        $this->assertNotSoftDeleted('pressing_categories_tarif', ['id' => $lavage->id]);
    }

    public function test_le_depot_utilise_les_categories_de_l_etablissement(): void
    {
        $user = $this->adminPressing();
        $lavage = $this->categorie($user, 'Lavage');
        $this->categorie($user, 'Repassage');
        $this->tarif($user, [$lavage->id => 1500]);

        $html = $this->actingAs($user)
            ->get(route('dashboard.pressing.depots.create'))
            ->assertOk()
            ->getContent();

        // Les cases à cocher viennent des catégories, pas d'une liste figée.
        $this->assertStringContainsString('lignes[${index}][options][${option.code}]', $html);
        $this->assertStringContainsString('\u0022code\u0022:\u0022lavage\u0022', $html);
        $this->assertStringContainsString('\u0022code\u0022:\u0022repassage\u0022', $html);
        $this->assertStringContainsString('\u0022tarifs\u0022', $html);
    }

    public function test_un_depot_conserve_les_categories_cochees_avec_leurs_libelles(): void
    {
        $user = $this->adminPressing();
        $lavage = $this->categorie($user, 'Lavage');
        $express = $this->categorie($user, 'Livraison express');
        $this->tarif($user, [$lavage->id => 1500, $express->id => 500]);
        $prestation = Prestation::where('nom', 'Chemise')->firstOrFail();

        $this->actingAs($user)
            ->post(route('dashboard.pressing.depots.store'), [
                'lignes' => [[
                    'prestation_id' => $prestation->id,
                    'designation' => 'Chemise',
                    'quantite' => 1,
                    'prix_unitaire' => 2000,
                    'options' => [$lavage->code => '1', $express->code => '1'],
                ]],
                'mode_paiement' => 'cash',
            ])
            ->assertRedirect();

        $ligne = PressingDepotLigne::firstOrFail();

        $this->assertSame(['lavage' => '1', 'livraison_express' => '1'], $ligne->options);
        $this->assertSame('Lavage · Livraison express', $ligne->options_libelle);
    }
}
