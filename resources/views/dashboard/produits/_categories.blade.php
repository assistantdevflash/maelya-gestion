    @if($categories->count() > 0)
    <div class="divide-y divide-gray-100 border border-gray-100 rounded-xl overflow-hidden">
        @foreach($categories as $cat)
        <div class="flex items-center justify-between px-4 py-3 hover:bg-gray-50 group" x-data="{ editing: false, nom: '{{ addslashes($cat->nom) }}' }">
            <template x-if="!editing">
                <div class="flex items-center justify-between w-full">
                    <span class="text-sm font-medium text-gray-900">{{ $cat->nom }}</span>
                    <span class="text-xs text-gray-400">{{ \App\Helpers\TexteHelper::pluriel($cat->produits_count ?? $cat->produits()->count(), 'produit', 'produits') }}</span>
                </div>
            </template>
            <template x-if="editing">
                <form method="POST" action="{{ route('dashboard.categories-produits.update', $cat) }}" data-ajax class="flex gap-2 w-full">
                    @csrf @method('PUT')
                    <input type="text" name="nom" x-model="nom" required maxlength="100" class="form-input flex-1 text-sm">
                    <button type="submit" class="btn-primary text-xs px-3">OK</button>
                    <button type="button" @click="editing = false" class="btn-outline text-xs px-3">×</button>
                </form>
            </template>
            <div class="flex items-center gap-1 ml-2 opacity-0 group-hover:opacity-100 transition-opacity" x-show="!editing">
                <button @click="editing = true" class="btn-icon" title="Renommer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                </button>
                <form id="delete-cat-{{ $cat->id }}" method="POST" action="{{ route('dashboard.categories-produits.destroy', $cat) }}" data-ajax>
                    @csrf @method('DELETE')
                </form>
                <button @click="$dispatch('confirm-delete', { formId: 'delete-cat-{{ $cat->id }}', title: 'Supprimer cette catégorie ?', message: 'La catégorie {{ addslashes($cat->nom) }} sera supprimée.' })" class="btn-icon text-red-400 hover:text-red-600" title="Supprimer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                </button>
            </div>
        </div>
        @endforeach
    </div>
    @else
    <p class="text-sm text-gray-400 text-center py-4">Aucune catégorie. Créez-en une ci-dessus.</p>
    @endif
