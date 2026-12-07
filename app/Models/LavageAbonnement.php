<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use App\Traits\EnregistreActivite;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class LavageAbonnement extends Model
{
    use BelongsToInstitut, EnregistreActivite, HasUuids, SoftDeletes;

    public const STATUTS = [
        'actif' => 'Actif',
        'suspendu' => 'Suspendu',
        'epuise' => 'Épuisé',
        'annule' => 'Annulé',
    ];

    protected $table = 'lavage_abonnements';

    protected $fillable = [
        'institut_id', 'client_id', 'vehicule_id', 'prestation_id', 'user_id',
        'vente_id', 'libelle', 'nb_lavages', 'lavages_utilises', 'prix_total',
        'statut', 'achete_le', 'expire_le',
    ];

    protected $casts = [
        'nb_lavages' => 'integer',
        'lavages_utilises' => 'integer',
        'prix_total' => 'integer',
        'achete_le' => 'datetime',
        'expire_le' => 'date',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function vehicule()
    {
        return $this->belongsTo(LavageVehicule::class, 'vehicule_id');
    }

    public function prestation()
    {
        return $this->belongsTo(Prestation::class, 'prestation_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function ventes()
    {
        return $this->hasMany(Vente::class, 'lavage_abonnement_id');
    }

    public function utilisations()
    {
        return $this->hasMany(LavageAbonnementUtilisation::class, 'abonnement_id')->latest();
    }

    public function passages()
    {
        return $this->hasMany(LavagePassage::class, 'abonnement_id');
    }

    public function getSoldeAttribute(): int
    {
        return max(0, (int) $this->nb_lavages - (int) $this->lavages_utilises);
    }

    public function getStatutLabelAttribute(): string
    {
        return self::STATUTS[$this->statut] ?? $this->statut;
    }

    public function estUtilisable(): bool
    {
        if ($this->statut !== 'actif' || $this->solde <= 0) {
            return false;
        }

        return $this->expire_le === null || $this->expire_le->endOfDay()->isFuture();
    }

    public function scopeActif($query)
    {
        return $query->where('statut', 'actif');
    }

    public function scopeUtilisables($query)
    {
        return $query->where('statut', 'actif')
            ->whereColumn('lavages_utilises', '<', 'nb_lavages')
            ->where(fn ($q) => $q->whereNull('expire_le')->orWhereDate('expire_le', '>=', now()->toDateString()));
    }
}
