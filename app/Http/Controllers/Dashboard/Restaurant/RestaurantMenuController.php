<?php

namespace App\Http\Controllers\Dashboard\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\CategoriePrestation;
use App\Models\Prestation;
use App\Models\RestaurantCommandeLigne;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Menu du restaurant : les sections de carte (entrées, plats, boissons…) sont
 * des catégories de prestation, les plats sont des prestations.
 *
 * On réutilise ainsi le catalogue existant : la caisse, l'historique et les
 * rapports connaissent déjà ces objets.
 */
class RestaurantMenuController extends Controller
{
    public const SECTIONS_DEFAUT = ['Entrées', 'Plats', 'Grillades', 'Boissons', 'Desserts'];

    public function index()
    {
        $sections = CategoriePrestation::query()
            ->with(['prestations' => fn ($q) => $q->orderBy('nom')])
            ->orderBy('ordre')
            ->orderBy('nom')
            ->get();

        return view('dashboard.restaurant.menu', compact('sections'));
    }

    public function storePlat(Request $request)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'prix' => ['required', 'integer', 'min:0'],
            'categorie_id' => ['required', 'uuid'],
            'duree' => ['nullable', 'integer', 'min:0', 'max:480'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $this->verifierSection($data['categorie_id']);

        Prestation::create([
            'categorie_id' => $data['categorie_id'],
            'nom' => $data['nom'],
            'prix' => max(0, (int) $data['prix']),
            'duree' => $data['duree'] ?? null,
            'description' => $data['description'] ?? null,
            'actif' => true,
        ]);

        $this->purgerCacheCaisse();

        return back()->with('success', 'Plat ajouté au menu.');
    }

    public function updatePlat(Request $request, Prestation $plat)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'prix' => ['required', 'integer', 'min:0'],
            'categorie_id' => ['required', 'uuid'],
            'duree' => ['nullable', 'integer', 'min:0', 'max:480'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $this->verifierSection($data['categorie_id']);

        $plat->update([
            'categorie_id' => $data['categorie_id'],
            'nom' => $data['nom'],
            'prix' => max(0, (int) $data['prix']),
            'duree' => $data['duree'] ?? null,
            'description' => $data['description'] ?? null,
        ]);

        $this->purgerCacheCaisse();

        return back()->with('success', 'Plat mis à jour.');
    }

    public function togglePlat(Prestation $plat)
    {
        $plat->update(['actif' => ! $plat->actif]);
        $this->purgerCacheCaisse();

        return back()->with('success', $plat->actif ? 'Plat activé.' : 'Plat désactivé.');
    }

    public function destroyPlat(Prestation $plat)
    {
        // Un plat déjà commandé doit rester lisible : la ligne de commande
        // conserve son libellé et son prix, mais on préfère la désactivation.
        $utilise = RestaurantCommandeLigne::query()
            ->where('prestation_id', $plat->id)
            ->exists();

        if ($utilise) {
            return back()->with('error', 'Ce plat a déjà été commandé : désactivez-le plutôt que de le supprimer.');
        }

        $plat->delete();
        $this->purgerCacheCaisse();

        return back()->with('success', 'Plat supprimé.');
    }

    public function storeSection(Request $request)
    {
        $institutId = Auth::user()->currentInstitutId();

        $data = $request->validate([
            'nom' => [
                'required', 'string', 'max:50',
                Rule::unique('categories_prestations', 'nom')->where('institut_id', $institutId),
            ],
        ], [
            'nom.unique' => 'Cette section existe déjà.',
        ]);

        CategoriePrestation::create([
            'nom' => $data['nom'],
            'ordre' => (int) CategoriePrestation::query()->max('ordre') + 1,
        ]);

        return back()->with('success', 'Section ajoutée.');
    }

    public function updateSection(Request $request, CategoriePrestation $section)
    {
        $institutId = Auth::user()->currentInstitutId();

        $data = $request->validate([
            'nom' => [
                'required', 'string', 'max:50',
                Rule::unique('categories_prestations', 'nom')
                    ->where('institut_id', $institutId)
                    ->ignore($section->id),
            ],
        ], [
            'nom.unique' => 'Cette section existe déjà.',
        ]);

        $section->update(['nom' => $data['nom']]);

        return back()->with('success', 'Section renommée.');
    }

    public function destroySection(CategoriePrestation $section)
    {
        if ($section->prestations()->exists()) {
            return back()->with('error', 'Cette section contient des plats : déplacez-les ou supprimez-les d\'abord.');
        }

        $section->delete();

        return back()->with('success', 'Section supprimée.');
    }

    /** Crée les sections standard d'un menu, sans doublon. */
    public function sectionsParDefaut()
    {
        $existantes = CategoriePrestation::query()->pluck('nom')->map(fn ($n) => Str::lower($n))->all();
        $creees = 0;

        foreach (self::SECTIONS_DEFAUT as $index => $nom) {
            if (in_array(Str::lower($nom), $existantes, true)) {
                continue;
            }

            CategoriePrestation::create(['nom' => $nom, 'ordre' => $index + 1]);
            $creees++;
        }

        return back()->with(
            'success',
            $creees > 0 ? $creees.' section(s) créée(s).' : 'Les sections standard existent déjà.'
        );
    }

    /** Une section doit appartenir à l'établissement courant. */
    private function verifierSection(string $categorieId): void
    {
        $existe = CategoriePrestation::query()->where('id', $categorieId)->exists();

        if (! $existe) {
            abort(404);
        }
    }

    private function purgerCacheCaisse(): void
    {
        $institutId = Auth::user()->currentInstitutId();

        if ($institutId) {
            Cache::forget('caisse_catalog_'.$institutId);
        }
    }
}
