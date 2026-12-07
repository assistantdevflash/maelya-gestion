<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Catégorie de prestation d'un pressing : lavage, séchage, repassage,
 * détachage… Elle porte la variation de prix des tarifs.
 */
class PressingCategorieTarif extends Model
{
    use BelongsToInstitut, HasUuids, SoftDeletes;

    public const DEFAUT = [
        ['nom' => 'Lavage', 'code' => 'lavage', 'prix' => 0, 'position' => 1],
        ['nom' => 'Séchage', 'code' => 'sechage', 'prix' => 0, 'position' => 2],
        ['nom' => 'Repassage', 'code' => 'repassage', 'prix' => 0, 'position' => 3],
        ['nom' => 'Détachage', 'code' => 'detachage', 'prix' => 0, 'position' => 4],
    ];

    protected $table = 'pressing_categories_tarif';

    protected $fillable = ['institut_id', 'nom', 'code', 'prix', 'position', 'actif'];

    protected $casts = [
        'actif' => 'boolean',
        'prix' => 'integer',
        'position' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $categorie) {
            if (empty($categorie->code)) {
                $categorie->code = Str::slug($categorie->nom, '_');
            }
        });
    }

    public function prix()
    {
        return $this->hasMany(PressingTarifPrix::class, 'categorie_tarif_id');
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
