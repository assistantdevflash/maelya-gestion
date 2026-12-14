<?php

namespace App\Models;

use App\Scopes\InstitutScope;
use App\Traits\Auditable;
use App\Traits\BelongsToInstitut;
use App\Traits\EnregistreActivite;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class RestaurantCommande extends Model
{
    use Auditable, BelongsToInstitut, EnregistreActivite, HasUuids, SoftDeletes;

    public const STATUTS = [
        'en_cours' => 'En cours',
        'servie' => 'Servie',
        'payee' => 'Payée',
        'annulee' => 'Annulée',
    ];

    public const STATUTS_PAIEMENT = [
        'impaye' => 'Impayé',
        'partiel' => 'Partiel',
        'paye' => 'Payé',
    ];

    public const TYPES_SERVICE = [
        'sur_place' => 'Sur place',
        'emporter' => 'À emporter',
        'livraison' => 'Livraison',
    ];

    /** Transitions autorisées. L'annulation passe par RestaurantService::annuler(). */
    private const TRANSITIONS = [
        'en_cours' => ['servie'],
        'servie' => ['payee', 'en_cours'],
        'payee' => [],
        'annulee' => [],
    ];

    protected $table = 'restaurant_commandes';

    protected $fillable = [
        'institut_id', 'client_id', 'table_id', 'user_id', 'numero', 'commande_id',
        'type_service', 'couverts', 'statut', 'statut_paiement',
        'montant_total', 'montant_paye', 'remise', 'code_reduction_id',
        'notes', 'ouverte_le', 'servie_le',
        'encaissee_le', 'annule_le', 'annule_par', 'motif_annulation',
    ];

    protected $casts = [
        'ouverte_le' => 'datetime',
        'servie_le' => 'datetime',
        'encaissee_le' => 'datetime',
        'annule_le' => 'datetime',
        'couverts' => 'integer',
        'montant_total' => 'integer',
        'montant_paye' => 'integer',
        'remise' => 'integer',
    ];

    public function auditLabel(): string
    {
        return 'Commande '.($this->numero ?? $this->id);
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    /**
     * `table` est le nom de table Eloquent ($table) : la relation porte donc un
     * autre nom, sinon `$commande->table` renvoie la chaîne « restaurant_commandes ».
     */
    public function tableSalle()
    {
        return $this->belongsTo(RestaurantTable::class, 'table_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function annulePar()
    {
        return $this->belongsTo(User::class, 'annule_par');
    }

    /** Code de réduction (ou avoir) appliqué à la commande. */
    public function codeReduction()
    {
        return $this->belongsTo(CodeReduction::class, 'code_reduction_id');
    }

    public function lignes()
    {
        return $this->hasMany(RestaurantCommandeLigne::class, 'commande_id');
    }

    /** Commande boutique dont cette commande est le miroir (commande en ligne). */
    public function commandeBoutique()
    {
        return $this->belongsTo(Commande::class, 'commande_id')
            ->withoutGlobalScope(InstitutScope::class);
    }

    /** Commande passée en ligne par un client, sans serveur. */
    public function getEstEnLigneAttribute(): bool
    {
        return $this->commande_id !== null;
    }

    public function statuts()
    {
        return $this->hasMany(RestaurantCommandeStatut::class, 'commande_id')->latest();
    }

    public function ventes()
    {
        return $this->hasMany(Vente::class, 'restaurant_commande_id');
    }

    // ── Affichage ────────────────────────────────────────────────────────────

    public function getStatutLabelAttribute(): string
    {
        return self::STATUTS[$this->statut] ?? ucfirst((string) $this->statut);
    }

    public function getStatutPaiementLabelAttribute(): string
    {
        return self::STATUTS_PAIEMENT[$this->statut_paiement] ?? ucfirst((string) $this->statut_paiement);
    }

    public function getTypeServiceLabelAttribute(): string
    {
        return self::TYPES_SERVICE[$this->type_service] ?? ucfirst((string) $this->type_service);
    }

    /** « Table 4 » ou « À emporter » : ce qu'on lit sur le ticket. */
    public function getEmplacementLabelAttribute(): string
    {
        return $this->tableSalle?->nom ?? $this->type_service_label;
    }

    public function getMontantRestantAttribute(): int
    {
        return max(0, (int) $this->montant_total - (int) $this->montant_paye);
    }

    /**
     * Total des articles avant remise.
     *
     * `montant_total` est le net à payer ; le ticket doit pouvoir afficher
     * le détail « sous-total / remise / total ».
     */
    public function getMontantBrutAttribute(): int
    {
        if ($this->relationLoaded('lignes')) {
            return (int) $this->lignes->sum('sous_total');
        }

        return (int) $this->lignes()->sum('sous_total');
    }

    public function getEstImpayeAttribute(): bool
    {
        return $this->statut !== 'annulee' && $this->statut_paiement !== 'paye';
    }

    public function getEstAnnuleAttribute(): bool
    {
        return $this->statut === 'annulee';
    }

    /** Une commande est ouverte tant qu'elle n'est ni payée ni annulée. */
    public function getEstOuverteAttribute(): bool
    {
        return in_array($this->statut, ['en_cours', 'servie'], true);
    }

    public function getTotalArticlesAttribute(): int
    {
        if ($this->relationLoaded('lignes')) {
            return (int) $this->lignes->sum('quantite');
        }

        return (int) $this->lignes()->sum('quantite');
    }

    // ── Logique ──────────────────────────────────────────────────────────────

    public function peutPasserA(string $statut): bool
    {
        return in_array($statut, self::TRANSITIONS[$this->statut] ?? [], true);
    }

    /** Toutes les lignes sont-elles prêtes (ou déjà servies) ? */
    public function lignesPretes(): bool
    {
        $lignes = $this->relationLoaded('lignes')
            ? $this->lignes
            : $this->lignes()->get();

        return $lignes->isNotEmpty()
            && $lignes->every(fn ($ligne) => in_array($ligne->statut, ['pret', 'servi'], true));
    }

    public function recalculerTotal(): void
    {
        $brut = (int) $this->lignes()->sum('sous_total');

        // La remise ne peut jamais dépasser les articles : un code plus gros
        // que l'addition ne doit pas rendre le total négatif.
        $this->remise = min(max(0, (int) $this->remise), $brut);
        $this->montant_total = max(0, $brut - (int) $this->remise);

        $this->recalculerPaiement();
    }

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

    // ── Scopes ───────────────────────────────────────────────────────────────

    public function scopeEnCours($query)
    {
        return $query->where('statut', 'en_cours');
    }

    public function scopeServies($query)
    {
        return $query->where('statut', 'servie');
    }

    public function scopePayees($query)
    {
        return $query->where('statut', 'payee');
    }

    public function scopeImpayees($query)
    {
        return $query->whereIn('statut', ['en_cours', 'servie']);
    }

    public function scopeDuJour($query)
    {
        return $query->whereDate('ouverte_le', now()->toDateString());
    }

    /** Commandes encore ouvertes (non payées, non annulées). */
    public function scopeOuvertes($query)
    {
        return $query->whereIn('statut', ['en_cours', 'servie']);
    }
}
