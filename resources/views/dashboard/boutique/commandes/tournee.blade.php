<x-dashboard-layout>
<div class="space-y-8">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-3xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Tournée du {{ \Illuminate\Support\Carbon::parse($date)->format('d/m/Y') }}</h1>
            <p class="text-gray-500 dark:text-slate-400 mt-2">{{ $total }} commande(s) à livrer ou à retirer ce jour.</p>
        </div>
        <div class="flex items-center gap-2">
            <form method="GET" class="flex items-center gap-2">
                <input type="date" name="date" value="{{ $date }}" class="input">
                <button type="submit" class="btn-outline">Changer</button>
            </form>
            <button type="button" onclick="window.print()" class="btn-primary">Imprimer</button>
        </div>
    </div>

    @foreach($parCreneau as $creneau => $liste)
        @continue($liste->isEmpty())
        <div class="card">
            <div class="card-header flex items-center justify-between">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ $creneau }}</h2>
                <span class="text-sm text-gray-500">{{ $liste->count() }} commande(s)</span>
            </div>
            <div class="card-body space-y-3">
                @foreach($liste as $commande)
                @include('dashboard.boutique.commandes._tournee-carte', ['commande' => $commande])
                @endforeach
            </div>
        </div>
    @endforeach

    @if($retraits->isNotEmpty())
    <div class="card">
        <div class="card-header flex items-center justify-between">
            <h2 class="text-lg font-semibold text-emerald-700 dark:text-emerald-300">Retraits en boutique</h2>
            <span class="text-sm text-gray-500">{{ $retraits->count() }} commande(s)</span>
        </div>
        <div class="card-body space-y-3">
            @foreach($retraits as $commande)
            @include('dashboard.boutique.commandes._tournee-carte', ['commande' => $commande])
            @endforeach
        </div>
    </div>
    @endif

    @if($total === 0)
    <div class="card"><div class="card-body text-center py-12 text-gray-500">Aucune commande prévue pour cette date.</div></div>
    @endif
</div>
</x-dashboard-layout>
