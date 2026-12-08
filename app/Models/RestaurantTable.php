<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table de la salle (salle, terrasse, bar…).
 *
 * L'occupation n'est pas stockée : elle se déduit des commandes encore
 * ouvertes. Un champ à maintenir à la main serait faux dès le premier oubli.
 */
class RestaurantTable extends Model
{
    use BelongsToInstitut, HasUuids, SoftDeletes;

    public const ZONES = [
        'salle' => 'Salle',
        'terrasse' => 'Terrasse',
        'bar' => 'Bar',
        'etage' => 'Étage',
        'piscine' => 'Piscine',
    ];

    protected $table = 'restaurant_tables';

    protected $fillable = ['institut_id', 'nom', 'zone', 'capacite', 'position', 'active'];

    protected $casts = [
        'capacite' => 'integer',
        'position' => 'integer',
        'active' => 'boolean',
    ];

    public function commandes()
    {
        return $this->hasMany(RestaurantCommande::class, 'table_id');
    }

    public function scopeActives($query)
    {
        return $query->where('active', true);
    }

    public function scopeOrdonnees($query)
    {
        return $query->orderBy('position')->orderBy('nom');
    }

    public function getZoneLabelAttribute(): string
    {
        return self::ZONES[$this->zone] ?? ucfirst((string) $this->zone);
    }

    /** Commande en cours sur cette table, s'il y en a une. */
    public function commandeOuverte(): ?RestaurantCommande
    {
        return RestaurantCommande::withoutGlobalScopes()
            ->where('institut_id', $this->institut_id)
            ->where('table_id', $this->id)
            ->whereIn('statut', ['en_cours', 'servie'])
            ->latest('ouverte_le')
            ->first();
    }

    public function estOccupee(): bool
    {
        return $this->commandeOuverte() !== null;
    }
}
