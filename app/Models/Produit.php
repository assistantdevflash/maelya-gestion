<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Produit extends Model
{
    use HasUuids, SoftDeletes, BelongsToInstitut, \App\Traits\Auditable, \App\Traits\EnregistreActivite;

    /** @var array Colonnes à ignorer dans l'audit (stock change tracé par MouvementStock) */
    protected array $auditExclude = ['stock'];

    public function auditLabel(): string
    {
        return 'Produit ' . ($this->nom ?? $this->id);
    }

    protected $fillable = [
        'slug',
        'institut_id', 'categorie_id', 'fournisseur_id', 'nom', 'reference', 'code_barre',
        'prix_achat', 'cout_moyen_pondere', 'prix_vente', 'prix_promo', 'stock', 'seuil_alerte', 'unite',
        'description', 'description_courte', 'photo', 'actif', 'visible_boutique', 'visible_restaurant', 'featured',
    ];

    protected $casts = [
        'actif' => 'boolean',
        'visible_boutique' => 'boolean',
        'visible_restaurant' => 'boolean',
        'featured' => 'boolean',
        'prix_achat' => 'integer',
        'cout_moyen_pondere' => 'integer',
        'prix_vente' => 'integer',
        'prix_promo' => 'integer',
        'stock' => 'integer',
        'seuil_alerte' => 'integer',
    ];

    /**
     * Met à jour le CMP suite à une entrée de stock.
     * Formule : ((stock_actuel × CMP) + (quantite_entrée × prix_unitaire)) / (stock_actuel + quantite_entrée)
     */
    public function recalculerCmp(int $quantiteEntree, int $prixUnitaire): void
    {
        $nouveauCmp = $this->calculerNouveauCmp($quantiteEntree, $prixUnitaire);
        if ($nouveauCmp === null) return;

        $this->cout_moyen_pondere = $nouveauCmp;
        $this->save();
    }

    /** Calcul pur (sans I/O) — exposé pour les tests unitaires. */
    public function calculerNouveauCmp(int $quantiteEntree, int $prixUnitaire): ?int
    {
        $stockAvant = (int) $this->stock;
        $cmpAvant   = (int) ($this->cout_moyen_pondere ?: $this->prix_achat);
        $nouveauStock = $stockAvant + $quantiteEntree;

        if ($nouveauStock <= 0 || $quantiteEntree <= 0) {
            return null;
        }

        return (int) round(
            (($stockAvant * $cmpAvant) + ($quantiteEntree * $prixUnitaire)) / $nouveauStock
        );
    }

    /**
     * Coût d'achat retenu pour la marge et la valorisation du stock :
     * le CMP s'il existe, sinon le prix d'achat saisi sur la fiche.
     */
    public function getCoutUnitaireAttribute(): int
    {
        return (int) ($this->cout_moyen_pondere ?: $this->prix_achat);
    }

    /**
     * Vrai si le coût est réellement renseigné.
     *
     * Un produit à 0 F de coût n'a pas une marge de 100 % : il n'a pas de
     * coût, et tout calcul qui l'ignore (marge, valeur du stock, coût des
     * marchandises vendues) surestime le résultat. À signaler, pas à masquer.
     */
    public function aUnCoutConnu(): bool
    {
        return $this->cout_unitaire > 0;
    }

    /** Marge unitaire en FCFA (prix vente - CMP, fallback prix achat) */
    public function getMargeUnitaireAttribute(): int
    {
        return max(0, $this->prix_vente - $this->cout_unitaire);
    }

    /** Marge % */
    public function getMargePourcentAttribute(): float
    {
        if ($this->prix_vente <= 0) return 0;
        return round(($this->marge_unitaire / $this->prix_vente) * 100, 1);
    }

    public function categorie()
    {
        return $this->belongsTo(CategorieProduit::class, 'categorie_id');
    }

    public function images()
    {
        return $this->hasMany(ProduitImage::class, 'produit_id')->orderBy('ordre');
    }

    public function imagePrincipale()
    {
        return $this->hasOne(ProduitImage::class, 'produit_id')->where('is_principale', true)->orderBy('ordre');
    }

    /**
     * URL affichable pour un visuel produit.
     *
     * Une fiche peut pointer vers un fichier téléversé (`produits/xxx.jpg`)
     * ou vers une URL distante saisie à la main : dans le second cas on la
     * renvoie telle quelle, sans passer par le disque public.
     */
    public static function urlImage(?string $chemin): ?string
    {
        if (blank($chemin)) {
            return null;
        }

        return preg_match('#^https?://#i', $chemin) === 1
            ? $chemin
            : asset('storage/'.$chemin);
    }

    /** Retourne l'URL de la photo principale (images table prioritaire, fallback sur photo colonne) */
    public function getPhotoUrlAttribute(): ?string
    {
        $img = $this->imagePrincipale;
        if ($img) return self::urlImage($img->chemin);

        return self::urlImage($this->photo);
    }

    /**
     * Un produit peut-il être présenté en boutique ?
     *
     * Une fiche sans visuel s'affiche avec un pictogramme gris : cela décrédibilise
     * la vitrine et n'apporte rien au client. La publication est donc conditionnée
     * à la présence d'une image (colonne historique `photo` ou galerie).
     */
    public function aUneImage(): bool
    {
        if (filled($this->photo)) {
            return true;
        }

        if (array_key_exists('images_count', $this->attributes)) {
            return (int) $this->attributes['images_count'] > 0;
        }

        return $this->images()->exists();
    }

    public function fournisseur()
    {
        return $this->belongsTo(\App\Models\Fournisseur::class, 'fournisseur_id');
    }

    public function mouvements()
    {
        return $this->hasMany(MouvementStock::class, 'produit_id');
    }

    public function scopeActif($query)
    {
        return $query->where('actif', true);
    }

    public function scopeEnAlerte($query)
    {
        return $query->whereColumn('stock', '<=', 'seuil_alerte');
    }

    public function isEnAlerte(): bool
    {
        return $this->stock <= $this->seuil_alerte;
    }

    public function getPrixVenteFormatteAttribute(): string
    {
        return number_format($this->prix_vente, 0, ',', ' ') . ' FCFA';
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
