<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
    body { font-family: Arial, Helvetica, sans-serif; background: #f5f3ff; margin: 0; padding: 24px; color: #1f2937; }
    .card { max-width: 560px; margin: 0 auto; background: #ffffff; border-radius: 16px; overflow: hidden; border: 1px solid #ede9fe; }
    .header { background: linear-gradient(135deg, #7c3aed, #ec4899); color: #fff; padding: 24px; text-align: center; }
    .header h1 { margin: 0; font-size: 20px; }
    .header p { margin: 6px 0 0; font-size: 13px; opacity: .9; }
    .content { padding: 24px; }
    .badge { display: inline-block; background: #dcfce7; color: #166534; font-weight: bold; font-size: 12px; padding: 6px 12px; border-radius: 999px; }
    .info { margin: 18px 0; font-size: 14px; line-height: 1.6; }
    .info strong { color: #111827; }
    table { width: 100%; border-collapse: collapse; margin-top: 12px; }
    th { text-align: left; font-size: 11px; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #e5e7eb; padding: 6px 0; }
    td { font-size: 13px; padding: 6px 0; border-bottom: 1px solid #f3f4f6; }
    .total { font-weight: bold; font-size: 15px; color: #7c3aed; }
    .footer { padding: 18px 24px; background: #f9fafb; font-size: 12px; color: #6b7280; text-align: center; }
</style>
</head>
<body>
<div class="card">
    <div class="header">
        <h1>{{ $depot->institut->nom ?? config('app.name') }}</h1>
        <p>Votre dépôt est prêt à être retiré</p>
    </div>

    <div class="content">
        <span class="badge">PRÊT À RETIRER</span>

        <div class="info">
            <p>Bonjour {{ $depot->client->prenom ?? '' }},</p>
            <p>
                Votre dépôt <strong>#{{ $depot->numero }}</strong> est prêt.
                Vous pouvez venir le retirer pendant les heures d'ouverture.
            </p>
            <p>
                Code de retrait : <strong>{{ $depot->code_retrait }}</strong><br>
                Date de retrait promise : <strong>{{ $depot->date_retrait_prevue?->format('d/m/Y') ?? '—' }}</strong>
            </p>
        </div>

        <table>
            <thead>
            <tr>
                <th>Article</th>
                <th style="text-align:center">Qté</th>
                <th style="text-align:right">Total</th>
            </tr>
            </thead>
            <tbody>
            @foreach($depot->lignes as $ligne)
            <tr>
                <td>{{ $ligne->designation }}</td>
                <td style="text-align:center">{{ $ligne->quantite }}</td>
                <td style="text-align:right">{{ number_format($ligne->sous_total, 0, ',', ' ') }} F</td>
            </tr>
            @endforeach
            </tbody>
        </table>

        <p class="info">
            Montant total : <span class="total">{{ number_format($depot->montant_total, 0, ',', ' ') }} FCFA</span><br>
            @if($depot->est_impaye)
                Reste à payer : <strong>{{ number_format($depot->montant_restant, 0, ',', ' ') }} FCFA</strong>
            @else
                <strong>Dépôt entièrement payé.</strong>
            @endif
        </p>

        @if($depot->institut?->adresse)
            <p class="info">{{ $depot->institut->adresse }} — {{ $depot->institut->ville }}</p>
        @endif
    </div>

    <div class="footer">
        Merci de votre confiance — {{ $depot->institut->nom ?? config('app.name') }}
    </div>
</div>
</body>
</html>
