@php
    $institut = $passage->institut;
    $cp = $institut->couleur_primaire ?? '#8B5CF6';
    $etapes = ['en_attente' => 'En attente', 'en_cours' => 'En cours', 'termine' => 'Terminé'];
    $position = array_search($passage->statut, array_keys($etapes), true);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Suivi du lavage #{{ $passage->numero }} — {{ $institut->nom ?? 'Maëlya Gestion' }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
    <style>
        body { font-family: 'Inter', sans-serif; background: #f8fafc; }
        :root { --couleur-primaire: {{ $cp }}; }
    </style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900">
<div class="max-w-2xl mx-auto px-4 py-10 space-y-5">
    <div class="text-center">
        <div class="w-14 h-14 rounded-2xl mx-auto flex items-center justify-center text-white text-2xl font-bold mb-3"
             style="background: linear-gradient(135deg, {{ $cp }}, {{ $institut->couleur_secondaire ?? '#ec4899' }})">
            {{ strtoupper(substr($institut->nom ?? 'M', 0, 1)) }}
        </div>
        <h1 class="text-xl font-bold">{{ $institut->nom ?? 'Maëlya Gestion' }}</h1>
        <p class="text-sm text-slate-500">Suivi de votre lavage</p>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-xs uppercase tracking-wider text-slate-400 font-semibold">Ticket</p>
                <p class="text-lg font-bold">#{{ $passage->numero }}</p>
            </div>
            <span class="inline-flex px-3 py-1 rounded-full text-xs font-semibold
                {{ $passage->statut === 'termine' ? 'bg-emerald-100 text-emerald-700' : ($passage->statut === 'en_cours' ? 'bg-blue-100 text-blue-700' : ($passage->statut === 'annule' ? 'bg-red-100 text-red-700' : 'bg-slate-100 text-slate-700')) }}">
                {{ $passage->statut_label }}
            </span>
        </div>

        @if($passage->statut !== 'annule')
        <div class="flex items-center gap-2 overflow-x-auto py-2">
            @foreach($etapes as $code => $label)
                @php
                    $index = array_search($code, array_keys($etapes), true);
                    $fait = $position !== false && $index <= $position;
                @endphp
                <div class="flex items-center gap-2 flex-shrink-0">
                    <span class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold {{ $fait ? 'text-white' : 'bg-slate-100 text-slate-400' }}"
                          @if($fait) style="background: {{ $cp }}" @endif>{{ $index + 1 }}</span>
                    <span class="text-xs font-medium {{ $fait ? 'text-slate-900' : 'text-slate-400' }}">{{ $label }}</span>
                    @if(!$loop->last)
                        <span class="w-6 h-0.5 {{ $position !== false && $index < $position ? '' : 'bg-slate-200' }}"
                              @if($position !== false && $index < $position) style="background: {{ $cp }}" @endif></span>
                    @endif
                </div>
            @endforeach
        </div>
        @endif

        <div class="grid grid-cols-2 gap-3 text-sm">
            <div>
                <p class="text-xs text-slate-400">Arrivée</p>
                <p class="font-medium">{{ $passage->date_passage?->format('d/m/Y à H:i') }}</p>
            </div>
            <div>
                <p class="text-xs text-slate-400">Code de suivi</p>
                <p class="font-mono font-bold">{{ $passage->code_suivi }}</p>
            </div>
            <div>
                <p class="text-xs text-slate-400">Véhicule</p>
                <p class="font-medium">{{ $passage->vehicule?->plaque_formatee ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-slate-400">Fin</p>
                <p class="font-medium">{{ $passage->termine_le?->format('d/m/Y à H:i') ?? '—' }}</p>
            </div>
        </div>

        <div class="border-t border-slate-100 pt-4">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs text-slate-400 uppercase">
                        <th class="pb-2">Formule</th>
                        <th class="pb-2 text-center">Qté</th>
                        <th class="pb-2 text-right">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($passage->lignes as $ligne)
                    <tr>
                        <td class="py-2 font-medium">{{ $ligne->designation }}</td>
                        <td class="py-2 text-center">{{ $ligne->quantite }}</td>
                        <td class="py-2 text-right">{{ number_format($ligne->sous_total, 0, ',', ' ') }} F</td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="font-bold">
                        <td colspan="2" class="pt-3">TOTAL</td>
                        <td class="pt-3 text-right">{{ number_format($passage->montant_total, 0, ',', ' ') }} FCFA</td>
                    </tr>
                    @if($passage->est_impaye)
                    <tr class="text-red-600">
                        <td colspan="2" class="pt-1 text-sm font-semibold">Reste à payer</td>
                        <td class="pt-1 text-right text-sm font-semibold">{{ number_format($passage->montant_restant, 0, ',', ' ') }} FCFA</td>
                    </tr>
                    @endif
                </tfoot>
            </table>
        </div>

        @if($passage->client)
        <p class="text-xs text-slate-400 border-t border-slate-100 pt-3">
            Client : {{ $passage->client->nom_affichage }}
        </p>
        @endif
    </div>

    @if($institut->adresse || $institut->telephone)
    <div class="bg-white rounded-2xl border border-slate-200 p-5 text-sm text-slate-600 space-y-1">
        <p class="font-semibold text-slate-900">Nous contacter</p>
        @if($institut->adresse)
            <p>{{ $institut->adresse }} — {{ $institut->ville }}</p>
        @endif
        @if($institut->telephone)
            <p>Téléphone : {{ $institut->telephone }}</p>
        @endif
    </div>
    @endif

    <p class="text-center text-xs text-slate-400">Page sécurisée — ne partagez ce lien qu'avec le client concerné.</p>
</div>
</body>
</html>
