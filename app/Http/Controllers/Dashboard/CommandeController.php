<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Mail\CommandeStatutUpdatedClient;
use App\Models\Commande;
use App\Models\Institut;
use App\Models\Vente;
use App\Models\VenteItem;
use App\Services\CommandeService;
use App\Services\StockInsuffisantException;
use App\Support\FragmentCommande;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class CommandeController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private CommandeService $service) {}
    /**
     * Liste des commandes
     */
    public function index(Request $request)
    {
        // Filtres et recherche du gérant : rafraîchis en AJAX (fragment de la
        // liste seule), sans rechargement de la page.
        if ($request->expectsJson()) {
            return response()->json(FragmentCommande::chargeFiltres($request));
        }

        return view('dashboard.boutique.commandes.index', FragmentCommande::donneesIndex($request));
    }

    /** Kanban des commandes en cours (glisser une carte = même action serveur). */
    public function kanban(Request $request)
    {
        return view('dashboard.boutique.commandes.kanban', FragmentCommande::donneesKanban($request));
    }

    /**
     * Feuille de tournée du jour : commandes à livrer groupées par créneau,
     * et retraits en boutique à part.
     */
    public function tournee(Request $request)
    {
        $institutId = session('current_institut_id', auth()->user()->institut_id);

        $date = $request->filled('date')
            ? \Illuminate\Support\Carbon::parse($request->date)->toDateString()
            : now()->toDateString();

        $commandes = Commande::where('institut_id', $institutId)
            ->with(['items'])
            ->whereIn('statut', ['acceptee', 'en_preparation', 'en_livraison'])
            ->whereDate('date_livraison_prevue', $date)
            ->orderBy('creneau_livraison')
            ->orderBy('created_at')
            ->get();

        $livraisons = $commandes->filter(fn ($c) => ! $c->estRetrait());
        $retraits = $commandes->filter(fn ($c) => $c->estRetrait());

        // Une section par plage fixe, plus celles des créneaux non précisés.
        $parCreneau = collect(Commande::CRENEAUX_LIVRAISON)
            ->mapWithKeys(fn ($creneau) => [$creneau => $livraisons->where('creneau_livraison', $creneau)->values()]);

        $parCreneau['Non précisé'] = $livraisons
            ->filter(fn ($c) => blank($c->creneau_livraison))
            ->values();

        return view('dashboard.boutique.commandes.tournee', [
            'date' => $date,
            'parCreneau' => $parCreneau,
            'retraits' => $retraits->values(),
            'total' => $commandes->count(),
        ]);
    }

    /**
     * Invalide les compteurs mis en cache (liste + tableau de bord).
     * Sans cela, les indicateurs restaient faux pendant plusieurs minutes.
     */
    private function oublierCaches(?string $institutId = null): void
    {
        $institutId = $institutId ?: session('current_institut_id', auth()->user()?->institut_id);

        if (! $institutId) {
            return;
        }

        Cache::forget("cmd_stats:{$institutId}");
        DashboardController::purgerCache($institutId);
    }

    /**
     * Afficher les détails d'une commande
     */
    public function show(Commande $commande)
    {
        $this->authorize('view', $commande);

        return view('dashboard.boutique.commandes.show', FragmentCommande::donnees($commande));
    }

    /**
     * Réponse commune aux mutations : fragment de la fiche, ou fragment de la
     * liste quand l'action vient de la liste (`data-fragment="index"`).
     */
    private function repondre(Request $request, Commande $commande, string $message): \Symfony\Component\HttpFoundation\Response
    {
        if (! $request->expectsJson()) {
            return back()->with('success', $message);
        }

        if ($request->input('fragment') === 'index') {
            return response()->json(FragmentCommande::chargeIndex($request, $message, [
                'type' => 'commande',
                'id' => $commande->id,
                'etat' => 'modifiee',
            ]));
        }

        if ($request->input('fragment') === 'kanban') {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'html' => view('dashboard.boutique.commandes._kanban', FragmentCommande::donneesKanban($request))->render(),
                'cible' => ['type' => 'commande', 'id' => $commande->id, 'etat' => 'modifiee'],
            ]);
        }

        return response()->json(FragmentCommande::charge($commande->fresh(), $message));
    }

    /** Refus métier : 422 en JSON (message dans le bandeau), redirection sinon. */
    private function refuser(Request $request, string $message): \Symfony\Component\HttpFoundation\Response
    {
        return $request->expectsJson() ? FragmentCommande::refus($message) : back()->with('error', $message);
    }

    /**
     * Mettre à jour le statut d'une commande
     */
    public function updateStatut(Request $request, Commande $commande)
    {
        $this->authorize('update', $commande);

        // Un refus ou une annulation doit être motivé : le client voit ce motif
        // sur son suivi, le gérant garde la trace.
        $motifs = \App\Models\Commande::MOTIFS_ANNULATION;

        $data = $request->validate([
            'statut' => 'required|in:nouvelle,acceptee,en_preparation,en_livraison,livree,annulee,refusee',
            'motif' => 'required_if:statut,refusee,annulee|nullable|string|max:255',
            'motif_autre' => 'nullable|string|max:255',
        ], [
            'motif.required_if' => 'Merci d\'indiquer le motif de ce refus ou de cette annulation.',
        ]);

        $motif = null;
        if (in_array($data['statut'], ['annulee', 'refusee'], true)) {
            $motif = trim((string) ($data['motif'] ?? ''));
            if ($motif === 'Autre') {
                $motif = trim((string) ($data['motif_autre'] ?? '')) ?: 'Autre';
            }
        }

        $ancienStatut = $commande->statut;
        $nouveauStatut = $data['statut'];

        // Validation des transitions de statut
        $transitionsValides = [
            'nouvelle' => ['acceptee', 'refusee', 'annulee'],
            'acceptee' => ['en_preparation', 'annulee'],
            'en_preparation' => ['en_livraison', 'annulee'],
            'en_livraison' => ['livree'],
            'livree' => [],
            'annulee' => [],
            'refusee' => [],
        ];

        if (!in_array($nouveauStatut, $transitionsValides[$ancienStatut] ?? [])) {
            return $this->refuser($request, 'Cette transition de statut n\'est pas autorisée.');
        }

        try {
            if ($nouveauStatut === 'acceptee') {
                // Le stock est réservé dès l'acceptation : plus de survente
                // entre l'acceptation et la livraison.
                $this->service->reserverStock($commande);
                $commande->changerStatut($nouveauStatut);
            } elseif (in_array($nouveauStatut, ['annulee', 'refusee'], true)) {
                $this->service->annuler($commande, $nouveauStatut, $motif, 'admin');
            } else {
                $commande->changerStatut($nouveauStatut);
            }
        } catch (StockInsuffisantException $e) {
            return $this->refuser($request, $e->getMessage());
        }

        // Envoyer un email au client
        try {
            if ($commande->client_email) {
                Mail::to($commande->client_email)
                    ->send(new CommandeStatutUpdatedClient($commande));
            }
        } catch (\Exception $e) {
            \Log::error('Erreur envoi email statut commande: ' . $e->getMessage());
        }

        // Commande livrée : demande d'avis produit (un seul envoi).
        if ($nouveauStatut === 'livree') {
            app(\App\Services\DemandeAvisService::class)->envoyerSiLivre($commande->fresh());
        }

        $this->oublierCaches($commande->institut_id);

        return $this->repondre($request, $commande, 'Statut de la commande mis à jour avec succès.');
    }

    /**
     * Marquer une commande comme payée et créer la vente automatiquement
     */
    public function marquerPayee(Request $request, Commande $commande)
    {
        $this->authorize('update', $commande);

        if (!$commande->peutEtreMarqueePayee()) {
            return $this->refuser($request, 'Cette commande ne peut pas être marquée comme payée.');
        }

        if (! $commande->stockReserve()) {
            // Commande acceptée avant la réservation du stock : on vérifie la
            // disponibilité avant de facturer.
            foreach ($commande->items as $item) {
                if ($item->produit && $item->produit->stock < $item->quantite) {
                    return $this->refuser($request, "Stock insuffisant pour {$item->produit->nom} : la commande ne peut pas être encaissée.");
                }
            }
        }

        try {
            $this->service->encaisser($commande);

            $this->oublierCaches($commande->institut_id);

            // Envoyer l'événement Purchase au Pixel Facebook
            \App\Jobs\SendFacebookPurchaseEvent::dispatch($commande);

            return $this->repondre($request, $commande, 'Commande marquée comme payée et vente créée avec succès.');

        } catch (\Throwable $e) {
            return $this->refuser($request, 'Erreur lors de la création de la vente : ' . $e->getMessage());
        }
    }

    /**
     * Mettre à jour les notes admin d'une commande
     */
    public function updateNotes(Request $request, Commande $commande)
    {
        $this->authorize('update', $commande);

        $data = $request->validate([
            'notes_admin' => 'nullable|string|max:5000',
        ]);

        $commande->update($data);

        return $this->repondre($request, $commande, 'Notes mises à jour avec succès.');
    }

    /**
     * Mettre à jour une commande avant acceptation (modifier quantités, zone, retirer articles)
     */
    public function update(Request $request, Commande $commande)
    {
        $this->authorize('update', $commande);

        if ($commande->statut !== 'nouvelle') {
            return $this->refuser($request, 'Seules les commandes en statut "nouvelle" peuvent être modifiées.');
        }

        $data = $request->validate([
            'frais_livraison' => 'nullable|integer|min:0',
            'zone_index' => 'nullable|integer|min:0',
            'items' => 'required|array',
            'items.*.id' => 'required|string',
            'items.*.quantite' => 'required|integer|min:0|max:999',
            'items.*.supprimer' => 'nullable',
            'date_livraison_prevue' => 'nullable|date',
            'creneau_livraison' => 'nullable|string|max:40',
        ]);

        try {
            DB::beginTransaction();

            $sousTotal = 0;

            foreach ($data['items'] as $itemData) {
                $cmdItem = $commande->items()->find($itemData['id']);
                if (!$cmdItem) continue;

                if (($itemData['supprimer'] ?? null) == '1' || (int)$itemData['quantite'] === 0) {
                    $cmdItem->delete();
                    continue;
                }

                $qte = (int) $itemData['quantite'];
                $cmdItem->update([
                    'quantite' => $qte,
                    'sous_total' => $cmdItem->prix_snapshot * $qte,
                ]);
            }

            // Le sous-total est recalculé sur *toutes* les lignes restantes :
            // une ligne absente du formulaire (page périmée) ne doit pas
            // disparaître du montant.
            $sousTotal = (int) $commande->items()->sum('sous_total');

            // Calculer les frais selon la zone
            $zones = is_array($commande->institut->boutique_zones_livraison) ? $commande->institut->boutique_zones_livraison : [];
            $fraisLivraison = $data['frais_livraison'] ?? $commande->frais_livraison;
            if (isset($data['zone_index']) && isset($zones[$data['zone_index']])) {
                $fraisLivraison = (int)($zones[$data['zone_index']]['frais'] ?? $fraisLivraison);
            }

            $total = $sousTotal + $fraisLivraison;

            // Vérifier qu'il reste au moins un article
            if ($commande->items()->count() === 0) {
                // ValidationException : 422 avec l'erreur sur le champ `items`
                // (le catch ci-dessous annule la transaction).
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items' => 'Vous ne pouvez pas retirer tous les articles.',
                ]);
            }

            $commande->update([
                'sous_total' => $sousTotal,
                'frais_livraison' => $fraisLivraison,
                'total' => $total,
                'date_livraison_prevue' => $data['date_livraison_prevue'] ?? $commande->date_livraison_prevue,
                'creneau_livraison' => $data['creneau_livraison'] ?? $commande->creneau_livraison,
            ]);

            DB::commit();

            $this->oublierCaches($commande->institut_id);

            return $this->repondre($request, $commande, 'Commande mise à jour avec succès.');

        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->refuser($request, 'Erreur lors de la mise à jour : ' . $e->getMessage());
        }
    }

    /**
     * Supprimer une commande (uniquement si annulée ou refusée)
     */
    public function destroy(Request $request, Commande $commande)
    {
        $this->authorize('delete', $commande);

        if (!in_array($commande->statut, ['annulee', 'refusee'])) {
            return $this->refuser($request, 'Seules les commandes annulées ou refusées peuvent être supprimées.');
        }

        $numero = $commande->numero;
        $institutId = $commande->institut_id;
        $commande->delete();

        $this->oublierCaches($institutId);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => "Commande {$numero} supprimée avec succès.",
                'redirect' => route('dashboard.boutique.commandes.index'),
            ]);
        }

        return redirect()->route('dashboard.boutique.commandes.index')
            ->with('success', "Commande {$numero} supprimée avec succès.");
    }

    /**
     * Actions groupées depuis la liste : accepter ou refuser plusieurs
     * commandes en une fois (le cas d'usage du matin).
     */
    public function actionsGroupees(Request $request)
    {
        $data = $request->validate([
            'ids'    => 'required|array|min:1',
            'ids.*'  => 'string',
            'action' => 'required|in:accepter,refuser',
        ]);

        $institutId = session('current_institut_id', auth()->user()->institut_id);

        $commandes = Commande::where('institut_id', $institutId)
            ->whereIn('id', $data['ids'])
            ->get();

        $traitees = 0;
        $erreurs  = [];

        foreach ($commandes as $commande) {
            $this->authorize('update', $commande);

            if ($commande->statut !== 'nouvelle') {
                continue;
            }

            try {
                if ($data['action'] === 'accepter') {
                    $this->service->reserverStock($commande);
                    $commande->changerStatut('acceptee');
                } else {
                    $this->service->annuler($commande, 'refusee', null, 'admin');
                }

                $traitees++;
            } catch (StockInsuffisantException $e) {
                $erreurs[] = $commande->numero . ' : ' . $e->getMessage();
            }
        }

        $this->oublierCaches($institutId);

        if ($erreurs !== []) {
            $message = $traitees . ' commande(s) traitée(s). '
                . \App\Helpers\TexteHelper::pluriel(count($erreurs), 'échec', 'échecs')
                . ' : ' . implode(' · ', $erreurs);

            return $request->expectsJson()
                ? response()->json(FragmentCommande::chargeIndex($request, $message) + ['ok' => true])
                : back()->with('error', $message);
        }

        // `pluriel()` préfixe déjà le nombre (« 1 commande traitée »).
        $message = \App\Helpers\TexteHelper::pluriel($traitees, 'commande traitée', 'commandes traitées') . '.';

        if ($request->expectsJson()) {
            return response()->json(FragmentCommande::chargeIndex($request, $message));
        }

        return back()->with('success', $message);
    }

    /** Bon de livraison imprimable. */
    public function bonLivraison(Commande $commande)
    {
        $this->authorize('view', $commande);

        $commande->load(['items', 'client', 'institut']);

        $pdf = Pdf::loadView('pdf.bon-livraison', compact('commande'))
            ->setPaper('a4', 'portrait');

        return $pdf->stream("bon-livraison-{$commande->numero}.pdf");
    }

    /**
     * Compter les nouvelles commandes (pour polling temps réel)
     */
    public function countNouvelles()
    {
        $institutId = session('current_institut_id', auth()->user()->institut_id);
        $count = Commande::where('institut_id', $institutId)->nouvelles()->count();

        // Restaurant : le badge « Commandes » de la sidebar ne compte que les
        // commandes en ligne reçues à accepter (mêmes chiffres que la sidebar).
        $restaurant = auth()->user()->institutActif?->moduleMetier() === 'restaurant'
            ? app(\App\Services\RestaurantEnLigneService::class)->nombreAValider($institutId)
            : null;

        return response()->json(['count' => $count, 'restaurant' => $restaurant]);
    }

    /**
     * Exporter les commandes en CSV
     */
    public function export(Request $request)
    {
        $institutId = session('current_institut_id', auth()->user()->institut_id);

        $query = Commande::where('institut_id', $institutId)
            ->with('items')
            ->orderBy('created_at', 'desc');

        // Mêmes filtres que la liste (statut, période, tournée, créneau, mode).
        $institut = Institut::find($institutId);
        $zones = is_array($institut?->boutique_zones_livraison) ? $institut->boutique_zones_livraison : [];
        FragmentCommande::appliquerFiltres($query, $request, $zones);

        $commandes = $query->get();

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="commandes-' . now()->format('Y-m-d') . '.csv"',
        ];

        $callback = function () use ($commandes) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8
            fputcsv($file, ['N\u00b0 Commande', 'Date', 'Client', 'Téléphone', 'Email', 'Mode de réception', 'Adresse', 'Date livraison', 'Créneau', 'Produits', 'Sous-total', 'Code promo', 'Remise', 'Livraison', 'Total', 'Statut', 'Payée', 'Mode paiement', 'Notes client'], ';');

            foreach ($commandes as $cmd) {
                $produits = $cmd->items->map(fn($i) => $i->quantite . 'x ' . $i->nom_snapshot)->implode(' | ');
                fputcsv($file, [
                    $cmd->numero,
                    $cmd->created_at->format('d/m/Y H:i'),
                    $cmd->client_prenom . ' ' . $cmd->client_nom,
                    $cmd->client_telephone,
                    $cmd->client_email ?? '',
                    $cmd->libelleModeReception(),
                    $cmd->client_adresse ?? '',
                    $cmd->date_livraison_prevue ? $cmd->date_livraison_prevue->format('d/m/Y') : '',
                    $cmd->creneau_livraison ?? '',
                    $produits,
                    $cmd->sous_total,
                    $cmd->code_promo ?? '',
                    $cmd->remise ?? 0,
                    $cmd->frais_livraison,
                    $cmd->total,
                    $cmd->statut,
                    $cmd->payee ? 'Oui' : 'Non',
                    $cmd->mode_paiement ?? 'cash',
                    $cmd->notes_client ?? '',
                ], ';');
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Générer la facture PDF d'une commande
     */
    public function facturePdf(Commande $commande)
    {
        $this->authorize('view', $commande);

        $commande->load(['items', 'client', 'institut']);

        $pdf = Pdf::loadView('pdf.facture-commande', compact('commande'))
            ->setPaper('a4', 'portrait');

        return $pdf->stream("facture-{$commande->numero}.pdf");
    }
}
