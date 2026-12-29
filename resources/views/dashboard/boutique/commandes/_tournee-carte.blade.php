@php
    $tel = preg_replace('/[^0-9]/', '', (string) $commande->client_telephone);
    if ($tel && str_starts_with($tel, '0')) {
        $tel = '225' . $tel;
    }
@endphp
<div class="border border-gray-200 dark:border-slate-700 rounded-xl p-4 space-y-2">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <a href="{{ route('dashboard.boutique.commandes.show', $commande) }}"
               class="font-mono text-sm font-semibold text-primary-600">{{ $commande->numero }}</a>
            <p class="font-semibold text-gray-900 dark:text-white">{{ $commande->client_prenom }} {{ $commande->client_nom }}</p>
            <p class="text-sm text-gray-500 dark:text-slate-400">
                {{ $commande->client_telephone }}
                @if(! $commande->estRetrait() && $commande->client_adresse)
                · {{ $commande->client_adresse }}
                @endif
            </p>
        </div>
        <div class="text-right">
            <p class="font-bold text-gray-900 dark:text-white">{{ number_format($commande->total, 0, ',', ' ') }} F</p>
            <p class="text-xs text-gray-500">{{ $commande->payee ? 'Payée' : 'À encaisser' }}</p>
        </div>
    </div>

    <p class="text-sm text-gray-600 dark:text-slate-300">
        {{ $commande->items->map(fn ($i) => $i->quantite . '× ' . $i->nom_snapshot)->implode(', ') }}
    </p>

    <div class="flex flex-wrap items-center gap-2 pt-1">
        @if($tel)
        <a href="https://wa.me/{{ $tel }}?text={{ rawurlencode('Bonjour ' . $commande->client_prenom . ', votre commande ' . $commande->numero . ($commande->estRetrait() ? ' est prête à être retirée en boutique.' : ' sera livrée aujourd\'hui.')) }}"
           target="_blank" rel="noopener" class="btn-outline btn-sm">WhatsApp</a>
        @endif
        @if($commande->statut === 'en_livraison')
        <form method="POST" action="{{ route('dashboard.boutique.commandes.statut', $commande) }}" data-ajax data-fragment="index">
            @csrf
            <input type="hidden" name="statut" value="livree">
            <button type="submit" class="btn-success btn-sm">Marquer livrée</button>
        </form>
        @endif
    </div>
</div>
