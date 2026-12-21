<?php

namespace Tests\Feature\Dashboard;

use App\Models\CategorieProduit;
use App\Models\Produit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lot AJAX — page « Produits ».
 *
 * Même motif que Prestations / Clients / Rendez-vous : chaque mutation
 * (formulaire produit, actions groupées, suppression, catégories) renvoie du
 * JSON (message + fragment `_contenu` re-rendu + cible à mettre en évidence).
 * Sans en-tête JSON, la redirection + flash historiques sont conservés.
 */
class ProduitsAjaxTest extends TestCase
{
    use RefreshDatabase;

    private const JSON = ['Accept' => 'application/json'];

    private function creerCategorie(string $nom = 'Soins'): CategorieProduit
    {
        return CategorieProduit::create(['nom' => $nom]);
    }

    private function creerProduit(array $attributs = []): Produit
    {
        return Produit::create(array_merge([
            'nom' => 'Shampoing',
            'categorie_id' => $this->creerCategorie()->id,
            'prix_vente' => 5000,
            'prix_achat' => 2000,
            'stock' => 10,
            'seuil_alerte' => 2,
            'unite' => 'flacon',
        ], $attributs));
    }

    /** @return array<string, mixed> */
    private function donneesProduit(CategorieProduit $categorie, array $surcharges = []): array
    {
        return array_merge([
            'nom' => 'Après-shampoing',
            'categorie_id' => $categorie->id,
            'prix_vente' => 4000,
            'prix_achat' => 1500,
            'stock' => 12,
            'seuil_alerte' => 3,
            'unite' => 'flacon',
        ], $surcharges);
    }

    // ── Création ──────────────────────────────────────────────────────────────

    public function test_store_en_json_renvoie_le_fragment_et_la_cible(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();

        // Sans visibilité boutique demandée, aucun avertissement « sans image ».
        $reponse = $this->post(route('dashboard.produits.store'), $this->donneesProduit($categorie, [
            'visible_boutique' => 0,
        ]), self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Produit ajouté.');

        $produit = Produit::where('nom', 'Après-shampoing')->firstOrFail();

        $this->assertSame(
            ['type' => 'produit', 'id' => $produit->id, 'etat' => 'nouvelle'],
            $reponse->json('cible')
        );

        $html = $reponse->json('html');
        $this->assertStringContainsString('Après-shampoing', $html);
        $this->assertStringContainsString('data-produit="'.$produit->id.'"', $html);

        // Le sélecteur de catégorie de la modale et la liste des catégories
        // sont hors zone : ils sont renvoyés à part pour rester à jour.
        $this->assertSame([['id' => $categorie->id, 'nom' => 'Soins']], $reponse->json('categories'));
        $this->assertStringContainsString('Soins', $reponse->json('html_categories'));
        $this->assertContains($produit->id, $reponse->json('ids'));

        $this->assertDatabaseHas('produits', ['id' => $produit->id, 'institut_id' => $user->institut_id]);
        // Aucun flash : sans rechargement, il s'afficherait plus tard.
        $this->assertFalse(session()->has('success'));
    }

    public function test_store_en_json_signale_le_produit_sans_image(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();

        $this->post(route('dashboard.produits.store'), $this->donneesProduit($categorie, [
            'visible_boutique' => 1,
        ]), self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Produit ajouté. Ajoutez une image au produit pour l\'afficher dans la boutique.');
    }

    public function test_store_en_json_renvoie_422_avec_les_erreurs_par_champ(): void
    {
        $user = $this->creerAdmin();

        $this->actingAs($user)
            ->post(route('dashboard.produits.store'), [], self::JSON)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nom', 'categorie_id', 'prix_vente', 'stock', 'seuil_alerte'])
            ->assertJsonMissingPath('html');

        $this->assertDatabaseCount('produits', 0);
    }

    public function test_store_en_json_refuse_un_prix_de_vente_inferieur_au_prix_d_achat(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();

        $this->post(route('dashboard.produits.store'), $this->donneesProduit($categorie, [
            'prix_vente' => 1000,
            'prix_achat' => 2000,
        ]), self::JSON)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['prix_vente'])
            ->assertJsonMissingPath('html');

        $this->assertDatabaseCount('produits', 0);
    }

