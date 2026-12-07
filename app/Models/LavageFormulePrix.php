<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Prix d'une formule pour une catégorie de véhicule donnée.
 * En l'absence de ligne, la formule utilise son prix de base.
 */
class LavageFormulePrix extends Model
{
    use HasUuids;

    protected $table = 'lavage_formule_prix';

    protected $fillable = ['prestation_id', 'categorie_vehicule_id', 'prix'];

    protected $casts = [
        'prix' => 'integer',
    ];

    public function prestation()
    {
        return $this->belongsTo(Prestation::class, 'prestation_id');
    }

    public function categorie()
    {
        return $this->belongsTo(LavageCategorieVehicule::class, 'categorie_vehicule_id');
    }
}
