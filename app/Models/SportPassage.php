<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use App\Traits\EnregistreActivite;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Passage d'un membre à l'accueil (pointage). */
class SportPassage extends Model
{
    use BelongsToInstitut, EnregistreActivite, HasUuids;

    public const TYPES = [
        'abonnement' => 'Abonnement',
        'seance' => 'Séance à l’unité',
        'cours' => 'Cours collectif',
        'invitation' => 'Invitation',
    ];

    public const STATUTS_PAIEMENT = [
        'sans_objet' => 'Rien à payer',
        'impaye' => 'Impayé',
        'partiel' => 'Partiel',
        'solde' => 'Payé',
    ];

    protected $table = 'sport_passages';

    protected $fillable = [
        'institut_id', 'membre_id', 'abonnement_id', 'inscription_id', 'user_id',
        'vente_id', 'date_entree', 'type', 'montant', 'montant_paye',
        'statut_paiement', 'notes', 'annule_le',
    ];

    protected $casts = [
        'date_entree' => 'datetime',
        'annule_le' => 'datetime',
        'montant' => 'integer',
        'montant_paye' => 'integer',
    ];

    public function membre()
    {
        return $this->belongsTo(SportMembre::class, 'membre_id');
    }

    public function abonnement()
    {
        return $this->belongsTo(SportAbonnement::class, 'abonnement_id');
    }

    public function inscription()
    {
        return $this->belongsTo(SportCoursInscription::class, 'inscription_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function vente()
    {
        return $this->belongsTo(Vente::class, 'vente_id');
    }

    public function scopeDuJour($query)
    {
        return $query->whereDate('date_entree', now()->toDateString());
    }

    public function getMontantRestantAttribute(): int
    {
        return max(0, (int) $this->montant - (int) $this->montant_paye);
    }

    public function getLibelleTypeAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    public function getLibelleStatutPaiementAttribute(): string
    {
        return self::STATUTS_PAIEMENT[$this->statut_paiement] ?? ucfirst((string) $this->statut_paiement);
    }

    public function recalculerPaiement(): void
    {
        $this->statut_paiement = match (true) {
            (int) $this->montant <= 0 => 'sans_objet',
            (int) $this->montant_paye <= 0 => 'impaye',
            (int) $this->montant_paye < (int) $this->montant => 'partiel',
            default => 'solde',
        };
    }
}
