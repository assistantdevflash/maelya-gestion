<?php

namespace Tests\Unit;

use App\Support\PaysAfriqueOuest;
use Tests\TestCase;

class PaysAfriqueOuestTest extends TestCase
{
    public function test_un_pays_de_la_liste_est_reconnu_par_son_code_iso(): void
    {
        $this->assertSame("Côte d'Ivoire", PaysAfriqueOuest::paysDepuisCodeIso('CI'));
        $this->assertSame('Sénégal', PaysAfriqueOuest::paysDepuisCodeIso('sn'));
        $this->assertSame('Guinée-Bissau', PaysAfriqueOuest::paysDepuisCodeIso(' GW '));
    }

    public function test_un_pays_hors_liste_renvoie_autre(): void
    {
        $this->assertSame('Autre', PaysAfriqueOuest::paysDepuisCodeIso('FR'));
        $this->assertSame('Autre', PaysAfriqueOuest::paysDepuisCodeIso('US'));
    }

    public function test_un_code_invalide_ou_vide_renvoie_null(): void
    {
        $this->assertNull(PaysAfriqueOuest::paysDepuisCodeIso(null));
        $this->assertNull(PaysAfriqueOuest::paysDepuisCodeIso(''));
        $this->assertNull(PaysAfriqueOuest::paysDepuisCodeIso('CIV'));
        $this->assertNull(PaysAfriqueOuest::paysDepuisCodeIso('12'));
    }
}
