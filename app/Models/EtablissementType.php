<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Type d'établissement géré depuis l'espace super admin.
 *
 * Cette liste pilote plusieurs écrans (inscription, filtres) **et** le
 * référencement : chaque type actif obtient sa page publique
 * « Logiciel de gestion pour … ». Ajouter, renommer ou désactiver un type
 * depuis l'administration se répercute donc immédiatement sur le site.
 */
class EtablissementType extends Model
{
    /**
     * Codes fourre-tout : utiles à l'inscription, inutiles au référencement
     * (« logiciel de gestion pour autre » n'est recherché par personne).
     */
    public const CODES_GENERIQUES = ['autre', 'autre_activite', 'other', 'divers'];

    protected $fillable = [
        'code',
        'libelle',
        'module_metier',
        'actif',
        'position',
    ];

    protected $casts = [
        'actif' => 'boolean',
        'position' => 'integer',
    ];

    /**
     * Toute modification d'un type invalide la correspondance type → module
     * mise en cache par Institut::moduleMetier().
     */
    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('etablissement_type_modules'));
        static::deleted(fn () => Cache::forget('etablissement_type_modules'));
    }

    /**
     * Module réellement utilisable pour ce type.
     *
     * Renvoie null si aucun module n'est associé, si le module n'existe plus
     * dans la configuration ou s'il a été désactivé.
     */
    public function moduleMetierValide(): ?string
    {
        $module = $this->module_metier;

        if (! $module) {
            return null;
        }

        $config = config('modules-metier.' . $module);

        return is_array($config) && ($config['actif'] ?? false) ? $module : null;
    }

    /**
     * Libellé du module associé, pour l'administration.
     */
    public function getLibelleModuleAttribute(): ?string
    {
        $module = $this->moduleMetierValide();

        return $module ? (config('modules-metier.' . $module . '.libelle') ?? $module) : null;
    }

    /**
     * Modules proposés dans le formulaire d'administration.
     *
     * @return array<int, array{code:string, libelle:string}>
     */
    public static function modulesDisponibles(): array
    {
        return collect(config('modules-metier', []))
            ->filter(fn ($module) => is_array($module) && ($module['actif'] ?? false))
            ->map(fn ($module, $code) => [
                'code'    => $code,
                'libelle' => $module['libelle'] ?? $code,
            ])
            ->values()
            ->all();
    }

    /**
     * Identifiant lisible utilisé dans les URL de référencement.
     *
     * Le code en base utilise des soulignés (`salon_coiffure`) ; les URL
     * préfèrent les tirets (`salon-coiffure`).
     */
    public function getSlugAttribute(): string
    {
        return str_replace('_', '-', (string) $this->code);
    }

    /**
     * Contenu éditorial de la page publique du type.
     *
     * Le code saisi dans l'administration peut varier pour un même métier
     * (`salle_de_sport`, `fitness`…). `config/secteurs.php` contient donc une
     * table d'équivalences qui ramène vers l'entrée canonique ; à défaut, le
     * contenu générique prend le relais.
     */
    public function contenuEditorial(): array
    {
        return $this->contenuDedie() ?? config('secteurs._defaut') ?? [];
    }

    /**
     * Vrai si un texte a réellement été rédigé pour ce code.
     *
     * Un code mal orthographié dans l'administration passe inaperçu : la page
     * existe, mais affiche le texte générique. Cette méthode permet de le
     * signaler dans la liste d'administration.
     */
    public function aUnContenuDedie(): bool
    {
        return $this->contenuDedie() !== null;
    }

    /**
     * Contenu rédigé pour ce code, ou null s'il n'en existe pas.
     */
    private function contenuDedie(): ?array
    {
        $canonique = config('secteurs._equivalences.' . $this->code, $this->code);
        $contenu = config('secteurs.' . $canonique);

        return is_array($contenu) ? $contenu : null;
    }

    /**
     * Pictogramme affiché sur la carte du secteur.
     */
    public function getEmojiAttribute(): string
    {
        return $this->contenuEditorial()['emoji'] ?? '🏢';
    }

    /**
     * Scope : types actifs uniquement
     */
    public function scopeActifs($query)
    {
        return $query->where('actif', true);
    }

    /**
     * Scope : tri par position
     */
    public function scopeOrdered($query)
    {
        return $query->orderBy('position')->orderBy('libelle');
    }

    /**
     * Scope : types destinés au référencement.
     *
     * On écarte les codes génériques et on exige un code non vide : sans code,
     * il n'y a pas d'URL stable.
     */
    public function scopePourSeo($query)
    {
        return $query->actifs()
            ->whereNotNull('code')
            ->where('code', '!=', '')
            ->whereNotIn('code', self::CODES_GENERIQUES)
            ->ordered();
    }

    /**
     * Types publiés sur le site public.
     *
     * Volontairement sans cache : la liste pèse quelques dizaines de lignes,
     * et un cache rendrait une modification faite depuis l'administration
     * invisible pendant des heures.
     */
    public static function pourSeo(): Collection
    {
        return static::query()->pourSeo()->get();
    }

    /**
     * Retrouve un type publié à partir du segment d'URL.
     */
    public static function trouverParSlug(?string $slug): ?self
    {
        if ($slug === null || $slug === '') {
            return null;
        }

        return static::pourSeo()->first(fn (self $type) => $type->slug === $slug);
    }

    /**
     * Libellé lisible d'un code de type.
     *
     * Repli sur une version humanisée pour les codes historiques qui n'existent
     * plus dans la table (ex. « onglerie » → « Onglerie »).
     */
    public static function libellePour(?string $code): string
    {
        if ($code === null || $code === '') {
            return '—';
        }

        $libelle = static::where('code', $code)->value('libelle');

        return $libelle ?? ucfirst(str_replace('_', ' ', $code));
    }
}
