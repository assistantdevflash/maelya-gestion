<?php

namespace Tests\Feature\Dashboard;

use App\Models\CategoriePrestation;
use App\Models\Prestation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lot pilote AJAX — page « Prestations ».
 *
 * Les formulaires marqués `data-ajax` renvoient du JSON : message + fragment
 * `_contenu` re-rendu par le serveur (mêmes vues que le chargement initial),
 * et les erreurs de validation (422) champ par champ. Sans en-tête JSON
 * (`Accept: application/json`), le comportement historique — redirection +
 * flash — est conservé : la page fonctionne sans JavaScript.
 */
class PrestationsAjaxTest extends TestCase
{
    use RefreshDatabase;

    private const JSON = ['Accept' => 'application/json'];

    private function creerCategorie(string $nom = 'Coiffure'): CategoriePrestation
    {
        return CategoriePrestation::create(['nom' => $nom, 'ordre' => 1]);
    }

    private function creerPrestation(CategoriePrestation $categorie, string $nom = 'Coupe', bool $actif = true): Prestation
    {
        return Prestation::create([
            'categorie_id' => $categorie->id,
            'nom' => $nom,
            'prix' => 5000,
            'duree' => 30,
            'actif' => $actif,
        ]);
    }

    /** Compteurs de la zone re-rendue (Total prestations, Total catégories, actives, inactives). */
    private function compteurs(string $html): array
    {
        preg_match_all('/<p class="text-xl font-bold[^"]*leading-tight">(\d+)<\/p>/', $html, $m);

        return array_map('intval', $m[1]);
    }

    // ── Création ──────────────────────────────────────────────────────────────

    public function test_store_en_json_renvoie_le_fragment_et_le_message(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();

        $reponse = $this->post(route('dashboard.prestations.store'), [
            'categorie_prestation_id' => $categorie->id,
            'nom' => 'Coupe femme',
            'prix' => 3500,
            'duree' => 45,
        ], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Prestation ajoutée.');

        $html = $reponse->json('html');
        $this->assertStringContainsString('Coupe femme', $html);
        $this->assertStringContainsString('3 500 FCFA', $html);
        // Compteurs re-rendus : total, catégories, actives, inactives.
        $this->assertSame([1, 1, 1, 0], $this->compteurs($html));

        // Les catégories de la modale suivent aussi.
        $this->assertSame([['id' => $categorie->id, 'nom' => 'Coiffure']], $reponse->json('categories'));

        // La ligne créée est désignée pour être mise en évidence dans la liste.
        $prestation = Prestation::where('nom', 'Coupe femme')->firstOrFail();
        $this->assertSame(
            ['type' => 'prestation', 'id' => $prestation->id, 'etat' => 'nouvelle'],
            $reponse->json('cible')
        );
        $this->assertStringContainsString('data-prestation="'.$prestation->id.'"', $html);
        $this->assertStringContainsString('data-categorie="'.$categorie->id.'"', $html);

        $this->assertDatabaseHas('prestations', ['nom' => 'Coupe femme', 'prix' => 3500]);
        // Aucun flash n'est posé : sans rechargement, il s'afficherait plus tard.
        $this->assertFalse(session()->has('success'));
    }

    public function test_store_en_json_renvoie_422_avec_les_erreurs_par_champ(): void
    {
        $user = $this->creerAdmin();

        $this->actingAs($user)
            ->post(route('dashboard.prestations.store'), [], self::JSON)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['categorie_prestation_id', 'nom', 'prix'])
            ->assertJsonMissingPath('html');

        $this->assertDatabaseCount('prestations', 0);
    }

    public function test_le_fragment_renvoye_respecte_les_filtres_de_la_page(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $this->creerPrestation($categorie, 'Coupe homme');
        $this->creerPrestation($categorie, 'Brushing');

        // La page est filtrée sur « coupe » ; la mutation conserve ce filtre.
        $reponse = $this->post(route('dashboard.prestations.store', ['search' => 'coupe']), [
            'categorie_prestation_id' => $categorie->id,
            'nom' => 'Coupe enfant',
            'prix' => 2500,
        ], self::JSON);

        $reponse->assertOk();

        $html = $reponse->json('html');
        $this->assertStringContainsString('Coupe homme', $html);
        $this->assertStringContainsString('Coupe enfant', $html);
        $this->assertStringNotContainsString('Brushing', $html);
        // Le champ de recherche garde sa valeur.
        $this->assertStringContainsString('name="search" value="coupe"', $html);
    }

