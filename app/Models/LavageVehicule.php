<?php

namespace App\Models;

use App\Support\PlaqueCiv;
use App\Traits\Auditable;
use App\Traits\BelongsToInstitut;
use App\Traits\EnregistreActivite;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class LavageVehicule extends Model
{
    use Auditable, BelongsToInstitut, EnregistreActivite, HasUuids, SoftDeletes;

    public const TYPES = [
        'citadine' => 'Citadine',
        'berline' => 'Berline',
        'suv' => 'SUV / 4x4',
        'utilitaire' => 'Utilitaire',
        'moto' => 'Moto / Scooter',
        'autre' => 'Autre',
    ];

    protected $table = 'lavage_vehicules';

    protected $fillable = [
        'institut_id', 'client_id', 'categorie_vehicule_id', 'plaque', 'marque',
        'modele', 'couleur', 'type_vehicule', 'notes', 'actif',
    ];

    protected $casts = [
        'actif' => 'boolean',
    ];

    public function auditLabel(): string
    {
        return 'Véhicule '.$this->plaque;
    }

    protected static function booted(): void
    {
        static::saving(function (self $vehicule) {
            // La plaque est la clé métier : on la normalise pour éviter les
            // doublons « ab 123 cd » / « AB-123-CD » / « AB123CD ».
            $vehicule->plaque = PlaqueCiv::normaliser($vehicule->plaque);
        });

        static::creating(function (self $vehicule) {
            if (empty($vehicule->type_vehicule)) {
                $vehicule->type_vehicule = 'citadine';
            }
        });
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function categorieVehicule()
    {
        return $this->belongsTo(LavageCategorieVehicule::class, 'categorie_vehicule_id');
    }

    /** Libellé de la catégorie, avec repli sur l'ancienne énumération. */
    public function getCategorieLabelAttribute(): string
    {
        return $this->categorieVehicule?->nom
            ?? (self::TYPES[$this->type_vehicule] ?? 'Véhicule');
    }

    public function passages()
    {
        return $this->hasMany(LavagePassage::class, 'vehicule_id');
    }

    public function abonnements()
    {
        return $this->hasMany(LavageAbonnement::class, 'vehicule_id');
    }

    public function scopeActif($query)
    {
        return $query->where('actif', true);
    }

    /** Plaque telle qu'on l'affiche : AB-123-CD. */
    public function getPlaqueFormateeAttribute(): string
    {
        return PlaqueCiv::formater($this->plaque);
    }

    public function scopeRecherche($query, string $terme)
    {
        // La saisie peut contenir des tirets (masque) : on compare normalisé.
        $terme = PlaqueCiv::normaliser($terme);

        if ($terme === '') {
            return $query;
        }

        return $query->where(function ($sql) use ($terme) {
            $sql->where('plaque', 'like', '%'.$terme.'%')
                ->orWhere('marque', 'like', '%'.$terme.'%')
                ->orWhere('modele', 'like', '%'.$terme.'%');
        });
    }

    public function getDescriptionAttribute(): string
    {
        $description = trim(implode(' ', array_filter([$this->marque, $this->modele])));

        return $description !== '' ? $description : $this->categorie_label;
    }

    public function getSousTitreAttribute(): string
    {
        return trim(implode(' · ', array_filter([
            $this->description,
            $this->couleur,
            $this->client?->nom_complet,
        ])));
    }
}
