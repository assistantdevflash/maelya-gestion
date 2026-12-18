<?php

namespace App\Http\Controllers\Dashboard\Sport;

use App\Http\Controllers\Controller;
use App\Models\SportCours;
use App\Models\SportMembre;
use App\Models\SportPassage;
use App\Services\SportService;
use App\Support\FragmentPage;
use Illuminate\Http\Request;

/** Accueil de la salle : pointage des entrées du jour et encaissement. */
class SportPassageController extends Controller
{
    public function index(Request $request)
    {
        return view('dashboard.sport.accueil', self::donnees($request));
    }

    /**
     * Variables de la page « Accueil / pointage » (page et fragment AJAX).
     *
     * @return array<string, mixed>
     */
    public static function donnees(Request $request): array
    {
        // Accès rapide au comptoir : les membres venus le plus récemment.
        $recents = SportMembre::actifs()
            ->with('client')
            ->withMax('passages as dernier_passage', 'date_entree')
            ->orderByDesc('dernier_passage')
            ->limit(8)
            ->get();

        $passages = SportPassage::query()
            ->with(['membre.client', 'abonnement'])
            ->whereDate('date_entree', now()->toDateString())
            ->orderByDesc('date_entree')
            ->get();

        $institutId = (string) session('current_institut_id', $request->user()->institut_id);
        $prixSeance = app(SportService::class)->prixSeanceUnite($institutId);

        // Arrivée depuis la fiche d'un membre : le pointage est prérempli.
        $membreSelectionne = $request->filled('membre')
            ? SportMembre::with('client')->find($request->input('membre'))
            : null;

        $abonnementsSelectionnes = $membreSelectionne?->abonnementsValides() ?? collect();
        $abonnementSelectionne = $abonnementsSelectionnes->first();

        $membreInitial = $membreSelectionne ? [
            'id' => $membreSelectionne->id,
            'nom' => $membreSelectionne->nom_complet,
            'numero' => $membreSelectionne->numero,
            'telephone' => $membreSelectionne->client?->telephone,
            'abonnement' => $abonnementSelectionne?->libelle,
            'seances_restantes' => $abonnementSelectionne?->seancesRestantes(),
            'autres_abonnements' => max(0, $abonnementsSelectionnes->count() - 1),
        ] : null;

        // Planning du jour : cours actifs du jour avec leurs places restantes.
        $coursJour = SportCours::actifs()
            ->where('jour_semaine', now()->isoWeekday())
            ->with('coach')
            ->withCount(['inscriptions as inscrits_du_jour' => fn ($q) => $q
                ->whereDate('date_seance', now()->toDateString())
                ->whereIn('statut', ['inscrit', 'present']),
            ])
            ->orderBy('heure_debut')
            ->get();

        // Même définition que les statistiques du module : encaissements réels,
        // ventes à crédit comptées au versement (pas au montant facturé).
        $recetteJour = app(SportService::class)->recette($institutId, now(), now());
        $enAttente = (int) $passages->whereNull('annule_le')->sum(fn (SportPassage $p) => $p->montant_restant);

        return compact(
            'recents', 'passages', 'prixSeance', 'recetteJour', 'enAttente', 'membreInitial', 'coursJour'
        );
    }

    /**
     * Fragment du comptoir (AJAX) ou redirection + flash.
     *
     * L'encaissement d'une séance est partagé avec le planning des cours :
     * `?fragment=cours` demande le planning, sinon c'est le comptoir.
     */
    private function repondre(Request $request, string $message, ?string $passageId = null, string $etat = 'modifiee'): \Symfony\Component\HttpFoundation\Response
    {
        if (! $request->expectsJson()) {
            return back()->with('success', $message);
        }

        if ($request->input('fragment') === 'cours') {
            return response()->json(FragmentPage::charge(
                'dashboard.sport.cours._index',
                SportCoursController::donnees($request),
                $message,
                $passageId ? FragmentPage::cible('cours', $passageId, $etat) : null
            ));
        }

        return response()->json(FragmentPage::charge(
            'dashboard.sport._accueil',
            self::donnees($request),
            $message,
            $passageId ? FragmentPage::cible('passage', $passageId, $etat) : null
        ));
    }

    /** Refus métier : 422 en JSON (message dans le bandeau), redirection sinon. */
    private function refuser(Request $request, string $message): \Symfony\Component\HttpFoundation\Response
    {
        return $request->expectsJson()
            ? FragmentPage::refus($message)
            : back()->with('error', $message);
    }

    public function store(Request $request, SportService $service)
    {
        $data = $request->validate([
            'membre_id' => ['required', 'uuid'],
            'abonnement_id' => ['nullable', 'uuid'],
            'montant' => ['nullable', 'integer', 'min:0'],
            'mode' => ['nullable', 'in:cash,mobile_money,carte'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $membre = SportMembre::findOrFail($data['membre_id']);

        // Sans abonnement, l'entrée est payante : un montant nul ferait entrer
        // gratuitement (cas d'une salle qui n'a pas encore créé de formule
        // « séance à l'unité »).
        $montantEffectif = array_key_exists('montant', $data) && $data['montant'] !== null
            ? (int) $data['montant']
            : $service->prixSeanceUnite((string) session('current_institut_id', $request->user()->institut_id));

        if (! $membre->abonnementValide() && $montantEffectif <= 0) {
            $message = 'Ce membre n’a pas d’abonnement en cours : indiquez le montant de la séance ou créez une formule « Séance à l’unité ».';

            return $request->expectsJson()
                ? FragmentPage::refus($message)
                : back()->withInput()->with('error', $message);
        }

        try {
            $passage = $service->pointer($membre, $data, $request->user());
        } catch (\InvalidArgumentException $e) {
            return $this->refuser($request, $e->getMessage());
        }

        $message = $passage->type === 'abonnement'
            ? 'Entrée pointée : abonnement '.$passage->abonnement?->libelle.'.'
            : 'Séance à l’unité : '.number_format($passage->montant, 0, ',', ' ').' F à encaisser.';

        // Retour sans le membre dans l'URL : le formulaire est vidé pour la
        // personne suivante et l'entrée ne peut pas être pointée deux fois.
        if (! $request->expectsJson()) {
            return redirect()->route('dashboard.sport.accueil')->with('success', $message);
        }

        return $this->repondre($request, $message, $passage->id, 'nouvelle');
    }

    public function paiement(Request $request, SportPassage $passage, SportService $service)
    {
        $data = $request->validate([
            'montant' => ['required', 'integer', 'min:1'],
            'mode' => ['required', 'in:cash,mobile_money,carte'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $vente = $service->encaisserPassage(
                $passage,
                (int) $data['montant'],
                $data['mode'],
                $data['reference'] ?? null,
                $request->user()
            );
        } catch (\InvalidArgumentException $e) {
            return $this->refuser($request, $e->getMessage());
        }

        return $this->repondre($request, 'Encaissement enregistré (vente '.$vente->numero.').', $passage->id);
    }

    public function annuler(Request $request, SportPassage $passage, SportService $service)
    {
        try {
            $service->annulerPassage($passage);
        } catch (\InvalidArgumentException $e) {
            return $this->refuser($request, $e->getMessage());
        }

        return $this->repondre($request, 'Passage annulé.', $passage->id);
    }
}
