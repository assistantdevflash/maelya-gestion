<?php

namespace App\Http\Controllers\Dashboard\Lavage;

use App\Http\Controllers\Controller;
use App\Models\CategoriePrestation;
use App\Models\LavageAbonnement;
use App\Models\LavageVehicule;
use App\Models\Prestation;
use App\Services\LavageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LavageAbonnementController extends Controller
{
    public function __construct(private LavageService $service) {}

    public function index(Request $request)
    {
        $search = trim((string) $request->input('q', ''));
        $statut = $request->input('statut');

        $abonnements = LavageAbonnement::query()
            ->with(['client', 'vehicule', 'prestation'])
            ->when($statut, fn ($q) => $q->where('statut', $statut))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q2) use ($search) {
                    $q2->where('libelle', 'like', "%{$search}%")
                        ->orWhereHas('vehicule', fn ($q3) => $q3->where('plaque', 'like', '%'.$search.'%'))
                        ->orWhereHas('client', fn ($q3) => $q3->recherche($search));
                });
            })
            ->latest('achete_le')
            ->paginate(20)
            ->withQueryString();

        $stats = [
            'actifs' => LavageAbonnement::actif()->count(),
            'solde_total' => (int) LavageAbonnement::actif()
                ->selectRaw('COALESCE(SUM(nb_lavages - lavages_utilises), 0) as total')
                ->first()
                ->total,
            'vendus_mois' => LavageAbonnement::query()
                ->whereBetween('achete_le', [now()->startOfMonth(), now()->endOfMonth()])
                ->count(),
            'ca_mois' => (int) LavageAbonnement::query()
                ->whereBetween('achete_le', [now()->startOfMonth(), now()->endOfMonth()])
                ->sum('prix_total'),
        ];

        $prestations = Prestation::query()
            ->where('actif', true)
            ->whereHas('categorie', fn ($q) => $q->where('nom', $this->nomCategorie()))
            ->orderBy('nom')
            ->get(['id', 'nom', 'prix']);

        return view('dashboard.lavage.abonnements', compact('abonnements', 'stats', 'search', 'statut', 'prestations'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'client_id' => ['nullable', 'uuid'],
            'client_nom' => ['nullable', 'string', 'max:100'],
            'client_telephone' => ['nullable', 'string', 'max:30'],
            'vehicule_id' => ['nullable', 'uuid'],
            'vehicule_plaque' => ['nullable', 'string', 'max:20', 'required_without:vehicule_id'],
            'vehicule_marque' => ['nullable', 'string', 'max:50'],
            'vehicule_modele' => ['nullable', 'string', 'max:50'],
            'vehicule_type' => ['nullable', 'string', 'max:20'],
            'prestation_id' => ['nullable', 'uuid'],
            'libelle' => ['required', 'string', 'max:150'],
            'nb_lavages' => ['required', 'integer', 'min:1', 'max:200'],
            'prix_total' => ['required', 'integer', 'min:0'],
            'mode_paiement' => ['nullable', 'in:cash,mobile_money,carte'],
            'reference_paiement' => ['nullable', 'string', 'max:100'],
            'expire_le' => ['nullable', 'date'],
        ]);

        $institutId = Auth::user()->currentInstitutId();

        if (! empty($data['vehicule_id'])) {
            $existe = LavageVehicule::withoutGlobalScopes()
                ->where('institut_id', $institutId)
                ->where('id', $data['vehicule_id'])
                ->exists();

            if (! $existe) {
                throw ValidationException::withMessages([
                    'vehicule_id' => 'Le véhicule sélectionné est introuvable.',
                ]);
            }
        }

        if (! empty($data['prestation_id'])) {
            $existe = Prestation::withoutGlobalScopes()
                ->where('institut_id', $institutId)
                ->where('id', $data['prestation_id'])
                ->exists();

            if (! $existe) {
                throw ValidationException::withMessages([
                    'prestation_id' => 'La formule sélectionnée est introuvable.',
                ]);
            }
        }

        try {
            $abonnement = $this->service->vendreAbonnement($data, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Carnet « '.$abonnement->libelle.' » créé ('.$abonnement->nb_lavages.' lavages).');
    }

    public function show(LavageAbonnement $abonnement)
    {
        $abonnement->load(['client', 'vehicule', 'prestation', 'utilisations.user', 'utilisations.passage']);

        return view('dashboard.lavage.abonnement-show', compact('abonnement'));
    }

    public function annuler(LavageAbonnement $abonnement)
    {
        if ($abonnement->statut === 'annule') {
            return back()->with('error', 'Ce carnet est déjà annulé.');
        }

        $abonnement->update(['statut' => 'annule']);

        return back()->with('success', 'Carnet annulé.');
    }

    private function nomCategorie(): string
    {
        return (string) config('modules-metier.lavage_auto.categorie_prestation', 'Lavage auto');
    }
}
