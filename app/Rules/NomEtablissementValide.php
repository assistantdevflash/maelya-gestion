<?php

namespace App\Rules;

use App\Support\NomEtablissement;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Règle unique de validation du nom d'établissement (inscription, mes
 * établissements, renommage admin). La logique vit dans
 * {@see NomEtablissement} pour être partagée avec d'éventuels
 * écrans de contrôle.
 */
class NomEtablissementValide implements ValidationRule
{
    public function __construct(private ?string $libelleType = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail("Le nom de l'établissement est invalide.");

            return;
        }

        $raison = NomEtablissement::raisonRejet($value, $this->libelleType);

        if ($raison !== null) {
            $fail($raison);
        }
    }
}
