<?php
namespace App\Http\Controllers\Dashboard;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Devis;
use App\Support\FragmentDevis;
use App\Models\DevisItem;
use App\Services\DevisService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class DevisController extends Controller
{
    public function index(Request $request)
    {
        $institutId = session('current_institut_id', Auth::user()->institut_id);
        $statut = $request->input('statut', '');
        $search = trim((string) $request->input('search', ''));

        $query = Devis::where('institut_id', $institutId)->with(['client','createur'])->latest('date_creation');
        if ($statut !== '') $query->where('statut', $statut);
        if ($search !== '') {
            $query->where(function($q) use ($search) {
                $q->where('numero','like',"%{$search}%")
                  ->orWhere('client_nom','like',"%{$search}%")
                  ->orWhere('client_prenom','like',"%{$search}%")
                  ->orWhere('client_telephone','like',"%{$search}%");
            });
        }
        $devis = $query->paginate(20)->withQueryString();
        $stats = Cache::remember("devis_stats:{$institutId}", now()->addMinutes(5), function () use ($institutId) {
            $row = Devis::where('institut_id', $institutId)
                ->selectRaw("SUM(CASE WHEN statut IN('brouillon','envoye') THEN 1 ELSE 0 END) as en_cours, COALESCE(SUM(CASE WHEN statut IN('brouillon','envoye') THEN total_ttc ELSE 0 END),0) as total_ttc, SUM(CASE WHEN statut='accepte' THEN 1 ELSE 0 END) as acceptes, SUM(CASE WHEN statut='expire' THEN 1 ELSE 0 END) as expires")
                ->first();
            return [
                'en_cours'  => (int) $row->en_cours,
                'total_ttc' => (int) $row->total_ttc,
                'acceptes'  => (int) $row->acceptes,
                'expires'   => (int) $row->expires,
            ];
        });
        return view('dashboard.devis-factures.index', compact('devis','stats','statut','search'))->with('tab','devis');
    }

    public function create()
    {
        $institutId = session('current_institut_id', Auth::user()->institut_id);
        $allClients = Client::where('institut_id', $institutId)
            ->orderBy('nom')
            ->get()
            ->map(fn($c) => [
                'id'        => $c->id,
                'prenom'    => $c->prenom,
                'nom'       => $c->nom,
                'nom_affichage' => $c->nom_affichage,
                'telephone' => $c->telephone,
                'email'     => $c->email,
                'adresse'   => $c->adresse,
                'initiale'  => strtoupper(substr($c->prenom ?: $c->nom, 0, 1)),
                'search'    => $c->cle_recherche,
            ]);

        // Catalogue : prestations + produits existants
        $prestations = \App\Models\Prestation::where('institut_id', $institutId)->where('actif', true)
            ->orderBy('nom')->get(['id', 'nom', 'prix'])
            ->map(fn($p) => ['id' => 'p_'.$p->id, 'type' => 'prestation', 'designation' => $p->nom, 'prix' => $p->prix, 'search' => strtolower($p->nom)]);
        $produits = \App\Models\Produit::where('institut_id', $institutId)->where('actif', true)
            ->orderBy('nom')->get(['id', 'nom', 'prix_vente'])
            ->map(fn($p) => ['id' => 'prod_'.$p->id, 'type' => 'produit', 'designation' => $p->nom, 'prix' => $p->prix_vente, 'search' => strtolower($p->nom)]);
        $catalogue = $prestations->concat($produits)->values();

        return view('dashboard.devis-factures.devis.create', compact('allClients', 'catalogue'))
            ->with('duplicateData', session('duplicate_devis'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'client_id' => 'nullable|uuid|exists:clients,id',
            'client_prenom' => 'required_without:client_id|string|max:100',
            'client_nom' => 'required_without:client_id|string|max:100',
            'client_email' => 'nullable|email|max:255',
            'client_telephone' => 'nullable|string|max:30',
            'client_adresse' => 'nullable|string|max:500',
            'date_creation' => 'required|date',
            'date_expiration' => 'required|date|after:date_creation',
            'notes' => 'nullable|string|max:5000',
            'conditions' => 'nullable|string|max:5000',
            'titre' => 'nullable|string|max:200',
            'tva_applicable' => 'boolean',
            'tva_taux' => 'nullable|numeric|min:0|max:100',
            'remise_globale_type' => 'nullable|in:pourcentage,montant_fixe',
            'remise_globale_valeur' => 'nullable|integer|min:0',
            'lignes' => 'required|json',
        ]);
        $lignes = json_decode($data['lignes'], true);
        if (empty($lignes)) return back()->withInput()->withErrors(['lignes' => 'Ajoutez au moins une ligne.']);
        [$sousTotal, $remise, $totalHT, $tva, $totalTTC, $lignes] = DevisService::calculerTotaux($lignes, $data);
        if ($totalTTC <= 0) return back()->withInput()->withErrors(['lignes' => 'Le montant total doit être supérieur à 0 F.']);
        $clientId = $data['client_id'] ?? null;
        // Si un client existant est sélectionné, récupérer ses infos pour le snapshot
        if ($clientId) {
            $client = Client::find($clientId);
            if ($client) {
                $data['client_prenom'] = $data['client_prenom'] ?? $client->prenom;
                $data['client_nom'] = $data['client_nom'] ?? $client->nom;
                $data['client_telephone'] = $data['client_telephone'] ?? $client->telephone;
                $data['client_email'] = $data['client_email'] ?? $client->email;
                $data['client_adresse'] = $data['client_adresse'] ?? $client->adresse;
            }
        } elseif (!$clientId && !empty($data['client_telephone'])) {
            // Vérifier si un client existe déjà avec le même téléphone ou email
            $existing = Client::where('institut_id', session('current_institut_id', Auth::user()->institut_id))
                ->where(function ($q) use ($data) {
                    $q->where('telephone', $data['client_telephone']);
                    if (!empty($data['client_email'])) {
                        $q->orWhere('email', $data['client_email']);
                    }
                })->first();
            if ($existing) {
                $clientId = $existing->id;
            } else {
                $client = Client::create([
                    'telephone' => $data['client_telephone'],
                    'institut_id' => session('current_institut_id', Auth::user()->institut_id),
                    'prenom' => $data['client_prenom'] ?? '',
                    'nom' => $data['client_nom'] ?? '',
                    'email' => $data['client_email'] ?? null,
                ]);
                $clientId = $client->id;
            }
        }
        $devis = Devis::create([
            'institut_id' => session('current_institut_id', Auth::user()->institut_id),
            'client_id' => $clientId, 'user_id' => Auth::id(),
            'numero' => DevisService::genererNumero(session('current_institut_id', Auth::user()->institut_id)), 'statut' => 'brouillon', 'token' => Str::random(32),
            'date_creation' => $data['date_creation'], 'date_expiration' => $data['date_expiration'],
            'client_prenom' => $data['client_prenom'] ?? null, 'client_nom' => $data['client_nom'] ?? null,
            'client_email' => $data['client_email'] ?? null, 'client_telephone' => $data['client_telephone'] ?? null, 'client_adresse' => $data['client_adresse'] ?? null,
            'sous_total' => $sousTotal, 'remise_globale_type' => $data['remise_globale_type'] ?? null, 'remise_globale_valeur' => $data['remise_globale_valeur'] ?? 0,
            'total_ht' => $totalHT, 'tva_applicable' => $data['tva_applicable'] ?? false, 'tva_taux' => $data['tva_taux'] ?? 0, 'total_ttc' => $totalTTC,
            'notes' => $data['notes'] ?? null, 'conditions' => $data['conditions'] ?? null, 'titre' => $data['titre'] ?? null,
        ]);
        foreach ($lignes as $i => $ligne) {
            DevisItem::create(array_merge(DevisService::idsCatalogue($ligne), ['devis_id' => $devis->id, 'designation' => $ligne['designation'], 'quantite' => $ligne['quantite'], 'prix_unitaire' => $ligne['prix_unitaire'], 'remise_type' => $ligne['remise_type'] ?? null, 'remise_valeur' => $ligne['remise_valeur'] ?? 0, 'tva_taux' => $ligne['tva_taux'] ?? null, 'total_ligne' => $ligne['total_ligne'], 'ordre' => $i]));
        }
        $this->oublierStats($devis->institut_id);

        return redirect()->route('dashboard.devis.show', ['devis' => $devis->id])->with('success', 'Devis créé avec succès.');
    }

    /** Invalide le cache des KPI de la liste des devis. */
    private function oublierStats(string $institutId): void
    {
        Cache::forget("devis_stats:{$institutId}");
    }

    public function show(Devis $devis) { $devis->load(['items','client','createur','facture']); return view('dashboard.devis-factures.devis.show', compact('devis')); }
    public function edit(Devis $devis)
    {
        $devis->load('items');
        $institutId = session('current_institut_id', Auth::user()->institut_id);
        $prestations = \App\Models\Prestation::where('institut_id', $institutId)->where('actif', true)
            ->orderBy('nom')->get(['id', 'nom', 'prix'])
            ->map(fn($p) => ['id' => 'p_'.$p->id, 'type' => 'prestation', 'designation' => $p->nom, 'prix' => $p->prix, 'search' => strtolower($p->nom)]);
        $produits = \App\Models\Produit::where('institut_id', $institutId)->where('actif', true)
            ->orderBy('nom')->get(['id', 'nom', 'prix_vente'])
            ->map(fn($p) => ['id' => 'prod_'.$p->id, 'type' => 'produit', 'designation' => $p->nom, 'prix' => $p->prix_vente, 'search' => strtolower($p->nom)]);
        $catalogue = $prestations->concat($produits)->values();
        return view('dashboard.devis-factures.devis.edit', compact('devis', 'catalogue'));
    }

    public function update(Request $request, Devis $devis)
    {
        if (!$devis->estModifiable) return back()->with('error','Ce devis ne peut plus être modifié.');
        $data = $request->validate([
            'date_expiration' => 'required|date|after:date_creation', 'notes' => 'nullable|string|max:5000', 'conditions' => 'nullable|string|max:5000', 'titre' => 'nullable|string|max:200',
            'tva_applicable' => 'boolean', 'tva_taux' => 'nullable|numeric|min:0|max:100',
            'remise_globale_type' => 'nullable|in:pourcentage,montant_fixe', 'remise_globale_valeur' => 'nullable|integer|min:0',
            'lignes' => 'required|json',
        ]);
        $lignes = json_decode($data['lignes'], true);
        if (empty($lignes)) return back()->withInput()->withErrors(['lignes' => 'Ajoutez au moins une ligne.']);
        [$sousTotal, $remise, $totalHT, $tva, $totalTTC, $lignes] = DevisService::calculerTotaux($lignes, $data);
        if ($totalTTC <= 0) return back()->withInput()->withErrors(['lignes' => 'Le montant total doit être supérieur à 0 F.']);
        $devis->items()->delete();
        foreach ($lignes as $i => $ligne) {
            DevisItem::create(array_merge(DevisService::idsCatalogue($ligne), ['devis_id' => $devis->id, 'designation' => $ligne['designation'], 'quantite' => $ligne['quantite'], 'prix_unitaire' => $ligne['prix_unitaire'], 'remise_type' => $ligne['remise_type'] ?? null, 'remise_valeur' => $ligne['remise_valeur'] ?? 0, 'tva_taux' => $ligne['tva_taux'] ?? null, 'total_ligne' => $ligne['total_ligne'], 'ordre' => $i]));
        }
        $devis->update(array_merge($data, ['sous_total' => $sousTotal, 'remise_globale_type' => $data['remise_globale_type'] ?? null, 'remise_globale_valeur' => $data['remise_globale_valeur'] ?? 0, 'total_ht' => $totalHT, 'total_ttc' => $totalTTC, 'tva_applicable' => $data['tva_applicable'] ?? false, 'tva_taux' => $data['tva_taux'] ?? 0]));
        $this->oublierStats($devis->institut_id);

        return redirect()->route('dashboard.devis.show', ['devis' => $devis->id])->with('success','Devis mis à jour.');
    }

    /** Marque un devis comme accepté ou refusé par le client. */
    public function marquerStatut(Request $request, Devis $devis)
    {
        $data = $request->validate([
            'statut' => 'required|in:accepte,refuse',
        ]);

        if ($devis->facture_id) {
            $refus = 'Ce devis a déjà été transformé en facture.';

            return $request->expectsJson() ? FragmentDevis::refus($refus) : back()->with('error', $refus);
        }

        $devis->update([
            'statut'            => $data['statut'],
            'date_acceptation'  => $data['statut'] === 'accepte' ? now() : null,
        ]);

        $this->oublierStats($devis->institut_id);

        $message = $data['statut'] === 'accepte'
            ? 'Devis marqué comme accepté.'
            : 'Devis marqué comme refusé.';

        if ($request->expectsJson()) {
            return response()->json(FragmentDevis::charge($devis, $message));
        }

        return back()->with('success', $message);
    }

    public function destroy(Request $request, Devis $devis) {
        $institutId = $devis->institut_id;
        $devis->items()->delete();
        $devis->delete();
        $this->oublierStats($institutId);

        if ($request->expectsJson()) {
            return FragmentDevis::redirection('Devis supprimé.', route('dashboard.devis.index'));
        }

        return redirect()->route('dashboard.devis.index')->with('success','Devis supprimé.');
    }

    public function envoyer(Devis $devis) {
        if ($devis->statut === 'brouillon') {
            $devis->update(['statut' => 'envoye', 'token' => Str::random(32)]);
        }
        $this->oublierStats($devis->institut_id);

        return back()->with('success','Devis marqué comme envoyé.');
    }

    public function transformerEnFacture(Request $request, Devis $devis) {
        if ($devis->facture_id) {
            $refus = 'Ce devis a déjà été transformé.';

            return $request->expectsJson() ? FragmentDevis::refus($refus) : back()->with('error', $refus);
        }
        $facture = DevisService::transformerEnFacture($devis);
        $this->oublierStats($devis->institut_id);
        Cache::forget("facture_stats:{$devis->institut_id}");

        $url = route('dashboard.factures.show', ['facture' => $facture->id]);

        if ($request->expectsJson()) {
            return FragmentDevis::redirection('Facture créée à partir du devis.', $url);
        }

        return redirect()->to($url)->with('success','Facture créée à partir du devis.');
    }

    public function pdf(Request $request, Devis $devis) {
        $devis->load(['items','client']);
        $pdf = Pdf::loadView('pdf.devis', ['devis' => $devis, 'institut' => $devis->institut]);

        // ?inline=1 : le PDF s'affiche dans l'aperçu intégré à la fiche
        return $request->boolean('inline')
            ? $pdf->stream("Devis-{$devis->numero}.pdf")
            : $pdf->download("Devis-{$devis->numero}.pdf");
    }

    /**
     * PDF public (pas d'auth requise) — accès sécurisé par UUID du devis.
     */
    public function pdfPublic(string $id, ?string $token = null)
    {
        $devis = Devis::where('id', $id)->firstOrFail();

        // Un brouillon n'est pas un document contractuel : il ne doit jamais
        // être téléchargeable sans authentification.
        abort_if($devis->statut === 'brouillon', 404);

        // Le token est la clé de partage : dès qu'il existe, il est exigé.
        if ($devis->token) {
            abort_unless(hash_equals($devis->token, (string) $token), 404);
        }

        $devis->load(['items', 'client']);
        $pdf = Pdf::loadView('pdf.devis', ['devis' => $devis, 'institut' => $devis->institut]);
        return $pdf->download("Devis-{$devis->numero}.pdf");
    }

    public function dupliquer(Devis $devis)
    {
        // Stocker les données du devis en session pour pré-remplir le formulaire de création
        session()->flash('duplicate_devis', [
            'client_id' => $devis->client_id,
            'client' => $devis->client ? [
                'id' => $devis->client->id,
                'prenom' => $devis->client->prenom,
                'nom' => $devis->client->nom,
                'nom_affichage' => $devis->client->nom_affichage,
                'telephone' => $devis->client->telephone,
                'email' => $devis->client->email,
                'adresse' => $devis->client->adresse,
                'initiale' => strtoupper(substr($devis->client->prenom ?: $devis->client->nom, 0, 1)),
            ] : null,
            'date_expiration' => $devis->date_expiration->toDateString(),
            'notes' => $devis->notes,
            'tva_applicable' => $devis->tva_applicable,
            'tva_taux' => $devis->tva_taux,
            'remise_globale_type' => $devis->remise_globale_type,
            'remise_globale_valeur' => $devis->remise_globale_valeur,
            'lignes' => $devis->items->map(fn($i) => [
                'designation' => $i->designation,
                'quantite' => $i->quantite,
                'prix_unitaire' => $i->prix_unitaire,
                'remise_type' => $i->remise_type,
                'remise_valeur' => $i->remise_valeur,
                'tva_taux' => $i->tva_taux,
                'produit_id' => $i->produit_id,
                'prestation_id' => $i->prestation_id,
            ])->toArray(),
        ]);

        return redirect()->route('dashboard.devis.create')->with('success', 'Données du devis '.$devis->numero.' prêtes. Vérifiez et créez le nouveau devis.');
    }

    /** Envoyer le devis par email au client */
    public function envoyerEmail(Request $request, Devis $devis)
    {
        $clientEmail = $devis->client_email ?: ($devis->client->email ?? null);
        if (!$clientEmail) {
            $refus = 'Aucune adresse email pour ce client.';

            return $request->expectsJson() ? FragmentDevis::refus($refus) : back()->with('error', $refus);
        }

        $devis->load('items', 'client', 'institut');
        $institut = $devis->institut;
        $pdf = Pdf::loadView('pdf.devis', ['devis' => $devis, 'institut' => $institut]);

        \Illuminate\Support\Facades\Mail::send('emails.devis', ['devis' => $devis], function ($message) use ($devis, $institut, $pdf, $clientEmail) {
            $message->to($clientEmail, $devis->client_nom_complet ?: ($devis->client->nom_complet ?? 'Client'))
                    ->subject('Devis ' . $devis->numero . ' — ' . ($institut?->nom ?? 'Maelya Gestion'))
                    ->attachData($pdf->output(), "devis-{$devis->numero}.pdf", ['mime' => 'application/pdf']);
        });

        if ($devis->statut === 'brouillon') {
            $devis->update(['statut' => 'envoye', 'token' => \Illuminate\Support\Str::random(32)]);
        }

        $message = 'Devis envoyé par email à ' . ($devis->client_nom_complet ?: 'votre client') . '.';

        if ($request->expectsJson()) {
            return response()->json(FragmentDevis::charge($devis, $message));
        }

        return back()->with('success', $message);
    }
}
