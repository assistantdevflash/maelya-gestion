<?php

namespace App\Http\Controllers\Dashboard\Sport;

use App\Http\Controllers\Controller;
use App\Models\SportCours;
use App\Models\SportCoursInscription;
use App\Models\SportFormule;
use App\Models\SportMembre;
use App\Models\User;
use App\Services\SportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Planning des cours collectifs : créneaux, réservations et présences. */
class SportCoursController extends Controller
{
    public function index(Request $request)
    {
        $cours = SportCours::with('coach')->orderBy('jour_semaine')->orderBy('heure_debut')->get();

        // Journée observée : par défaut aujourd'hui (les inscriptions d'une
        // séance datée se saisissent au comptoir).
        $date = $request->filled('date')
            ? Carbon::parse($request->input('date'))->startOfDay()
            : now()->startOfDay();

        $inscriptions = SportCoursInscription::query()
            ->whereDate('date_seance', $date->toDateString())
            ->with(['membre.client', 'cours', 'passage'])
            ->get()
            ->groupBy('cours_id');

        $coursDuJour = $cours->filter(fn (SportCours $c) => (int) $c->jour_semaine === (int) $date->isoWeekday())->values();

        $coachs = $this->coachs($request);
        $membres = SportMembre::actifs()->with('client')->orderBy('numero')->get();
        $institutId = (string) session('current_institut_id', $request->user()->institut_id);
        $service = app(SportService::class);
        $formuleSeance = $service->formuleSeanceUnite($institutId);
        $prixSeance = (int) $formuleSeance?->prix;
        // Une formule existe mais a été retirée : il faut la réactiver, pas en créer une autre.
        $seanceRetiree = ! $formuleSeance && SportFormule::where('type', 'seance')->exists();

        return view('dashboard.sport.cours.index', compact(
            'cours', 'coursDuJour', 'inscriptions', 'date', 'coachs', 'membres', 'prixSeance', 'seanceRetiree'
        ));
    }

    public function store(Request $request)
    {
        $data = $this->valider($request);

        SportCours::create($data + ['institut_id' => session('current_institut_id', $request->user()->institut_id)]);

        return back()->with('success', 'Cours « '.$data['nom'].' » ajouté au planning.');
    }

    public function update(Request $request, SportCours $cours)
    {
        $cours->update($this->valider($request, $cours->actif));

        return back()->with('success', 'Cours mis à jour.');
    }

    public function basculer(SportCours $cours)
    {
        $cours->actif = ! $cours->actif;
        $cours->save();

        return back()->with('success', $cours->actif ? 'Cours remis au planning.' : 'Cours retiré du planning.');
    }

    public function destroy(SportCours $cours)
    {
        $cours->delete();

        return back()->with('success', 'Cours supprimé.');
    }

    public function inscrire(Request $request, SportCours $cours, SportService $service)
    {
        $data = $request->validate([
            'membre_id' => ['required', 'uuid'],
            'date_seance' => ['required', 'date'],
        ]);

        $membre = SportMembre::findOrFail($data['membre_id']);

        try {
            $service->inscrire($cours, $membre, $data['date_seance'], $request->user(), $request->boolean('forcer'));
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $membre->numero.' inscrit au cours '.$cours->nom.'.');
    }

    /** Inscription en un clic à la prochaine séance (fiche membre, pointage). */
    public function inscrireRapide(Request $request, SportService $service)
    {
        $data = $request->validate([
            'membre_id' => ['required', 'uuid'],
            'cours_id' => ['required', 'uuid'],
            'date_seance' => ['nullable', 'date'],
        ]);

        $membre = SportMembre::findOrFail($data['membre_id']);
        $cours = SportCours::findOrFail($data['cours_id']);

        $date = $data['date_seance'] ?? $cours->prochaineDate()->toDateString();

        try {
            $service->inscrire($cours, $membre, $date, $request->user(), $request->boolean('forcer'));
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $membre->numero.' inscrit au cours '.$cours->nom.' du '
            .Carbon::parse($date)->translatedFormat('l d F').'.');
    }

    public function presence(Request $request, SportCoursInscription $inscription, SportService $service)
    {
        $data = $request->validate([
            'statut' => ['required', 'in:present,absent,annule'],
        ]);

        try {
            $presence = $service->marquerPresence($inscription, $data['statut'], $request->user());
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $libelle = SportCoursInscription::STATUTS[$data['statut']] ?? $data['statut'];
        $passage = $presence->passage;

        // On annonce toujours ce que devient la séance : couverte, à encaisser,
        // payée, ou non facturée faute de tarif « Séance à l'unité ».
        if ($data['statut'] === 'present' && $passage) {
            if ($passage->montant_restant > 0) {
                return back()->with(
                    'success',
                    'Présence enregistrée. Séance à encaisser : '
                    .number_format($passage->montant_restant, 0, ',', ' ').' F.'
                );
            }

            if ($passage->abonnement_id) {
                return back()->with('success', 'Présence enregistrée. Entrée couverte par l’abonnement.');
            }

            if ((int) $passage->montant_paye > 0) {
                return back()->with(
                    'success',
                    'Présence enregistrée. Séance encaissée : '
                    .number_format($passage->montant_paye, 0, ',', ' ').' F.'
                );
            }

            return back()->with(
                'warning',
                'Présence enregistrée, mais la séance n’a pas été facturée : aucun tarif « Séance à l’unité » '
                .'n’est configuré. Créez la formule de type « Séance à l’unité » dans « Formules » pour la facturer.'
            );
        }

        return back()->with('success', 'Présence enregistrée : '.$libelle.'.');
    }

    /** Utilisateurs de l'établissement pouvant encadrer un cours. */
    private function coachs(Request $request)
    {
        return User::where('institut_id', session('current_institut_id', $request->user()->institut_id))
            ->where('actif', true)
            ->orderBy('prenom')
            ->orderBy('nom_famille')
            ->get();
    }

    /** @return array<string, mixed> */
    private function valider(Request $request, bool $actifParDefaut = true): array
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:120'],
            'coach_id' => ['nullable', 'uuid'],
            'jour_semaine' => ['required', 'integer', 'min:1', 'max:7'],
            'heure_debut' => ['required', 'date_format:H:i'],
            'duree_minutes' => ['nullable', 'integer', 'min:15', 'max:300'],
            'capacite' => ['required', 'integer', 'min:1', 'max:200'],
            'salle' => ['nullable', 'string', 'max:50'],
            'actif' => ['nullable', 'boolean'],
        ]);

        // Le coach doit appartenir à l'établissement courant.
        $coachId = $data['coach_id'] ?? null;

        if ($coachId && ! User::where('institut_id', session('current_institut_id', $request->user()->institut_id))->whereKey($coachId)->exists()) {
            $coachId = null;
        }

        return [
            'nom' => $data['nom'],
            'coach_id' => $coachId,
            'jour_semaine' => $data['jour_semaine'],
            'heure_debut' => $data['heure_debut'],
            'duree_minutes' => $data['duree_minutes'] ?? 45,
            'capacite' => $data['capacite'],
            'salle' => $data['salle'] ?? null,
            'actif' => $request->has('actif') ? $request->boolean('actif') : $actifParDefaut,
        ];
    }
}
