<?php

namespace App\Http\Controllers\Dashboard\Pressing;

use App\Http\Controllers\Controller;
use App\Models\PressingCategorieTarif;
use App\Models\PressingTarifPrix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Catégories de prestation du pressing (lavage, séchage, repassage, détachage…).
 * Elles portent la variation de prix des tarifs et alimentent les cases à
 * cocher du dépôt.
 */
class PressingCategorieTarifController extends Controller
{
    public function store(Request $request)
    {
        $institutId = Auth::user()->currentInstitutId();

        $data = $request->validate([
            'nom' => [
                'required', 'string', 'max:50',
                Rule::unique('pressing_categories_tarif', 'nom')
                    ->where('institut_id', $institutId)
                    ->whereNull('deleted_at'),
            ],
            'prix' => ['nullable', 'integer', 'min:0'],
        ], [
            'nom.unique' => 'Cette catégorie existe déjà.',
        ]);

        $code = Str::slug($data['nom'], '_');
        $codePris = PressingCategorieTarif::query()->where('code', $code)->whereNull('deleted_at')->exists();

        if ($codePris) {
            $code .= '_'.substr((string) Str::uuid(), 0, 4);
        }

        PressingCategorieTarif::create([
            'nom' => $data['nom'],
            'code' => $code,
            'prix' => max(0, (int) ($data['prix'] ?? 0)),
            'position' => (int) PressingCategorieTarif::query()->max('position') + 1,
            'actif' => true,
        ]);

        return back()->with('success', 'Catégorie de prestation ajoutée.');
    }

    public function update(Request $request, PressingCategorieTarif $categorieTarif)
    {
        $institutId = Auth::user()->currentInstitutId();

        $data = $request->validate([
            'nom' => [
                'required', 'string', 'max:50',
                Rule::unique('pressing_categories_tarif', 'nom')
                    ->where('institut_id', $institutId)
                    ->whereNull('deleted_at')
                    ->ignore($categorieTarif->id),
            ],
            'prix' => ['nullable', 'integer', 'min:0'],
        ], [
            'nom.unique' => 'Cette catégorie existe déjà.',
        ]);

        // Le code reste stable : il est stocké dans les options des dépôts.
        $categorieTarif->update([
            'nom' => $data['nom'],
            'prix' => max(0, (int) ($data['prix'] ?? 0)),
        ]);

        return back()->with('success', 'Catégorie mise à jour.');
    }

    public function toggle(PressingCategorieTarif $categorieTarif)
    {
        if ($categorieTarif->actif) {
            $autres = PressingCategorieTarif::query()
                ->where('id', '!=', $categorieTarif->id)
                ->actif()
                ->count();

            if ($autres === 0) {
                return back()->with('error', 'Gardez au moins une catégorie active.');
            }
        }

        $categorieTarif->update(['actif' => ! $categorieTarif->actif]);

        return back()->with('success', $categorieTarif->actif ? 'Catégorie activée.' : 'Catégorie désactivée.');
    }

    public function destroy(PressingCategorieTarif $categorieTarif)
    {
        $prix = PressingTarifPrix::query()
            ->where('categorie_tarif_id', $categorieTarif->id)
            ->count();

        if ($prix > 0) {
            return back()->with('error', 'Des tarifs ont un prix pour cette catégorie : retirez ces prix avant de la supprimer.');
        }

        $categorieTarif->delete();

        return back()->with('success', 'Catégorie supprimée.');
    }

    public function creerParDefaut()
    {
        $existants = PressingCategorieTarif::query()->pluck('code')->all();
        $creees = 0;

        foreach (PressingCategorieTarif::DEFAUT as $categorie) {
            if (in_array($categorie['code'], $existants, true)) {
                continue;
            }

            PressingCategorieTarif::create([
                'nom' => $categorie['nom'],
                'code' => $categorie['code'],
                'prix' => $categorie['prix'] ?? 0,
                'position' => $categorie['position'],
                'actif' => true,
            ]);

            $creees++;
        }

        return back()->with(
            'success',
            $creees > 0 ? $creees.' catégorie(s) créée(s).' : 'Les catégories standard existent déjà.'
        );
    }
}
