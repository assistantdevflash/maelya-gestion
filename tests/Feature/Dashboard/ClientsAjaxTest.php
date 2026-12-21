<?php

namespace Tests\Feature\Dashboard;

use App\Models\AvisClient;
use App\Models\Client;
use App\Models\Vente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lot AJAX — page « Clients ».
 *
 * Même motif que les Prestations : les formulaires marqués `data-ajax`
 * reçoivent du JSON (message + fragment `_contenu` re-rendu + cible à mettre
 * en évidence). Sans en-tête JSON, la redirection + flash historiques sont
 * conservés (la page fonctionne sans JavaScript).
 */
class ClientsAjaxTest extends TestCase
{
    use RefreshDatabase;

    private const JSON = ['Accept' => 'application/json'];

    private function creerClient(array $attributs = []): Client
    {
        return Client::create(array_merge([
            'prenom' => 'Awa',
            'nom' => 'Koné',
            'telephone' => '0701020304',
            'actif' => true,
        ], $attributs));
    }

    private function creerVente(Client $client): Vente
    {
        return Vente::create([
            'institut_id' => $client->institut_id,
            'client_id' => $client->id,
            'user_id' => auth()->id(),
            'total' => 5000,
            'mode_paiement' => 'cash',
            'montant_cash' => 5000,
            'statut' => 'validee',
        ]);
    }

    private function creerAvis(Client $client, string $statut = 'en_attente'): AvisClient
    {
        return AvisClient::create([
            'institut_id' => $client->institut_id,
            'client_id' => $client->id,
            'client_nom_snap' => $client->nom_complet,
            'note' => 5,
            'commentaire' => 'Très bien',
            'statut' => $statut,
            'repondu_le' => now(),
        ]);
    }

    // ── Création ──────────────────────────────────────────────────────────────

    public function test_store_en_json_renvoie_le_fragment_et_le_message(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);

        $reponse = $this->post(route('dashboard.clients.store'), [
            'type_client' => 'personne_physique',
            'prenom' => 'Marie',
            'nom' => 'Dupont',
            'telephone' => '0707070707',
        ], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Client ajouté avec succès.');

        $client = Client::where('telephone', '0707070707')->firstOrFail();

        // La ligne créée est désignée pour être mise en évidence.
        $this->assertSame(
            ['type' => 'client', 'id' => $client->id, 'etat' => 'nouvelle'],
            $reponse->json('cible')
        );

        $html = $reponse->json('html');
        $this->assertStringContainsString('Marie Dupont', $html);
        $this->assertStringContainsString('data-client="'.$client->id.'"', $html);

        $this->assertDatabaseHas('clients', ['id' => $client->id, 'institut_id' => $user->institut_id]);
        // Aucun flash : sans rechargement, il s'afficherait plus tard.
        $this->assertFalse(session()->has('success'));
    }

    public function test_store_en_json_renvoie_422_avec_les_erreurs_par_champ(): void
    {
        $user = $this->creerAdmin();

        $this->actingAs($user)
            ->post(route('dashboard.clients.store'), [], self::JSON)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['type_client', 'telephone'])
            ->assertJsonMissingPath('html');

