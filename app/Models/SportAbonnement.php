<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use App\Traits\EnregistreActivite;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Abonnement d'un membre à une formule.
 *
 * `montant_paye` suit les encaissements ; `seances_utilisees` suit les
 * pointages. Un abonnement épuisé (séances) ou échu (date de fin) reste
 * consultable mais ne couvre plus l'entrée.
 */
class SportAbonnement extends Model
{
    use BelongsToInstitut, EnregistreActivite, HasUuids, SoftDeletes;

    public const STATUTS = [
        'actif' => 'Actif',
        'suspendu' => 'Suspendu',
        'expire' => 'Expiré',
        'annule' => 'Annulé',
    ];

    public const STATUTS_PAIEMENT = [
        'impaye' => 'Impayé',
        'partiel' => 'Partiel',
        'solde' => 'Soldé',
        'credit' => 'À crédit',
    ];

    protected $table = 'sport_abonnements';

    protected $fillable = [
        'institut_id', 'membre_id', 'formule_id', 'user_id', 'vente_id', 'credit_id',
        'libelle', 'date_debut', 'date_fin', 'montant_total', 'montant_paye',
        'nb_seances', 'seances_utilisees', 'statut', 'statut_paiement', 'notes',
    ];

    protected $casts = [
        'date_debut' => 'date',
        'date_fin' => 'date',
        'montant_total' => 'integer',
        'montant_paye' => 'integer',
        'nb_seances' => 'integer',
        'seances_utilisees' => 'integer',
    ];

    public function membre()
    {
        return $this->belongsTo(SportMembre::class, 'membre_id');
    }

    public function formule()
    {
        return $this->belongsTo(SportFormule::class, 'formule_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function vente()
    {
        return $this->belongsTo(Vente::class, 'vente_id');
    }

    public function credit()
    {
        return $this->belongsTo(Credit::class, 'credit_id');
    }

    public function passages()
    {
        return $this->hasMany(SportPassage::class, 'abonnement_id');
    }

    /** Encaissements rattachés (ventes réelles de la caisse). */
    public function ventes()
    {
        return $this->hasMany(Vente::class, 'sport_abonnement_id')->latest('created_at');
    }

    public function scopeActifs($query)
    {
        return $query->where('statut', 'actif');
    }

    /** Couvre-t-il le jour même ? (statut + période, sans tenir compte du quota) */
    public function estDansLaPeriode(): bool
    {
        if ($this->statut !== 'actif') {
            return false;
        }

        $aujourdhui = now()->toDateString();

        if ($this->date_debut && $this->date_debut->toDateString() > $aujourdhui) {
            return false;
        }

        return ! $this->date_fin || $this->date_fin->toDateString() >= $aujourdhui;
    }

    /**
     * Séances restantes : `null` = illimité, `0` = épuisé.
     */
    public function seancesRestantes(): ?int
    {
        if ($this->nb_seances === null) {
            return null;
        }

        return max(0, (int) $this->nb_seances - (int) $this->seances_utilisees);
    }

    /** L'abonnement couvre-t-il une entrée aujourd'hui ? */
    public function estUtilisable(): bool
    {
        if (! $this->estDansLaPeriode()) {
            return false;
        }

        return $this->seancesRestantes() !== 0;
    }

    public function getMontantRestantAttribute(): int
    {
        return max(0, (int) $this->montant_total - (int) $this->montant_paye);
    }

    public function getLibelleStatutAttribute(): string
    {
        return self::STATUTS[$this->statut] ?? ucfirst((string) $this->statut);
    }

    public function getLibelleStatutPaiementAttribute(): string
    {
        return self::STATUTS_PAIEMENT[$this->statut_paiement] ?? ucfirst((string) $this->statut_paiement);
    }

    /** Recalcule `statut_paiement` d'après les montants. */
    public function recalculerPaiement(): void
    {
        if ($this->statut_paiement === 'credit') {
            return;
        }

        $this->statut_paiement = match (true) {
            (int) $this->montant_paye <= 0 => 'impaye',
            (int) $this->montant_paye < (int) $this->montant_total => 'partiel',
            default => 'solde',
        };
    }

    /** Marque comme expiré un abonnement actif dont la date de fin est passée. */
    public function expirerSiEchu(): void
    {
        if ($this->statut === 'actif' && $this->date_fin && $this->date_fin->toDateString() < now()->toDateString()) {
            $this->statut = 'expire';
            $this->save();
        }
    }
}
