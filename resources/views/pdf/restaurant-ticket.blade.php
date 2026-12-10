@php
    $institut = $commande->institut;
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
    .divider { border-top: 1px dashed #9ca3af; margin: 8px 0; }
    .logo-zone { padding: 8px 0 4px; }
    .logo-zone h1 { font-size: 16px; font-weight: bold; color: {{ $cp }}; }
    .logo-zone p { font-size: 9px; color: #6b7280; margin-top: 2px; }
    .ticket-num { font-size: 13px; font-weight: bold; margin: 4px 0; }
    .meta { font-size: 9px; color: #6b7280; }
    table { width: 100%; border-collapse: collapse; margin: 6px 0; }
    table thead th { font-size: 8px; text-transform: uppercase; color: #9ca3af; padding: 3px 0; border-bottom: 1px solid #e5e7eb; text-align: left; }
    table thead th:last-child { text-align: right; }
    table tbody td { padding: 4px 0; font-size: 9px; vertical-align: top; }
    table tbody td:last-child { text-align: right; }
    .item-name { font-weight: 600; }
    .item-note { color: #b45309; font-size: 8px; }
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
    @if($institut?->logo)
        <img src="{{ storage_path('app/public/'.$institut->logo) }}" style="max-height: 50px; max-width: 140px; margin: 0 auto 4px; display: block;">
    @endif
    <h1>{{ $institut->nom ?? 'Maëlya Gestion' }}</h1>
    @if($institut?->telephone)
        <p>Tél : {{ $institut->telephone }}</p>
    @endif
    @if($institut?->adresse)
        <p>{{ $institut->adresse }} — {{ $institut->ville }}</p>
    @endif
</div>

<div class="divider"></div>

<div class="center">
    <p class="ticket-num">Commande #{{ $commande->numero }}</p>
    <p class="meta">{{ $commande->ouverte_le?->format('d/m/Y à H:i') }}</p>
    <p class="meta">
        {{ $commande->tableSalle?->nom ?? $commande->type_service_label }}
        @if($commande->tableSalle) · {{ $commande->type_service_label }} @endif
    </p>
    <p class="meta">{{ $commande->couverts }} couvert(s)</p>
    @if($commande->client)
        <p class="meta">Client : {{ $commande->client->nom_affichage }}</p>
    @endif
</div>

<div class="divider"></div>

<table>
    <thead>
    <tr>
        <th>Article</th>
        <th style="text-align:center">Qté</th>
        <th>Total</th>
    </tr>
    </thead>
    <tbody>
    @foreach($commande->lignes as $ligne)
        <tr>
            <td>
                <span class="item-name">{{ $ligne->designation }}</span>
                @if($ligne->notes)
                    <br><span class="item-note">{{ $ligne->notes }}</span>
                @endif
            </td>
            <td style="text-align:center">{{ $ligne->quantite }}</td>
            <td>{{ number_format($ligne->sous_total, 0, ',', ' ') }}</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot>
    @if($commande->remise > 0)
    <tr style="font-size:9px;color:#6b7280;">
        <td colspan="2">Sous-total</td>
        <td>{{ number_format($commande->montant_brut, 0, ',', ' ') }}</td>
    </tr>
    <tr style="font-size:9px;color:#059669;">
        <td colspan="2">Remise{{ $commande->codeReduction ? ' '.$commande->codeReduction->code : '' }}</td>
        <td>−{{ number_format($commande->remise, 0, ',', ' ') }}</td>
    </tr>
    @endif
    <tr class="total-row">
        <td colspan="2">TOTAL</td>
        <td>{{ number_format($commande->montant_total, 0, ',', ' ') }} FCFA</td>
    </tr>
    @if($commande->montant_paye > 0)
    <tr class="paid-row">
        <td colspan="2">Payé</td>
        <td>{{ number_format($commande->montant_paye, 0, ',', ' ') }} FCFA</td>
    </tr>
    @endif
    @if($commande->est_impaye && ! $commande->est_annule)
    <tr class="rest-row">
        <td colspan="2">RESTE À PAYER</td>
        <td>{{ number_format($commande->montant_restant, 0, ',', ' ') }} FCFA</td>
    </tr>
    @endif
    </tfoot>
</table>

@if($commande->notes)
    <div class="divider"></div>
    <p class="meta">Note : {{ $commande->notes }}</p>
@endif

@if($commande->est_annule)
    <div class="divider"></div>
    <p class="center"><span class="statut">Commande annulée</span></p>
@endif

<div class="footer center">
    <p>{{ $commande->statut_label }} · servi par {{ $commande->user?->nom_complet ?? '—' }}</p>
    <p>Merci de votre visite — {{ $institut->nom ?? config('app.name') }}</p>
</div>
</body>
</html>