    public function test_le_fragment_renvoye_respecte_le_filtre_de_recherche(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $this->creerProduit(['nom' => 'Masque karité', 'categorie_id' => $categorie->id]);
        $this->creerProduit(['nom' => 'Huile de coco', 'categorie_id' => $categorie->id]);

        // La page est filtrée sur « masque » ; la mutation conserve ce filtre.
        $reponse = $this->post(route('dashboard.produits.store', ['q' => 'masque']), $this->donneesProduit($categorie, [
            'nom' => 'Masque argile',
        ]), self::JSON);

        $reponse->assertOk();

        $html = $reponse->json('html');
        $this->assertStringContainsString('Masque karité', $html);
        $this->assertStringContainsString('Masque argile', $html);
        $this->assertStringNotContainsString('Huile de coco', $html);
        $this->assertStringContainsString('name="q" value="masque"', $html);
    }

    public function test_le_fragment_ne_contient_que_l_etablissement_courant(): void
    {
        $user = $this->creerAdmin();
        $autre = $this->creerAdmin();

        $this->actingAs($autre);
        $this->creerProduit(['nom' => 'Secret ailleurs', 'categorie_id' => $this->creerCategorie('Autre')->id]);

        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $reponse = $this->post(route('dashboard.produits.store'), $this->donneesProduit($categorie, [
            'nom' => 'Visible ici',
        ]), self::JSON);

        $html = $reponse->json('html');
        $this->assertStringContainsString('Visible ici', $html);
        $this->assertStringNotContainsString('Secret ailleurs', $html);
    }

    // ── Mise à jour ───────────────────────────────────────────────────────────

