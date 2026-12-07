<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Prestation extends Model
{
    use \App\Traits\Auditable, \App\Traits\EnregistreActivite, BelongsToInstitut, HasUuids, SoftDeletes;

    public function auditLabel(): string
    {
        return 'Prestation '.($this->nom ?? $this->id);
    }

    protected $fillable = [
        'institut_id', 'categorie_id', 'nom', 'prix', 'duree', 'description', 'actif',
    ];

    protected $casts = [
        'actif' => 'boolean',
        'prix' => 'integer',
        'duree' => 'integer',
    ];

    public function categorie()
    {
        return $this->belongsTo(CategoriePrestation::class, 'categorie_id');
    }

    /** Grille de prix par catégorie de prestation (module pressing). */
    public function pressingPrix()
    {
        return $this->hasMany(PressingTarifPrix::class, 'prestation_id');
    }

    /** Grille de prix par catégorie de véhicule (module lavage auto). */
    public function lavagePrix()
    {
        return $this->hasMany(LavageFormulePrix::class, 'prestation_id');
    }

    /**
     * Prix applicable pour une catégorie de véhicule. Retombe sur le prix de
     * base quand la grille ne définit rien (non-régression).
     */
    public function prixPourCategorie(?string $categorieVehiculeId): int
    {
        if ($categorieVehiculeId === null || $categorieVehiculeId === '') {
            return (int) $this->prix;
        }

        $ligne = $this->relationLoaded('lavagePrix')
            ? $this->lavagePrix->firstWhere('categorie_vehicule_id', $categorieVehiculeId)
            : $this->lavagePrix()->where('categorie_vehicule_id', $categorieVehiculeId)->first();

        return $ligne ? (int) $ligne->prix : (int) $this->prix;
    }

    public function scopeActif($query)
    {
        return $query->where('actif', true);
    }

    public function getPrixFormateAttribute(): string
    {
        return number_format($this->prix, 0, ',', ' ').' FCFA';
    }
}
