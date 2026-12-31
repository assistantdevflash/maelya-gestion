<?php

namespace Tests\Unit;

use App\Support\NomEtablissement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Règles de contenu du nom d'établissement : ce qui doit passer et ce qui
 * doit être refusé (noms de test, frappe aléatoire, type d'activité seul).
 */
class NomEtablissementTest extends TestCase
{
    public static function nomsValides(): array
    {
        return [
            'nom classique' => ['Salon Beauté Awa', null],
            'avec accent' => ['Coiffure Élégance', null],
            'avec apostrophe' => ["L'Atelier de Fatou", null],
            'avec tiret' => ['Restaurant La-bas', null],
            'avec esperluette' => ['Bar & Grill Chez Kofi', null],
            'nom court mais real' => ['Kofi', null],
            'contient test' => ['Institut Testa', null],
            'contient salon' => ['Salon Beauté Awa', null],
            'pret a nom' => ['Ma Coiffure', null],
            'deux mots avec type' => ['Lavage Auto Kofi', 'Lavage auto'],
            'entreprise' => ['Choco Ivoire SARL', null],
            'nom avec chiffre' => ['Coiffure 2000', null],
            'pseudonyme africain' => ['Chez Yaya', null],
        ];
    }

    #[DataProvider('nomsValides')]
    public function test_un_vrai_nom_est_accepte(string $nom, ?string $type): void
    {
        $this->assertNull(NomEtablissement::raisonRejet($nom, $type), "« {$nom} » devrait être accepté.");
    }

    public static function nomsRefuses(): array
    {
        return [
            'test simple' => ['Test', null],
            'test majuscule' => ['TEST', null],
            'test avec chiffres' => ['Test 1', null],
            'test avec ponctuation' => ['test?', null],
            'test avec accent' => ['Tèst', null],
            'le test' => ['Le Test', null],
            'toto' => ['toto', null],
            'demo' => ['Démo', null],
            'essai' => ['Essai gratuit', null],
            'exemple' => ['exemple', null],
            'mon etablissement' => ['Mon établissement', null],
            'mon institut' => ['Mon Institut', null],
            'salon seul' => ['Salon', null],
            'institut seul' => ['Institut', null],
            'boutique seule' => ['Ma boutique', null],
            'azerty' => ['azerty', null],
            'qwerty' => ['Qwerty123', null],
            'repetition' => ['aaaaaaaa', null],
            'testtest' => ['testtest', null],
            'trop court' => ['Al', null],
            'que des chiffres' => ['123456', null],
            'sans voyelle' => ['bcd', null],
            'emoji' => ['🚀 Salon', null],
            'adresse web' => ['https://mon-salon.com', null],
            'email' => ['contact@mon-salon.com', null],
            'type activite seul' => ['Lavage auto', 'Lavage auto'],
            'type activite accent' => ['salon de coiffure', 'Salon de coiffure'],
            'vide' => ['   ', null],
        ];
    }

    #[DataProvider('nomsRefuses')]
    public function test_un_nom_incorrect_est_refuse(string $nom, ?string $type): void
    {
        $this->assertNotNull(NomEtablissement::raisonRejet($nom, $type), "« {$nom} » devrait être refusé.");
    }

    public function test_le_message_parle_de_nom_de_test(): void
    {
        $this->assertSame(
            NomEtablissement::MESSAGE_REMPLISSAGE,
            NomEtablissement::raisonRejet('Test')
        );
    }
}