    public function test_update_en_json_renvoie_le_fragment_et_la_cible(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $produit = $this->creerProduit(['nom' => 'Ancien nom', 'categorie_id' => $categorie->id]);

        $reponse = $this->put(route('dashboard.produits.update', $produit), $this->donneesProduit($categorie, [
            'nom' => 'Nouveau nom',
            'stock' => null,
            'visible_boutique' => 0,
        ]), self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Produit mis à jour.');

        $this->assertSame(
            ['type' => 'produit', 'id' => $produit->id, 'etat' => 'modifiee'],
            $reponse->json('cible')
        );

        $html = $reponse->json('html');
        $this->assertStringContainsString('Nouveau nom', $html);
        $this->assertStringNotContainsString('Ancien nom', $html);
        $this->assertSame('Nouveau nom', $produit->fresh()->nom);
    }

    public function test_update_en_json_renvoie_422_si_le_nom_manque(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $produit = $this->creerProduit(['categorie_id' => $categorie->id]);

        $this->put(route('dashboard.produits.update', $produit), $this->donneesProduit($categorie, [
            'nom' => '',
        ]), self::JSON)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nom']);
    }

    // ── Suppression ───────────────────────────────────────────────────────────

    public function test_destroy_en_json_renvoie_le_fragment_sans_le_produit(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $produit = $this->creerProduit(['nom' => 'À supprimer', 'categorie_id' => $categorie->id]);
        $this->creerProduit(['nom' => 'À garder', 'categorie_id' => $categorie->id]);

        $reponse = $this->post(route('dashboard.produits.destroy', $produit), ['_method' => 'DELETE'], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Produit supprimé.')
            ->assertJsonPath('cible', null);

        $html = $reponse->json('html');
        $this->assertStringNotContainsString('À supprimer', $html);
        $this->assertStringContainsString('À garder', $html);
        // Suppression douce : le produit quitte la liste mais reste en base.
        $this->assertSoftDeleted('produits', ['id' => $produit->id]);
    }

    // ── Actions groupées ──────────────────────────────────────────────────────

    public function test_actions_groupees_en_json_renvoient_le_fragment(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $a = $this->creerProduit(['nom' => 'Produit A', 'categorie_id' => $categorie->id, 'featured' => false]);
        $b = $this->creerProduit(['nom' => 'Produit B', 'categorie_id' => $categorie->id, 'featured' => false]);

        $reponse = $this->post(route('dashboard.produits.actions-groupees'), [
            'ids' => [$a->id, $b->id],
            'action' => 'desactiver',
        ], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', '2 produits modifiés.');

        $this->assertFalse($a->fresh()->actif);
        $this->assertFalse($b->fresh()->actif);
        $this->assertStringContainsString('data-produit="'.$a->id.'"', $reponse->json('html'));
        $this->assertFalse(session()->has('success'));
    }

    public function test_actions_groupees_en_json_signalent_les_produits_sans_image(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $produit = $this->creerProduit(['visible_boutique' => false]);

        $reponse = $this->post(route('dashboard.produits.actions-groupees'), [
            'ids' => [$produit->id],
            'action' => 'boutique_on',
        ], self::JSON);

        $reponse->assertOk();
        $this->assertStringContainsString('1 produit sans image ignoré', $reponse->json('message'));
        $this->assertFalse($produit->fresh()->visible_boutique);
    }

    public function test_actions_groupees_sans_selection_renvoie_422(): void
    {
        $user = $this->creerAdmin();

        $this->actingAs($user)
            ->post(route('dashboard.produits.actions-groupees'), ['action' => 'desactiver'], self::JSON)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    }

    // ── Catégories (modale hors zone) ─────────────────────────────────────────

    public function test_categorie_store_en_json_renvoie_la_liste_et_la_categorie(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);

        $reponse = $this->post(route('dashboard.categories-produits.store'), ['nom' => 'Maquillage'], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Catégorie produit créée.');

        $categorie = CategorieProduit::where('nom', 'Maquillage')->firstOrFail();

        $this->assertSame($categorie->id, $reponse->json('id'));
        $this->assertSame('Maquillage', $reponse->json('nom'));
        $this->assertSame([['id' => $categorie->id, 'nom' => 'Maquillage']], $reponse->json('categories'));
        $this->assertStringContainsString('Maquillage', $reponse->json('html_categories'));
    }

    public function test_categorie_update_en_json_renomme_et_renvoie_le_fragment(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie('Ancien');

        $reponse = $this->put(route('dashboard.categories-produits.update', $categorie), ['nom' => 'Nouveau'], self::JSON);

        $reponse->assertOk()
            ->assertJsonPath('message', 'Catégorie modifiée.');

        $this->assertSame('Nouveau', $categorie->fresh()->nom);
        $this->assertStringContainsString('Nouveau', $reponse->json('html_categories'));
        $this->assertSame(
            ['type' => 'categorie', 'id' => $categorie->id, 'etat' => 'modifiee'],
            $reponse->json('cible')
        );
    }

    public function test_categorie_destroy_en_json_supprime_une_categorie_vide(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie('Jetable');

        $this->post(route('dashboard.categories-produits.destroy', $categorie), ['_method' => 'DELETE'], self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Catégorie supprimée.')
            ->assertJsonPath('categories', []);

        $this->assertDatabaseMissing('categories_produits', ['id' => $categorie->id]);
    }

    public function test_categorie_destroy_en_json_refuse_si_des_produits_l_utilisent(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie('Utilisée');
        $this->creerProduit(['categorie_id' => $categorie->id]);

        $this->post(route('dashboard.categories-produits.destroy', $categorie), ['_method' => 'DELETE'], self::JSON)
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'Impossible de supprimer : des produits utilisent cette catégorie.');

        $this->assertDatabaseHas('categories_produits', ['id' => $categorie->id]);
    }

    // ── Repli sans JavaScript ─────────────────────────────────────────────────

    public function test_sans_javascript_les_mutations_redirigent_toujours(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $produit = $this->creerProduit(['categorie_id' => $categorie->id]);

        $this->post(route('dashboard.produits.store'), $this->donneesProduit($categorie))
            ->assertRedirect(route('dashboard.produits.index'))
            ->assertSessionHas('success');

        $this->put(route('dashboard.produits.update', $produit), $this->donneesProduit($categorie, [
            'nom' => 'Renommé',
            'stock' => null,
        ]))->assertRedirect(route('dashboard.produits.index'))->assertSessionHas('success');

        $this->post(route('dashboard.produits.actions-groupees'), [
            'ids' => [$produit->id],
            'action' => 'desactiver',
        ])->assertRedirect()->assertSessionHas('success');

        $this->delete(route('dashboard.produits.destroy', $produit))
            ->assertRedirect(route('dashboard.produits.index'))
            ->assertSessionHas('success');

        $this->post(route('dashboard.categories-produits.store'), ['nom' => 'Nouvelle'])
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    // ── Page ──────────────────────────────────────────────────────────────────

    public function test_la_page_expose_la_zone_et_les_formulaires_ajax(): void
    {
        $user = $this->creerAdmin();
        $this->actingAs($user);
        $categorie = $this->creerCategorie();
        $this->creerProduit(['categorie_id' => $categorie->id]);

        $reponse = $this->get(route('dashboard.produits.index'))->assertOk();

        // La zone porte l'espacement des sections (sinon tout s'affiche collé).
        $reponse->assertSee('data-produits-zone class="space-y-5"', false);
        // Les retours d'action passent par le toast global (pas de bandeau en tête de page).
        $reponse->assertDontSee('maelya-retour', false);
        $reponse->assertSee('maelyaAjax.toast(', false);
        $reponse->assertSee('x-data="produitsPage"', false);
        $reponse->assertSee('data-produits-categories', false);
        $reponse->assertSee('data-ajax', false);
    }
}
