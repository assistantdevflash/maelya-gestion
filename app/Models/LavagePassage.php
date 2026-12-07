<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\BelongsToInstitut;
use App\Traits\EnregistreActivite;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class LavagePassage extends Model
{
    use Auditable, BelongsToInstitut, EnregistreActivite, HasUuids, SoftDeletes;

    public const STATUTS = [
        'en_attente' => 'En attente',
        'en_cours' => 'En cours',
        'termine' => 'Terminé',
        'annule' => 'Annulé',
    ];

    public const STATUTS_PAIEMENT = [
        'impaye' => 'Impayé',
        'partiel' => 'Partiel',
        'paye' => 'Payé',
    ];

    /** Transitions autorisées. L'annulation passe par LavageService::annuler(). */
    private const TRANSITIONS = [
        'en_attente' => ['en_cours'],
        'en_cours' => ['termine'],
        'termine' => [],
        'annule' => [],
    ];

    protected $table = 'lavage_passages';

    protected $fillable = [
        'institut_id', 'client_id', 'vehicule_id', 'user_id', 'employe_id',
        'abonnement_id', 'numero', 'code_suivi', 'statut', 'statut_paiement',
        'date_passage', 'termine_le', 'montant_total', 'montant_paye', 'notes',
        'annule_le', 'annule_par', 'motif_annulation',
    ];

    protected $casts = [
        'date_passage' => 'datetime',
        'termine_le' => 'datetime',
        'annule_le' => 'datetime',
        'montant_total' => 'integer',
        'montant_paye' => 'integer',
    ];

    public function auditLabel(): string
    {
        return 'Lavage '.$this->numero;
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function vehicule()
    {
        return $this->belongsTo(LavageVehicule::class, 'vehicule_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function employe()
    {
        return $this->belongsTo(User::class, 'employe_id');
    }

    public function abonnement()
    {
        return $this->belongsTo(LavageAbonnement::class, 'abonnement_id');
    }

    public function annulePar()
    {
        return $this->belongsTo(User::class, 'annule_par');
    }

    public function lignes()
    {
        return $this->hasMany(LavagePassageLigne::class, 'passage_id');
    }

    public function statuts()
    {
        return $this->hasMany(LavagePassageStatut::class, 'passage_id')->latest();
    }

    public function ventes()
    {
        return $this->hasMany(Vente::class, 'lavage_passage_id');
    }

    public function getStatutLabelAttribute(): string
    {
        return self::STATUTS[$this->statut] ?? $this->statut;
    }

    public function getStatutPaiementLabelAttribute(): string
    {
        return self::STATUTS_PAIEMENT[$this->statut_paiement] ?? $this->statut_paiement;
    }

    public function getMontantRestantAttribute(): int
    {
        return max(0, (int) $this->montant_total - (int) $this->montant_paye);
    }

    public function getEstImpayeAttribute(): bool
    {
        // Un lavage annulé n'a plus de solde dû (carnet recrédité, avoir créé).
        return $this->statut !== 'annule' && $this->statut_paiement !== 'paye';
    }

    public function getEstAnnuleAttribute(): bool
    {
        return $this->statut === 'annule';
    }

    public function getVehiculeLabelAttribute(): string
    {
        return $this->vehicule?->plaque ?? '—';
    }

    public function recalculerTotal(): void
    {
        $this->montant_total = (int) $this->lignes()->sum('sous_total');
        $this->save();
    }

    public function recalculerPaiement(): void
    {
        $paye = (int) $this->montant_paye;

        $this->statut_paiement = match (true) {
            $paye <= 0 => 'impaye',
            $paye >= (int) $this->montant_total => 'paye',
            default => 'partiel',
        };

        $this->save();
    }

    public function transitionsAutorisees(): array
    {
        return self::TRANSITIONS[$this->statut] ?? [];
    }

    public function peutPasserA(string $statut): bool
    {
        return in_array($statut, $this->transitionsAutorisees(), true);
    }

    public function estTermine(): bool
    {
        return in_array($this->statut, ['termine', 'annule'], true);
    }

    public function scopeEnAttente($query)
    {
        return $query->where('statut', 'en_attente');
    }

    public function scopeEnCours($query)
    {
        return $query->where('statut', 'en_cours');
    }

    public function scopeTermines($query)
    {
        return $query->where('statut', 'termine');
    }

    public function scopeDuJour($query)
    {
        return $query->whereDate('date_passage', now()->toDateString());
    }

    public function scopeImpayes($query)
    {
        return $query->where('statut', '!=', 'annule')->where('statut_paiement', '!=', 'paye');
    }
}
