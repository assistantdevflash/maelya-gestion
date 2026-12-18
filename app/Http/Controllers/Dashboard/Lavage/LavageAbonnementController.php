<?php

namespace App\Http\Controllers\Dashboard\Lavage;

use App\Http\Controllers\Controller;
use App\Mail\LavageCarnetSuivi;
use App\Models\LavageAbonnement;
use App\Models\LavageCategorieVehicule;
use App\Models\LavageVehicule;
use App\Models\Prestation;
use App\Services\LavageCarnetPdfService;
use App\Services\LavageService;
use App\Support\FragmentPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class LavageAbonnementController extends Controller
{
    public function __construct(private LavageService $service) {}

    public function index(Request $request)
    {
        return view('dashboard.lavage.abonnements', self::donnees($request));
    }

    /**
     * Variables de la page Carnets (page et fragment AJAX).
     *
     * @return array<string, mixed>
     */
    public static function donnees(Request $request): array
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
            ->whereHas('categorie', fn ($q) => $q->where('nom', self::nomCategorie()))
            ->orderBy('nom')
            ->get(['id', 'nom', 'prix']);

        $categoriesVehicule = LavageCategorieVehicule::query()
            ->actif()
            ->ordonne()
            ->get(['id', 'nom']);

        return compact('abonnements', 'stats', 'search', 'statut', 'prestations', 'categoriesVehicule');
    }

    /** Fragment de la page Carnets (AJAX) ou redirection + flash. */
    private function repondre(Request $request, string $message, ?string $abonnementId = null, string $etat = 'modifiee'): \Symfony\Component\HttpFoundation\Response
    {
        if (! $request->expectsJson()) {
            return back()->with('success', $message);
        }

        return response()->json(FragmentPage::charge(
            'dashboard.lavage._abonnements',
            self::donnees($request),
            $message,
            $abonnementId ? FragmentPage::cible('carnet', $abonnementId, $etat) : null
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
        $data = $request->validate([
            'client_id' => ['nullable', 'uuid'],
            'client_nom' => ['nullable', 'string', 'max:100'],
            'client_telephone' => ['nullable', 'string', 'max:30'],
            'vehicule_id' => ['nullable', 'uuid'],
            'vehicule_plaque' => ['nullable', 'string', 'max:20', 'required_without:vehicule_id'],
            'vehicule_marque' => ['nullable', 'string', 'max:50'],
            'vehicule_modele' => ['nullable', 'string', 'max:50'],
            'vehicule_type' => ['nullable', 'string', 'max:20'],
            'categorie_vehicule_id' => ['nullable', 'uuid'],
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
            return $request->expectsJson()
                ? FragmentPage::refus($e->getMessage())
                : back()->withInput()->with('error', $e->getMessage());
        }

        return $this->repondre($request, 'Carnet « '.$abonnement->libelle.' » créé ('.$abonnement->nb_lavages.' lavages).', $abonnement->id, 'nouvelle');
    }

    public function show(LavageAbonnement $abonnement)
    {
        $abonnement->load([
            'client', 'vehicule', 'prestation',
            'utilisations.user', 'utilisations.passage',
        ]);

        // Lien signé : solde et historique consultables par le client, sans compte.
        $suiviUrl = URL::signedRoute('lavage.carnet.public', ['abonnement' => $abonnement->id]);

        return view('dashboard.lavage.abonnement-show', compact('abonnement', 'suiviUrl'));
    }

    /** Fiche PDF du carnet : récapitulatif et historique de consommation. */
    public function fiche(LavageAbonnement $abonnement, LavageCarnetPdfService $pdf)
    {
        return $pdf->reponse($abonnement);
    }

    /**
     * Envoie au client le lien de suivi de son carnet.
     *
     * L'adresse peut être saisie sur place : beaucoup de clients n'ont pas
     * d'e-mail enregistré au moment de l'achat du carnet.
     */
    public function envoyerLien(Request $request, LavageAbonnement $abonnement)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:150'],
        ], [
            'email.required' => "Indiquez l'adresse e-mail du client.",
            'email.email' => "Cette adresse e-mail n'est pas valide.",
        ]);

        $lien = URL::signedRoute('lavage.carnet.public', ['abonnement' => $abonnement->id]);
        $abonnement->loadMissing(['client', 'institut', 'utilisations.passage']);

        try {
            Mail::to($data['email'])->send(new LavageCarnetSuivi($abonnement, $lien));
        } catch (\Throwable $e) {
            Log::warning('Envoi du lien de suivi du carnet impossible', [
                'abonnement_id' => $abonnement->id,
                'erreur' => $e->getMessage(),
            ]);

            return back()->with('error', "L'envoi a échoué : vérifiez l'adresse et réessayez.");
        }

        // L'adresse est mémorisée sur la fiche client : le prochain envoi
        // sera pré-rempli. On ne remplace jamais une adresse existante.
        $client = $abonnement->client;

        if ($client && blank($client->email)) {
            $client->update(['email' => $data['email']]);
        }

        return back()->with('success', 'Lien de suivi envoyé à '.$data['email'].'.');
    }

    public function annuler(LavageAbonnement $abonnement)
    {
        if ($abonnement->statut === 'annule') {
            return back()->with('error', 'Ce carnet est déjà annulé.');
        }

        $abonnement->update(['statut' => 'annule']);

        return back()->with('success', 'Carnet annulé.');
    }

    /**
     * Modifie les caractéristiques d'un carnet déjà vendu. Le prix et le
     * véhicule ne sont pas modifiables : ils sont déjà engagés (vente,
     * historique des lavages).
     */
    public function update(Request $request, LavageAbonnement $abonnement)
    {
        $data = $request->validate([
            'libelle' => ['required', 'string', 'max:150'],
            'prestation_id' => ['nullable', 'uuid'],
            'nb_lavages' => ['required', 'integer', 'min:1', 'max:200'],
            'expire_le' => ['nullable', 'date'],
        ]);

        if ((int) $data['nb_lavages'] < (int) $abonnement->lavages_utilises) {
            throw ValidationException::withMessages([
                'nb_lavages' => 'Le carnet a déjà été utilisé '.$abonnement->lavages_utilises.' fois : le nombre de lavages ne peut pas être inférieur.',
            ]);
        }

        if (! empty($data['prestation_id'])) {
            $existe = Prestation::withoutGlobalScopes()
                ->where('institut_id', Auth::user()->currentInstitutId())
                ->where('id', $data['prestation_id'])
                ->exists();

            if (! $existe) {
                throw ValidationException::withMessages([
                    'prestation_id' => 'La formule sélectionnée est introuvable.',
                ]);
            }
        }

        $abonnement->fill([
            'libelle' => $data['libelle'],
            'prestation_id' => $data['prestation_id'] ?? null,
            'nb_lavages' => $data['nb_lavages'],
            'expire_le' => $data['expire_le'] ?? null,
        ]);

        // Un carnet réapprovisionné redevient utilisable s'il était épuisé.
        if ($abonnement->statut === 'epuise' && $abonnement->solde > 0) {
            $abonnement->statut = 'actif';
        }

        $abonnement->save();

        return $this->repondre($request, 'Carnet mis à jour.', $abonnement->id);
    }

    /**
     * Active / suspend un carnet. La suspension est réversible et n'efface
     * aucun lavage : elle empêche simplement la consommation du solde.
     */
    public function toggle(Request $request, LavageAbonnement $abonnement)
    {
        if (! in_array($abonnement->statut, ['actif', 'suspendu'], true)) {
            return $this->refuser($request, 'Seul un carnet actif ou suspendu peut être basculé.');
        }

        if ($abonnement->statut === 'suspendu') {
            if ($abonnement->solde <= 0) {
                return $this->refuser($request, 'Ce carnet n\'a plus de lavage restant : ajoutez des lavages avant de l\'activer.');
            }

            if ($abonnement->expire_le !== null && $abonnement->expire_le->endOfDay()->isPast()) {
                return $this->refuser($request, 'Ce carnet est expiré : modifiez sa date d\'expiration avant de l\'activer.');
            }
        }

        $abonnement->update([
            'statut' => $abonnement->statut === 'actif' ? 'suspendu' : 'actif',
        ]);

        return $this->repondre($request, $abonnement->statut === 'actif' ? 'Carnet activé.' : 'Carnet suspendu.', $abonnement->id);
    }

    /**
     * Supprime un carnet jamais utilisé. Dès qu'un lavage a été consommé,
     * le carnet fait partie de l'historique : il faut l'annuler, pas le
     * supprimer.
     */
    public function destroy(Request $request, LavageAbonnement $abonnement)
    {
        if ((int) $abonnement->lavages_utilises > 0) {
            return $this->refuser($request, 'Ce carnet a déjà été utilisé : annulez-le plutôt que de le supprimer.');
        }

        $id = $abonnement->id;
        $abonnement->delete();

        return $this->repondre($request, 'Carnet supprimé.', $id);
    }

    private static function nomCategorie(): string
    {
        return (string) config('modules-metier.lavage_auto.categorie_prestation', 'Lavage auto');
    }
}
