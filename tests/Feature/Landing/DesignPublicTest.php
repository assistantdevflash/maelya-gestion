<?php

namespace Tests\Feature\Landing;

use App\Models\EtablissementType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Design du site public.
 *
 * Les pages vitrine s'appuient sur un design system dédié (classes `lp-*`
 * compilées dans app.css) et chaque vue porte elle-même ses variantes
 * sombres. Les anciens overrides globaux `body.landing` et les bandes en
 * dégradé `.hero-fade` ne doivent pas revenir.
 */
class DesignPublicTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        EtablissementType::create([
            'code' => 'salon_coiffure',
            'libelle' => 'Salon de coiffure',
            'position' => 1,
            'actif' => true,
        ]);
    }

    /** @return array<string, string> */
    private function urlsPubliques(): array
    {
        return [
            'accueil' => route('home'),
            'à propos' => route('about'),
            'faq' => route('faq'),
            'contact' => route('contact'),
            'mentions légales' => route('mentions'),
            'secteur' => route('secteur', 'salon-coiffure'),
        ];
    }

    private function cssCompile(): string
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, 512, JSON_THROW_ON_ERROR);
        $chemin = public_path('build/'.$manifest['resources/css/app.css']['file']);

        $this->assertFileExists($chemin, 'Le CSS public doit être compilé et commité (npm run build).');

        return file_get_contents($chemin);
    }

    public function test_toutes_les_pages_publiques_repondent(): void
    {
        foreach ($this->urlsPubliques() as $nom => $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_les_pages_publiques_utilisent_le_design_system_lp(): void
    {
        foreach ($this->urlsPubliques() as $nom => $url) {
            $reponse = $this->get($url)->assertOk();

            $reponse->assertSee('lp-container', false);
            $reponse->assertSee('lp-section', false);
            $reponse->assertDontSee('hero-fade', false);
        }
    }

    public function test_le_css_compile_contient_les_classes_du_design_public(): void
    {
        $css = $this->cssCompile();

        foreach (['.lp-container', '.lp-section', '.lp-card', '.lp-card-hover', '.lp-btn-primary', '.lp-btn-secondary', '.lp-eyebrow', '.lp-cta-panel', '.lp-field', '.lp-label'] as $classe) {
            $this->assertStringContainsString($classe, $css, "La classe {$classe} doit être présente dans le CSS compilé.");
        }

        $this->assertStringNotContainsString('.hero-fade', $css, 'Les bandes en dégradé .hero-fade ont été retirées du design public.');
        $this->assertStringNotContainsString('.dark body.landing', $css, 'Le mode sombre public ne doit plus reposer sur des overrides globaux.');
    }

    public function test_chaque_vue_publique_porte_ses_variantes_sombres(): void
    {
        $vues = glob(resource_path('views/landing/*.blade.php')) ?: [];
        $vues[] = resource_path('views/layouts/landing.blade.php');

        $this->assertNotEmpty($vues);

        foreach ($vues as $fichier) {
            if (str_ends_with($fichier, 'sitemap.blade.php')) {
                continue;
            }

            $this->assertStringContainsString(
                'dark:',
                file_get_contents($fichier),
                basename($fichier).' doit définir ses propres variantes sombres.'
            );
        }
    }

    public function test_le_selecteur_de_theme_public_est_conserve(): void
    {
        $reponse = $this->get(route('home'))->assertOk();

        $reponse->assertSee('maelya-theme', false);
        $reponse->assertSee('prefers-color-scheme', false);
        $reponse->assertSee('setTheme', false);
    }
}
