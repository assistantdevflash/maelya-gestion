<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Catégorie de véhicule d'une laverie (petit véhicule, 4x4, tricycle…).
 * Elle porte la variation de prix des formules.
 */
class LavageCategorieVehicule extends Model
{
    use BelongsToInstitut, HasUuids, SoftDeletes;

    public const DEFAUT = [
        ['nom' => 'Petit véhicule', 'position' => 1],
        ['nom' => 'Berline', 'position' => 2],
        ['nom' => '4x4 / SUV', 'position' => 3],
        ['nom' => 'Utilitaire', 'position' => 4],
        ['nom' => 'Moto / Tricycle', 'position' => 5],
    ];

    protected $table = 'lavage_categories_vehicules';

    protected $fillable = ['institut_id', 'nom', 'position', 'actif'];

    protected $casts = [
        'actif' => 'boolean',
        'position' => 'integer',
    ];

    public function prix()
    {
        return $this->hasMany(LavageFormulePrix::class, 'categorie_vehicule_id');
    }

    public function vehicules()
    {
        return $this->hasMany(LavageVehicule::class, 'categorie_vehicule_id');
    }

    public function scopeActif($query)
    {
        return $query->where('actif', true);
    }

    public function scopeOrdonne($query)
    {
        return $query->orderBy('position')->orderBy('nom');
    }
}
