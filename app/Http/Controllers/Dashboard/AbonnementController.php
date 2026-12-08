<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Mail\NouvelleDemandeAbonnement;
use App\Models\Abonnement;
use App\Models\Institut;
use App\Models\PaymentMethod;
use App\Models\PaymentTransaction;
use App\Models\PlanAbonnement;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\PaymentGatewayManager;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AbonnementController extends Controller
{
    public function expire()
    {
        return view('dashboard.abonnement.expire');
    }

    /**
     * Page d'invitation à passer au plan supérieur lorsqu'une fonctionnalité
     * n'est pas disponible dans le plan actuel.
     */
    public function upgrade(Request $request)
    {
        $feature = (string) $request->query('feature', '');
        $meta = config("plans-features.meta.$feature");

        // Si la feature n'existe pas dans la matrice, on tombe sur la liste des plans
        if (!$meta) {
            return redirect()->route('abonnement.plans');
        }

        $planRequis = PlanAbonnement::where('slug', $meta['plan_requis'])
            ->where('actif', true)
            ->first();

        $abonnementActif = Auth::user()->abonnementActif;

        return view('dashboard.abonnement.upgrade', compact(
            'feature', 'meta', 'planRequis', 'abonnementActif'
        ));
    }

    public function historique()
    {
        $user = Auth::user();

        // 1. Abonnements : souscriptions ET demandes d'option boutique par virement
        $abonnements = Abonnement::where('user_id', $user->id)
            ->with('plan', 'validePar')
            ->orderByDesc('created_at')
            ->get();

        // 2. Paiements en ligne (GeniusPay)
        $paiements = PaymentTransaction::where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->get();

        // Transactions GeniusPay rattachées à un abonnement (souscription /
        // renouvellement / upgrade) → on les fusionne avec l'abonnement concerné
        // pour éviter les doublons.
        $paiementsParAbonnement = $paiements
            ->filter(fn ($tx) => in_array($tx->type, ['abonnement', 'renouvellement', 'upgrade'], true) && $tx->abonnement_id)
            ->groupBy('abonnement_id');

        $items = collect();

        foreach ($abonnements as $abo) {
            $items->push($this->transactionDepuisAbonnement($abo, $paiementsParAbonnement->get($abo->id, collect())));
        }

        // 3. Paiements boutique en ligne INDIVIDUELS (GeniusPay) : ils n'ont pas
        // d'enregistrement `Abonnement` dédié, on les ajoute donc séparément.
        foreach ($paiements->whereIn('type', ['boutique_activation', 'boutique_renouvellement']) as $tx) {
            $items->push($this->transactionDepuisPaiement($tx));
        }

        // Tri par date décroissante (abonnements + paiements mélangés)
        $items = $items->sortByDesc(fn ($i) => $i['date']->timestamp)->values();

        // Pagination manuelle (les deux sources sont fusionnées en mémoire)
        $page    = max(1, (int) request('page', 1));
        $perPage = 15;
        $total   = $items->count();
        $transactions = new \Illuminate\Pagination\LengthAwarePaginator(
            $items->forPage($page, $perPage)->values(),
            $total,
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        return view('dashboard.abonnement.historique', compact('transactions'));
    }

    /**
     * Construit une entrée d'historique unifiée à partir d'un abonnement
     * (souscription classique ou demande d'option boutique par virement).
     */
    private function transactionDepuisAbonnement(Abonnement $abo, ?\Illuminate\Support\Collection $transactions = null): array
    {
        $transactions ??= $this->transactionsAbonnement($abo);
        $tx = $transactions->first(fn ($t) => $this->transactionPayee($t)) ?? $transactions->first();
        $factureDisponible = $this->factureDisponible($abo, $transactions);

        $isBoutique = ($abo->metadata['type'] ?? null) === 'ajout_option_boutique'
            || $abo->periode === 'option_boutique';

        $typeLabel = $isBoutique
            ? 'Option boutique en ligne'
            : ($abo->montant > 0 ? 'Abonnement' : 'Abonnement offert');

        $titre = $isBoutique ? 'Boutique en ligne' : ($abo->plan?->nom ?? 'Abonnement');

        [$statut, $statutLabel] = $this->normaliserStatut($abo->statut);

        return [
            'id'                => $abo->id,
            'titre'             => $titre,
            'type_label'        => $typeLabel,
            'montant'           => (int) $abo->montant,
            'statut'            => $statut,
            'statut_label'      => $statutLabel,
            'periode_label'     => $this->periodeLabel($abo->periode),
            'date'              => $abo->created_at,
            'debut_le'          => $abo->debut_le,
            'expire_le'         => $abo->expire_le,
            'jours_restants'    => $abo->isActif() ? $abo->joursRestants() : null,
            'reference'         => $tx?->reference ?? $abo->reference_transfert,
            'gateway_reference' => $tx?->gateway_reference,
            'methode'           => $tx ? $this->methodeLabel($tx->payment_method_code) : 'Virement bancaire',
            'paid_at'           => $tx?->paid_at,
            'notes_admin'       => $abo->notes_admin,
            'is_boutique'       => $isBoutique,
            'institut_nom'      => $this->institutNomPour($abo),
            'facture_url'       => $factureDisponible ? $this->factureUrlAbonnement($abo) : null,
            'facture_disponible'=> $factureDisponible,
        ];
    }

    /**
     * Construit une entrée d'historique unifiée à partir d'un paiement
     * boutique en ligne individuel (GeniusPay).
     */
    private function transactionDepuisPaiement(PaymentTransaction $tx): array
    {
        [$statut, $statutLabel] = $this->normaliserStatut($tx->status);

        return [
            'id'                => $tx->id,
            'titre'             => 'Boutique en ligne',
            'type_label'        => 'Option boutique en ligne',
            'montant'           => (int) $tx->amount,
            'statut'            => $statut,
            'statut_label'      => $statutLabel,
            'periode_label'     => $tx->type === 'boutique_renouvellement' ? 'Renouvellement' : 'Option boutique',
            'date'              => $tx->created_at,
            'debut_le'          => null,
            'expire_le'         => $tx->abonnement?->expire_le,
            'jours_restants'    => null,
            'reference'         => $tx->reference,
            'gateway_reference' => $tx->gateway_reference,
            'methode'           => $this->methodeLabel($tx->payment_method_code),
            'paid_at'           => $tx->paid_at,
            'notes_admin'       => null,
            'is_boutique'       => true,
            'institut_nom'      => $this->institutNomPourPaiement($tx),
            'facture_url'       => $this->transactionPayee($tx) ? route('abonnement.facture-transaction', $tx) : null,
            'facture_disponible'=> $this->transactionPayee($tx),
        ];
    }

    /**
     * Transactions de paiement rattachées à un abonnement (souscription,
     * renouvellement, mise à niveau).
     */
    private function transactionsAbonnement(Abonnement $abo): \Illuminate\Support\Collection
    {
        return PaymentTransaction::where('abonnement_id', $abo->id)
            ->whereIn('type', ['abonnement', 'renouvellement', 'upgrade'])
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * La transaction GeniusPay correspond-elle à un encaissement réel ?
     * Un échec, une annulation ou une expiration ne sont jamais des paiements.
     */
    private function transactionPayee(?PaymentTransaction $tx): bool
    {
        if (! $tx) {
            return false;
        }

        if (in_array($tx->status, ['failed', 'cancelled', 'expired'], true)) {
            return false;
        }

        return $tx->status === 'completed' || $tx->paid_at !== null;
    }

    /**
     * Une facture n'est émise que si un paiement a réellement été encaissé.
     *
     * - GeniusPay : transaction « completed » (ou horodatée comme payée).
     * - Virement bancaire : abonnement activé par un admin → statut « actif »
     *   ou « expiré » (le paiement a bien eu lieu, l'abonnement est terminé).
     * - Abonnement offert (0 FCFA), demande en attente, rejetée ou rattachée
     *   à une transaction en échec : aucune facture.
     */
    private function factureDisponible(Abonnement $abo, \Illuminate\Support\Collection $transactions): bool
    {
        if ($transactions->contains(fn ($t) => $this->transactionPayee($t))) {
            return true;
        }

        if ($transactions->contains(fn ($t) => in_array($t->status, ['failed', 'cancelled', 'expired'], true))) {
            return false;
        }

        if ((int) $abo->montant <= 0) {
            return false;
        }

        return in_array($abo->statut, ['actif', 'expire'], true);
    }

    private function normaliserStatut(string $raw): array
    {
        return match ($raw) {
            'actif'      => ['actif', 'Actif'],
            'completed'  => ['paye', 'Payé'],
            'en_attente' => ['en_attente', 'En attente'],
            'pending'    => ['en_attente', 'En attente'],
            'processing' => ['en_attente', 'En traitement'],
            'rejete'     => ['rejete', 'Rejeté'],
            'expire'     => ['expire', 'Expiré'],
            'failed'     => ['echoue', 'Échoué'],
            'cancelled'  => ['annule', 'Annulé'],
            'expired'    => ['annule', 'Expiré'],
            'refunded'   => ['rembourse', 'Remboursé'],
            default      => [strtolower($raw), ucfirst($raw)],
        };
    }

    private function periodeLabel(string $periode): string
    {
        return match ($periode) {
            'mensuel'        => 'Mensuel',
            'trimestre'      => 'Trimestriel',
            'semestre'       => 'Semestriel',
            'annuel'         => '1 an',
            'triennal'       => '3 ans',
            'option_boutique'=> 'Option boutique',
            default          => ucfirst($periode),
        };
    }

    private function methodeLabel(string $code): string
    {
        return $code === 'geniuspay' ? 'GeniusPay' : 'Virement bancaire';
    }

    private function factureUrlAbonnement(Abonnement $abo): string
    {
        return route('abonnement.facture-abonnement', $abo);
    }

    /**
     * Nom de l'établissement concerné par une demande d'option boutique.
     */
    private function institutNomPour(Abonnement $abo): ?string
    {
        if (($abo->metadata['type'] ?? null) === 'ajout_option_boutique') {
            $institut = Institut::find($abo->metadata['institut_id'] ?? null);
            if ($institut) {
                return $institut->nom;
            }
        }
        return null;
    }

    private function institutNomPourPaiement(PaymentTransaction $tx): ?string
    {
        $institut = Institut::find($tx->institut_id ?? $tx->metadata['institut_id'] ?? null);
        return $institut?->nom;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Factures (PDF)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Facture PDF d'un abonnement (souscription ou option boutique).
     */
    public function factureAbonnement(Abonnement $abonnement)
    {
        $this->autoriserFacture($abonnement->user_id);

        $transactions = $this->transactionsAbonnement($abonnement);

        // Aucune facture sans encaissement réel (échec, en attente, offert…)
        abort_unless(
            $this->factureDisponible($abonnement, $transactions),
            404,
            "Aucune facture disponible : aucun paiement n'a été encaissé pour cette transaction."
        );

        $isBoutique = ($abonnement->metadata['type'] ?? null) === 'ajout_option_boutique'
            || $abonnement->periode === 'option_boutique';

        // Paiement GeniusPay rattaché éventuellement à cet abonnement
        $tx = $transactions->first(fn ($t) => $this->transactionPayee($t)) ?? $transactions->first();

        [$statut, $statutLabel] = $this->normaliserStatut($abonnement->statut);

        $details = [
            ['label' => 'Référence', 'value' => $tx?->reference ?? $abonnement->reference_transfert ?: '—'],
            ['label' => 'Méthode de paiement', 'value' => $tx ? $this->methodeLabel($tx->payment_method_code) : 'Virement bancaire'],
            ['label' => 'Statut', 'value' => $statutLabel],
        ];

        if ($tx?->gateway_reference) {
            $details[] = ['label' => 'Référence passerelle', 'value' => $tx->gateway_reference];
        }
        if ($abonnement->debut_le && $abonnement->expire_le) {
            $details[] = ['label' => 'Période', 'value' => 'Du ' . $abonnement->debut_le->format('d/m/Y') . ' au ' . $abonnement->expire_le->format('d/m/Y')];
        }
        if ($tx?->paid_at) {
            $details[] = ['label' => 'Payé le', 'value' => $tx->paid_at->format('d/m/Y H:i')];
        }
        if ($abonnement->notes_admin) {
            $details[] = ['label' => 'Notes', 'value' => $abonnement->notes_admin];
        }

        $institutNom = $this->institutNomPour($abonnement);

        $invoice = $this->factureDonnees(
            id: $abonnement->id,
            createdAt: $abonnement->created_at,
            typeLabel: $isBoutique ? 'Option boutique en ligne' : 'Abonnement',
            designation: $isBoutique
                ? 'Option boutique en ligne' . ($institutNom ? ' — ' . $institutNom : '')
                : ($abonnement->plan?->nom ?? 'Abonnement') . ' — ' . $this->periodeLabel($abonnement->periode),
            montant: (int) $abonnement->montant,
            methode: $tx ? $this->methodeLabel($tx->payment_method_code) : 'Virement bancaire',
            statutLabel: $statutLabel,
            reference: $tx?->reference ?? $abonnement->reference_transfert,
            details: $details,
            estPayee: $this->transactionPayee($tx) || in_array($abonnement->statut, ['actif', 'expire'], true),
        );

        $pdf = Pdf::loadView('pdf.facture-abonnement', compact('invoice'))->setPaper('a4', 'portrait');
        return $pdf->download('facture-' . $invoice['numero'] . '.pdf');
    }

    /**
     * Facture PDF d'un paiement boutique en ligne individuel (GeniusPay).
     */
    public function factureTransaction(PaymentTransaction $paymentTransaction)
    {
        $this->autoriserFacture($paymentTransaction->user_id);

        // Aucune facture sans encaissement réel (échec, en attente, annulé…)
        abort_unless(
            $this->transactionPayee($paymentTransaction),
            404,
            "Aucune facture disponible : ce paiement n'a pas abouti."
        );

        $paymentTransaction->loadMissing('abonnement.plan', 'user');

        [$statut, $statutLabel] = $this->normaliserStatut($paymentTransaction->status);

        $institutNom = $this->institutNomPourPaiement($paymentTransaction);

        $details = [
            ['label' => 'Référence', 'value' => $paymentTransaction->reference],
            ['label' => 'Méthode de paiement', 'value' => $this->methodeLabel($paymentTransaction->payment_method_code)],
            ['label' => 'Statut', 'value' => $statutLabel],
        ];

        if ($paymentTransaction->gateway_reference) {
            $details[] = ['label' => 'Référence passerelle', 'value' => $paymentTransaction->gateway_reference];
        }
        if ($paymentTransaction->paid_at) {
            $details[] = ['label' => 'Payé le', 'value' => $paymentTransaction->paid_at->format('d/m/Y H:i')];
        }
        if ($paymentTransaction->abonnement?->expire_le) {
            $details[] = ['label' => 'Valable jusqu\'au', 'value' => $paymentTransaction->abonnement->expire_le->format('d/m/Y')];
        }

        $invoice = $this->factureDonnees(
            id: $paymentTransaction->id,
            createdAt: $paymentTransaction->created_at,
            typeLabel: 'Option boutique en ligne',
            designation: 'Option boutique en ligne' . ($institutNom ? ' — ' . $institutNom : ''),
            montant: (int) $paymentTransaction->amount,
            methode: $this->methodeLabel($paymentTransaction->payment_method_code),
            statutLabel: $statutLabel,
            reference: $paymentTransaction->reference,
            details: $details,
            estPayee: true,
        );

        $pdf = Pdf::loadView('pdf.facture-abonnement', compact('invoice'))->setPaper('a4', 'portrait');
        return $pdf->download('facture-' . $invoice['numero'] . '.pdf');
    }

    /**
     * Vérifie que l'utilisateur connecté est bien le destinataire de la facture.
     */
    private function autoriserFacture(?string $userId): void
    {
        abort_unless($userId && $userId === Auth::id(), 403);
    }

    /**
     * Construit le tableau de données normalisé transmis à la vue PDF.
     */
    private function factureDonnees(
        string $id,
        \Illuminate\Support\Carbon $createdAt,
        string $typeLabel,
        string $designation,
        int $montant,
        string $methode,
        string $statutLabel,
        ?string $reference,
        array $details,
        bool $estPayee = true,
    ): array {
        $user = Auth::user();

        return [
            'numero'        => 'FAC-' . $createdAt->format('Ymd') . '-' . strtoupper(substr($id, 0, 6)),
            'date_emission' => now(),
            'type_label'    => $typeLabel,
            'designation'   => $designation,
            'montant'       => $montant,
            'devise'        => 'FCFA',
            'methode'       => $methode,
            'statut_label'  => $statutLabel,
            'reference'     => $reference,
            'est_payee'     => $estPayee,
            'details'       => $details,
            'client'        => [
                'nom'        => $user->nom_complet ?: $user->name,
                'email'      => $user->email,
                'telephone'  => $user->telephone,
                'institut'   => Institut::find($user->currentInstitutId())?->nom ?? $user->institut?->nom,
            ],
        ];
    }

    public function plans()
    {
        $plans = PlanAbonnement::where('actif', true)
            ->whereIn('slug', ['premium', 'premium-plus', 'ultra', 'entreprise'])
            ->orderBy('ordre')
            ->get();

        $user = Auth::user();
        // Pour un non-propriétaire, utiliser l'abonnement du propriétaire
        $institut = \App\Models\Institut::find($user->currentInstitutId());
        if ($institut && $institut->proprietaire_id !== $user->id) {
            $owner = \App\Models\User::find($institut->proprietaire_id);
            $abonnementActif = $owner?->abonnementActif;
        } else {
            $abonnementActif = $user->abonnementActif;
        }

        $demandeEnAttente = Abonnement::where('user_id', $user->id)
            ->where('statut', 'en_attente')
            ->with('plan')
            ->first();

        $abonnementSursis = $abonnementActif ? null : $user->abonnementEnSursis();

        return view('dashboard.abonnement.plans', compact('plans', 'abonnementActif', 'demandeEnAttente', 'abonnementSursis'));
    }

    /**
     * Message lisible décrivant l'impact d'un changement de plan.
     */
    private function messageImpactLimites(array $analyse): string
    {
        $parties = [];

        if ($analyse['instituts']['excedent'] > 0) {
            $parties[] = \App\Helpers\TexteHelper::accord(
                $analyse['instituts']['excedent'],
                'établissement', 'établissements',
                'passera', 'passeront'
            ) . ' en sommeil';
        }
        if ($analyse['employes']['excedent'] > 0) {
            $parties[] = \App\Helpers\TexteHelper::accord(
                $analyse['employes']['excedent'],
                'employé', 'employés',
                'passera', 'passeront'
            ) . ' en sommeil';
        }
        if (!empty($analyse['features_perdues'])) {
            $libelles = array_map(
                fn ($f) => \App\Services\PlanLimitesService::FEATURES_LIBELLES[$f] ?? $f,
                $analyse['features_perdues']
            );
            $parties[] = 'fonctionnalités désactivées : ' . implode(', ', $libelles);
        }

        return 'Ce plan réduit vos limites — ' . implode(' ; ', $parties)
            . '. Vos données sont conservées. Cochez la case de confirmation pour continuer.';
    }

    /**
     * Devis de souscription : prix du plan, option boutique et crédit de mise à
     * niveau. Source unique pour l'affichage, le transfert et la passerelle.
     *
     * @return array<string, mixed>
     */
    private function calculerDevis(Request $request, PlanAbonnement $plan, User $user): array
    {
        $periode = $request->input('periode', 'mensuel');

        $nbMois = match ($periode) {
            'trimestre' => 3,
            'semestre'  => 6,
            'annuel'    => 12,
            'triennal'  => 36,
            default     => 1,
        };

        $institutIds = collect($request->input('boutiques', []))
            ->filter()
            ->unique()
            ->values()
            ->all();

        // Ne garder que les établissements du compte (sécurité)
        $etablissements = $user->mesInstituts()
            ->whereIn('id', $institutIds)
            ->pluck('id')
            ->all();

        $nbBoutiques  = count($etablissements);
        $prixBoutique = 3900 * $nbMois * $nbBoutiques;

        $credit = $this->creditMiseANiveau($user, $plan);

        $total          = $plan->prixPourPeriode($periode) + $prixBoutique;
        $creditApplique = min($credit['montant'], $total);

        return [
            'periode'               => $periode,
            'nb_mois'               => $nbMois,
            'nb_boutiques'          => $nbBoutiques,
            'boutiques_ids'         => $etablissements,
            'prix_boutique'         => $prixBoutique,
            'total'                 => $total,
            'credit_montant'        => $creditApplique,
            'credit_jours'          => $creditApplique > 0 ? $credit['jours'] : 0,
            'credit_abonnement_id'  => $credit['abonnement_id'],
            'credit_plan_source'    => $credit['plan_source'],
            'net'                   => $total - $creditApplique,
            // Ce que la période vaut réellement pour le client : le prix payé,
            // plus le crédit qu'il a sacrifié. Un crédit plus gros que le prix
            // n'est pas perdu, il reste dans la valeur de la période et sera
            // repris lors d'une mise à niveau ultérieure.
            'valeur'                => max($total, $credit['montant']),
        ];
    }

    /**
     * Crédit accordé lors d'une mise à niveau : valeur des jours déjà payés de
     * l'abonnement en cours. Nul pour un renouvellement ou une rétrogradation,
     * qui enchaînent après l'échéance (les jours sont alors reportés).
     *
     * @return array{jours: int, montant: int, abonnement_id: ?string, plan_source: ?string}
     */
    private function creditMiseANiveau(User $user, PlanAbonnement $plan): array
    {
        $aucun = ['jours' => 0, 'montant' => 0, 'abonnement_id' => null, 'plan_source' => null];

        $ancien = $user->abonnementActif;
        $service = app(\App\Services\AbonnementPeriodeService::class);

        if (! $service->estMiseANiveau($ancien, $plan)) {
            return $aucun;
        }

        $credit = $service->creditMiseANiveau($ancien);

        if ($credit['montant'] <= 0) {
            return $aucun;
        }

        return $credit + [
            'abonnement_id' => $ancien->id,
            'plan_source'   => $ancien->plan?->nom,
        ];
    }

    /**
     * Active tout de suite un abonnement dont le crédit de mise à niveau couvre
     * l'intégralité du prix.
     *
     * Aucune demande en attente n'est laissée derrière : le client a déjà payé
     * la valeur qu'il convertit, il n'y a rien à vérifier. On garde malgré tout
     * la trace de l'opération (montant net 0, crédit détaillé en métadonnées)
     * et l'activation passe par le même service que la validation admin.
     */
    private function activerParCredit(PlanAbonnement $plan, array $devis, array $analyseLimites, User $user)
    {
        $demandeExistante = Abonnement::where('user_id', $user->id)
            ->where('statut', 'en_attente')
            ->exists();

        if ($demandeExistante) {
            return back()->with('error', 'Vous avez déjà une demande en attente de validation.');
        }

        try {
            $abonnement = \DB::transaction(function () use ($plan, $devis, $analyseLimites, $user) {
                $abonnement = Abonnement::create([
                    'user_id' => $user->id,
                    'plan_id' => $plan->id,
                    // Rien n'a été encaissé : le crédit a payé le prix plein.
                    'montant' => 0,
                    'periode' => $devis['periode'],
                    'statut'  => 'en_attente',
                    'metadata' => [
                        'boutique'      => $devis['nb_boutiques'] > 0,
                        'boutique_prix' => $devis['nb_boutiques'] > 0 ? 3900 : 0,
                        'nb_boutiques'  => $devis['nb_boutiques'],
                        'boutiques_ids' => $devis['boutiques_ids'],
                        'limites'       => [
                            'instituts_en_sommeil' => $analyseLimites['instituts']['excedent'],
                            'employes_en_sommeil'  => $analyseLimites['employes']['excedent'],
                            'features_perdues'     => $analyseLimites['features_perdues'],
                        ],
                        'activation_immediate' => true,
                        // Vaut ce que le crédit a payé : la mise à niveau
                        // suivante doit pouvoir reprendre ces jours.
                        'valeur_periode'       => $devis['valeur'],
                        'credit_mise_a_niveau' => [
                            'montant'              => $devis['credit_montant'],
                            'jours'                => $devis['credit_jours'],
                            'abonnement_source_id' => $devis['credit_abonnement_id'],
                            'plan_source'          => $devis['credit_plan_source'],
                            'prix_brut'            => $devis['total'],
                        ],
                    ],
                ]);

                app(\App\Services\AbonnementActivationService::class)->activer($abonnement);

                return $abonnement->fresh(['plan']);
            });
        } catch (\Throwable $e) {
            \Log::error('[Abonnement] Activation par crédit impossible', [
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'erreur'  => $e->getMessage(),
            ]);

            return back()->with('error', "L'activation n'a pas pu aboutir. Contactez le support en précisant votre crédit de mise à niveau.");
        }

        return redirect()->route('abonnement.plans')->with(
            'success',
            'Plan ' . $abonnement->plan->nom . ' activé immédiatement du '
            . $abonnement->debut_le->format('d/m/Y') . ' au ' . $abonnement->expire_le->format('d/m/Y')
            . ' — vos ' . \App\Helpers\TexteHelper::pluriel($devis['credit_jours'], 'jour restant', 'jours restants')
            . ' (' . number_format($devis['credit_montant'], 0, ',', ' ') . ' FCFA) ont couvert l\'intégralité du montant.'
        );
    }

    /**
     * Affiche la page de souscription complète pour un plan donné.
     */
    public function showSouscrire(Request $request, PlanAbonnement $plan)
    {
        if (!$plan->actif || $plan->slug === 'essai') {
            return redirect()->route('abonnement.plans')
                ->with('error', "Ce plan n'est pas disponible.");
        }

        $periode = $request->query('periode', 'mensuel');
        if (!in_array($periode, ['mensuel', 'trimestre', 'semestre', 'annuel', 'triennal'])) {
            $periode = 'mensuel';
        }

        $user = Auth::user();
        $abonnementActif = $user->abonnementActif;

        $demandeEnAttente = Abonnement::where('user_id', $user->id)
            ->where('statut', 'en_attente')
            ->with('plan')
            ->first();

        // Impact d'un éventuel changement de plan (rétrogradation) :
        // établissements/employés au-delà du quota + fonctionnalités perdues.
        $analyseLimites = app(\App\Services\PlanLimitesService::class)->analyser($plan, $user);

        // ── Facturation PAR établissement ─────────────────────────────────────
        // Les établissements qui passeront en sommeil sont exclus : il serait
        // incohérent de proposer de payer une boutique pour un établissement
        // que le plan ne permet plus d'exploiter.
        $idsEnSommeil = collect($analyseLimites['instituts']['liste'])->pluck('id')->all();

        $estRenouvellement = (bool) $abonnementActif;
        $etablissements = $user->mesInstituts()
            ->get()
            ->reject(fn ($i) => in_array($i->id, $idsEnSommeil, true))
            ->map(fn ($i) => [
                'id'         => $i->id,
                'nom'        => $i->nom,
                'slug'       => $i->slug,
                'ville'      => $i->ville,
                'optionActive' => $i->hasBoutiqueOption(),
                'enSommeil'  => (bool) $i->en_sommeil,
            ])
            ->values();

        // Prix pour la période sélectionnée
        $prixPlan       = $plan->prixEffectif($periode);
        $paymentMethods = PaymentMethod::active()->get();

        // Mise à niveau : les jours déjà payés et non consommés deviennent un
        // crédit déduit du montant à payer (voir AbonnementPeriodeService).
        $credit = $this->creditMiseANiveau($user, $plan);

        return view('dashboard.abonnement.souscrire', compact(
            'plan', 'periode', 'prixPlan',
            'abonnementActif', 'demandeEnAttente', 'user', 'paymentMethods',
            'estRenouvellement', 'etablissements', 'analyseLimites', 'credit'
        ));
    }

    public function souscrire(Request $request, PlanAbonnement $plan)
    {
        if (!$plan->actif || $plan->slug === 'essai') {
            return back()->with('error', "Ce plan n'est pas disponible.");
        }

        $request->validate([
            'periode'             => ['required', 'in:mensuel,trimestre,semestre,annuel,triennal'],
            'methode_paiement'    => ['nullable', 'string', 'in:geniuspay,bank_transfer'],
            'reference_transfert' => ['nullable', 'string', 'max:100'],
            'preuve_paiement'     => ['nullable', 'file', 'mimes:jpeg,png,jpg,webp,pdf', 'max:10240'],
            'confirmation_downgrade' => ['nullable', 'boolean'],
        ]);

        // ── Garde-fou de rétrogradation ─────────────────────────────────────
        // Une mise à niveau n'est jamais bloquée. Une rétrogradation qui réduit
        // les quotas ou retire des fonctionnalités exige une confirmation
        // explicite : l'utilisateur doit savoir ce qui passera en sommeil.
        $analyseLimites = app(\App\Services\PlanLimitesService::class)
            ->analyser($plan, Auth::user());

        if ($analyseLimites['impact'] && !$request->boolean('confirmation_downgrade')) {
            return back()->withInput()->with('error', $this->messageImpactLimites($analyseLimites));
        }

        $user  = Auth::user();
        // Prix du plan + option boutique − crédit de mise à niveau éventuel.
        $devis = $this->calculerDevis($request, $plan, $user);

        // ── Crédit intégral : rien à encaisser ────────────────────────────
        // Les jours déjà payés de l'abonnement en cours couvrent tout le
        // montant. Aucun moyen de paiement n'a de sens, et faire attendre une
        // validation manuelle reviendrait à bloquer un client qui a déjà payé.
        if ($devis['net'] <= 0) {
            return $this->activerParCredit($plan, $devis, $analyseLimites, $user);
        }

        $methodCode = $request->input('methode_paiement', 'bank_transfer');
        $method     = PaymentMethod::where('code', $methodCode)->where('is_active', true)->first();

        // Forcer bank_transfer si GeniusPay non disponible
        if ($methodCode === 'geniuspay' && !$method) {
            $methodCode = 'bank_transfer';
        }

        // ── Flux GeniusPay ────────────────────────────────────────────────
        if ($methodCode === 'geniuspay' && $method) {
            // L'analyse des limites est calculée plus haut : elle doit être
            // transmise, sinon la métadonnée « limites » de l'abonnement
            // explose (Undefined variable $analyseLimites → 500).
            return $this->souscrireViaGeniusPay($request, $plan, $method, $analyseLimites, $devis);
        }

        // ── Flux transfert bancaire (existant inchangé) ─────────────────────
        // Le justificatif n'est exigé que s'il reste quelque chose à payer.
        if ($devis['net'] > 0 && !$request->reference_transfert && !$request->hasFile('preuve_paiement')) {
            return back()->with('error', 'Veuillez fournir au moins la référence du transfert ou le reçu de paiement.');
        }

        $demandeExistante = Abonnement::where('user_id', $user->id)
            ->where('statut', 'en_attente')
            ->exists();

        if ($demandeExistante) {
            return back()->with('error', 'Vous avez déjà une demande en attente de validation.');
        }

        $preuvePath = $request->hasFile('preuve_paiement')
            ? $request->file('preuve_paiement')->store('preuves-paiement', 'public')
            : null;

        $metadata = [
            'boutique' => $devis['nb_boutiques'] > 0,
            'boutique_prix' => $devis['nb_boutiques'] > 0 ? 3900 : 0,
            'nb_boutiques' => $devis['nb_boutiques'],
            'boutiques_ids' => $devis['boutiques_ids'],
            // Valeur réelle de la période (prix + crédit sacrifié) : sert de
            // base à un crédit lors d'une mise à niveau ultérieure.
            'valeur_periode' => $devis['valeur'],
            'limites' => [
                'instituts_en_sommeil' => $analyseLimites['instituts']['excedent'],
                'employes_en_sommeil'  => $analyseLimites['employes']['excedent'],
                'features_perdues'     => $analyseLimites['features_perdues'],
            ],
        ];

        if ($devis['credit_montant'] > 0) {
            $metadata['credit_mise_a_niveau'] = [
                'montant'              => $devis['credit_montant'],
                'jours'                => $devis['credit_jours'],
                'abonnement_source_id' => $devis['credit_abonnement_id'],
                'plan_source'          => $devis['credit_plan_source'],
                'prix_brut'            => $devis['total'],
            ];
        }

        Abonnement::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'montant' => $devis['net'],
            'periode' => $devis['periode'],
            'statut' => 'en_attente',
            'reference_transfert' => $request->reference_transfert,
            'preuve_paiement' => $preuvePath,
            'metadata' => $metadata,
        ]);

        // Notifier tous les super-admins par email
        $superAdmins = User::where('role', 'super_admin')->get();
        $abonnement  = Abonnement::where('user_id', $user->id)
            ->where('statut', 'en_attente')
            ->with(['user', 'plan'])
            ->latest()
            ->first();

        foreach ($superAdmins as $admin) {
            Mail::to($admin->email)->send(new NouvelleDemandeAbonnement($abonnement));
        }
        \App\Services\NotificationService::notifyAdmins(
            'nouvelle_demande',
            '💳 Nouvelle demande — ' . ($abonnement?->plan?->nom ?? 'Plan'),
            ($user->prenom ?? $user->name) . ' attend la validation de son abonnement.',
            '/admin/abonnements?statut=en_attente'
        );
        try {
            app(\App\Services\PushNotificationService::class)->sendToAdmins(
                '💳 Nouvelle demande d\'abonnement',
                ($user->prenom ?? '') . ' (' . ($abonnement?->plan?->nom ?? 'Plan') . ') attend votre validation.',
                '/admin/abonnements?statut=en_attente'
            );
        } catch (\Throwable $e) { \Log::warning('[Push] ' . $e->getMessage()); }

        return redirect()->route('abonnement.plans')
            ->with('success', "Votre demande d'abonnement a été envoyée ! Elle sera validée sous 24h.");
    }

    /**
     * Ajouter l'option boutique à un abonnement existant
     */
    public function ajouterOptionBoutique(Request $request)
    {
        $user = Auth::user();
        $abo = $user->abonnementActif;

        // L'établissement concerné = établissement courant (session multi-instituts)
        $institut = Institut::find(session('current_institut_id', $user->institut_id));
        if (!$institut) {
            return back()->with('error', 'Établissement introuvable.');
        }

        // Vérifications de base
        if (!$abo || $abo->plan->slug === 'essai') {
            return back()->with('error', 'Action non disponible.');
        }

        if ($institut->hasBoutiqueOption()) {
            return back()->with('info', 'L\'option boutique est déjà activée sur cet établissement.');
        }

        // Vérifier qu'il n'y a pas déjà une demande en attente POUR CET ÉTABLISSEMENT
        $demandeExistante = Abonnement::where('user_id', $user->id)
            ->where('statut', 'en_attente')
            ->whereJsonContains('metadata->type', 'ajout_option_boutique')
            ->whereJsonContains('metadata->institut_id', $institut->id)
            ->exists();

        if ($demandeExistante) {
            return back()->with('error', 'Vous avez déjà une demande d\'ajout d\'option boutique en attente pour cet établissement.');
        }

        // Validation des données de paiement
        $request->validate([
            'methode_paiement'    => 'nullable|string|in:geniuspay,bank_transfer',
            'reference_transfert' => 'nullable|string|max:255',
            'preuve_paiement'     => 'nullable|file|mimes:jpeg,jpg,png,webp,pdf|max:10240',
        ]);

        $methodCode = $request->input('methode_paiement', 'bank_transfer');
        $method     = PaymentMethod::where('code', $methodCode)->where('is_active', true)->first();

        // ── Flux GeniusPay pour boutique ─────────────────────────────────────
        if ($methodCode === 'geniuspay' && $method) {
            return $this->activerBoutiqueViaGeniusPay($abo, $method, $institut);
        }

        // Au moins une preuve de paiement
        if (!$request->reference_transfert && !$request->hasFile('preuve_paiement')) {
            return back()->with('error', 'Veuillez fournir une référence de transfert ou un reçu de paiement.');
        }

        // Upload du reçu si présent
        $preuvePath = null;
        if ($request->hasFile('preuve_paiement')) {
            $preuvePath = $request->file('preuve_paiement')->store('abonnements/preuves', 'public');
        }

        // Calculer le prorata pour le reste de la période
        $joursRestants = max(1, $abo->joursRestants());
        $prixJournalier = 3900 / 30;
        $montantProrata = (int) round($prixJournalier * $joursRestants);

        // Créer une demande d'ajout d'option (en_attente)
        $nouvelAbo = Abonnement::create([
            'user_id'    => $user->id,
            'plan_id'    => $abo->plan_id,
            'montant'    => $montantProrata,
            'periode'    => 'option_boutique',
            'statut'     => 'en_attente',
            'reference_transfert' => $request->reference_transfert,
            'preuve_paiement' => $preuvePath,
            'metadata'   => [
                'type' => 'ajout_option_boutique',
                'abonnement_source_id' => $abo->id,
                'institut_id' => $institut->id,
                'boutique' => true,
                'boutique_prix' => 3900,
                'jours_restants' => $joursRestants,
            ],
        ]);

        // Notifier les super-admins
        $superAdmins = User::where('role', 'super_admin')->get();
        foreach ($superAdmins as $admin) {
            Mail::to($admin->email)->send(new \App\Mail\NouvelleDemandeAbonnement($nouvelAbo));
        }

        NotificationService::notifyAdmins(
            'nouvelle_demande',
            '🛍️ Ajout option boutique',
            ($user->prenom ?? $user->name) . ' demande à ajouter l\'option boutique en ligne (prorata ' . number_format($montantProrata, 0, ',', ' ') . ' F).',
            '/admin/abonnements?statut=en_attente'
        );

        try {
            app(\App\Services\PushNotificationService::class)->sendToAdmins(
                '🛍️ Ajout option boutique',
                ($user->prenom ?? '') . ' demande l\'option boutique (' . number_format($montantProrata, 0, ',', ' ') . ' F prorata).',
                '/admin/abonnements?statut=en_attente'
            );
        } catch (\Throwable $e) { \Log::warning('[Push] ' . $e->getMessage()); }

        return redirect()->route('dashboard.boutique.config.index')
            ->with('success', 'Demande d\'ajout de l\'option boutique envoyée ! Montant prorata : ' . number_format($montantProrata, 0, ',', ' ') . ' FCFA. Vous serez notifié dès la validation.');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Méthodes privées GeniusPay
    // ─────────────────────────────────────────────────────────────────────────

    private function souscrireViaGeniusPay(
        Request $request,
        PlanAbonnement $plan,
        PaymentMethod $method,
        array $analyseLimites,
        array $devis
    ) {
        $user    = Auth::user();
        $periode = $devis['periode'];
        // Montant réellement encaissé : le crédit de mise à niveau est déduit.
        $montant = $devis['net'];
        $nbBoutiques = $devis['nb_boutiques'];

        $metadata = [
            'boutique'       => $nbBoutiques > 0,
            'boutique_prix'  => $nbBoutiques > 0 ? 3900 : 0,
            'nb_boutiques'   => $nbBoutiques,
            'boutiques_ids'  => $devis['boutiques_ids'],
            'payment_method' => 'geniuspay',
            // Valeur réelle de la période (prix + crédit sacrifié).
            'valeur_periode' => $devis['valeur'],
            'limites'        => [
                'instituts_en_sommeil' => $analyseLimites['instituts']['excedent'],
                'employes_en_sommeil'  => $analyseLimites['employes']['excedent'],
                'features_perdues'     => $analyseLimites['features_perdues'],
            ],
        ];

        if ($devis['credit_montant'] > 0) {
            $metadata['credit_mise_a_niveau'] = [
                'montant'              => $devis['credit_montant'],
                'jours'                => $devis['credit_jours'],
                'abonnement_source_id' => $devis['credit_abonnement_id'],
                'plan_source'          => $devis['credit_plan_source'],
                'prix_brut'            => $devis['total'],
            ];
        }

        // Créer l'abonnement en_attente (sera activé auto par le webhook)
        $abonnement = Abonnement::create([
            'user_id'  => $user->id,
            'plan_id'  => $plan->id,
            'montant'  => $montant,
            'periode'  => $periode,
            'statut'   => 'en_attente',
            'metadata' => $metadata,
        ]);

        // Créer la transaction de paiement
        $transaction = PaymentTransaction::create([
            'id'                  => (string) \Illuminate\Support\Str::uuid(),
            'reference'           => PaymentTransaction::generateReference(),
            'user_id'             => $user->id,
            'institut_id'         => $user->institut_id,
            'abonnement_id'       => $abonnement->id,
            'type'                => $user->abonnementActif ? 'renouvellement' : 'abonnement',
            'amount'              => $montant,
            'net_amount'          => $montant,
            'currency'            => 'XOF',
            'payment_method_id'   => $method->id,
            'payment_method_code' => 'geniuspay',
            'status'              => 'pending',
            'metadata'            => [
                'plan_nom'     => $plan->nom,
                'periode'      => $periode,
                'nb_boutiques' => $nbBoutiques,
                'boutiques_ids'=> $devis['boutiques_ids'],
                'credit_mise_a_niveau' => $devis['credit_montant'],
                'prix_brut'    => $devis['total'],
            ],
        ]);

        try {
            $result = app(PaymentGatewayManager::class)->initiate($transaction, $method);
            return redirect($result['checkout_url']);
        } catch (\Throwable $e) {
            $transaction->update(['status' => 'failed']);
            $abonnement->delete();
            Log::error('[GeniusPay souscrire] ' . $e->getMessage());
            return back()->with('error', 'Erreur lors de la redirection vers GeniusPay. Veuillez réessayer ou utiliser le transfert bancaire.');
        }
    }

    private function activerBoutiqueViaGeniusPay(Abonnement $abo, PaymentMethod $method, ?Institut $institut = null)
    {
        $user           = Auth::user();
        $institut       = $institut ?? Institut::find(session('current_institut_id', $user->institut_id));
        $joursRestants  = max(1, $abo->joursRestants());
        $montantProrata = (int) round(3900 / 30 * $joursRestants);

        $transaction = PaymentTransaction::create([
            'id'                  => (string) \Illuminate\Support\Str::uuid(),
            'reference'           => PaymentTransaction::generateReference(),
            'user_id'             => $user->id,
            'institut_id'         => $institut?->id ?? $user->institut_id,
            'abonnement_id'       => $abo->id,
            'type'                => 'boutique_activation',
            'amount'              => $montantProrata,
            'net_amount'          => $montantProrata,
            'currency'            => 'XOF',
            'payment_method_id'   => $method->id,
            'payment_method_code' => 'geniuspay',
            'status'              => 'pending',
            'metadata'            => [
                'abonnement_source_id' => $abo->id,
                'institut_id'          => $institut?->id,
                'jours_restants'       => $joursRestants,
            ],
        ]);

        try {
            $result = app(PaymentGatewayManager::class)->initiate($transaction, $method);
            return redirect($result['checkout_url']);
        } catch (\Throwable $e) {
            $transaction->update(['status' => 'failed']);
            Log::error('[GeniusPay boutique] ' . $e->getMessage());
            return back()->with('error', 'Erreur lors de la redirection vers GeniusPay. Veuillez réessayer ou utiliser le transfert bancaire.');
        }
    }
}

