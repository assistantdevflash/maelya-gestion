<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Abonné à la newsletter d'un établissement (opt-in explicite). */
class AbonneNewsletter extends Model
{
    use HasUuids;

    protected $table = 'abonnes_newsletter';

    protected $fillable = ['institut_id', 'email', 'optin_le', 'desinscrit_le'];

    protected $casts = [
        'optin_le' => 'datetime',
        'desinscrit_le' => 'datetime',
    ];
}
