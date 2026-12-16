<?php

namespace App\Http\Controllers;

use App\Models\CategoriePrestation;
use App\Models\Institut;
use App\Scopes\InstitutScope;
use Illuminate\Support\Collection;

/**
 * Fiche de menu publique d'un restaurant (§3.12 de
 * docs/MODULE-METIER-RESTAURANT.md).
 *
 * Page en lecture seule, ouverte par le QR code de la carte : sections de la
 * carte et plats actifs, dans l'ordre du menu. Aucun compte n'est requis ;
 * réservée aux établissements actifs dont le module restaurant est actif.
 */
class MenuPublicController extends Controller
{
    public function show(string $slug)
    {
        $institut = Institut::where('slug', $slug)
            ->where('actif', true)
            ->firstOrFail();

        abort_unless($institut->aModule('restaurant'), 404);

        $sections = $this->sectionsDeLaCarte($institut);
        $tousLesPlats = $sections->pluck('prestations')->flatten();

        $platEnLigne = $tousLesPlats->contains(fn ($plat) => (bool) $plat->visible_boutique);

        // Le bouton « Commander en ligne » n'apparaît que si l'établissement a
        // l'option boutique en ligne active (payée, non expirée) — l'essai
        // gratuit ouvre la boutique mais n'affiche pas ce bouton sur la carte —
        // et que la boutique est réellement accessible (bouton « Boutique
        // active », plan avec la fonctionnalité, propriétaire effectif).
        $commanderEnLigne = $platEnLigne
            && $institut->hasBoutiqueOption()
            && $institut->boutiqueAccessible();

        // Menu du jour (§3.13) : les plats marqués passent en tête de la fiche
        // et quittent leur section (pas de doublon). L'ordre des sections puis
        // le nom du plat sont conservés. Chaque plat garde le lien vers sa
        // section : la fiche affiche le nom de la catégorie sous le plat.
        $menuDuJour = $sections
            ->flatMap(fn ($section) => $section->prestations
                ->filter(fn ($plat) => (bool) $plat->menu_du_jour)
                ->map(function ($plat) use ($section) {
                    $plat->setRelation('categorie', $section);

                    return $plat;
                }))
            ->values();

        if ($menuDuJour->isNotEmpty()) {
            $sections = $sections
                ->map(function ($section) {
                    $section->setRelation(
                        'prestations',
                        $section->prestations->reject(fn ($plat) => (bool) $plat->menu_du_jour)->values()
                    );

                    return $section;
                })
                ->filter(fn ($section) => $section->prestations->isNotEmpty())
                ->values();
        }

        return view('public.menu', [
            'institut' => $institut,
            'menuDuJour' => $menuDuJour,
            'sections' => $sections,
            'commanderEnLigne' => $commanderEnLigne,
        ]);
    }

    /**
     * Sections de la carte, avec leurs plats actifs uniquement.
     *
     * Même cadrage que l'écran Menu : les sections marquées `restaurant` ;
     * tant qu'aucune section n'est marquée (carte non cadrée), tout le
     * catalogue est publié. Les sections sans plat actif sont masquées.
     *
     * @return Collection<int, CategoriePrestation>
     */
    private function sectionsDeLaCarte(Institut $institut): Collection
    {
        $prestations = function ($q) use ($institut) {
            $q->withoutGlobalScope(InstitutScope::class)
                ->where('prestations.institut_id', $institut->id)
                ->where('prestations.actif', true)
                ->orderBy('prestations.nom');
        };

        $sections = CategoriePrestation::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->where('module_metier', 'restaurant')
            ->with(['prestations' => $prestations])
            ->orderBy('ordre')
            ->orderBy('nom')
            ->get();

        if ($sections->isEmpty()) {
            $sections = CategoriePrestation::withoutGlobalScope(InstitutScope::class)
                ->where('institut_id', $institut->id)
                ->with(['prestations' => $prestations])
                ->orderBy('ordre')
                ->orderBy('nom')
                ->get();
        }

        return $sections
            ->filter(fn ($section) => $section->prestations->isNotEmpty())
            ->values();
    }
}
