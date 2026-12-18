<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Credit;
use App\Models\Depense;
use App\Models\Vente;
use App\Models\VenteItem;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use App\Support\FragmentDepenses;
use App\Support\FragmentFinances;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class FinanceController extends Controller
{
    public function index(Request $request)
    {
        return view('dashboard.finances.index', FragmentFinances::donnees($request));
    }

    public function store(Request $request)
    {
        $donnees = $this->validerDepense($request);
        $donnees['user_id'] = Auth::id();

        $fichier = $this->enregistrerJustificatif($request);
        if ($fichier) {
            $donnees['justificatif_fichier'] = $fichier;
        }

        $depense = Depense::create($donnees);

        // Sans cette purge, le bénéfice du tableau de bord reste figé sur
        // l'ancienne valeur pendant les cinq minutes du cache.
        DashboardController::purgerCache();

        if ($request->expectsJson()) {
            return response()->json(
                $request->input('fragment') === 'finances'
                    ? FragmentFinances::charge($request, 'Dépense enregistrée.', $depense->id, 'nouvelle')
                    : FragmentDepenses::charge('Dépense enregistrée.', $depense->id, 'nouvelle')
            );
        }

        return back()->with('success', 'Dépense enregistrée.');
    }

    public function update(Request $request, Depense $depense)
    {
        $donnees = $this->validerDepense($request);

        $fichier = $this->enregistrerJustificatif($request);
        if ($fichier) {
            // Remplacer une pièce jointe ne doit pas laisser l'ancienne sur
            // le disque : elle resterait accessible sans être rattachée.
            $this->supprimerFichier($depense->justificatif_fichier);
            $donnees['justificatif_fichier'] = $fichier;
        }

        $depense->update($donnees);
        DashboardController::purgerCache();

        if ($request->expectsJson()) {
            return response()->json(
                $request->input('fragment') === 'finances'
                    ? FragmentFinances::charge($request, 'Dépense mise à jour.', $depense->id)
                    : FragmentDepenses::charge('Dépense mise à jour.', $depense->id)
            );
        }

        return back()->with('success', 'Dépense mise à jour.');
    }

    public function destroy(Request $request, Depense $depense)
    {
        $this->supprimerFichier($depense->justificatif_fichier);
        $depense->delete();
        DashboardController::purgerCache();

        if ($request->expectsJson()) {
            return response()->json(
                $request->input('fragment') === 'finances'
                    ? FragmentFinances::charge($request, 'Dépense supprimée.')
                    : FragmentDepenses::charge('Dépense supprimée.')
            );
        }

        return back()->with('success', 'Dépense supprimée.');
    }

    /**
     * Règles communes à la création et à la modification d'une dépense.
     *
     * `justificatif` porte la référence écrite (« Reçu n° 412 – Boutique
     * Adjamé »), `justificatif_fichier` la photo ou le PDF du reçu.
     *
     * @return array<string, mixed>
     */
    private function validerDepense(Request $request): array
    {
        $donnees = $request->validate([
            'description'          => ['required', 'string', 'max:255'],
            'categorie'            => ['required', 'in:loyer,salaires,fournitures,produits,equipement,marketing,autres'],
            'montant'              => ['required', 'integer', 'min:1'],
            'date'                 => ['required', 'date'],
            'notes'                => ['nullable', 'string', 'max:500'],
            'justificatif'         => ['nullable', 'string', 'max:255'],
            'justificatif_fichier' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], [
            'justificatif_fichier.mimes' => 'Le justificatif doit être une image (JPG, PNG, WEBP) ou un PDF.',
            'justificatif_fichier.max'   => 'Le justificatif ne doit pas dépasser 5 Mo.',
        ]);

        // validate() renvoie l'objet UploadedFile : il ne doit jamais arriver
        // tel quel dans le modèle, on le remplace par son chemin de stockage.
        unset($donnees['justificatif_fichier']);

        return $donnees;
    }

    private function enregistrerJustificatif(Request $request): ?string
    {
        if (! $request->hasFile('justificatif_fichier')) {
            return null;
        }

        $institutId = session('current_institut_id', Auth::user()->institut_id);

        return $request->file('justificatif_fichier')->store('justificatifs/' . $institutId, 'public');
    }

    private function supprimerFichier(?string $chemin): void
    {
        if (filled($chemin) && \Illuminate\Support\Facades\Storage::disk('public')->exists($chemin)) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($chemin);
        }
    }

    /** Page depenses pour les employes (depenses personnelles uniquement) */
    public function depenses(Request $request)
    {
        return view('dashboard.finances.depenses', FragmentDepenses::donnees());
    }

    public function rapport(Request $request)
    {
        $debut = $request->input('debut', now()->startOfMonth()->toDateString());
        $fin = $request->input('fin', now()->toDateString());

        // Toutes les ventes validées, y compris les crédits en cours.
        $ventes = Vente::with('client', 'items')
            ->where('statut', 'validee')
            ->whereDate('created_at', '>=', $debut)
            ->whereDate('created_at', '<=', $fin)
            ->latest()
            ->get();

        $depenses = Depense::whereDate('date', '>=', $debut)
            ->whereDate('date', '<=', $fin)
            ->latest('date')
            ->get();

        // Même chaîne de calcul que l'écran : CA − marchandises − dépenses.
        $institutId = session('current_institut_id', Auth::user()->institut_id);
        $resultatRapport = app(\App\Services\FinanceService::class)->resultat(
            $institutId,
            \Carbon\Carbon::parse($debut)->startOfDay(),
            \Carbon\Carbon::parse($fin)->endOfDay()
        );

        $revenus       = $resultatRapport['ca'];
        $totalDepenses = $resultatRapport['depenses'];
        $benefice      = $resultatRapport['resultat'];

        return view('dashboard.finances.rapport', compact(
            'ventes', 'depenses', 'revenus', 'totalDepenses', 'benefice', 'debut', 'fin',
            'resultatRapport'
        ));
    }

    public function exportVentes(Request $request)
    {
        $debut = $request->input('debut', now()->startOfMonth()->toDateString());
        $fin = $request->input('fin', now()->toDateString());

        $ventes = Vente::with('client')
            ->where('statut', 'validee')
            ->whereDate('created_at', '>=', $debut)
            ->whereDate('created_at', '<=', $fin)
            ->where(function ($q) {
                $q->where('mode_paiement', '!=', 'credit')
                  ->orWhere('montant_paye', '>', 0);
            })
            ->latest()
            ->get();

        $headers = ['Numéro', 'Date', 'Client', 'Total (FCFA)', 'Mode Paiement', 'Statut'];
        $rows = $ventes->map(fn($v) => [
            $v->numero,
            $v->created_at->format('d/m/Y H:i'),
            $v->client?->nom_complet ?? 'Anonyme',
            $v->mode_paiement === 'credit' ? $v->montant_paye : $v->total,
            $v->mode_paiement,
            $v->statut,
        ]);

        return response()->streamDownload(function () use ($headers, $rows) {
            $f = fopen('php://output', 'w');
            fputcsv($f, $headers, ';');
            foreach ($rows as $row) {
                fputcsv($f, $row, ';');
            }
            fclose($f);
        }, "ventes-{$debut}_{$fin}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportDepenses(Request $request)
    {
        $debut = $request->input('debut', now()->startOfMonth()->toDateString());
        $fin = $request->input('fin', now()->toDateString());

        $depenses = Depense::whereDate('date', '>=', $debut)
            ->whereDate('date', '<=', $fin)
            ->latest('date')
            ->get();

        $headers = ['Date', 'Description', 'Catégorie', 'Montant (FCFA)', 'Référence justificatif', 'Pièce jointe'];
        $rows = $depenses->map(fn($d) => [
            $d->date->format('d/m/Y'),
            $d->description,
            Depense::categorieLabel($d->categorie),
            $d->montant,
            $d->justificatif ?? '',
            $d->justificatif_url ?? '',
        ]);

        return response()->streamDownload(function () use ($headers, $rows) {
            $f = fopen('php://output', 'w');
            fputcsv($f, $headers, ';');
            foreach ($rows as $row) {
                fputcsv($f, $row, ';');
            }
            fclose($f);
        }, "depenses-{$debut}_{$fin}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportPdf(Request $request)
    {
        $debut = $request->input('debut', now()->startOfMonth()->toDateString());
        $fin = $request->input('fin', now()->toDateString());

        $ventes = Vente::with('client')
            ->where('statut', 'validee')
            ->whereDate('created_at', '>=', $debut)
            ->whereDate('created_at', '<=', $fin)
            ->where(function ($q) {
                $q->where('mode_paiement', '!=', 'credit')
                  ->orWhere('montant_paye', '>', 0);
            })
            ->latest()
            ->get();

        $depenses = Depense::whereDate('date', '>=', $debut)
            ->whereDate('date', '<=', $fin)
            ->latest('date')
            ->get();

        $ca = $ventes->sum(fn ($v) => $v->mode_paiement === 'credit' ? $v->montant_paye : $v->total);
        $depenses_total = $depenses->sum('montant');
        $benefice = $ca - $depenses_total;
        $nbVentes = $ventes->count();
        $institut = auth()->user()->institut;
        $dateDebut = \Carbon\Carbon::parse($debut);
        $dateFin = \Carbon\Carbon::parse($fin);

        $repartitionPaiement = $ventes->groupBy('mode_paiement')->map(fn($group) => [
            'count' => $group->count(),
            'total' => $group->sum('total'),
        ]);

        $pdf = Pdf::loadView('pdf.rapport-financier', compact(
            'ventes', 'depenses', 'ca', 'depenses_total', 'benefice',
            'nbVentes', 'repartitionPaiement', 'dateDebut', 'dateFin', 'institut'
        ));

        return $pdf->download("rapport-financier-{$debut}_{$fin}.pdf");
    }

    private function getPeriode(string $periode, Request $request): array
    {
        return match($periode) {
            'jour', 'today' => [now()->toDateString(), now()->toDateString()],
            'semaine', 'week' => [now()->startOfWeek()->toDateString(), now()->endOfWeek()->toDateString()],
            'mois', 'month' => [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()],
            'trimestre' => [now()->firstOfQuarter()->toDateString(), now()->lastOfQuarter()->toDateString()],
            'annee' => [now()->startOfYear()->toDateString(), now()->endOfYear()->toDateString()],
            'custom' => [
                $request->input('debut', now()->startOfMonth()->toDateString()),
                $request->input('fin', now()->endOfMonth()->toDateString()),
            ],
            default => [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()],
        };
    }
}
