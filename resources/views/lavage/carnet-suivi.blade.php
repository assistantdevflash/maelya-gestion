@php
    $institut = $abonnement->institut;
    $cp = $institut->couleur_primaire ?? '#8B5CF6';
    $utilisations = $abonnement->utilisations->sortByDesc('created_at');
    $expire = $abonnement->expire_le !== null && $abonnement->expire_le->endOfDay()->isPast();
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Mon carnet — {{ $institut->nom ?? 'Maëlya Gestion' }}</title>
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
        <p class="text-sm text-slate-500">Mon carnet de lavage</p>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-xs uppercase tracking-wider text-slate-400 font-semibold">Carnet</p>
                <p class="text-lg font-bold">{{ $abonnement->libelle }}</p>
                @if($abonnement->vehicule)
                    <p class="text-xs text-slate-500">{{ $abonnement->vehicule->plaque_formatee }}</p>
                @endif
            </div>
            <span class="inline-flex px-3 py-1 rounded-full text-xs font-semibold
                {{ $abonnement->statut === 'actif' && ! $expire ? 'bg-emerald-100 text-emerald-700' : ($abonnement->statut === 'annule' ? 'bg-red-100 text-red-700' : 'bg-slate-100 text-slate-700') }}">
                {{ $expire ? 'Expiré' : $abonnement->statut_label }}
            </span>
        </div>

        <div class="rounded-xl px-4 py-5 text-center" style="background: {{ $cp }}0f">
            <p class="text-4xl font-extrabold" style="color: {{ $cp }}">{{ $abonnement->solde }}</p>
            <p class="text-xs uppercase tracking-wider text-slate-500 font-semibold mt-1">Lavages restants</p>
            <p class="text-xs text-slate-400 mt-2">{{ $abonnement->lavages_utilises }} utilisé(s) sur {{ $abonnement->nb_lavages }}</p>
        </div>

        <div class="grid grid-cols-2 gap-3 text-sm">
            <div>
                <p class="text-xs text-slate-400">Acheté le</p>
                <p class="font-medium">{{ $abonnement->achete_le?->format('d/m/Y') ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-slate-400">Validité</p>
                <p class="font-medium">{{ $abonnement->expire_le ? $abonnement->expire_le->format('d/m/Y') : 'sans limite' }}</p>
            </div>
            @if($abonnement->prestation)
                <div>
                    <p class="text-xs text-slate-400">Formule</p>
                    <p class="font-medium">{{ $abonnement->prestation->nom }}</p>
                </div>
            @endif
            @if($abonnement->client)
                <div>
                    <p class="text-xs text-slate-400">Client</p>
                    <p class="font-medium">{{ $abonnement->client->nom_affichage }}</p>
                </div>
            @endif
        </div>

        <div class="border-t border-slate-100 pt-4">
            <p class="text-xs uppercase tracking-wider text-slate-400 font-semibold mb-2">Lavages consommés</p>

            @if($utilisations->isEmpty())
                <p class="text-sm text-slate-400">Aucun lavage consommé pour le moment.</p>
            @else
                <div class="divide-y divide-slate-100">
                    @foreach($utilisations as $utilisation)
                        <div class="py-2.5 flex items-start justify-between gap-3 text-sm">
                            <div class="min-w-0">
                                <p class="font-medium">
                                    {{ $utilisation->passage?->lignes->pluck('designation')->implode(', ') ?: 'Lavage' }}
                                </p>
                                <p class="text-xs text-slate-400">
                                    {{ $utilisation->created_at?->format('d/m/Y à H:i') }}
                                </p>
                            </div>
                            <div class="text-right shrink-0">
                                @if($utilisation->passage)
                                    <span class="text-xs font-mono text-slate-500">#{{ $utilisation->passage->numero }}</span>
                                @endif
                                <p class="text-xs text-slate-400">−1 lavage</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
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
