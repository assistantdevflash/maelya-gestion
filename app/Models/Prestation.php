<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\BelongsToInstitut;
use App\Traits\EnregistreActivite;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Prestation extends Model
{
    use Auditable, BelongsToInstitut, EnregistreActivite, HasUuids, SoftDeletes;

    public function auditLabel(): string
    {
        return 'Prestation '.($this->nom ?? $this->id);
    }

    protected $fillable = [
        'institut_id', 'categorie_id', 'nom', 'prix', 'prix_boutique', 'duree', 'description',
        'photo', 'actif', 'visible_boutique', 'menu_du_jour',
    ];

    protected $casts = [
        'actif' => 'boolean',
        'visible_boutique' => 'boolean',
        'menu_du_jour' => 'boolean',
        'prix' => 'integer',
        'prix_boutique' => 'integer',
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

    /** Plats publiés sur la boutique en ligne du restaurant. */
    public function scopeVisibleBoutique($query)
    {
        return $query->where('visible_boutique', true);
    }

    /**
     * URL affichable pour le visuel d'un plat : fichier téléversé
     * (`plats/xxx.jpg`) ou adresse distante saisie à la main, comme pour un
     * produit (`Produit::urlImage`).
     */
    public static function urlImage(?string $chemin): ?string
    {
        if (blank($chemin)) {
            return null;
        }

        return preg_match('#^https?://#i', $chemin) === 1
            ? $chemin
            : asset('storage/'.$chemin);
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return self::urlImage($this->photo);
    }

    public function aUneImage(): bool
    {
        return filled($this->photo);
    }

    /**
     * Prix facturé en ligne : le prix « boutique » s'il est défini, sinon le
     * prix de la carte. Un seul point de vérité pour la boutique et les tests.
     */
    public function prixBoutique(): int
    {
        return $this->prix_boutique !== null ? (int) $this->prix_boutique : (int) $this->prix;
    }

    public function getPrixFormateAttribute(): string
    {
        return number_format($this->prix, 0, ',', ' ').' FCFA';
    }
}