    public function test_le_fragment_ne_contient_que_l_etablissement_courant(): void
    {
        $user = $this->creerAdmin();
        $autre = $this->creerAdmin();

        $this->actingAs($autre);
        $categorieAutre = $this->creerCategorie('Autre catégorie');
        $this->creerPrestation($categorieAutre, 'Prestation secrète');

        $this->actingAs($user);
        $categorie = $this->creerCategorie();

        $reponse = $this->post(route('dashboard.prestations.store'), [
            'categorie_prestation_id' => $categorie->id,
            'nom' => 'Coupe',
            'prix' => 5000,
        ], self::JSON);

        $html = $reponse->json('html');
        $this->assertStringContainsString('Coupe', $html);
        $this->assertStringNotContainsString('Prestation secrète', $html);
        $this->assertStringNotContainsString('Autre catégorie', $html);
    }

    // ── Mise à jour ───────────────────────────────────────────────────────────

    public function test_update_en_json_modifie_la_prestation_et_rend_le_fragment(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $prestation = $this->creerPrestation($categorie, 'Ancien nom');

        $reponse = $this->put(route('dashboard.prestations.update', $prestation), [
            'categorie_prestation_id' => $categorie->id,
            'nom' => 'Nouveau nom',
            'prix' => 4000,
        ], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Prestation mise à jour.');

        $html = $reponse->json('html');
        $this->assertStringContainsString('Nouveau nom', $html);
        $this->assertStringNotContainsString('Ancien nom', $html);
        $this->assertSame(
            ['type' => 'prestation', 'id' => $prestation->id, 'etat' => 'modifiee'],
            $reponse->json('cible')
        );
        $this->assertDatabaseHas('prestations', ['id' => $prestation->id, 'nom' => 'Nouveau nom', 'prix' => 4000]);
    }

    public function test_update_en_json_applique_la_case_actif_de_la_modale(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $prestation = $this->creerPrestation($categorie, 'Coupe', true);

        $reponse = $this->put(route('dashboard.prestations.update', $prestation), [
            'categorie_prestation_id' => $categorie->id,
            'nom' => 'Coupe',
            'prix' => 5000,
            'actif' => '0',
        ], self::JSON);

        $reponse->assertOk();
        $this->assertFalse($prestation->fresh()->actif);
        $this->assertStringContainsString('Inactive', $reponse->json('html'));
    }

    public function test_update_en_json_renvoie_422_si_le_prix_est_invalide(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $prestation = $this->creerPrestation($categorie);

        $this->put(route('dashboard.prestations.update', $prestation), [
            'categorie_prestation_id' => $categorie->id,
            'nom' => 'Coupe',
            'prix' => -10,
        ], self::JSON)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['prix']);

        $this->assertSame(5000, $prestation->fresh()->prix);
    }

    // ── Bascule actif / inactif ───────────────────────────────────────────────

