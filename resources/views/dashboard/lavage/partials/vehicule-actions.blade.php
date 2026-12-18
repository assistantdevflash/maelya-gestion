@php
    /** @var \App\Models\LavageVehicule $vehicule */
    $compact = $compact ?? false;
    $supprimable = (int) $vehicule->passages_count === 0 && (int) $vehicule->abonnements_count === 0;
@endphp

<div class="{{ $compact ? 'flex items-center justify-end gap-1' : 'flex items-center gap-2 flex-wrap pt-1 border-t border-gray-100 dark:border-slate-700' }}">
    <button type="button"
            @click="ouvrirEdition({
                id: @js($vehicule->id),
                plaque: @js($vehicule->plaque_formatee),
                categorie_vehicule_id: @js($vehicule->categorie_vehicule_id),
                marque: @js($vehicule->marque),
                modele: @js($vehicule->modele),
                couleur: @js($vehicule->couleur),
                client_id: @js($vehicule->client_id),
                client_nom: @js($vehicule->client?->nom_affichage),
                notes: @js($vehicule->notes),
            })"
            class="btn-ghost text-xs" title="Modifier la fiche">
        Modifier
    </button>

    <form method="POST" data-ajax action="{{ route('dashboard.lavage.vehicules.toggle', $vehicule) }}">
        @csrf
        @method('PATCH')
        <button type="submit" class="btn-ghost text-xs {{ $vehicule->actif ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400' }}">
            {{ $vehicule->actif ? 'Archiver' : 'Réactiver' }}
        </button>
    </form>

    @if($supprimable)
        <form method="POST" data-ajax action="{{ route('dashboard.lavage.vehicules.destroy', $vehicule) }}"
              data-confirm="Supprimer définitivement la fiche {{ $vehicule->plaque_formatee }} ?">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-ghost text-xs text-red-600 dark:text-red-400">Supprimer</button>
        </form>
    @else
        <span class="text-xs text-gray-300 dark:text-slate-600 cursor-not-allowed"
              title="Véhicule utilisé par un lavage ou un carnet : archivez-le plutôt.">Supprimer</span>
    @endif
</div>
