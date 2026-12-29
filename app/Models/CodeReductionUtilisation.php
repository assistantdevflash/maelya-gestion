<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Une ligne d'historique : le code a servi sur une vente.
 *
 * Conserve le code en clair au moment de l'usage, pour que l'historique reste
 * lisible même si le code est renommé ou supprimé plus tard.
 */
class CodeReductionUtilisation extends Model
{
    use BelongsToInstitut, HasUuids;

    protected $table = 'code_reduction_utilisations';

    protected $fillable = [
        'code_reduction_id', 'institut_id', 'vente_id', 'commande_id', 'pressing_depot_id',
        'restaurant_commande_id', 'client_id', 'code', 'montant_remise',
    ];

    protected $casts = [
        'montant_remise' => 'integer',
    ];

    public function codeReduction()
    {
        return $this->belongsTo(CodeReduction::class, 'code_reduction_id');
    }

    public function vente()
    {
        return $this->belongsTo(Vente::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    /** Commande boutique sur laquelle le code a servi (avant encaissement). */
    public function commande()
    {
        return $this->belongsTo(Commande::class, 'commande_id');
    }

    /** Commande de restaurant sur laquelle le code a servi (avant encaissement). */
    public function restaurantCommande()
    {
        return $this->belongsTo(RestaurantCommande::class, 'restaurant_commande_id');
    }
}
