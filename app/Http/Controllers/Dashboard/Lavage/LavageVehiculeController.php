<?php

namespace App\Http\Controllers\Dashboard\Lavage;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\LavageAbonnement;
use App\Models\LavageCategorieVehicule;
use App\Models\LavagePassage;
use App\Models\LavageVehicule;
use App\Support\FragmentPage;
use App\Support\PlaqueCiv;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Fiches véhicules de la laverie.
 *
 * La fiche naît de la plaque saisie au comptoir ; cet écran permet ensuite de
 * la corriger (plaque, catégorie, description, client), de l'archiver ou de la
 * supprimer tant qu'aucun lavage n'y est rattaché.
 */
class LavageVehiculeController extends Controller
{
    public function index(Request $request)
    {
        return view('dashboard.lavage.vehicules', self::donnees($request));
    }

    /**
     * Variables de la page Véhicules (page et fragment AJAX).
     *
     * @return array<string, mixed>
     */
    public static function donnees(Request $request): array
    {
        $search = trim((string) $request->input('q', ''));
        $statut = $request->input('statut');
        $institutId = Auth::user()->currentInstitutId();

        $vehicules = LavageVehicule::query()
            ->with(['client:id,prenom,nom,type_client,raison_sociale', 'categorieVehicule:id,nom'])
            ->withCount('passages')
            ->withCount('abonnements')
            ->withMax('passages as dernier_passage_le', 'date_passage')
            ->when($statut === 'inactif', fn ($q) => $q->where('actif', false))
            ->when($statut === 'actif', fn ($q) => $q->where('actif', true))
            ->when($search !== '', fn ($q) => $q->recherche($search))
            ->orderByDesc('actif')
            ->orderBy('plaque')
            ->paginate(25)
            ->withQueryString();

        $stats = [
            'total' => LavageVehicule::count(),
            'actifs' => LavageVehicule::where('actif', true)->count(),
            'avec_carnet' => LavageVehicule::whereHas('abonnements', fn ($q) => $q->where('statut', 'actif'))->count(),
            'sans_client' => LavageVehicule::whereNull('client_id')->count(),
        ];

        $categories = LavageCategorieVehicule::query()
            ->ordonne()
            ->get(['id', 'nom', 'actif']);

        // Libellé du client déjà choisi (retour après erreur de validation) :
        // la sélection se fait par autocomplétion, comme au comptoir.
        $clientInitialNom = null;

        if ($clientInitial = old('client_id')) {
            $clientInitialNom = Client::query()->find($clientInitial)?->nom_complet;
        }

        return compact(
            'vehicules', 'stats', 'search', 'statut', 'categories', 'clientInitialNom', 'institutId'
        );
    }

    /** Fragment de la page Véhicules (AJAX) ou redirection + flash. */
    private function repondre(Request $request, string $message, ?string $vehiculeId = null, string $etat = 'modifiee'): \Symfony\Component\HttpFoundation\Response
    {
        if (! $request->expectsJson()) {
            return back()->with('success', $message);
        }

        return response()->json(FragmentPage::charge(
            'dashboard.lavage._vehicules',
            self::donnees($request),
            $message,
            $vehiculeId ? FragmentPage::cible('vehicule', $vehiculeId, $etat) : null
        ));
    }

    /** Refus métier : 422 en JSON (message dans le bandeau), redirection sinon. */
    private function refuser(Request $request, string $message): \Symfony\Component\HttpFoundation\Response
    {
        return $request->expectsJson()
            ? FragmentPage::refus($message)
            : back()->with('error', $message);
    }

    public function store(Request $request)
    {
        $institutId = Auth::user()->currentInstitutId();
        $data = $this->valider($request, null, $institutId);

        $vehicule = LavageVehicule::create([
            'institut_id' => $institutId,
            'plaque' => $data['plaque'],
            'categorie_vehicule_id' => $data['categorie_vehicule_id'] ?? null,
            'marque' => $data['marque'] ?? null,
            'modele' => $data['modele'] ?? null,
            'couleur' => $data['couleur'] ?? null,
            'client_id' => $data['client_id'] ?? null,
            'notes' => $data['notes'] ?? null,
            'actif' => true,
        ]);

        return $this->repondre($request, 'Fiche du véhicule '.$vehicule->plaque_formatee.' créée.', $vehicule->id, 'nouvelle');
    }

