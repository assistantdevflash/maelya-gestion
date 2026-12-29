{{-- Header --}}
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
    <div>
        <h1 class="text-3xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Avis produits</h1>
        <p class="text-gray-500 dark:text-slate-400 mt-2">
            Les avis clients ne sont publiés qu'après votre validation.
        </p>
    </div>
</div>

{{-- Filtres par statut --}}
@php
    $onglets = [
        'en_attente' => 'En attente',
        'publie'     => 'Publiés',
        'refuse'     => 'Refusés',
        'tous'       => 'Tous',
    ];
@endphp
<div class="flex flex-wrap gap-2">
    @foreach($onglets as $valeur => $libelle)
    <a href="{{ route('dashboard.boutique.avis.index', array_filter(['statut' => $valeur === 'en_attente' ? null : $valeur, 'search' => request('search')])) }}"
       class="px-4 py-2 rounded-xl text-sm font-semibold border transition-colors {{ $statutActif === $valeur ? 'btn-primary border-transparent' : 'bg-white dark:bg-slate-800 border-gray-200 dark:border-slate-600 text-gray-700 dark:text-slate-200 hover:bg-gray-50' }}">
        {{ $libelle }}
        <span class="ml-1 opacity-70">({{ $compteurs[$valeur] ?? 0 }})</span>
    </a>
    @endforeach
</div>

<form method="GET" class="card">
    <div class="card-body flex flex-col sm:flex-row gap-3">
        @if($statutActif !== 'en_attente')
        <input type="hidden" name="statut" value="{{ $statutActif }}">
        @endif
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Produit, auteur, commentaire…" class="input flex-1">
        <button type="submit" class="btn-primary">Rechercher</button>
    </div>
</form>

@if($avis->isEmpty())
<div class="card">
    <div class="card-body text-center py-12">
        <p class="text-gray-500 dark:text-slate-400">Aucun avis dans cette vue.</p>
    </div>
</div>
@else
<div class="space-y-4">
    @foreach($avis as $unAvis)
    <div class="card" data-avis="{{ $unAvis->id }}">
        <div class="card-body space-y-3">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="font-semibold text-gray-900 dark:text-white">{{ $unAvis->auteur_nom }}</p>
                    <p class="text-sm text-gray-500 dark:text-slate-400">
                        {{ $unAvis->produit?->nom ?? 'Produit supprimé' }}
                        · {{ $unAvis->created_at->format('d/m/Y à H:i') }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-amber-500 font-semibold">{{ str_repeat('★', (int) $unAvis->note) }}{{ str_repeat('☆', 5 - (int) $unAvis->note) }}</span>
                    @include('dashboard.boutique.avis.partials.statut', ['statut' => $unAvis->statut])
                </div>
            </div>

            @if($unAvis->commentaire)
            <p class="text-sm text-gray-700 dark:text-slate-300 whitespace-pre-line">{{ $unAvis->commentaire }}</p>
            @endif

            @if($unAvis->reponse_proprietaire)
            <div class="pl-3 border-l-2 border-primary-400">
                <p class="text-xs font-semibold text-gray-700 dark:text-slate-200">Votre réponse</p>
                <p class="text-sm text-gray-600 dark:text-slate-300">{{ $unAvis->reponse_proprietaire }}</p>
            </div>
            @endif

            <div class="flex flex-wrap items-center gap-2 pt-2">
                @if($unAvis->statut !== 'publie')
                <form method="POST" action="{{ route('dashboard.boutique.avis.approuver', $unAvis) }}" data-ajax data-fragment="index">
                    @csrf
                    <button type="submit" class="btn-success btn-sm">Publier</button>
                </form>
                @endif
                @if($unAvis->statut !== 'refuse')
                <form method="POST" action="{{ route('dashboard.boutique.avis.refuser', $unAvis) }}" data-ajax data-fragment="index">
                    @csrf
                    <button type="submit" class="btn-outline btn-sm">Refuser</button>
                </form>
                @endif
                <form method="POST" action="{{ route('dashboard.boutique.avis.destroy', $unAvis) }}" data-ajax data-fragment="index"
                      data-confirm="Supprimer définitivement cet avis ?">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-danger btn-sm">Supprimer</button>
                </form>
            </div>

            <form method="POST" action="{{ route('dashboard.boutique.avis.repondre', $unAvis) }}" data-ajax data-fragment="index"
                  class="flex flex-col sm:flex-row gap-2 pt-2 border-t border-gray-100 dark:border-slate-700">
                @csrf
                <input type="text" name="reponse" value="{{ $unAvis->reponse_proprietaire }}" maxlength="1000"
                       placeholder="Répondre publiquement à cet avis…" class="input flex-1" required>
                <button type="submit" class="btn-primary btn-sm">Répondre</button>
            </form>
        </div>
    </div>
    @endforeach
</div>

<div class="mt-6">{{ $avis->links() }}</div>
@endif
