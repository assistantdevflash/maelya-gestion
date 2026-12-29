<?php

namespace Tests\Feature\Dashboard;

use App\Models\Commande;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Liste des commandes boutique.
 *
 * Bug corrigé : un `</div>` manquait pour fermer le `.card-body` du formulaire
 * de filtres. Le bloc suivant (carte + tableau des commandes) se retrouvait
 * alors **imbriqué** dans ce `.card-body` : les deux cartes paraissaient collées
 * et l'espacement `space-y-8` du conteneur ne s'appliquait plus.
 */
class CommandesIndexTest extends TestCase
{
    use RefreshDatabase;

    private function pageAvecUneCommande(): string
    {
        $admin = $this->creerAdmin();

        Commande::create([
            'institut_id'      => $admin->institut_id,
            'numero'           => 'CMD-TEST-' . uniqid(),
            'client_prenom'    => 'Basile',
            'client_nom'       => 'Tie',
            'client_telephone' => '0748606366',
            'client_adresse'   => 'Bingerville',
            'sous_total'       => 5000,
            'frais_livraison'  => 1500,
            'total'            => 6500,
            'statut'           => 'nouvelle',
            'mode_paiement'    => 'cash',
            'payee'            => false,
        ]);

        $response = $this->actingAs($admin)->get(route('dashboard.boutique.commandes.index'));
        $response->assertOk();

        return $response->getContent();
    }

    public function test_les_balises_div_sont_equilibrees(): void
    {
        $html = $this->pageAvecUneCommande();

        $this->assertSame(
            substr_count($html, '<div'),
            substr_count($html, '</div>'),
            'Nombre de <div> et de </div> différent : une balise n\'est pas fermée.'
        );
    }

    public function test_la_carte_des_commandes_suit_directement_le_formulaire(): void
    {
        $html = $this->pageAvecUneCommande();

        $debutFormulaire = strpos($html, '<form method="GET"');
        $this->assertNotFalse($debutFormulaire, 'Formulaire de filtres introuvable.');

        $finFormulaire = strpos($html, '</form>', $debutFormulaire);
        $this->assertNotFalse($finFormulaire, 'Formulaire de filtres non fermé.');

        // Les blocs restent des frères dans le `.space-y-8` commun : la carte
        // repliable des filtres (formulaire + `</div>` de la carte), la barre
        // d'actions groupées, puis la liste.
        $apres = substr($html, $finFormulaire, 600);
        $this->assertMatchesRegularExpression(
            '/<\/form>\s*<\/div>\s*<form id="form-actions-groupees"/',
            $apres,
            'La barre d\'actions groupées n\'est pas une soeur de la carte des filtres.'
        );

        // Les formulaires sont équilibrés (aucune imbrication possible sinon)
        $this->assertSame(
            substr_count($html, '<form'),
            substr_count($html, '</form>'),
            'Nombre de <form> et de </form> différent.'
        );

        $this->assertStringContainsString('class="space-y-8"', $html);
    }

    public function test_la_barre_d_actions_groupees_est_masquee_et_collee(): void
    {
        $html = $this->pageAvecUneCommande();

        // Masquée au chargement : elle n'apparaît qu'à la sélection
        $this->assertMatchesRegularExpression(
            '/<form id="form-actions-groupees"[^>]*class="[^"]*hidden[^"]*"/',
            $html,
            'La barre d\'actions groupées devrait être masquée par défaut.'
        );

        // Collée sous l'en-tête pendant le défilement
        $this->assertMatchesRegularExpression(
            '/<form id="form-actions-groupees"[^>]*class="[^"]*sticky[^"]*"/',
            $html,
            'La barre d\'actions groupées devrait être sticky.'
        );
    }

    public function test_seules_les_commandes_en_attente_ont_une_case_a_cocher(): void
    {
        $admin = $this->creerAdmin();

        foreach (['nouvelle', 'acceptee', 'livree'] as $statut) {
            Commande::create([
                'institut_id'      => $admin->institut_id,
                'numero'           => 'CMD-SEL-' . $statut,
                'client_prenom'    => 'Test', 'client_nom' => ucfirst($statut),
                'client_telephone' => '0701020304', 'client_adresse' => 'X',
                'sous_total'       => 1000, 'frais_livraison' => 0, 'total' => 1000,
                'statut'           => $statut, 'mode_paiement' => 'cash', 'payee' => false,
            ]);
        }

        $html = $this->actingAs($admin)
            ->get(route('dashboard.boutique.commandes.index'))
            ->assertOk()
            ->getContent();

        // Une seule case : la commande « nouvelle » (les autres n'en ont pas)
        $this->assertSame(
            1,
            substr_count($html, 'type="checkbox" form="form-actions-groupees"'),
            'Seules les commandes en attente devraient proposer une case à cocher.'
        );

        // Aucune case désactivée ne subsiste
        $this->assertStringNotContainsString('disabled>', $html);
    }
}
