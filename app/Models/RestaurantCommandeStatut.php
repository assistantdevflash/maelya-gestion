<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Historique des statuts d'une commande (traçabilité du service). */
class RestaurantCommandeStatut extends Model
{
    use HasUuids;

    protected $table = 'restaurant_commande_statuts';

    protected $fillable = ['commande_id', 'statut', 'user_id', 'commentaire'];

    public function commande()
    {
        return $this->belongsTo(RestaurantCommande::class, 'commande_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getStatutLabelAttribute(): string
    {
        return RestaurantCommande::STATUTS[$this->statut] ?? ucfirst((string) $this->statut);
    }
}
