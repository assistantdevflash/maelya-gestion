<?php

namespace Tests\Feature\Dashboard;

use App\Models\EtablissementType;
use App\Models\Institut;
use App\Models\PlanAbonnement;
use App\Models\User;
use App\Support\Faq;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Aide & FAQ : une seule source (App\Support\Faq) alimente la page et le PDF.
 *
 * Trois règles vérifiées ici :
 *  - les catégories des modules métier ne s'affichent que pour un établissement
 *    dont le type porte réellement le module ;
 *  - les prix et limites des plans viennent de la base, pas d'un texte figé ;
 *  - le PDF est généré depuis la même source que la page.
 */
class FaqTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('etablissement_type_modules');
    }

    /** Crée un type d'établissement (sans module métier par défaut). */
    private function creerType(string $code, string $libelle, ?string $module = null): EtablissementType
    {
        Cache::forget('etablissement_type_modules');

        return EtablissementType::updateOrCreate(
            ['code' => $code],
            ['libelle' => $libelle, 'module_metier' => $module, 'actif' => true, 'position' => 1]
        );
    }

    private function adminDuType(string $code, string $libelle, ?string $module = null): User
    {
        $this->creerType($code, $libelle, $module);

        $admin = $this->creerAdmin([], ['type' => $code]);
        $this->actingAs($admin);

        return $admin;
    }

    // ── Page ────────────────────────────────────────────────────────────────

    public function test_l_aide_et_faq_repond_avec_les_categories_generales(): void
    {
        $this->adminDuType('salon_coiffure', 'Salon de coiffure');

        $reponse = $this->get(route('dashboard.faq'))->assertOk();

        $reponse->assertSee('Prise en main');
        $reponse->assertSee('Boutique en ligne');
        $reponse->assertSee('Abonnement &amp; Facturation', false);
        $reponse->assertSee('Devis &amp; Factures', false);

        // Aucune catégorie de module métier pour un salon de coiffure.
        $reponse->assertDontSee('Pressing / Laverie — module métier', false);
        $reponse->assertDontSee('Comment enregistrer un dépôt au pressing');
    }

    public function test_les_chiffres_affiches_sont_calcules_et_non_figes(): void
    {
        $this->adminDuType('salon_coiffure', 'Salon de coiffure');

        $categories = Faq::categories(Institut::first());
        $total = Faq::totalQuestions($categories);

        $reponse = $this->get(route('dashboard.faq'))->assertOk();

        $reponse->assertSee((string) $total);
        $reponse->assertSee('Questions répondues');
        $reponse->assertSee('Catégories');
        $reponse->assertSee('Modules métier');
        $reponse->assertSee('en moins de '.Faq::SUPPORT);
        $reponse->assertDontSee('Documentation v1 — Juin 2026');
        $reponse->assertDontSee('>26<', false);
    }

    // ── Modules métier ──────────────────────────────────────────────────────

    /** @return array<string, array{0:string, 1:string, 2:string, 3:string}> */
    public static function modules(): array
    {
        return [
            'pressing' => ['pressing', 'Pressing / Laverie', 'pressing', 'Comment enregistrer un dépôt au pressing ?'],
            'restaurant' => ['restaurant', 'Restaurant', 'restaurant', 'Comment fonctionne le menu du jour ?'],
            'salle de sport' => ['salle_de_sport', 'Salle de sport', 'salle_de_sport', 'Comment fonctionne le pointage des entrées ?'],
            'lavage auto' => ['lavage_auto', 'Lavage auto', 'lavage_auto', 'Comment fonctionnent les carnets de lavages ?'],
        ];
    }

    #[DataProvider('modules')]
    public function test_la_categorie_du_module_n_apparait_que_pour_son_type(
        string $code,
        string $libelle,
        string $module,
        string $questionAttendue
    ): void {
        $this->adminDuType($code, $libelle, $module);

        $reponse = $this->get(route('dashboard.faq'))->assertOk();
        $reponse->assertSee($libelle.' — module métier');
        $reponse->assertSee($questionAttendue);

        // Les questions des autres modules restent absentes.
        foreach (self::modules() as [$autreCode, , $autreModule, $autreQuestion]) {
            if ($autreModule === $module) {
                continue;
            }

            $reponse->assertDontSee($autreQuestion);
        }
    }

    public function test_un_type_sans_module_n_affiche_aucune_categorie_metier(): void
    {
        $this->adminDuType('salon_coiffure', 'Salon de coiffure');

        $categories = Faq::categories(Institut::first());

        foreach ($categories as $categorie) {
            $this->assertStringStartsNotWith('module_', $categorie['id']);
        }
    }

    public function test_le_module_n_apparait_pas_si_son_type_est_desactive(): void
    {
        $this->adminDuType('pressing', 'Pressing / Laverie', 'pressing');
        $type = EtablissementType::where('code', 'pressing')->firstOrFail();
        $type->update(['module_metier' => null]);
        Cache::forget('etablissement_type_modules');

        $categories = Faq::categories(Institut::first());

        foreach ($categories as $categorie) {
            $this->assertStringStartsNotWith('module_', $categorie['id']);
        }
    }

    // ── Offre réelle (base de données) ──────────────────────────────────────

    public function test_les_prix_et_limites_des_plans_viennent_de_la_base(): void
    {
        $admin = $this->adminDuType('salon_coiffure', 'Salon de coiffure');

        PlanAbonnement::create([
            'nom' => 'Premium', 'slug' => 'premium', 'duree_type' => 'mensuel', 'duree_jours' => 30,
            'prix' => 5123, 'max_instituts' => 2, 'max_employes' => 7, 'actif' => true, 'ordre' => 1,
        ]);
        PlanAbonnement::create([
            'nom' => 'Premium+', 'slug' => 'premium-plus', 'duree_type' => 'mensuel', 'duree_jours' => 30,
            'prix' => 9876, 'max_instituts' => null, 'max_employes' => null, 'actif' => true, 'ordre' => 2,
        ]);

        $reponse = $this->actingAs($admin)->get(route('dashboard.faq'))->assertOk();

        $reponse->assertSee('5 123', false);
        $reponse->assertSee("jusqu'à 2 établissements", false);
        $reponse->assertSee("jusqu'à 7 employés", false);
        $reponse->assertSee('9 876', false);
        $reponse->assertSee('établissements illimités', false);
        $reponse->assertSee('employés illimités', false);

        // Les anciens montants figés ne doivent plus apparaître.
        $reponse->assertDontSee('4 900 FCFA/mois');
        $reponse->assertDontSee('9 900 FCFA/mois');
    }

    // ── PDF ────────────────────────────────────────────────────────────────

    public function test_la_documentation_pdf_est_generee_depuis_la_meme_source(): void
    {
        $this->adminDuType('pressing', 'Pressing / Laverie', 'pressing');

        $reponse = $this->actingAs(User::first())->get(route('dashboard.faq.pdf'))->assertOk();
        $this->assertSame('application/pdf', $reponse->headers->get('Content-Type'));

        $html = view('dashboard.faq-pdf', [
            'categories' => Faq::categories(Institut::first()),
            'totalFaqs' => Faq::totalQuestions(Faq::categories(Institut::first())),
        ])->render();

        $this->assertStringContainsString('PRESSING / LAVERIE — MODULE MÉTIER', $html);
        $this->assertStringContainsString('Comment enregistrer un dépôt au pressing ?', $html);
        $this->assertStringContainsString('Boutique en ligne', $html);
        $this->assertStringNotContainsString('LES 29 MODULES', $html);
    }
}
