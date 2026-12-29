<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Demande d'alerte « prévenez-moi quand ce produit revient ».
 *
 * Le contact est normalisé (e-mail en minuscules ou 8 derniers chiffres du
 * téléphone) pour garantir un seul enregistrement par produit et par personne.
 */
class AlerteStock extends Model
{
    use BelongsToInstitut, HasUuids;

    protected $table = 'alertes_stock';

    protected $fillable = [
        'institut_id', 'produit_id', 'contact', 'email', 'telephone', 'envoye_le',
    ];

    protected $casts = [
        'envoye_le' => 'datetime',
    ];

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class, 'produit_id');
    }

    public static function normaliserContact(?string $email, ?string $telephone): ?string
    {
        $email = trim((string) $email);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return mb_strtolower($email);
        }

        $chiffres = preg_replace('/\D+/', '', (string) $telephone);
        if ($chiffres !== '' && strlen($chiffres) >= 8) {
            return substr($chiffres, -8);
        }

        return null;
    }
}
