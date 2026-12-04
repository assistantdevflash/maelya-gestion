<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class LavagePassageLigne extends Model
{
    use HasUuids;

    protected $table = 'lavage_passage_lignes';

    protected $fillable = [
        'passage_id', 'prestation_id', 'designation',
        'quantite', 'prix_unitaire', 'sous_total', 'observations',
    ];

    protected $casts = [
        'quantite' => 'integer',
        'prix_unitaire' => 'integer',
        'sous_total' => 'integer',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (self $ligne) {
            $ligne->sous_total = max(0, (int) $ligne->quantite) * max(0, (int) $ligne->prix_unitaire);
        });
    }

    public function passage()
    {
        return $this->belongsTo(LavagePassage::class, 'passage_id');
    }

    public function prestation()
    {
        return $this->belongsTo(Prestation::class, 'prestation_id');
    }
}
