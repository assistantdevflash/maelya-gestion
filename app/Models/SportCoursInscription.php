<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Réservation d'un membre pour une occurrence datée d'un cours. */
class SportCoursInscription extends Model
{
    use BelongsToInstitut, HasUuids;

    public const STATUTS = [
        'inscrit' => 'Inscrit',
        'present' => 'Présent',
        'absent' => 'Absent',
        'annule' => 'Annulé',
    ];

    protected $table = 'sport_cours_inscriptions';

    protected $fillable = [
        'institut_id', 'cours_id', 'membre_id', 'user_id', 'passage_id',
        'date_seance', 'statut',
    ];

    protected $casts = [
        'date_seance' => 'date',
    ];

    public function cours()
    {
        return $this->belongsTo(SportCours::class, 'cours_id');
    }

    public function membre()
    {
        return $this->belongsTo(SportMembre::class, 'membre_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function passage()
    {
        return $this->belongsTo(SportPassage::class, 'passage_id');
    }

    public function getLibelleStatutAttribute(): string
    {
        return self::STATUTS[$this->statut] ?? ucfirst((string) $this->statut);
    }
}