    public function update(Request $request, LavageVehicule $vehicule)
    {
        $institutId = Auth::user()->currentInstitutId();
        $data = $this->valider($request, $vehicule, $institutId);

        $vehicule->fill([
            'plaque' => $data['plaque'],
            'categorie_vehicule_id' => $data['categorie_vehicule_id'] ?? null,
            'marque' => $data['marque'] ?? null,
            'modele' => $data['modele'] ?? null,
            'couleur' => $data['couleur'] ?? null,
            'client_id' => $data['client_id'] ?? null,
            'notes' => $data['notes'] ?? null,
        ])->save();

        return $this->repondre($request, 'Fiche du véhicule '.$vehicule->plaque_formatee.' mise à jour.', $vehicule->id);
    }

    /**
     * Validation commune à la création et à la correction : plaque normalisée
     * et unique dans l'établissement, catégorie et client appartenant à
     * l'établissement.
     */
    private function valider(Request $request, ?LavageVehicule $vehicule, string $institutId): array
    {
        $data = $request->validate([
            'plaque' => ['required', 'string', 'max:20'],
            'categorie_vehicule_id' => ['nullable', 'uuid'],
            'marque' => ['nullable', 'string', 'max:50'],
            'modele' => ['nullable', 'string', 'max:50'],
            'couleur' => ['nullable', 'string', 'max:30'],
            'client_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $data['plaque'] = PlaqueCiv::normaliser($data['plaque']);

        if ($data['plaque'] === '') {
            throw ValidationException::withMessages([
                'plaque' => 'La plaque est obligatoire.',
            ]);
        }

        $dejaPrise = LavageVehicule::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->where('plaque', $data['plaque'])
            ->when($vehicule, fn ($q) => $q->where('id', '!=', $vehicule->id))
            ->exists();

        if ($dejaPrise) {
            throw ValidationException::withMessages([
                'plaque' => 'Un véhicule avec cette plaque existe déjà.',
            ]);
        }

        if (! empty($data['categorie_vehicule_id'])) {
            $categorieValide = LavageCategorieVehicule::query()
                ->where('id', $data['categorie_vehicule_id'])
                ->exists();

            if (! $categorieValide) {
                throw ValidationException::withMessages([
                    'categorie_vehicule_id' => 'La catégorie de véhicule est introuvable.',
                ]);
            }
        }

        if (! empty($data['client_id'])) {
            $clientValide = Client::query()
                ->where('id', $data['client_id'])
                ->exists();

            if (! $clientValide) {
                throw ValidationException::withMessages([
                    'client_id' => 'Le client sélectionné est introuvable.',
                ]);
            }
        }

        return $data;
    }

    public function toggle(Request $request, LavageVehicule $vehicule)
    {
        $vehicule->update(['actif' => ! $vehicule->actif]);

        return $this->repondre(
            $request,
            $vehicule->actif
                ? 'Véhicule réactivé : il est de nouveau proposé au comptoir.'
                : 'Véhicule archivé : il n\'est plus proposé au comptoir, son historique reste consultable.',
            $vehicule->id
        );
    }

    /**
     * Suppression réservée aux fiches jamais utilisées. Dès qu'un lavage ou un
     * carnet existe, il faut archiver pour conserver l'historique.
     */
    public function destroy(Request $request, LavageVehicule $vehicule)
    {
        $passages = LavagePassage::withoutGlobalScopes()
            ->where('vehicule_id', $vehicule->id)
            ->count();

        if ($passages > 0) {
            return $this->refuser($request, 'Ce véhicule est rattaché à '.$passages.' lavage(s) : archivez-le plutôt que de le supprimer.');
        }

        $carnets = LavageAbonnement::withoutGlobalScopes()
            ->where('vehicule_id', $vehicule->id)
            ->count();

        if ($carnets > 0) {
            return $this->refuser($request, 'Ce véhicule porte '.$carnets.' carnet(s) : archivez-le plutôt que de le supprimer.');
        }

        $plaque = $vehicule->plaque_formatee;
        $id = $vehicule->id;
        $vehicule->delete();

        return $this->repondre($request, 'Fiche du véhicule '.$plaque.' supprimée.', $id);
    }
}
