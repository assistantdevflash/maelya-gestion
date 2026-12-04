<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PressingDepotLigne extends Model
{
    use HasUuids;

    protected $table = 'pressing_depot_lignes';

    protected $fillable = [
        'depot_id', 'prestation_id', 'designation', 'type_piece',
        'quantite', 'quantite_retiree', 'prix_unitaire', 'sous_total', 'options', 'observations',
    ];

    protected $casts = [
        'quantite' => 'integer',
        'quantite_retiree' => 'integer',
        'prix_unitaire' => 'integer',
        'sous_total' => 'integer',
        'options' => 'array',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (self $ligne) {
            $ligne->sous_total = max(0, (int) $ligne->quantite) * max(0, (int) $ligne->prix_unitaire);
        });
    }

    public function depot()
    {
        return $this->belongsTo(PressingDepot::class, 'depot_id');
    }

    public function prestation()
    {
        return $this->belongsTo(Prestation::class, 'prestation_id');
    }

    public function getOptionsLibelleAttribute(): string
    {
        $libelles = [
            'lavage' => 'Lavage',
            'sechage' => 'Séchage',
            'repassage' => 'Repassage',
            'detachage' => 'Détachage',
        ];

        $actives = collect($this->options ?? [])
            ->filter(fn ($value) => (bool) $value)
            ->keys()
            ->map(fn ($code) => $libelles[$code] ?? ucfirst($code))
            ->all();

        return $actives ? implode(' · ', $actives) : '—';
    }

    public function getQuantiteRestanteAttribute(): int
    {
        return max(0, (int) $this->quantite - (int) $this->quantite_retiree);
    }

    public function getEstEntierementRetireeAttribute(): bool
    {
        return $this->quantite_restante === 0;
    }
}