        $this->assertDatabaseCount('clients', 0);
    }

    public function test_store_en_json_refuse_un_doublon_avec_un_message(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $this->creerClient(['telephone' => '0707070707', 'prenom' => 'Awa', 'nom' => 'Koné']);

        $this->post(route('dashboard.clients.store'), [
            'type_client' => 'personne_physique',
            'prenom' => 'Autre',
            'nom' => 'Personne',
            'telephone' => '0707070707',
        ], self::JSON)
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'Un client existe déjà avec ce téléphone ou email : Awa Koné.');

        $this->assertDatabaseCount('clients', 1);
    }

    public function test_le_fragment_renvoye_respecte_le_filtre_de_recherche(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $this->creerClient(['prenom' => 'Awa', 'nom' => 'Koné', 'telephone' => '111']);
        $this->creerClient(['prenom' => 'Zoro', 'nom' => 'Traoré', 'telephone' => '222']);

        // La page est filtrée sur « awa » ; la mutation conserve ce filtre.
        $reponse = $this->post(route('dashboard.clients.store', ['q' => 'awa']), [
            'type_client' => 'personne_physique',
            'prenom' => 'Awatou',
            'nom' => 'Bamba',
            'telephone' => '333',
        ], self::JSON);

        $reponse->assertOk();

        $html = $reponse->json('html');
        $this->assertStringContainsString('Awa Koné', $html);
        $this->assertStringContainsString('Awatou Bamba', $html);
        $this->assertStringNotContainsString('Zoro', $html);
        $this->assertStringContainsString('name="q" value="awa"', $html);
    }

    public function test_le_fragment_ne_contient_que_l_etablissement_courant(): void
    {
        $user = $this->creerAdmin();
        $autre = $this->creerAdmin();

        $this->actingAs($autre);
        $this->creerClient(['prenom' => 'Secret', 'nom' => 'Ailleurs', 'telephone' => '999']);

        $this->actingAs($user);
        $reponse = $this->post(route('dashboard.clients.store'), [
            'type_client' => 'personne_physique',
            'prenom' => 'Visible',
            'nom' => 'Ici',
            'telephone' => '111',
        ], self::JSON);

        $html = $reponse->json('html');
        $this->assertStringContainsString('Visible Ici', $html);
        $this->assertStringNotContainsString('Secret', $html);
    }

    // ── Mise à jour ───────────────────────────────────────────────────────────

    public function test_update_en_json_renvoie_le_fragment_et_la_cible(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $client = $this->creerClient(['prenom' => 'Ancien', 'nom' => 'Nom']);

        $reponse = $this->put(route('dashboard.clients.update', $client), [
            'type_client' => 'personne_physique',
            'prenom' => 'Nouveau',
            'nom' => 'Nom',
            'telephone' => '0701020304',
        ], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Client mis à jour.');

        $this->assertSame(
            ['type' => 'client', 'id' => $client->id, 'etat' => 'modifiee'],
            $reponse->json('cible')
        );

        $html = $reponse->json('html');
        $this->assertStringContainsString('Nouveau Nom', $html);
        $this->assertStringNotContainsString('Ancien Nom', $html);
        $this->assertSame('Nouveau', $client->fresh()->prenom);
    }

    public function test_update_en_json_renvoie_422_si_le_telephone_manque(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $client = $this->creerClient();

        $this->put(route('dashboard.clients.update', $client), [
            'type_client' => 'personne_physique',
            'prenom' => 'Awa',
            'nom' => 'Koné',
        ], self::JSON)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['telephone']);
    }

    // ── Archivage / suppression ───────────────────────────────────────────────

    public function test_archiver_en_json_renvoie_le_client_modifie(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $client = $this->creerClient(['actif' => true]);

        $reponse = $this->post(route('dashboard.clients.archiver', $client), [], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Client archivé.');

        $this->assertFalse($client->fresh()->actif);
        $this->assertSame(
            ['type' => 'client', 'id' => $client->id, 'etat' => 'modifiee'],
            $reponse->json('cible')
        );
        $this->assertStringContainsString('data-client="'.$client->id.'"', $reponse->json('html'));

        $this->post(route('dashboard.clients.archiver', $client), [], self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Client réactivé.');
        $this->assertTrue($client->fresh()->actif);
    }

    public function test_destroy_en_json_renvoie_le_fragment_sans_le_client(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $client = $this->creerClient(['prenom' => 'À supprimer', 'nom' => 'Client']);
        $this->creerClient(['prenom' => 'Autre', 'nom' => 'Client', 'telephone' => '222']);

        $reponse = $this->post(route('dashboard.clients.destroy', $client), ['_method' => 'DELETE'], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Client définitivement supprimé.')
            ->assertJsonPath('cible', null);

        $html = $reponse->json('html');
        $this->assertStringNotContainsString('À supprimer', $html);
        $this->assertStringContainsString('Autre Client', $html);
        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
    }

    public function test_destroy_en_json_refuse_un_client_lie(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $client = $this->creerClient();
        $this->creerVente($client);

        $reponse = $this->post(route('dashboard.clients.destroy', $client), ['_method' => 'DELETE'], self::JSON);

        $reponse->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'Impossible de supprimer ce client car il est lié à : 1 vente.');

        $this->assertDatabaseHas('clients', ['id' => $client->id]);
    }

    // ── Avis (onglet de la même page) ─────────────────────────────────────────

    public function test_avis_approuve_en_json_renvoie_le_fragment_clients(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $client = $this->creerClient();
        $avis = $this->creerAvis($client);

        $reponse = $this->post(route('dashboard.avis.approuver', $avis), ['fragment' => 'clients'], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Avis approuvé et publié sur la vitrine.');

        $this->assertSame('approuve', $avis->fresh()->statut);
        $this->assertSame(
            ['type' => 'avis', 'id' => $avis->id, 'etat' => 'modifiee'],
            $reponse->json('cible')
        );
        $this->assertStringContainsString('data-avis="'.$avis->id.'"', $reponse->json('html'));
    }

    public function test_avis_rejete_en_json_renvoie_le_fragment_clients(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $client = $this->creerClient();
        $avis = $this->creerAvis($client);

        $this->post(route('dashboard.avis.rejeter', $avis), ['fragment' => 'clients'], self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Avis rejeté.');

        $this->assertSame('rejete', $avis->fresh()->statut);
    }

    public function test_avis_en_json_sans_fragment_clients_renvoie_le_fragment_avis(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $client = $this->creerClient();
        $avis = $this->creerAvis($client);

        // Page « Avis clients » autonome : elle a son propre fragment.
        $reponse = $this->post(route('dashboard.avis.approuver', $avis), [], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Avis approuvé et publié sur la vitrine.');

        $this->assertStringContainsString('data-avis="'.$avis->id.'"', $reponse->json('html'));
        $this->assertStringContainsString('Avis clients', $reponse->json('html'));

        // Sans JavaScript, la redirection + flash restent en place.
        $avis->update(['statut' => 'en_attente']);
        $this->post(route('dashboard.avis.rejeter', $avis))
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    // ── Repli sans JavaScript ─────────────────────────────────────────────────

    public function test_sans_javascript_les_mutations_redirigent_toujours(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $client = $this->creerClient();
        $avis = $this->creerAvis($client);

        $this->post(route('dashboard.clients.store'), [
            'type_client' => 'personne_physique',
            'prenom' => 'Marie',
            'nom' => 'Dupont',
            'telephone' => '0707070707',
        ])->assertRedirect(route('dashboard.clients.index'))->assertSessionHas('success');

        $this->put(route('dashboard.clients.update', $client), [
            'type_client' => 'personne_physique',
            'prenom' => 'Awa',
            'nom' => 'Koné',
            'telephone' => '0701020304',
        ])->assertRedirect()->assertSessionHas('success');

        $this->post(route('dashboard.clients.archiver', $client))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->post(route('dashboard.avis.approuver', $avis))
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    // ── Page ──────────────────────────────────────────────────────────────────

    public function test_la_page_expose_la_zone_et_les_formulaires_ajax(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $this->creerClient();

        $reponse = $this->get(route('dashboard.clients.index'))->assertOk();

        // La zone porte l'espacement des sections (sinon tout s'affiche collé).
        $reponse->assertSee('data-clients-zone class="space-y-5"', false);
        // Les retours d'action passent par le toast global (pas de bandeau en tête de page).
        $reponse->assertDontSee('maelya-retour', false);
        $reponse->assertSee('maelyaAjax.toast(', false);
        $reponse->assertSee('x-data="clientsPage"', false);
        $reponse->assertSee('data-ajax', false);
        $reponse->assertSee("viewMode: 'table'", false);
    }
}
