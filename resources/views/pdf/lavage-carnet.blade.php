@php
    $institut = $abonnement->institut;
    $cp = $institut->couleur_primaire ?? '#8B5CF6';
    $utilisations = $abonnement->utilisations->sortBy('created_at');
    $prixUnitaire = (int) $abonnement->nb_lavages > 0
        ? (int) round($abonnement->prix_total / $abonnement->nb_lavages)
        : 0;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1f2937; padding: 28px 34px; }
    .header { display: table; width: 100%; border-bottom: 2px solid {{ $cp }}; padding-bottom: 12px; }
    .header-left { display: table-cell; vertical-align: middle; }
    .header-right { display: table-cell; vertical-align: middle; text-align: right; }
    .header h1 { font-size: 19px; color: {{ $cp }}; }
    .header .etab-meta { font-size: 9px; color: #6b7280; margin-top: 2px; }
    .doc-title { font-size: 13px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
    .doc-sub { font-size: 9px; color: #6b7280; margin-top: 2px; }
    .card { margin-top: 18px; border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; }
    .card-head { background: {{ $cp }}10; padding: 7px 12px; font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: .8px; color: {{ $cp }}; }
    .card-body { padding: 12px; }
    table { width: 100%; border-collapse: collapse; }
    .infos td { font-size: 10px; padding: 3px 0; vertical-align: top; }
    .infos td.label { color: #6b7280; width: 32%; }
    .solde-wrap { display: table; width: 100%; }
    .solde-box { display: table-cell; text-align: center; padding: 8px 4px; border-right: 1px solid #e5e7eb; }
    .solde-box:last-child { border-right: none; }
    .solde-box .valeur { font-size: 18px; font-weight: bold; color: #111827; }
    .solde-box .valeur.accent { color: {{ $cp }}; }
    .solde-box .libelle { font-size: 8px; text-transform: uppercase; letter-spacing: .7px; color: #9ca3af; margin-top: 2px; }
    .histo thead th { font-size: 8px; text-transform: uppercase; color: #9ca3af; text-align: left; padding: 5px 0; border-bottom: 1px solid #e5e7eb; }
    .histo thead th.right { text-align: right; }
    .histo tbody td { font-size: 10px; padding: 5px 0; border-bottom: 1px solid #f3f4f6; }
    .histo tbody td.right { text-align: right; }
    .histo tbody td.muted { color: #6b7280; }
    .histo tbody tr:last-child td { border-bottom: none; }
    .empty { font-size: 10px; color: #9ca3af; padding: 6px 0; }
    .reste { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; padding: 10px 12px; margin-top: 14px; font-size: 10px; }
    .reste strong { color: #111827; }
    .footer { margin-top: 20px; padding-top: 8px; border-top: 1px solid #e5e7eb; font-size: 8px; color: #9ca3af; text-align: center; }
    .badge { display: inline-block; padding: 2px 9px; border-radius: 10px; font-size: 8px; font-weight: bold; text-transform: uppercase; background: {{ $cp }}14; color: {{ $cp }}; }
</style>
</head>
<body>
<div class="header">
    <div class="header-left">
        @if($institut?->logo)
            <img src="{{ storage_path('app/public/'.$institut->logo) }}" style="max-height: 42px; max-width: 130px; margin-bottom: 4px; display: block;">
        @endif
        <h1>{{ $institut->nom ?? 'Maëlya Gestion' }}</h1>
        <p class="etab-meta">
            @if($institut?->telephone) Tél : {{ $institut->telephone }} @endif
            @if($institut?->adresse) — {{ $institut->adresse }}@if($institut->ville), {{ $institut->ville }}@endif @endif
        </p>
    </div>
    <div class="header-right">
        <p class="doc-title">Fiche carnet</p>
        <p class="doc-sub">Éditée le {{ now()->format('d/m/Y à H:i') }}</p>
    </div>
</div>

<div class="card">
    <div class="card-head">Carnet</div>
    <div class="card-body">
        <table class="infos">
            <tr>
                <td class="label">Formule</td>
                <td><strong>{{ $abonnement->libelle }}</strong></td>
            </tr>
            <tr>
                <td class="label">Client</td>
                <td>{{ $abonnement->client?->nom_affichage ?? '—' }}</td>
            </tr>
            <tr>
                <td class="label">Véhicule</td>
                <td>
                    {{ $abonnement->vehicule?->plaque_formatee ?? '—' }}
                    @if($abonnement->vehicule?->description)
                        — {{ $abonnement->vehicule->description }}
                    @endif
                </td>
            </tr>
            <tr>
                <td class="label">Acheté le</td>
                <td>{{ $abonnement->achete_le?->format('d/m/Y') ?? '—' }}</td>
            </tr>
            <tr>
                <td class="label">Validité</td>
                <td>{{ $abonnement->expire_le ? 'jusqu\'au '.$abonnement->expire_le->format('d/m/Y') : 'sans limite' }}</td>
            </tr>
            <tr>
                <td class="label">Statut</td>
                <td><span class="badge">{{ $abonnement->statut_label }}</span></td>
            </tr>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-head">Compte de lavages</div>
    <div class="card-body">
        <div class="solde-wrap">
            <div class="solde-box">
                <p class="valeur accent">{{ $abonnement->solde }}</p>
                <p class="libelle">Lavages restants</p>
            </div>
            <div class="solde-box">
                <p class="valeur">{{ $abonnement->lavages_utilises }}</p>
                <p class="libelle">Utilisés</p>
            </div>
            <div class="solde-box">
                <p class="valeur">{{ $abonnement->nb_lavages }}</p>
                <p class="libelle">Total carnet</p>
            </div>
            <div class="solde-box">
                <p class="valeur">{{ number_format($abonnement->prix_total, 0, ',', ' ') }} F</p>
                <p class="libelle">Prix payé</p>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-head">Historique de consommation ({{ $utilisations->count() }})</div>
    <div class="card-body">
        @if($utilisations->isEmpty())
            <p class="empty">Aucun lavage consommé pour le moment.</p>
        @else
            <table class="histo">
                <thead>
                <tr>
                    <th>Date</th>
                    <th>Ticket</th>
                    <th>Formule</th>
                    <th>Laveur</th>
                    <th class="right">Valeur</th>
                </tr>
                </thead>
                <tbody>
                @foreach($utilisations as $utilisation)
                    <tr>
                        <td>{{ $utilisation->created_at?->format('d/m/Y H:i') }}</td>
                        <td>
                            @if($utilisation->passage)
                                #{{ $utilisation->passage->numero }}
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td>
                            {{ $utilisation->passage?->lignes->pluck('designation')->implode(', ') ?: ($abonnement->prestation?->nom ?? $abonnement->libelle) }}
                        </td>
                        <td class="muted">{{ $utilisation->user?->nom_complet ?? '—' }}</td>
                        <td class="right">{{ number_format($prixUnitaire, 0, ',', ' ') }} F</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>

<div class="reste">
    <strong>{{ $abonnement->solde }}</strong> lavage(s) restant(s) sur {{ $abonnement->nb_lavages }}
    @if($abonnement->expire_le)
        — valable jusqu'au <strong>{{ $abonnement->expire_le->format('d/m/Y') }}</strong>
    @endif
    . Le carnet est à présenter à chaque passage.
</div>

<div class="footer">
    Document généré automatiquement — {{ $institut->nom ?? config('app.name') }}
</div>
</body>
</html>
