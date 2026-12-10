<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use App\Traits\EnregistreActivite;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Cours collectif hebdomadaire : un créneau fixe (jour + heure) et une
 * capacité. Les occurrences datées vivent dans `sport_cours_inscriptions`.
 */
class SportCours extends Model
{
    use BelongsToInstitut, EnregistreActivite, HasUuids, SoftDeletes;

    public const JOURS = [
        1 => 'Lundi',
        2 => 'Mardi',
        3 => 'Mercredi',
        4 => 'Jeudi',
        5 => 'Vendredi',
        6 => 'Samedi',
        7 => 'Dimanche',
    ];

    protected $table = 'sport_cours';

    protected $fillable = [
        'institut_id', 'coach_id', 'nom', 'jour_semaine', 'heure_debut',
        'duree_minutes', 'capacite', 'salle', 'actif',
    ];

    protected $casts = [
        'jour_semaine' => 'integer',
        'duree_minutes' => 'integer',
        'capacite' => 'integer',
        'actif' => 'boolean',
    ];

    public function coach()
    {
        return $this->belongsTo(User::class, 'coach_id');
    }

    public function inscriptions()
    {
        return $this->hasMany(SportCoursInscription::class, 'cours_id');
    }

    public function scopeActifs($query)
    {
        return $query->where('actif', true);
    }

    public function inscriptionsDu(string $date)
    {
        return $this->inscriptions()
            ->whereDate('date_seance', $date)
            ->whereIn('statut', ['inscrit', 'present'])
            ->with('membre.client')
            ->get();
    }

    /** Date de la prochaine occurrence de ce cours (aujourd'hui inclus). */
    public function prochaineDate(?Carbon $depuis = null): Carbon
    {
        $depuis = ($depuis ?? now())->copy()->startOfDay();
        $decalage = ((int) $this->jour_semaine - (int) $depuis->isoWeekday() + 7) % 7;

        return $depuis->addDays($decalage);
    }

    public function getHorairesAttribute(): string
    {
        $debut = Carbon::createFromFormat('H:i', $this->heure_debut ?: '18:00');
        $fin = $debut->copy()->addMinutes((int) $this->duree_minutes);

        return $debut->format('H:i').' – '.$fin->format('H:i');
    }

    public function getLibelleJourAttribute(): string
    {
        return self::JOURS[$this->jour_semaine] ?? '—';
    }
}
