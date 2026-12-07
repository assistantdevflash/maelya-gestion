<?php

namespace Tests\Feature\Ui;

use App\Models\CategoriePrestation;
use App\Models\EtablissementType;
use App\Models\Prestation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Toutes les confirmations passent par la modale maison : le `confirm()`
 * natif du navigateur n'est plus utilisé dans les vues.
 */
class ConfirmModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_layouts_incluent_la_modale_de_confirmation(): void
    {
        $layouts = [
            'layouts/dashboard.blade.php',
            'layouts/admin.blade.php',
            'layouts/commercial.blade.php',
            'boutique/layouts/app.blade.php',
        ];

        foreach ($layouts as $layout) {
            $contenu = File::get(resource_path('views/'.$layout));

            $this->assertStringContainsString("@include('partials.confirm-modal')", $contenu, $layout);
        }
    }

    public function test_la_modale_repond_aux_formulaires_data_confirm(): void
    {
        $partial = File::get(resource_path('views/partials/confirm-modal.blade.php'));

        $this->assertStringContainsString('id="maelya-confirm"', $partial);
        $this->assertStringContainsString('window.maelyaConfirm', $partial);
        $this->assertStringContainsString('form[data-confirm]', $partial);
        $this->assertStringContainsString('requestSubmit', $partial);

        // L'écoute doit se faire en capture avec stopPropagation : sinon
        // app.js (barre de progression + bouton désactivé) démarre son
        // chargement alors qu'une annulation n'entraîne aucune navigation.
        $this->assertStringContainsString('e.stopPropagation()', $partial);
        $this->assertStringContainsString('}, true);', $partial);
    }

    public function test_aucune_vue_n_utilise_le_confirm_natif(): void
    {
        $fautifs = [];

        foreach (File::allFiles(resource_path('views')) as $fichier) {
            // Le partial de confirmation contient le repli volontaire.
            if ($fichier->getFilename() === 'confirm-modal.blade.php') {
                continue;
            }

            $contenu = File::get($fichier->getPathname());

            if (str_contains($contenu, 'return confirm(') || str_contains($contenu, 'window.confirm(')) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        $this->assertSame([], $fautifs, 'Utilisez data-confirm="..." sur le formulaire au lieu de window.confirm().');
    }

    public function test_le_tableau_de_bord_affiche_la_modale(): void
    {
        $user = $this->creerAdmin();

        $this->actingAs($user)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('maelya-confirm', false);
    }

    public function test_une_page_du_module_lavage_expose_les_confirmations_personnalisees(): void
    {
        EtablissementType::updateOrCreate(
            ['code' => 'lavage_auto'],
            ['libelle' => 'Lavage auto', 'module_metier' => 'lavage_auto', 'actif' => true, 'position' => 11]
        );

        Cache::forget('etablissement_type_modules');

        $user = $this->creerAdmin([], ['type' => 'lavage_auto']);
        $categorie = CategoriePrestation::create([
            'institut_id' => $user->institut_id,
            'nom' => 'Lavage auto',
            'ordre' => 0,
        ]);

        Prestation::create([
            'institut_id' => $user->institut_id,
            'categorie_id' => $categorie->id,
            'nom' => 'Lavage extérieur',
            'prix' => 1000,
            'actif' => true,
        ]);

        $html = $this->actingAs($user)
            ->get(route('dashboard.lavage.formules'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-confirm="Supprimer cette formule ?"', $html);
        $this->assertStringNotContainsString('onsubmit="return confirm(', $html);
        $this->assertStringContainsString('id="maelya-confirm"', $html);
    }
}
