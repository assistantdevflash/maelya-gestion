<?php

namespace App\Http\Controllers\Dashboard\Sport;

use App\Http\Controllers\Controller;
use App\Models\SportFormule;
use App\Services\SportService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Catalogue des formules vendues au comptoir. */
class SportFormuleController extends Controller
{
    public function index(Request $request)
    {
        $formules = SportFormule::orderBy('ordre')->orderBy('prix')->get();

        // Tarif unitaire réellement appliqué (le moins cher des actifs).
        $tarifUnitaire = app(SportService::class)->formuleSeanceUnite(
            (string) session('current_institut_id', $request->user()->institut_id)
        );
        $seancesActives = $formules->where('type', 'seance')->where('actif', true)->values();
        // Une seule formule « Séance à l'unité » par établissement : tant qu'il
        // en existe une (même retirée), on n'en propose plus la création.
        $seanceExistante = $formules->firstWhere('type', 'seance');

        return view('dashboard.sport.formules', compact(
            'formules', 'tarifUnitaire', 'seancesActives', 'seanceExistante'
        ));
    }

    public function store(Request $request)
    {
        $data = $this->valider($request);
        $this->refuserSecondeSeance($data['type']);

        SportFormule::create($data + ['institut_id' => session('current_institut_id', $request->user()->institut_id)]);

        return back()->with('success', 'Formule « '.$data['nom'].' » ajoutée.');
    }

    public function update(Request $request, SportFormule $formule)
    {
        $data = $this->valider($request);
        $this->refuserSecondeSeance($data['type'], $formule);

        $formule->update($data);

        return back()->with('success', 'Formule mise à jour.');
    }

    public function basculer(SportFormule $formule)
    {
        $formule->actif = ! $formule->actif;
        $formule->save();

        return back()->with('success', $formule->actif ? 'Formule proposée au comptoir.' : 'Formule retirée du comptoir.');
    }

    public function destroy(SportFormule $formule)
    {
        if ($formule->abonnements()->exists()) {
            return back()->with('error', 'Cette formule a déjà été vendue : désactivez-la au lieu de la supprimer.');
        }

        $formule->delete();

        return back()->with('success', 'Formule supprimée.');
    }

    /**
     * Le tarif unitaire est unique : une « Séance à l'unité » existe déjà ?
     * On renvoie vers sa modification au lieu d'en créer une seconde.
     */
    private function refuserSecondeSeance(string $type, ?SportFormule $formule = null): void
    {
        if ($type !== 'seance') {
            return;
        }

        $existante = SportFormule::where('type', 'seance')
            ->when($formule, fn ($q) => $q->whereKeyNot($formule->getKey()))
            ->first();

        if ($existante) {
            throw ValidationException::withMessages([
                'type' => 'La formule « Séance à l’unité » existe déjà (« '.$existante->nom.' ») : '
                    .'modifiez-la plutôt que d’en créer une autre.',
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function valider(Request $request): array
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:120'],
            'type' => ['required', 'in:seance,mois,trimestre,annee,cours,coaching'],
            'duree_jours' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'nb_seances' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'acces_cours' => ['nullable', 'boolean'],
            'prix' => ['required', 'integer', 'min:0', 'max:100000000'],
            'ordre' => ['nullable', 'integer', 'min:0', 'max:999'],
            'actif' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        return [
            'nom' => $data['nom'],
            'type' => $data['type'],
            'duree_jours' => $data['duree_jours'] ?? null,
            'nb_seances' => $data['nb_seances'] ?? null,
            'acces_cours' => $request->boolean('acces_cours'),
            'prix' => $data['prix'],
            'ordre' => $data['ordre'] ?? 0,
            'actif' => $request->boolean('actif', true),
            'notes' => $data['notes'] ?? null,
        ];
    }
}
