@php
    $institut = $passage->institut;
    $cp = $institut->couleur_primaire ?? '#8B5CF6';
    $cs = $institut->couleur_secondaire ?? '#7c3aed';
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1f2937; width: 280px; margin: 0 auto; padding: 12px; }
    .center { text-align: center; }
    .bold { font-weight: bold; }
    .divider { border-top: 1px dashed #9ca3af; margin: 8px 0; }
    .logo-zone { padding: 8px 0 4px; }
    .logo-zone h1 { font-size: 16px; font-weight: bold; color: {{ $cp }}; }
    .logo-zone p { font-size: 9px; color: #6b7280; margin-top: 2px; }
    .ticket-num { font-size: 13px; font-weight: bold; margin: 4px 0; }
    .meta { font-size: 9px; color: #6b7280; }
    .code { display: inline-block; background: {{ $cp }}14; color: {{ $cp }}; padding: 3px 10px; border-radius: 8px; font-size: 12px; font-weight: bold; letter-spacing: 1px; margin-top: 4px; }
    table { width: 100%; border-collapse: collapse; margin: 6px 0; }
    table thead th { font-size: 8px; text-transform: uppercase; color: #9ca3af; padding: 3px 0; border-bottom: 1px solid #e5e7eb; text-align: left; }
    table thead th:last-child { text-align: right; }
    table tbody td { padding: 4px 0; font-size: 9px; vertical-align: top; }
    table tbody td:last-child { text-align: right; }
    .item-name { font-weight: 600; }
    .item-qty { color: #9ca3af; font-size: 8px; }
    .total-row { font-size: 12px; font-weight: bold; }
    .total-row td { padding: 5px 0 3px; border-top: 2px solid #1f2937; }
    .paid-row td { font-size: 9px; color: #059669; }
    .rest-row td { font-size: 10px; font-weight: bold; color: #dc2626; }
    .statut { display: inline-block; background: {{ $cp }}14; color: {{ $cp }}; padding: 2px 8px; border-radius: 12px; font-size: 8px; font-weight: bold; text-transform: uppercase; }
    .footer { font-size: 8px; color: #9ca3af; margin-top: 10px; padding-top: 6px; border-top: 1px dashed #e5e7eb; }
</style>
</head>
<body>
<div class="logo-zone center">
    @if($institut->logo ?? null)
        <img src="{{ storage_path('app/public/' . $institut->logo) }}" style="max-height: 50px; max-width: 140px; margin: 0 auto 4px; display: block;">
    @endif
    <h1>{{ $institut->nom ?? 'Maëlya Gestion' }}</h1>
    @if($institut->telephone ?? null)
        <p>Tél : {{ $institut->telephone }}</p>
    @endif
    @if($institut->adresse ?? null)
        <p>{{ $institut->adresse }} — {{ $institut->ville }}</p>
    @endif
</div>

<div class="divider"></div>

<div class="center">
    <p class="ticket-num">Ticket de lavage #{{ $passage->numero }}</p>
    <p class="meta">{{ $passage->date_passage?->format('d/m/Y à H:i') }}</p>
    @if($passage->vehicule)
        <p class="meta">Véhicule : <strong>{{ $passage->vehicule->plaque_formatee }}</strong></p>
        @if($passage->vehicule->description)
            <p class="meta">{{ $passage->vehicule->description }}</p>
        @endif
    @endif
    @if($passage->client)
        <p class="meta">Client : <strong>{{ $passage->client->nom_affichage }}</strong></p>
    @endif
    @if($passage->employe)
        <p class="meta">Laveur : {{ $passage->employe->nom_complet }}</p>
    @endif
    @if($passage->abonnement)
        <p class="meta">Carnet : {{ $passage->abonnement->libelle }}</p>
    @endif
    @if($passage->code_suivi)
        <div class="code">{{ $passage->code_suivi }}</div>
    @endif
</div>

<div class="divider"></div>

<table>
    <thead>
    <tr>
        <th>Formule</th>
        <th style="text-align:center">Qté</th>
        <th>Total</th>
    </tr>
    </thead>
    <tbody>
    @foreach($passage->lignes as $ligne)
    <tr>
        <td>
            <div class="item-name">{{ $ligne->designation }}</div>
            @if($ligne->observations)
                <div class="item-qty">{{ $ligne->observations }}</div>
            @endif
        </td>
        <td style="text-align:center">{{ $ligne->quantite }}</td>
        <td>{{ number_format($ligne->sous_total, 0, ',', ' ') }}</td>
    </tr>
    @endforeach
    </tbody>
    <tfoot>
    <tr class="total-row">
        <td colspan="2">TOTAL</td>
        <td>{{ number_format($passage->montant_total, 0, ',', ' ') }} FCFA</td>
    </tr>
    @if($passage->est_annule)
    <tr class="paid-row">
        <td colspan="2">Lavage annulé{{ $passage->abonnement ? ' (carnet recrédité)' : '' }}</td>
        <td>Aucun montant dû</td>
    </tr>
    @elseif($passage->montant_paye > 0)
    <tr class="paid-row">
        <td colspan="2">{{ $passage->abonnement ? 'Payé (carnet)' : 'Payé' }}</td>
        <td>{{ number_format($passage->montant_paye, 0, ',', ' ') }} FCFA</td>
    </tr>
    @endif
    @if($passage->est_impaye)
    <tr class="rest-row">
        <td colspan="2">RESTE À PAYER</td>
        <td>{{ number_format($passage->montant_restant, 0, ',', ' ') }} FCFA</td>
    </tr>
    @endif
    </tfoot>
</table>

<div class="center" style="margin-top:6px;">
    <span class="statut">{{ $passage->statut_label }}</span>
</div>

@if($passage->notes)
<div class="divider"></div>
<p class="meta center">{{ $passage->notes }}</p>
@endif

<div class="footer center">
    <p>Suivez votre lavage avec le code {{ $passage->code_suivi }}.</p>
    <p>{{ $institut->nom ?? 'Maëlya Gestion' }} — Merci de votre confiance</p>
</div>
</body>
</html>
