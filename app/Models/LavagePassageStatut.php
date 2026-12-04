<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class LavagePassageStatut extends Model
{
    use HasUuids;

    protected $table = 'lavage_passage_statuts';

    protected $fillable = ['passage_id', 'statut', 'user_id', 'commentaire'];

    public function passage()
    {
        return $this->belongsTo(LavagePassage::class, 'passage_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getStatutLabelAttribute(): string
    {
        return LavagePassage::STATUTS[$this->statut] ?? $this->statut;
    }
}