    public function test_toggle_en_json_renvoie_le_fragment_a_jour(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $prestation = $this->creerPrestation($categorie, 'Coupe', true);

        $reponse = $this->patch(route('dashboard.prestations.toggle', $prestation), [], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Prestation désactivée.');

        $this->assertFalse($prestation->fresh()->actif);
        $this->assertStringContainsString('Inactive', $reponse->json('html'));
        $this->assertSame([1, 1, 0, 1], $this->compteurs($reponse->json('html')));
        $this->assertSame(
            ['type' => 'prestation', 'id' => $prestation->id, 'etat' => 'modifiee'],
            $reponse->json('cible')
        );

        $this->patch(route('dashboard.prestations.toggle', $prestation), [], self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Prestation activée.');
        $this->assertTrue($prestation->fresh()->actif);
    }

    // ── Suppression ───────────────────────────────────────────────────────────

    public function test_destroy_en_json_renvoie_le_fragment_sans_la_prestation(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $prestation = $this->creerPrestation($categorie, 'À supprimer');
        $this->creerPrestation($categorie, 'Coupe');

        $reponse = $this->post(route('dashboard.prestations.destroy', $prestation), [
            '_method' => 'DELETE',
        ], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Prestation supprimée.');

        $html = $reponse->json('html');
        $this->assertStringNotContainsString('À supprimer', $html);
        $this->assertStringContainsString('Coupe', $html);
        $this->assertSoftDeleted('prestations', ['id' => $prestation->id]);
        // Plus rien à mettre en évidence.
        $this->assertNull($reponse->json('cible'));
    }

    // ── Catégories ────────────────────────────────────────────────────────────

    public function test_categorie_creee_en_json_renvoie_id_nom_et_fragment(): void
    {
        $user = $this->creerAdmin();

        $reponse = $this->actingAs($user)
            ->post(route('dashboard.categories-prestations.store'), ['nom' => 'Onglerie'], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('nom', 'Onglerie')
            ->assertJsonPath('message', 'Catégorie créée.');

        $categorie = CategoriePrestation::where('nom', 'Onglerie')->firstOrFail();
        $this->assertSame($categorie->id, $reponse->json('id'));
        $this->assertStringContainsString('Onglerie', $reponse->json('html'));
        $this->assertContains(['id' => $categorie->id, 'nom' => 'Onglerie'], $reponse->json('categories'));
        $this->assertSame(
            ['type' => 'categorie', 'id' => $categorie->id, 'etat' => 'nouvelle'],
            $reponse->json('cible')
        );
        $this->assertStringContainsString('data-categorie="'.$categorie->id.'"', $reponse->json('html'));
    }

    public function test_categorie_renommee_en_json(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie('Coiffure');

        $reponse = $this->put(route('dashboard.categories-prestations.update', $categorie), [
            'nom' => 'Coiffure & beauté',
        ], self::JSON);

        $reponse->assertOk()->assertJsonPath('message', 'Catégorie renommée.');
        $this->assertStringContainsString('Coiffure &amp; beauté', $reponse->json('html'));
        $this->assertSame(
            ['type' => 'categorie', 'id' => $categorie->id, 'etat' => 'modifiee'],
            $reponse->json('cible')
        );
        $this->assertSame('Coiffure & beauté', $categorie->fresh()->nom);
    }

    public function test_categorie_vide_supprimee_en_json(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie('Vide');

        $reponse = $this->post(route('dashboard.categories-prestations.destroy', $categorie), [
            '_method' => 'DELETE',
        ], self::JSON);

        $reponse->assertOk()->assertJsonPath('message', 'Catégorie supprimée.');
        $this->assertStringNotContainsString('Vide', $reponse->json('html'));
        $this->assertDatabaseMissing('categories_prestations', ['id' => $categorie->id]);
    }

    public function test_categorie_non_vide_refusee_en_json(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie('Coiffure');
        $this->creerPrestation($categorie);

        $reponse = $this->post(route('dashboard.categories-prestations.destroy', $categorie), [
            '_method' => 'DELETE',
        ], self::JSON);

        $reponse->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'Impossible de supprimer : des prestations utilisent cette catégorie.');

        $this->assertDatabaseHas('categories_prestations', ['id' => $categorie->id]);
    }

    // ── Repli sans JavaScript (redirection + flash) ───────────────────────────

    public function test_sans_javascript_les_mutations_redirigent_toujours(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $prestation = $this->creerPrestation($categorie);

        $this->patch(route('dashboard.prestations.toggle', $prestation))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->post(route('dashboard.categories-prestations.store'), ['nom' => 'Onglerie'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->put(route('dashboard.categories-prestations.update', $categorie), ['nom' => 'Coiffure 2'])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Catégorie non vide : redirection vers la liste (et non une route inexistante).
        $this->delete(route('dashboard.categories-prestations.destroy', $categorie))
            ->assertRedirect(route('dashboard.prestations.index'))
            ->assertSessionHas('error');
    }

    // ── Page ──────────────────────────────────────────────────────────────────

    public function test_la_page_expose_la_zone_et_les_formulaires_ajax(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $this->creerPrestation($categorie);

        $reponse = $this->get(route('dashboard.prestations.index'))->assertOk();

        // La zone porte l'espacement des sections (sinon tout s'affiche collé).
        $reponse->assertSee('data-prestations-zone class="space-y-5"', false);
        // Bandeau de message replié à 0 tant qu'il est vide (dépliage animé).
        $reponse->assertSee('data-prestations-retour class="maelya-retour"', false);
        $reponse->assertSee('maelya-retour-interieur', false);
        $reponse->assertSee('x-data="prestationsPage"', false);
        $reponse->assertSee('data-ajax', false);
        // Le fragment partagé est bien celui de la page.
        $reponse->assertViewHas('categoriesModal');
    }
}
