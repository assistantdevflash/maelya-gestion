<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PressingDepotStatut extends Model
{
    use HasUuids;

    protected $table = 'pressing_depot_statuts';

    protected $fillable = [
        'depot_id', 'statut', 'user_id', 'commentaire',
    ];

    public function depot()
    {
        return $this->belongsTo(PressingDepot::class, 'depot_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getStatutLabelAttribute(): string
    {
        return PressingDepot::STATUTS[$this->statut] ?? ucfirst((string) $this->statut);
    }
}
