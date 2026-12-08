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
    .solde { text-align: center; background: #f5f3ff; border-radius: 12px; padding: 18px; margin: 16px 0; }
    .solde .valeur { font-size: 34px; font-weight: bold; color: #7c3aed; line-height: 1; }
    .solde .libelle { font-size: 11px; text-transform: uppercase; letter-spacing: 1px; color: #6b7280; margin-top: 6px; }
    .info { margin: 16px 0; font-size: 14px; line-height: 1.6; }
    .info strong { color: #111827; }
    .bouton { display: block; text-align: center; background: #7c3aed; color: #ffffff !important; text-decoration: none; font-weight: bold; font-size: 14px; padding: 13px 20px; border-radius: 10px; margin: 20px 0 8px; }
    .lien { font-size: 11px; color: #9ca3af; word-break: break-all; text-align: center; }
    table { width: 100%; border-collapse: collapse; margin-top: 12px; }
    th { text-align: left; font-size: 11px; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #e5e7eb; padding: 6px 0; }
    td { font-size: 13px; padding: 6px 0; border-bottom: 1px solid #f3f4f6; }
    .footer { padding: 18px 24px; background: #f9fafb; font-size: 12px; color: #6b7280; text-align: center; }
</style>
</head>
<body>
<div class="card">
    <div class="header">
        <h1>{{ $abonnement->institut->nom ?? config('app.name') }}</h1>
        <p>Votre carnet de lavage</p>
    </div>

    <div class="content">
        <div class="info">
            <p>Bonjour {{ $abonnement->client->prenom ?? '' }},</p>
            <p>
                Voici le suivi de votre carnet <strong>{{ $abonnement->libelle }}</strong>
                @if($abonnement->vehicule)
                    ({{ $abonnement->vehicule->plaque_formatee }})
                @endif
                : vous pouvez consulter à tout moment vos lavages restants et
                l'historique de vos passages.
            </p>
        </div>

        <div class="solde">
            <p class="valeur">{{ $abonnement->solde }}</p>
            <p class="libelle">Lavage(s) restant(s) sur {{ $abonnement->nb_lavages }}</p>
        </div>

        @if($abonnement->expire_le)
            <p class="info">
                Carnet valable jusqu'au <strong>{{ $abonnement->expire_le->format('d/m/Y') }}</strong>.
            </p>
        @endif

        @if($abonnement->utilisations->isNotEmpty())
            <table>
                <thead>
                <tr>
                    <th>Date</th>
                    <th style="text-align:right">Lavage</th>
                </tr>
                </thead>
                <tbody>
                @foreach($abonnement->utilisations->sortByDesc('created_at')->take(5) as $utilisation)
                    <tr>
                        <td>{{ $utilisation->created_at?->format('d/m/Y H:i') }}</td>
                        <td style="text-align:right">
                            {{ $utilisation->passage?->numero ? '#'.$utilisation->passage->numero : '—' }}
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif

        <a href="{{ $lien }}" class="bouton">Voir mon carnet</a>
        <p class="lien">{{ $lien }}</p>

        @if($abonnement->institut?->adresse)
            <p class="info">
                {{ $abonnement->institut->adresse }} — {{ $abonnement->institut->ville }}
                @if($abonnement->institut->telephone)
                    <br>Téléphone : {{ $abonnement->institut->telephone }}
                @endif
            </p>
        @endif
    </div>

    <div class="footer">
        Merci de votre confiance — {{ $abonnement->institut->nom ?? config('app.name') }}
    </div>
</div>
</body>
</html>
