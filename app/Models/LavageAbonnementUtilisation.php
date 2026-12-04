<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class LavageAbonnementUtilisation extends Model
{
    use HasUuids;

    protected $table = 'lavage_abonnement_utilisations';

    protected $fillable = ['abonnement_id', 'passage_id', 'user_id'];

    public function abonnement()
    {
        return $this->belongsTo(LavageAbonnement::class, 'abonnement_id');
    }

    public function passage()
    {
        return $this->belongsTo(LavagePassage::class, 'passage_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
