@php
    /** @var \App\Models\LavageAbonnement $abonnement */
    $compact = $compact ?? false;
    $peutBasculer = in_array($abonnement->statut, ['actif', 'suspendu'], true);
    $supprimable = (int) $abonnement->lavages_utilises === 0;
@endphp

<div class="{{ $compact ? 'flex items-center justify-end gap-1' : 'flex items-center gap-2 flex-wrap pt-1 border-t border-gray-100 dark:border-slate-700' }}">
    <button type="button"
            @click="ouvrirEdition({
                id: @js($abonnement->id),
                libelle: @js($abonnement->libelle),
                nb_lavages: {{ (int) $abonnement->nb_lavages }},
                utilises: {{ (int) $abonnement->lavages_utilises }},
                expire_le: @js($abonnement->expire_le?->toDateString()),
                prestation_id: @js($abonnement->prestation_id),
                plaque: @js($abonnement->vehicule?->plaque_formatee ?? ''),
            })"
            class="btn-ghost text-xs" title="Modifier">
        Modifier
    </button>

    @if($peutBasculer)
        <form method="POST" data-ajax action="{{ route('dashboard.lavage.abonnements.toggle', $abonnement) }}">
            @csrf
            @method('PATCH')
            <button type="submit" class="btn-ghost text-xs {{ $abonnement->statut === 'actif' ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                {{ $abonnement->statut === 'actif' ? 'Désactiver' : 'Activer' }}
            </button>
        </form>
    @endif

    @if($supprimable)
        <form method="POST" data-ajax action="{{ route('dashboard.lavage.abonnements.destroy', $abonnement) }}"
              data-confirm="Supprimer définitivement ce carnet ?">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-ghost text-xs text-red-600 dark:text-red-400">Supprimer</button>
        </form>
    @else
        <span class="text-xs text-gray-300 dark:text-slate-600 cursor-not-allowed"
              title="Carnet déjà utilisé : annulez-le plutôt que de le supprimer.">Supprimer</span>
    @endif
</div>
