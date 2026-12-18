@php
    /** @var \App\Models\Prestation $prestation */
    $compact = $compact ?? false;
@endphp

<div class="{{ $compact ? 'flex items-center justify-end gap-1' : 'flex items-center gap-2 flex-wrap pt-1 border-t border-gray-100 dark:border-slate-700' }}">
    <button type="button"
            @click="ouvrirEdition({
                id: @js($prestation->id),
                nom: @js($prestation->nom),
                prix: {{ (int) $prestation->prix }},
                duree: @js($prestation->duree),
                description: @js($prestation->description),
                prix_categories: @js($prestation->lavagePrix->mapWithKeys(fn ($ligne) => [$ligne->categorie_vehicule_id => (int) $ligne->prix])),
            })"
            class="btn-ghost text-xs" title="Modifier">
        Modifier
    </button>

    <form method="POST" data-ajax action="{{ route('dashboard.lavage.formules.toggle', $prestation) }}">
        @csrf
        @method('PATCH')
        <button type="submit" class="btn-ghost text-xs {{ $prestation->actif ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400' }}">
            {{ $prestation->actif ? 'Désactiver' : 'Activer' }}
        </button>
    </form>

    <form method="POST" data-ajax action="{{ route('dashboard.lavage.formules.destroy', $prestation) }}"
          data-confirm="Supprimer cette formule ?">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn-ghost text-xs text-red-600 dark:text-red-400">Supprimer</button>
    </form>
</div>
