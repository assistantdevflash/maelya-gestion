<?php

namespace App\Http\Controllers\Dashboard\Sport;

use App\Http\Controllers\Controller;
use App\Models\SportCours;
use App\Models\SportCoursInscription;
use App\Models\SportMembre;
use App\Services\SportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Membres de la salle : liste, création rapide, fiche et recherche AJAX. */
class SportMembreController extends Controller
{
    public function index(Request $request)
    {
        $recherche = trim((string) $request->input('q'));
        $statut = $request->input('statut');

        $membres = SportMembre::query()
            ->with(['client'])
            ->when($recherche !== '', function ($q) use ($recherche) {
                $q->where(function ($sous) use ($recherche) {
                    $sous->where('numero', 'like', "%{$recherche}%")
                        ->orWhereHas('client', function ($client) use ($recherche) {
                            $client->where('nom', 'like', "%{$recherche}%")
                                ->orWhere('prenom', 'like', "%{$recherche}%")
                                ->orWhere('telephone', 'like', "%{$recherche}%");
                        });
                });
            })
            ->when($statut === 'actifs', fn ($q) => $q->where('actif', true))
            ->when($statut === 'inactifs', fn ($q) => $q->where('actif', false))
            ->latest('date_inscription')
            ->paginate(20)
            ->withQueryString();

        return view('dashboard.sport.membres.index', compact('membres', 'recherche', 'statut'));
    }

