<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CategoriePrestation extends Model
{
    use BelongsToInstitut, HasUuids;

    protected $table = 'categories_prestations';

    protected $fillable = ['institut_id', 'nom', 'module_metier', 'ordre'];

    public function prestations()
    {
        return $this->hasMany(Prestation::class, 'categorie_id');
    }

    /** Sections rattachées à un module métier (restaurant, pressing…). */
    public function scopeDuModule($query, string $module)
    {
        return $query->where('module_metier', $module);
    }
}
