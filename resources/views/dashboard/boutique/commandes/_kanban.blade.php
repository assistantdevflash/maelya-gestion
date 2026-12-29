@php
    $libelles = [
        'nouvelle'       => 'Nouvelles',
        'acceptee'       => 'Acceptées',
        'en_preparation' => 'En préparation',
        'en_livraison'   => 'En livraison',
        'livree'         => 'Livrées',
    ];
    $transitions = [
        'nouvelle'       => [['statut' => 'acceptee', 'label' => 'Accepter']],
        'acceptee'       => [['statut' => 'en_preparation', 'label' => 'Préparer']],
        'en_preparation' => [['statut' => 'en_livraison', 'label' => 'Expédier']],
        'en_livraison'   => [['statut' => 'livree', 'label' => 'Livrée']],
        'livree'         => [],
    ];
@endphp

<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
    <div>
        <h1 class="text-3xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Kanban des commandes</h1>
        <p class="text-gray-500 dark:text-slate-400 mt-2">Faites avancer une commande d'une étape en un clic.</p>
    </div>
    <a href="{{ route('dashboard.boutique.commandes.index') }}" class="btn-outline">Vue liste</a>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 xl:grid-cols-5 gap-4">
    @foreach($colonnes as $statut => $liste)
    <div class="rounded-2xl bg-gray-50 dark:bg-slate-800/60 border border-gray-200 dark:border-slate-700 flex flex-col">
        <div class="px-4 py-3 border-b border-gray-200 dark:border-slate-700 flex items-center justify-between">
            <p class="font-semibold text-sm text-gray-800 dark:text-slate-200">{{ $libelles[$statut] ?? $statut }}</p>
            <span class="text-xs font-bold text-gray-500">{{ $liste->count() }}</span>
        </div>

        <div class="p-3 space-y-3 flex-1">
            @forelse($liste as $commande)
            <div class="bg-white dark:bg-slate-800 rounded-xl border border-gray-200 dark:border-slate-700 p-3 space-y-2">
                <a href="{{ route('dashboard.boutique.commandes.show', $commande) }}" class="block">
                    <p class="font-mono text-xs font-semibold text-primary-600">{{ $commande->numero }}</p>
                    <p class="font-semibold text-sm text-gray-900 dark:text-white truncate">{{ $commande->client_prenom }} {{ $commande->client_nom }}</p>
                </a>
                <p class="text-sm font-bold text-gray-900 dark:text-white">{{ number_format($commande->total, 0, ',', ' ') }} F</p>
                @if($commande->date_livraison_prevue || $commande->creneau_livraison)
                <p class="text-[11px] text-gray-500 dark:text-slate-400">
                    {{ $commande->estRetrait() ? 'Retrait' : 'Livraison' }}@if($commande->date_livraison_prevue) {{ $commande->date_livraison_prevue->format('d/m') }}@endif @if($commande->creneau_livraison) · {{ $commande->creneau_livraison }}@endif
                </p>
                @endif
                <div class="flex items-center gap-1.5">
                    <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $commande->payee ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">
                        {{ $commande->payee ? 'Payée' : 'À encaisser' }}
                    </span>
                    @if($commande->estRetrait())
                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Retrait</span>
                    @endif
                </div>

                @foreach($transitions[$statut] ?? [] as $action)
                <form method="POST" action="{{ route('dashboard.boutique.commandes.statut', $commande) }}" data-ajax data-fragment="kanban">
                    @csrf
                    <input type="hidden" name="statut" value="{{ $action['statut'] }}">
                    <input type="hidden" name="fragment" value="kanban">
                    <button type="submit" class="btn-primary btn-sm w-full">{{ $action['label'] }}</button>
                </form>
                @endforeach
            </div>
            @empty
            <p class="text-xs text-gray-400 px-1 py-4 text-center">Aucune commande</p>
            @endforelse
        </div>
    </div>
    @endforeach
</div>