    public function store(Request $request, SportService $service)
    {
        $data = $request->validate([
            'prenom' => ['required', 'string', 'max:80'],
            'nom' => ['nullable', 'string', 'max:80'],
            'telephone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
            'objectif' => ['nullable', 'string', 'max:30'],
            'niveau' => ['nullable', 'string', 'max:20'],
            'date_inscription' => ['nullable', 'date'],
            'contact_urgence_nom' => ['nullable', 'string', 'max:120'],
            'contact_urgence_telephone' => ['nullable', 'string', 'max:30'],
            'certificat_medical_le' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'telephone.required' => 'Le téléphone est obligatoire : il sert à retrouver le membre.',
        ]);

        try {
            $membre = $service->creerMembre($data, $request->user());
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('dashboard.sport.membres.show', $membre)
            ->with('success', 'Membre '.$membre->numero.' enregistré.');
    }

    public function show(SportMembre $membre)
    {
        $membre->load(['client']);

        $abonnements = $membre->abonnements()->with(['formule', 'credit'])->get();
        $passages = $membre->passages()->with('abonnement')->limit(30)->get();
        $inscriptions = SportCoursInscription::where('membre_id', $membre->id)
            ->with('cours')
            ->orderByDesc('date_seance')
            ->limit(15)
            ->get();

        $totalPaye = (int) $passages->sum('montant_paye') + (int) $abonnements->sum('montant_paye');

        // Créneaux proposés à l'inscription rapide (prochaine occurrence de chacun).
        $coursDisponibles = SportCours::actifs()
            ->orderBy('jour_semaine')
            ->orderBy('heure_debut')
            ->get()
            ->map(fn (SportCours $cours) => [
                'cours' => $cours,
                'prochaine' => $cours->prochaineDate(),
            ]);

        return view('dashboard.sport.membres.show', compact(
            'membre', 'abonnements', 'passages', 'inscriptions', 'totalPaye', 'coursDisponibles'
        ));
    }

    public function update(Request $request, SportMembre $membre)
    {
        $data = $request->validate([
            'objectif' => ['nullable', 'string', 'max:30'],
            'niveau' => ['nullable', 'string', 'max:20'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'contact_urgence_nom' => ['nullable', 'string', 'max:120'],
            'contact_urgence_telephone' => ['nullable', 'string', 'max:30'],
            'certificat_medical_le' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'actif' => ['nullable', 'boolean'],
        ]);

        $membre->update([
            'objectif' => $data['objectif'] ?? null,
            'niveau' => $data['niveau'] ?? null,
            'contact_urgence_nom' => $data['contact_urgence_nom'] ?? null,
            'contact_urgence_telephone' => $data['contact_urgence_telephone'] ?? null,
            'certificat_medical_le' => $data['certificat_medical_le'] ?? null,
            'notes' => $data['notes'] ?? null,
            'actif' => $request->boolean('actif', true),
        ]);

        if (! empty($data['telephone']) && $membre->client) {
            $membre->client->update(['telephone' => $data['telephone']]);
        }

        return back()->with('success', 'Fiche membre mise à jour.');
    }

    /** Bascule actif / archivé. */
    public function basculer(SportMembre $membre)
    {
        $membre->actif = ! $membre->actif;
        $membre->save();

        return back()->with('success', $membre->actif ? 'Membre réactivé.' : 'Membre archivé.');
    }

    /**
     * Création éclair depuis l'écran de souscription : le membre créé est
     * renvoyé en JSON pour être sélectionné immédiatement.
     */
    public function creerRapide(Request $request, SportService $service)
    {
        $data = $request->validate([
            'prenom' => ['required', 'string', 'max:80'],
            'nom' => ['nullable', 'string', 'max:80'],
            'telephone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
            'objectif' => ['nullable', 'string', 'max:30'],
            'niveau' => ['nullable', 'string', 'max:20'],
        ], [
            'prenom.required' => 'Le prénom est obligatoire.',
            'telephone.required' => 'Le téléphone est obligatoire : il sert à retrouver le membre.',
        ]);

        try {
            $membre = $service->creerMembre($data, $request->user());
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withInput()->with('error', $e->getMessage());
        }

        return response()->json([
            'id' => $membre->id,
            'numero' => $membre->numero,
            'nom' => $membre->nom_complet,
            'telephone' => $membre->client?->telephone,
            'abonnement' => null,
        ], 201);
    }

    /** Recherche utilisée par le pointage (accueil) et l'inscription aux cours. */
    public function recherche(Request $request)
    {
        $q = trim((string) $request->input('q'));

        // Contexte « cours » : on écarte les membres déjà inscrits à cette
        // séance pour ne pas les proposer une seconde fois.
        $data = $request->validate([
            'cours_id' => ['nullable', 'uuid'],
            'date_seance' => ['nullable', 'date'],
        ]);

        $coursId = $data['cours_id'] ?? null;
        $dateSeance = isset($data['date_seance'])
            ? Carbon::parse($data['date_seance'])->toDateString()
            : null;

        $membres = SportMembre::query()
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sous) use ($q) {
                    $sous->where('numero', 'like', "%{$q}%")
                        ->orWhereHas('client', function ($client) use ($q) {
                            $client->where('nom', 'like', "%{$q}%")
                                ->orWhere('prenom', 'like', "%{$q}%")
                                ->orWhere('telephone', 'like', "%{$q}%");
                        });
                });
            })
            ->when($coursId && $dateSeance, function ($query) use ($coursId, $dateSeance) {
                $query->whereDoesntHave('inscriptions', function ($inscription) use ($coursId, $dateSeance) {
                    $inscription->where('cours_id', $coursId)
                        ->whereDate('date_seance', $dateSeance)
                        ->where('statut', '!=', 'annule');
                });
            })
            ->where('actif', true)
            ->with('client')
            ->orderBy('numero')
            ->limit(12)
            ->get();

        return response()->json($membres->map(function (SportMembre $m) {
            $valides = $m->abonnementsValides();
            $abo = $valides->first();

            return [
                'id' => $m->id,
                'numero' => $m->numero,
                'nom' => $m->nom_complet,
                'telephone' => $m->client?->telephone,
                'abonnement' => $abo?->libelle,
                'seances_restantes' => $abo?->seancesRestantes(),
                'abonnements' => $valides->pluck('libelle')->values()->all(),
            ];
        }));
    }
}
