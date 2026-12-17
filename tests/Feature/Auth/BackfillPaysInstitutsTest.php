<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Reprise du champ `pays` pour les établissements créés avant l'ajout du champ.
 */
class BackfillPaysInstitutsTest extends TestCase
{
    use RefreshDatabase;

    private function executerMigration(): void
    {
        $migration = require database_path('migrations/2026_12_17_130000_backfill_pays_on_instituts_table.php');
        $migration->up();
    }

    public function test_la_migration_deduit_le_pays_du_telephone_et_complete_les_absents(): void
    {
        $sn = $this->creerInstitut(['nom' => 'Sn', 'telephone' => '+221 77 123 45 67']);
        $ci = $this->creerInstitut(['nom' => 'Ci', 'telephone' => '+225 07 07 07 07 07']);
        $bj = $this->creerInstitut(['nom' => 'Bj', 'telephone' => '0022991234567']);
        $local = $this->creerInstitut(['nom' => 'Local', 'telephone' => '0707070707']);
        $vide = $this->creerInstitut(['nom' => 'Vide', 'telephone' => null]);
        $inconnu = $this->creerInstitut(['nom' => 'Inconnu', 'telephone' => '+33 6 12 34 56 78']);
        $gw = $this->creerInstitut(['nom' => 'Gw', 'telephone' => '+245 955 00 00 00']);
        $dejaRenseigne = $this->creerInstitut(['nom' => 'Togo', 'telephone' => '+225 01 02 03 04 05', 'pays' => 'Togo']);

        $this->executerMigration();

        $this->assertSame('Sénégal', $sn->fresh()->pays);
        $this->assertSame("Côte d'Ivoire", $ci->fresh()->pays);
        $this->assertSame('Bénin', $bj->fresh()->pays);
        $this->assertSame("Côte d'Ivoire", $local->fresh()->pays);
        $this->assertSame("Côte d'Ivoire", $vide->fresh()->pays);
        $this->assertSame("Côte d'Ivoire", $inconnu->fresh()->pays);
        $this->assertSame('Guinée-Bissau', $gw->fresh()->pays);
        $this->assertSame('Togo', $dejaRenseigne->fresh()->pays, 'Un pays déjà renseigné ne doit pas être écrasé.');
    }

    public function test_la_migration_est_idempotente(): void
    {
        $sn = $this->creerInstitut(['nom' => 'Sn', 'telephone' => '+221 77 123 45 67']);

        $this->executerMigration();
        $this->executerMigration();

        $this->assertSame('Sénégal', $sn->fresh()->pays);
    }
}
