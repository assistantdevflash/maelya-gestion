@php
    $institut = $depot->institut;
    $cp = $institut->couleur_primaire ?? '#8B5CF6';
    $cs = $institut->couleur_secondaire ?? '#7c3aed';
    $couleurAccent = $institut->couleur_accent ?? '#f59e0b';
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
    <p class="ticket-num">Ticket de dépôt #{{ $depot->numero }}</p>
    <p class="meta">{{ $depot->date_depot?->format('d/m/Y à H:i') }}</p>
    @if($depot->client)
        <p class="meta">Client : <strong>{{ $depot->client->nom_affichage }}</strong></p>
        @if($depot->client->telephone)
            <p class="meta">{{ $depot->client->telephone }}</p>
        @endif
    @endif
    <p class="meta">Retrait prévu : <strong>{{ $depot->date_retrait_prevue?->format('d/m/Y') ?? '—' }}</strong></p>
    <div class="code">{{ $depot->code_retrait }}</div>
</div>

<div class="divider"></div>

<table>
    <thead>
    <tr>
        <th>Désignation</th>
        <th style="text-align:center">Qté</th>
        <th>Total</th>
    </tr>
    </thead>
    <tbody>
    @foreach($depot->lignes as $ligne)
    <tr>
        <td>
            <div class="item-name">{{ $ligne->designation }}</div>
            <div class="item-qty">
                {{ $ligne->type_piece ?: '—' }}
                @if($ligne->observations) · {{ $ligne->observations }} @endif
                @if($ligne->quantite_retiree > 0) · Retiré {{ $ligne->quantite_retiree }}/{{ $ligne->quantite }} @endif
            </div>
        </td>
        <td style="text-align:center">{{ $ligne->quantite }}</td>
        <td>{{ number_format($ligne->sous_total, 0, ',', ' ') }}</td>
    </tr>
    @endforeach
    </tbody>
    <tfoot>
    @if($depot->remise > 0)
    <tr>
        <td colspan="2" style="text-align:right">Sous-total</td>
        <td>{{ number_format($depot->montant_brut, 0, ',', ' ') }} FCFA</td>
    </tr>
    <tr>
        <td colspan="2" style="text-align:right">
            Remise{{ $depot->codeReduction ? ' '.$depot->codeReduction->code : '' }}
        </td>
        <td>− {{ number_format($depot->remise, 0, ',', ' ') }} FCFA</td>
    </tr>
    @endif
    <tr class="total-row">
        <td colspan="2">TOTAL</td>
        <td>{{ number_format($depot->montant_total, 0, ',', ' ') }} FCFA</td>
    </tr>
    @if($depot->montant_paye > 0)
    <tr class="paid-row">
        <td colspan="2">Payé</td>
        <td>{{ number_format($depot->montant_paye, 0, ',', ' ') }} FCFA</td>
    </tr>
    @endif
    @if($depot->est_impaye)
    <tr class="rest-row">
        <td colspan="2">RESTE À PAYER</td>
        <td>{{ number_format($depot->montant_restant, 0, ',', ' ') }} FCFA</td>
    </tr>
    @endif
    </tfoot>
</table>

<div class="center" style="margin-top:6px;">
    <span class="statut">{{ $depot->statut_label }}</span>
</div>

@if($depot->notes)
<div class="divider"></div>
<p class="meta center">{{ $depot->notes }}</p>
@endif

<div class="footer center">
    <p>Conservez ce ticket et présentez-le au retrait.</p>
    <p>{{ $institut->nom ?? 'Maëlya Gestion' }} — Merci de votre confiance</p>
</div>
</body>
</html>
