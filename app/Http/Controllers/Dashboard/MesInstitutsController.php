<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Credit;
use App\Models\EtablissementType;
use App\Models\Institut;
use App\Models\Produit;
use App\Models\RendezVous;
use App\Models\User;
use App\Models\Vente;
use App\Services\PlanLimitesService;
use App\Support\FragmentPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class MesInstitutsController extends Controller
{
    public function index()
    {
        return view('dashboard.mes-instituts.index', self::donnees());
    }

    /**
     * Variables de la page Mes établissements (page et fragment AJAX).
     *
     * @return array<string, mixed>
     */
    public static function donnees(): array
    {
        $user = Auth::user();

        // Tous les instituts dont l'utilisateur est propriétaire
        $instituts = Institut::where('proprietaire_id', $user->id)
            ->withCount('users')
            ->orderBy('nom')
            ->get();

        // Inclure l'institut principal s'il n'est pas déjà dans la liste
        $primaryInstitut = $user->institut;
        if ($primaryInstitut && ! $instituts->contains('id', $primaryInstitut->id)) {
            $instituts = $instituts->prepend($primaryInstitut->loadCount('users'));
        }

        $abonnement = $user->abonnementActif;
        $plan = $abonnement?->plan;
        $maxInstituts = $plan?->max_instituts; // null = illimité (Entreprise)
        $peutCreer = $maxInstituts === null || $instituts->count() < $maxInstituts;
        $currentInstitutId = $user->currentInstitutId();
        $etablissementTypes = EtablissementType::actifs()->ordered()->get();

        return compact(
            'instituts', 'peutCreer', 'maxInstituts', 'currentInstitutId', 'abonnement', 'plan', 'etablissementTypes'
        );
    }

    /** Fragment de la page Mes établissements (AJAX) ou redirection + flash. */
    private function repondre(Request $request, string $message, ?string $institutId = null): \Symfony\Component\HttpFoundation\Response
    {
        if (! $request->expectsJson()) {
            return redirect()->route('dashboard.mes-instituts.index')->with('success', $message);
        }

        return response()->json(FragmentPage::charge(
            'dashboard.mes-instituts._index',
            self::donnees(),
            $message,
            $institutId ? FragmentPage::cible('institut', $institutId) : null
        ));
    }

    /** Refus métier : 422 en JSON (message dans le bandeau), redirection sinon. */
    private function refuser(Request $request, string $message): \Symfony\Component\HttpFoundation\Response
    {
        return $request->expectsJson()
            ? FragmentPage::refus($message)
            : redirect()->route('dashboard.mes-instituts.index')->with('error', $message);
    }

    public function store(Request $request)
    {
        $user = Auth::user();

        // Vérifier que le plan autorise un nouvel institut
        $abonnement = $user->abonnementActif;
        $plan = $abonnement?->plan;
        $maxInstituts = $plan?->max_instituts;

        $nbActuels = Institut::where('proprietaire_id', $user->id)->count();
        // Compter aussi l'institut principal
        if ($user->institut && ! Institut::where('proprietaire_id', $user->id)->where('id', $user->institut_id)->exists()) {
            $nbActuels++;
        }

        if ($maxInstituts !== null && $nbActuels >= $maxInstituts) {
            return back()->withErrors(['general' => 'Votre plan ne permet pas de créer plus d\'instituts.']);
        }

        $data = $request->validate([
            'nom' => [
                'required', 'string', 'max:100',
                new \App\Rules\NomEtablissementValide(\App\Models\EtablissementType::libellePour($request->type)),
            ],
            'ville' => ['nullable', 'string', 'max:100'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:150'],
            'type' => ['required', 'string', Rule::exists('etablissement_types', 'code')->where('actif', true)],
            'logo' => ['nullable', 'image', 'max:2048'],
        ]);

        // Gérer l'upload du logo
        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('logos', 'public');
        }

        $institut = Institut::create([
            ...$data,
            'type' => $data['type'],
            'actif' => true,
        ]);

        $institut->forceFill(['proprietaire_id' => $user->id])->save();

        // Basculer automatiquement vers le nouvel institut
        session(['current_institut_id' => $institut->id]);

        return redirect()->route('dashboard.mes-instituts.index')
            ->with('success', "Institut \"{$institut->nom}\" créé. Vous gérez maintenant cet institut.");
    }

    public function update(Request $request, Institut $institut)
    {
        $user = Auth::user();
        $aAcces = $institut->proprietaire_id === $user->id || $user->institut_id === $institut->id;
        abort_unless($aAcces, 403, 'Accès refusé.');

        // Le contrôle de contenu ne s'applique que si le nom change : un
        // établissement déjà inscrit (nom historique) doit pouvoir modifier
        // son adresse ou ses horaires sans être bloqué.
        $regleNom = $request->input('nom') !== $institut->nom
            ? [new \App\Rules\NomEtablissementValide(\App\Models\EtablissementType::libellePour($institut->type))]
            : [];

        $data = $request->validate([
            'nom' => array_merge(['required', 'string', 'max:100'], $regleNom),
            'ville' => ['nullable', 'string', 'max:100'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:150'],
            // Le type d'établissement n'est pas modifiable depuis l'espace
            // utilisateur : changer d'activité sur un même établissement
            // reviendrait à contourner les formules multi-établissements.
            // Seul le super admin peut le faire (AdminInstitutController).
            'couleur_primaire' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'couleur_secondaire' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'couleur_accent' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // Horaires d'ouverture : servent à refuser les RDV hors créneaux
            'heure_ouverture' => ['nullable', 'date_format:H:i'],
            'heure_fermeture' => ['nullable', 'date_format:H:i'],
            'jours_ouverture' => ['nullable', 'array'],
            'jours_ouverture.*' => ['integer', 'between:1,7'],
            // Mentions légales obligatoires sur les documents commerciaux
            'rccm' => ['nullable', 'string', 'max:50'],
            'numero_fiscal' => ['nullable', 'string', 'max:50'],
            // Gestion de stock
            'stock_negatif_autorise' => ['nullable', 'boolean'],
            // Facturation : séquence des numéros et relances clients
            'facturation_sequence' => ['nullable', 'in:journaliere,annuelle'],
            'facture_relance_active' => ['nullable', 'boolean'],
            'facture_relance_message' => ['nullable', 'string', 'max:2000'],
        ]);

        // Les jours cochés sont transmis sous forme de tableau de cases à cocher
        $data['jours_ouverture'] = $request->filled('jours_ouverture')
            ? array_values(array_map('intval', (array) $request->input('jours_ouverture')))
            : null;

        // Les réglages de facturation ne sont modifiés que depuis le formulaire
        // qui les affiche : le formulaire principal ne doit pas les réinitialiser.
        if ($request->boolean('_facturation')) {
            $data['facture_relance_active'] = $request->boolean('facture_relance_active');
            $data['facturation_sequence'] = $data['facturation_sequence'] ?? 'journaliere';
            $data['stock_negatif_autorise'] = $request->boolean('stock_negatif_autorise');
        } else {
            unset($data['facturation_sequence'], $data['facture_relance_active'], $data['facture_relance_message'], $data['stock_negatif_autorise']);
        }

        $institut->update($data);

        return redirect()->route('dashboard.mes-instituts.edit', $institut)
            ->with('success', 'Fiche de "'.$data['nom'].'" mise à jour.');
    }

    public function updateLogo(Request $request, Institut $institut)
    {
        $user = Auth::user();
        $aAcces = $institut->proprietaire_id === $user->id || $user->institut_id === $institut->id;
        abort_unless($aAcces, 403, 'Accès refusé.');

        $request->validate([
            'logo' => ['required', 'image', 'max:2048'],
        ]);

        // Supprimer l'ancien logo si existe
        if ($institut->logo && \Storage::disk('public')->exists($institut->logo)) {
            \Storage::disk('public')->delete($institut->logo);
        }

        $logo = $request->file('logo')->store('logos', 'public');
        $institut->update(['logo' => $logo]);

        $message = "Logo de \"{$institut->nom}\" mis à jour.";

        if ($request->expectsJson()) {
            return $this->repondre($request, $message, $institut->id);
        }

        return redirect()->route('dashboard.mes-instituts.edit', $institut)
            ->with('success', $message);
    }

    public function toggleVitrine(Request $request, Institut $institut)
    {
        $user = Auth::user();
        $aAcces = $institut->proprietaire_id === $user->id || $user->institut_id === $institut->id;
        abort_unless($aAcces, 403, 'Accès refusé.');

        $institut->update(['vitrine_active' => ! $institut->vitrine_active]);

        // Si on désactive la vitrine, on désactive aussi la réservation en ligne
        if (! $institut->vitrine_active) {
            $institut->update(['reservation_en_ligne' => false]);
        }

        $msg = $institut->vitrine_active
            ? "Vitrine publique activée pour \"{$institut->nom}\"."
            : "Vitrine publique désactivée pour \"{$institut->nom}\".";

        return $this->repondre($request, $msg, $institut->id);
    }

    public function toggleReservation(Request $request, Institut $institut)
    {
        $user = Auth::user();
        $aAcces = $institut->proprietaire_id === $user->id || $user->institut_id === $institut->id;
        abort_unless($aAcces, 403, 'Accès refusé.');

        // Impossible d'activer la réservation si la vitrine est désactivée
        if (! $institut->vitrine_active && ! $institut->reservation_en_ligne) {
            return $this->refuser($request, 'Activez d\'abord la page vitrine avant d\'activer la réservation en ligne.');
        }

        $institut->update(['reservation_en_ligne' => ! $institut->reservation_en_ligne]);

        $msg = $institut->reservation_en_ligne
            ? "Réservation en ligne activée pour \"{$institut->nom}\"."
            : "Réservation en ligne désactivée pour \"{$institut->nom}\".";

        return $this->repondre($request, $msg, $institut->id);
    }

    public function switch(Institut $institut)
    {
        $user = Auth::user();

        // Sécurité : vérifier que l'utilisateur peut accéder à cet institut
        $aAcces = $institut->proprietaire_id === $user->id
            || $user->institut_id === $institut->id;

        abort_unless($aAcces, 403, 'Vous n\'avez pas accès à cet institut.');

        // Vérifier que l'institut est actif
        abort_unless($institut->actif, 404, 'Cet institut n\'est pas disponible.');

        // Un établissement en sommeil (quota du plan dépassé) n'est pas utilisable
        if ($institut->estEnSommeil()) {
            return back()->with('error', "L'établissement \"{$institut->nom}\" est en sommeil : "
                .($institut->sommeil_motif ?: 'limite du plan atteinte.')
                .' Passez à un plan supérieur pour le réactiver.');
        }

        session(['current_institut_id' => $institut->id]);

        // Mémorisé une requête : si la page courante n'existe pas dans le nouvel
        // établissement (module métier absent, enregistrement rattaché à
        // l'ancien…), on ramène l'utilisateur au tableau de bord au lieu d'un 404.
        session()->flash('institut_switch', $institut->nom);

        return redirect()->back();
    }

    /**
     * Réactive un établissement mis en sommeil, si le quota le permet encore.
     */
    public function reactiver(Request $request, Institut $institut)
    {
        $user = Auth::user();

        abort_unless($institut->proprietaire_id === $user->id, 403, 'Accès refusé.');

        $ok = app(PlanLimitesService::class)->reactiverInstitut($institut, $user);

        if (! $ok) {
            return $request->expectsJson()
                ? FragmentPage::refus('Votre plan ne permet pas de réactiver cet établissement. Passez à un plan supérieur pour augmenter votre quota.')
                : back()->with('error', 'Votre plan ne permet pas de réactiver cet établissement. '
                    .'Passez à un plan supérieur pour augmenter votre quota.');
        }

        return $this->repondre($request, "L'établissement \"{$institut->nom}\" est de nouveau actif.", $institut->id);
    }

    // ─── Fiche détaillée (lecture seule) ───────────────────────────────────

    /**
     * Fiche d'un établissement, en lecture seule.
     *
     * Toutes les requêtes filtrent explicitement sur `institut_id` et
     * s'affranchissent du scope multi-tenant : la fiche d'un établissement doit
     * rester consultable pendant qu'on en gère un autre.
     */
    public function show(Institut $institut)
    {
        $user = Auth::user();
        $aAcces = $institut->proprietaire_id === $user->id || $user->institut_id === $institut->id;
        abort_unless($aAcces, 403, 'Accès refusé.');

        $debutMois = now()->startOfMonth();
        $moisPrecedent = now()->subMonthNoOverflow()->startOfMonth();

        $ventesMois = Vente::withoutGlobalScopes()
            ->where('institut_id', $institut->id)
            ->where('statut', 'validee')
            ->where('created_at', '>=', $debutMois);

        $caMois = (int) (clone $ventesMois)->sum('total');
        $nbVentesMois = (clone $ventesMois)->count();

        $caPrecedent = (int) Vente::withoutGlobalScopes()
            ->where('institut_id', $institut->id)
            ->where('statut', 'validee')
            ->where('created_at', '>=', $moisPrecedent)
            ->where('created_at', '<', $debutMois)
            ->sum('total');

        $evolution = $caPrecedent > 0
            ? (int) round(($caMois - $caPrecedent) / $caPrecedent * 100)
            : null;

        $stats = [
            'clients' => Client::withoutGlobalScopes()
                ->where('institut_id', $institut->id)->where('actif', true)->count(),
            'nouveaux_clients' => Client::withoutGlobalScopes()
                ->where('institut_id', $institut->id)->where('actif', true)
                ->where('created_at', '>=', $debutMois)->count(),
            'produits' => Produit::withoutGlobalScopes()
                ->where('institut_id', $institut->id)->where('actif', true)->count(),
            'ca_mois' => $caMois,
            'ventes_mois' => $nbVentesMois,
            'ca_precedent' => $caPrecedent,
            'evolution' => $evolution,
            'credits_encours' => (int) Credit::withoutGlobalScopes()
                ->where('institut_id', $institut->id)->where('statut', 'en_cours')->sum('reste_a_payer'),
            'rdv_a_venir' => RendezVous::withoutGlobalScopes()
                ->where('institut_id', $institut->id)
                ->whereIn('statut', ['en_attente', 'confirme'])
                ->where('debut_le', '>=', now())
                ->count(),
        ];

        $equipe = User::where('institut_id', $institut->id)
            ->orderBy('prenom')
            ->get();

        $dernieresVentes = Vente::withoutGlobalScopes()
            ->where('institut_id', $institut->id)
            ->with('client')
            ->latest()
            ->limit(6)
            ->get();

        $typeLabel = EtablissementType::libellePour($institut->type);
        $estCourant = $institut->id === $user->currentInstitutId();
        $vitrineUrl = route('vitrine.show', $institut->slug);

        // Fiche de menu publique : réservée aux établissements du module
        // restaurant (même QR code que sur l'écran Menu, §3.12).
        $menuUrl = $institut->aModule('restaurant')
            ? route('public.menu', $institut->slug)
            : null;

        return view('dashboard.mes-instituts.show', compact(
            'institut', 'stats', 'equipe', 'dernieresVentes',
            'typeLabel', 'estCourant', 'vitrineUrl', 'menuUrl'
        ));
    }

    // ─── Apparence (couleurs) ───────────────────────────────────────────────

    public function edit(Institut $institut)
    {
        $user = Auth::user();
        $aAcces = $institut->proprietaire_id === $user->id || $user->institut_id === $institut->id;
        abort_unless($aAcces, 403);

        $etablissementTypes = EtablissementType::actifs()->ordered()->get();

        return view('dashboard.mes-instituts.edit', compact('institut', 'etablissementTypes'));
    }

    public function apparence()
    {
        $user = Auth::user();
        $institut = Institut::findOrFail(session('current_institut_id', $user->institut_id));
        $aAcces = $institut->proprietaire_id === $user->id || $user->institut_id === $institut->id;
        abort_unless($aAcces, 403);

        return view('dashboard.mes-instituts.apparence', compact('institut'));
    }

    public function updateApparence(Request $request)
    {
        $user = Auth::user();
        $institutId = $request->input('institut_id') ?: session('current_institut_id', $user->institut_id);
        $institut = Institut::findOrFail($institutId);
        abort_unless($institut->proprietaire_id === $user->id || $user->institut_id === $institut->id, 403);

        $data = $request->validate([
            'couleur_primaire' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'couleur_secondaire' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'couleur_accent' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $institut->update($data);

        return back()->with('success', 'Couleurs mises à jour avec succès.');
    }

    public function resetApparence(Request $request)
    {
        $user = Auth::user();
        $institutId = $request->input('institut_id') ?: session('current_institut_id', $user->institut_id);
        $institut = Institut::findOrFail($institutId);
        abort_unless($institut->proprietaire_id === $user->id || $user->institut_id === $institut->id, 403);

        $institut->update([
            'couleur_primaire' => '#7c3aed',
            'couleur_secondaire' => '#ec4899',
            'couleur_accent' => '#f59e0b',
        ]);

        return back()->with('success', 'Couleurs réinitialisées aux valeurs par défaut.');
    }
}
