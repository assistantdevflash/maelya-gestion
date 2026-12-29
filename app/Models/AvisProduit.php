<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Avis client sur un produit de la boutique.
 *
 * Modération a priori : un avis est créé en `en_attente` et n'est affiché
 * (fiche produit, moyenne, JSON-LD) qu'une fois `publie`.
 */
class AvisProduit extends Model
{
    use BelongsToInstitut, HasUuids;

    public const STATUT_EN_ATTENTE = 'en_attente';

    public const STATUT_PUBLIE = 'publie';

    public const STATUT_REFUSE = 'refuse';

    protected $table = 'avis_produits';

    protected $fillable = [
        'institut_id',
        'produit_id',
        'commande_id',
        'client_id',
        'auteur_nom',
        'note',
        'commentaire',
        'statut',
        'reponse_proprietaire',
        'reponse_le',
        'moderateur_id',
        'ip_hash',
    ];

    protected $casts = [
        'note' => 'integer',
        'reponse_le' => 'datetime',
    ];

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class, 'produit_id');
    }

    public function commande(): BelongsTo
    {
        return $this->belongsTo(Commande::class, 'commande_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function moderateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderateur_id');
    }

    /** Uniquement les avis publiés (visibles sur la boutique publique). */
    public function scopePublies($query)
    {
        return $query->where('statut', self::STATUT_PUBLIE);
    }

    public function scopeEnAttente($query)
    {
        return $query->where('statut', self::STATUT_EN_ATTENTE);
    }

    /** Nom affiché : prénom + initiale du nom pour rester lisible et discret. */
    public function getAuteurAfficheAttribute(): string
    {
        $nom = trim((string) $this->auteur_nom);
        $parties = preg_split('/\s+/', $nom) ?: [];

        if (count($parties) > 1) {
            return $parties[0] . ' ' . mb_strtoupper(mb_substr(end($parties), 0, 1)) . '.';
        }

        return $nom;
    }

    public function estPublie(): bool
    {
        return $this->statut === self::STATUT_PUBLIE;
    }
}
