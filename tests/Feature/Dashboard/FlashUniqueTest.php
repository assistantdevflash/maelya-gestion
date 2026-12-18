<?php

namespace Tests\Feature\Dashboard;

use App\Models\Client;
use App\Models\Credit;
use App\Models\Vente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Un message flash ne s'affiche qu'une fois.
 *
 * Le layout `x-dashboard-layout` rend déjà les messages `success`, `error` et
 * `warning` : les pages qui les réaffichaient dans leur propre gabarit
 * doublaient le message (ex. « Échéance reportée au … » en haut de la fiche
 * crédit). Ce test verrouille le comportement sur les pages récemment touchées.
 */
class FlashUniqueTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = 'MESSAGE-UNIQUE-OK';

    public function test_le_message_de_succes_n_est_affiche_qu_une_fois(): void
    {
        $user = $this->creerAdmin(['role' => 'admin'], ['credit_plafond_defaut' => 100000]);
        $this->actingAs($user);

        $client = Client::create([
            'institut_id' => $user->institut_id,
            'type_client' => 'personne_physique',
            'prenom' => 'Awa',
            'nom' => 'Kone',
            'telephone' => '0701020304',
        ]);

        $vente = Vente::create([
            'institut_id' => $user->institut_id,
            'user_id' => $user->id,
            'client_id' => $client->id,
            'numero' => 'V-'.uniqid(),
            'total' => 60000,
            'montant_paye' => 0,
            'mode_paiement' => 'credit',
            'credit_statut' => 'en_cours',
            'statut' => 'validee',
        ]);

        $credit = Credit::create([
            'institut_id' => $user->institut_id,
            'client_id' => $client->id,
            'vente_id' => $vente->id,
            'montant_total' => 60000,
            'apport_initial' => 0,
            'reste_a_payer' => 60000,
            'nb_echeances' => 3,
            'frequence' => 'mensuelle',
            'statut' => 'en_cours',
            'date_debut' => now(),
        ]);

        $pages = [
            'fiche crédit' => route('dashboard.credits.show', $credit),
            'liste crédits' => route('dashboard.credits.index'),
            'paramètres crédit' => route('dashboard.credits.parametres'),
            'produits' => route('dashboard.produits.index'),
            'clients' => route('dashboard.clients.index'),
            'devis' => route('dashboard.devis.index'),
            'fournisseurs' => route('dashboard.fournisseurs.index'),
            'inventaires' => route('dashboard.inventaires.index'),
            'mes établissements' => route('dashboard.mes-instituts.index'),
            'profil' => route('dashboard.profil.edit'),
        ];

        foreach ($pages as $nom => $url) {
            $html = $this->withSession(['success' => self::MESSAGE])
                ->get($url)
                ->assertOk()
                ->getContent();

            $this->assertSame(
                1,
                substr_count($html, self::MESSAGE),
                'Le message de succès est affiché '.substr_count($html, self::MESSAGE)." fois sur la page « {$nom} »."
            );
        }
    }
}
