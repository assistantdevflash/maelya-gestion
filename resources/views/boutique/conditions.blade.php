@extends('boutique.layouts.app')

@section('title', 'Conditions de commande — ' . $institut->nom)

@section('content')
<main class="container mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="max-w-3xl mx-auto">
        <a href="{{ route('shop.index', $institut->slug) }}"
           class="inline-flex items-center gap-1.5 text-sm font-medium boutique-accent-hover text-gray-500 dark:text-slate-400 mb-4">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            Retour à la boutique
        </a>

        <article class="bg-white dark:bg-slate-800 rounded-2xl border border-gray-200 dark:border-slate-700 p-6 sm:p-8">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Conditions de commande</h1>
            <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">{{ $institut->nom }}</p>

            @if($conditions !== '')
                <div class="mt-6 text-sm leading-relaxed text-gray-700 dark:text-slate-300 space-y-3">
                    {!! nl2br(e($conditions)) !!}
                </div>
            @endif

            {{-- Rappel des conditions générales de la boutique : affiché même
                 quand le gérant n'a rien saisi, pour que le client sache
                 toujours à quoi s'en tenir. --}}
            <div class="mt-8 space-y-4 text-sm text-gray-700 dark:text-slate-300">
                <h2 class="text-base font-semibold text-gray-900 dark:text-white">Livraison et paiement</h2>
                <ul class="list-disc pl-5 space-y-1.5">
                    <li>Livraison : {{ $institut->boutique_delai_livraison ?: '2 à 5 jours ouvrables' }} après acceptation de la commande.</li>
                    @if($aZonesLivraison)
                    <li>Les frais de livraison dépendent de votre zone : ils sont calculés à l'étape de commande.</li>
                    @elseif((float) ($institut->boutique_frais_livraison ?? 0) > 0)
                    <li>Frais de livraison : {{ number_format((float) $institut->boutique_frais_livraison, 0, ',', ' ') }} F CFA par commande.</li>
                    @else
                    <li>Livraison gratuite.</li>
                    @endif
                    <li>Paiement {{ $paiementEnLigne ? 'à la livraison ou en ligne' : 'à la livraison' }}.</li>
                    <li>La commande peut être annulée par le client tant qu'elle n'est pas acceptée.</li>
                </ul>
            </div>

            @if($institut->telephone)
            <p class="mt-8 text-sm text-gray-500 dark:text-slate-400">
                Une question ? Contactez {{ $institut->nom }} au
                <a href="tel:{{ preg_replace('/\s+/', '', $institut->telephone) }}" class="boutique-accent font-semibold">{{ $institut->telephone }}</a>.
            </p>
            @endif
        </article>
    </div>
</main>
@endsection
