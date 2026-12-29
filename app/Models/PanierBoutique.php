<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Panier abandonné avant commande (relance automatique).
 *
 * Le contact est chiffré (relance) et son empreinte sert d'anti-doublon :
 * un même visiteur qui revient met à jour le même panier.
 */
class PanierBoutique extends Model
{
    use HasUuids;

    protected $table = 'paniers_boutique';

    protected $fillable = [
        'institut_id', 'token', 'contact_hash', 'contact_chiffre', 'panier',
        'total', 'relance_envoyee_at', 'converti_commande_id',
    ];

    protected $casts = [
        'panier' => 'array',
        'total' => 'decimal:2',
        'relance_envoyee_at' => 'datetime',
    ];

    public static function empreinte(string $contact): string
    {
        return hash('sha256', mb_strtolower(trim($contact)));
    }
}
