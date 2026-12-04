<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PressingDepotRetrait extends Model
{
    use HasUuids;

    protected $table = 'pressing_depot_retraits';

    protected $fillable = [
        'depot_id', 'user_id', 'lignes', 'commentaire',
    ];

    protected $casts = [
        'lignes' => 'array',
    ];

    public function depot()
    {
        return $this->belongsTo(PressingDepot::class, 'depot_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
