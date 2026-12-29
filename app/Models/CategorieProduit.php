<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CategorieProduit extends Model
{
    use HasUuids, BelongsToInstitut;

    protected $table = 'categories_produits';

    protected $fillable = [
        'slug','institut_id', 'nom'];

    public function produits()
    {
        return $this->hasMany(Produit::class, 'categorie_id');
    }

    /** Slug unique par établissement, généré à partir du nom. */
    public static function genererSlug(string $nom, string $institutId, ?string $ignorerId = null): string
    {
        $base = \Illuminate\Support\Str::slug($nom) ?: 'element';
        $slug = $base;
        $i = 2;

        while (static::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->where('slug', $slug)
            ->when($ignorerId, fn ($q) => $q->where('id', '!=', $ignorerId))
            ->exists()) {
            $slug = $base . '-' . $i;
            $i++;
        }

        return $slug;
    }

    protected static function booted(): void
    {
        static::saving(function ($modele) {
            if (blank($modele->slug) && filled($modele->nom)) {
                $modele->slug = static::genererSlug($modele->nom, (string) $modele->institut_id, $modele->id);
            }
        });
    }
}
