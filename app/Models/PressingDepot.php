<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\BelongsToInstitut;
use App\Traits\EnregistreActivite;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class PressingDepot extends Model
{
    use Auditable, BelongsToInstitut, EnregistreActivite, HasUuids, SoftDeletes;

    public const STATUTS = [
        'depose' => 'Déposé',
        'en_traitement' => 'En traitement',
        'pret' => 'Prêt',
        'partiellement_retire' => 'Partiellement retiré',
        'retire' => 'Retiré',
        'annule' => 'Annulé',
    ];

    public const STATUTS_PAIEMENT = [
        'impaye' => 'Impayé',
        'partiel' => 'Partiel',
        'paye' => 'Payé',
    ];

    /** Transitions autorisées entre statuts. L'annulation passe par annuler(). */
    private const TRANSITIONS = [
        'depose' => ['en_traitement'],
        'en_traitement' => ['pret'],
        // Le retrait (total ou partiel) passe exclusivement par
        // PressingService::retirerPartiellement(), qui contrôle les quantités.
        'pret' => [],
        'partiellement_retire' => [],
        'retire' => [],
        'annule' => [],
    ];

    protected $table = 'pressing_depots';

    protected $fillable = [
        'institut_id', 'client_id', 'user_id', 'numero', 'code_retrait',
        'statut', 'statut_paiement', 'date_depot', 'date_retrait_prevue',
        'retire_le', 'montant_total', 'montant_paye', 'remise', 'code_reduction_id', 'notes',
        'annule_le', 'annule_par', 'motif_annulation',
    ];

    protected $casts = [
        'date_depot' => 'datetime',
        'date_retrait_prevue' => 'date',
        'retire_le' => 'datetime',
        'annule_le' => 'datetime',
        'montant_total' => 'integer',
        'montant_paye' => 'integer',
        'remise' => 'integer',
    ];

    public function auditLabel(): string
    {
        return 'Dépôt pressing '.($this->numero ?? $this->id);
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $depot) {
            if (empty($depot->date_depot)) {
                $depot->date_depot = now();
            }

            if (empty($depot->numero)) {
                $depot->numero = 'P-'.now()->format('ymd').'-'.strtoupper(Str::random(4));
            }

            if (empty($depot->code_retrait)) {
                $depot->code_retrait = self::genererCodeRetrait();
            }
        });
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function annulePar()
    {
        return $this->belongsTo(User::class, 'annule_par');
    }

    public function lignes()
    {
        return $this->hasMany(PressingDepotLigne::class, 'depot_id');
    }

    public function statuts()
    {
        return $this->hasMany(PressingDepotStatut::class, 'depot_id')->latest();
    }

    public function retraits()
    {
        return $this->hasMany(PressingDepotRetrait::class, 'depot_id')->latest();
    }

    public function ventes()
    {
        return $this->hasMany(Vente::class, 'pressing_depot_id');
    }

    public function codeReduction()
    {
        return $this->belongsTo(CodeReduction::class, 'code_reduction_id');
    }

    public function getStatutLabelAttribute(): string
    {
        return self::STATUTS[$this->statut] ?? ucfirst((string) $this->statut);
    }

    public function getStatutPaiementLabelAttribute(): string
    {
        return self::STATUTS_PAIEMENT[$this->statut_paiement] ?? ucfirst((string) $this->statut_paiement);
    }

    /** Somme des lignes, avant remise. */
    public function getMontantBrutAttribute(): int
    {
        if ($this->relationLoaded('lignes')) {
            return (int) $this->lignes->sum('sous_total');
        }

        return (int) $this->lignes()->sum('sous_total');
    }

    public function getMontantRestantAttribute(): int
    {
        return max(0, (int) $this->montant_total - (int) $this->montant_paye);
    }

    public function getEstImpayeAttribute(): bool
    {
        return (int) $this->montant_paye < (int) $this->montant_total;
    }

    public function getEstEnRetardAttribute(): bool
    {
        if (in_array($this->statut, ['retire', 'annule'], true)) {
            return false;
        }

        return $this->date_retrait_prevue !== null
            && $this->date_retrait_prevue->lt(now()->startOfDay());
    }

    public function getTotalPiecesAttribute(): int
    {
        if ($this->relationLoaded('lignes')) {
            return (int) $this->lignes->sum('quantite');
        }

        return (int) $this->lignes()->sum('quantite');
    }

    /** Nombre de pièces encore présentes au pressing. */
    public function getTotalRestantAttribute(): int
    {
        if ($this->relationLoaded('lignes')) {
            return (int) $this->lignes->sum(fn ($ligne) => $ligne->quantite_restante);
        }

        return (int) $this->lignes()->get()->sum(fn ($ligne) => $ligne->quantite_restante);
    }

    public function aDesArticlesRetires(): bool
    {
        return $this->lignes()->where('quantite_retiree', '>', 0)->exists();
    }

    /**
     * Recalcule le total à partir des lignes et le statut de paiement.
     * `montant_total` est le net à payer : somme des lignes − remise.
     */
    public function recalculerTotal(): void
    {
        $brut = (int) $this->lignes()->sum('sous_total');
        $this->montant_total = max(0, $brut - (int) $this->remise);
        $this->recalculerPaiement();
    }

    /** Recalcule le statut de paiement à partir de montant_paye / montant_total. */
    public function recalculerPaiement(): void
    {
        $total = (int) $this->montant_total;
        $paye = (int) $this->montant_paye;

        if ($total <= 0) {
            $this->statut_paiement = 'paye';
        } elseif ($paye <= 0) {
            $this->statut_paiement = 'impaye';
        } elseif ($paye >= $total) {
            $this->statut_paiement = 'paye';
        } else {
            $this->statut_paiement = 'partiel';
        }

        $this->save();
    }

    /** @return string[] */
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
        return in_array($this->statut, ['retire', 'annule'], true);
    }

    public function scopeEnCours($query)
    {
        return $query->whereIn('statut', ['depose', 'en_traitement', 'pret', 'partiellement_retire']);
    }

    public function scopePrets($query)
    {
        return $query->where('statut', 'pret');
    }

    /** Dépôts dont la date de retrait promise est aujourd'hui ou dépassée. */
    public function scopeRetraitsDuJour($query)
    {
        return $query->enCours()
            ->whereNotNull('date_retrait_prevue')
            ->whereDate('date_retrait_prevue', '<=', now()->toDateString());
    }

    public function scopeImpayes($query)
    {
        return $query->whereColumn('montant_paye', '<', 'montant_total')
            ->where('statut', '!=', 'annule');
    }

    public static function genererCodeRetrait(): string
    {
        // Pas de caractères ambigus (0/O, 1/I/L).
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';

        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }
}
