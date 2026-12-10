<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use App\Traits\EnregistreActivite;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Formule vendue au comptoir : séance à l'unité, mois, trimestre, année,
 * cours ou coaching. La durée de validité et le quota de séances pilotent
 * les abonnements créés à partir d'elle.
 */
class SportFormule extends Model
{
    use BelongsToInstitut, EnregistreActivite, HasUuids, SoftDeletes;

    public const TYPES = [
        'seance' => 'Séance à l’unité',
        'mois' => 'Mensuel',
        'trimestre' => 'Trimestriel',
        'annee' => 'Annuel',
        'cours' => 'Cours collectif',
        'coaching' => 'Coaching',
    ];

    protected $table = 'sport_formules';

    protected $fillable = [
        'institut_id', 'nom', 'type', 'duree_jours', 'nb_seances',
        'acces_cours', 'prix', 'actif', 'ordre', 'notes',
    ];

    protected $casts = [
        'duree_jours' => 'integer',
        'nb_seances' => 'integer',
        'acces_cours' => 'boolean',
        'prix' => 'integer',
        'actif' => 'boolean',
        'ordre' => 'integer',
    ];

    public function abonnements()
    {
        return $this->hasMany(SportAbonnement::class, 'formule_id');
    }

    public function scopeActives($query)
    {
        return $query->where('actif', true);
    }

    public function getLibelleTypeAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    /** « Illimité » ou « 10 séances ». */
    public function getLibelleSeancesAttribute(): string
    {
        return $this->nb_seances === null
            ? 'Séances illimitées'
            : $this->nb_seances.' séance'.($this->nb_seances > 1 ? 's' : '');
    }

    /** « 30 jours » ou « Sans limite de durée ». */
    public function getLibelleDureeAttribute(): string
    {
        return $this->duree_jours === null
            ? 'Sans limite de durée'
            : $this->duree_jours.' jour'.($this->duree_jours > 1 ? 's' : '');
    }
}
