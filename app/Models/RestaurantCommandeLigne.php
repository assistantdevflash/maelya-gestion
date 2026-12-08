<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class RestaurantCommandeLigne extends Model
{
    use HasUuids;

    public const STATUTS = [
        'en_attente' => 'En attente',
        'en_preparation' => 'En préparation',
        'pret' => 'Prêt',
        'servi' => 'Servi',
    ];

    protected $table = 'restaurant_commande_lignes';

    protected $fillable = [
        'commande_id', 'prestation_id', 'designation', 'quantite',
        'prix_unitaire', 'sous_total', 'statut', 'notes', 'envoye_le',
    ];

    protected $casts = [
        'quantite' => 'integer',
        'prix_unitaire' => 'integer',
        'sous_total' => 'integer',
        'envoye_le' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $ligne) {
            $ligne->sous_total = max(0, (int) $ligne->quantite) * max(0, (int) $ligne->prix_unitaire);
        });
    }

    public function commande()
    {
        return $this->belongsTo(RestaurantCommande::class, 'commande_id');
    }

    public function prestation()
    {
        return $this->belongsTo(Prestation::class, 'prestation_id');
    }

    public function getStatutLabelAttribute(): string
    {
        return self::STATUTS[$this->statut] ?? ucfirst((string) $this->statut);
    }

    /** Libellé compact pour la cuisine : « 2 × Poulet braisé ». */
    public function getLigneCuisineAttribute(): string
    {
        return $this->quantite.' × '.$this->designation;
    }
}
