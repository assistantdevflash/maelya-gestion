<?php

namespace App\Http\Controllers\Dashboard\Pressing;

use App\Http\Controllers\Controller;
use App\Models\CategoriePrestation;
use App\Models\PressingCategorieTarif;
use App\Models\PressingTarifPrix;
use App\Models\Prestation;
use App\Support\FragmentPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PressingTarifController extends Controller
{
    public function index()
    {
        return view('dashboard.pressing.tarifs', self::donnees());
    }

    /**
     * Variables de l'écran Tarifs (page et fragment AJAX).
     *
     * @return array<string, mixed>
     */
    public static function donnees(): array
    {
        $categorie = self::categorie();

        $prestations = $categorie
            ? $categorie->prestations()->with('pressingPrix')->orderBy('nom')->get()
            : collect();

        $categoriesTarif = PressingCategorieTarif::query()
            ->ordonne()
            ->get(['id', 'nom', 'code', 'prix', 'actif']);

        $grille = [];

        foreach ($prestations as $prestation) {
            foreach ($prestation->pressingPrix as $ligne) {
                $grille[$prestation->id][$ligne->categorie_tarif_id] = (int) $ligne->prix;
            }
        }

        return compact('categorie', 'prestations', 'categoriesTarif', 'grille');
    }

    /** Fragment de l'écran Tarifs (AJAX) ou redirection + flash. */
    public static function fragment(Request $request, string $message, ?string $prestationId = null, string $etat = 'modifiee'): \Symfony\Component\HttpFoundation\Response
    {
        if (! $request->expectsJson()) {
            return back()->with('success', $message);
        }

        return response()->json(FragmentPage::charge(
            'dashboard.pressing._tarifs',
            self::donnees(),
            $message,
            $prestationId ? FragmentPage::cible('tarif', $prestationId, $etat) : null
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'prix' => ['required', 'integer', 'min:0'],
            'duree' => ['nullable', 'integer', 'min:0', 'max:480'],
            'description' => ['nullable', 'string', 'max:500'],
            'prix_categories' => ['nullable', 'array'],
            'prix_categories.*' => ['nullable', 'integer', 'min:0'],
        ]);

        $categorie = $this->creerCategorie();

        $prestation = Prestation::create([
            'categorie_id' => $categorie->id,
            'nom' => $data['nom'],
            'prix' => $data['prix'],
            'duree' => $data['duree'] ?? null,
            'description' => $data['description'] ?? null,
            'actif' => true,
        ]);

        $this->enregistrerGrille($prestation, $request);
        $this->purgerCacheCaisse();

        return self::fragment($request, 'Tarif ajouté.', $prestation->id, 'nouvelle');
    }

    public function update(Request $request, Prestation $prestation)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'prix' => ['required', 'integer', 'min:0'],
            'duree' => ['nullable', 'integer', 'min:0', 'max:480'],
            'description' => ['nullable', 'string', 'max:500'],
            'prix_categories' => ['nullable', 'array'],
            'prix_categories.*' => ['nullable', 'integer', 'min:0'],
        ]);

        $prestation->update([
            'nom' => $data['nom'],
            'prix' => $data['prix'],
            'duree' => $data['duree'] ?? null,
            'description' => $data['description'] ?? null,
        ]);

        $this->enregistrerGrille($prestation, $request);
        $this->purgerCacheCaisse();

        return self::fragment($request, 'Tarif mis à jour.', $prestation->id);
    }

    public function toggle(Request $request, Prestation $prestation)
    {
        $prestation->update(['actif' => ! $prestation->actif]);
        $this->purgerCacheCaisse();

        return self::fragment($request, $prestation->actif ? 'Tarif activé.' : 'Tarif désactivé.', $prestation->id);
    }

    public function destroy(Request $request, Prestation $prestation)
    {
        $id = $prestation->id;
        $prestation->delete();
        $this->purgerCacheCaisse();

        return self::fragment($request, 'Tarif supprimé.', $id);
    }

    private static function categorie(): ?CategoriePrestation
    {
        return CategoriePrestation::query()
            ->where('nom', self::nomCategorie())
            ->first();
    }

    private function creerCategorie(): CategoriePrestation
    {
        return CategoriePrestation::firstOrCreate(
            ['nom' => self::nomCategorie()],
            ['ordre' => 0]
        );
    }

    private static function nomCategorie(): string
    {
        return (string) config('modules-metier.pressing.categorie_prestation', 'Pressing');
    }

    /**
     * Grille de prix par catégorie de prestation. Un champ vidé supprime la
     * ligne : le tarif retombe sur son prix de base.
     */
    private function enregistrerGrille(Prestation $prestation, Request $request): void
    {
        $prix = (array) $request->input('prix_categories', []);

        if ($prix === []) {
            return;
        }

        $categories = PressingCategorieTarif::query()->pluck('id')->all();

        foreach ($prix as $categorieId => $montant) {
            if (! in_array($categorieId, $categories, true)) {
                continue;
            }

            if ($montant === null || $montant === '') {
                PressingTarifPrix::query()
                    ->where('prestation_id', $prestation->id)
                    ->where('categorie_tarif_id', $categorieId)
                    ->delete();

                continue;
            }

            PressingTarifPrix::updateOrCreate(
                ['prestation_id' => $prestation->id, 'categorie_tarif_id' => $categorieId],
                ['prix' => max(0, (int) $montant)]
            );
        }
    }

    private function purgerCacheCaisse(): void
    {
        $institutId = auth()->user()->currentInstitutId();

        if ($institutId) {
            Cache::forget('caisse_catalog_'.$institutId);
        }
    }
}
