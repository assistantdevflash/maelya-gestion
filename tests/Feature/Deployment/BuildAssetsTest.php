<?php

namespace Tests\Feature\Deployment;

use Tests\TestCase;

/**
 * L'hébergement LWS ne dispose pas de Node.js : le build Vite doit être
 * généré en local puis commité. Ce test vérifie que le manifest et tous les
 * assets qu'il référence sont bien présents dans le dépôt.
 */
class BuildAssetsTest extends TestCase
{
    public function test_le_manifest_vite_reference_des_assets_existants(): void
    {
        $manifestPath = public_path('build/manifest.json');

        $this->assertFileExists($manifestPath, 'Le manifest Vite est absent : exécutez npm run build en local.');

        $entries = json_decode(file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);

        $this->assertIsArray($entries);
        $this->assertNotEmpty($entries);

        foreach ($entries as $nom => $entry) {
            if (! empty($entry['file'])) {
                $this->assertFileExists(
                    public_path('build/'.$entry['file']),
                    "Asset manquant pour {$nom} : {$entry['file']}"
                );
            }

            foreach ($entry['css'] ?? [] as $css) {
                $this->assertFileExists(
                    public_path('build/'.$css),
                    "CSS manquant pour {$nom} : {$css}"
                );
            }
        }
    }
}
