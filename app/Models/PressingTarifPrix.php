<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Prix d'un tarif pressing pour une catégorie de prestation. */
class PressingTarifPrix extends Model
{
    use HasUuids;

    protected $table = 'pressing_tarif_prix';

    protected $fillable = ['prestation_id', 'categorie_tarif_id', 'prix'];

    protected $casts = [
        'prix' => 'integer',
    ];

    public function prestation()
    {
        return $this->belongsTo(Prestation::class, 'prestation_id');
    }

    public function categorie()
    {
        return $this->belongsTo(PressingCategorieTarif::class, 'categorie_tarif_id');
    }
}
