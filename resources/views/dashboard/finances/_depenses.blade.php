    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-display font-bold text-gray-900 tracking-tight">Depenses</h1>
            <p class="text-sm text-gray-500 mt-1">
                @if(auth()->user()->isEmploye())
                    Mes depenses enregistrees
                @else
                    Toutes les depenses
                @endif
            </p>
        </div>
        <button x-data @click="$dispatch('open-modal', 'add-depense')" class="btn-primary">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
            </svg>
            Nouvelle depense
        </button>
    </div>

    {{-- Total --}}
    <div class="card p-4 flex items-center justify-between">
        <span class="text-sm text-gray-500">Total des depenses</span>
        <span class="text-xl font-bold text-red-600">{{ number_format($totalPeriode, 0, ',', ' ') }} FCFA</span>
    </div>

    {{-- Liste --}}
    @if($depenses->count() > 0)
    <div class="card overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-100">
                <tr>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600">Description</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 hidden sm:table-cell">Categorie</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 hidden md:table-cell">Date</th>
                    <th class="px-4 py-3 text-right font-semibold text-gray-600">Montant</th>
                    <th class="px-4 py-3 text-right font-semibold text-gray-600">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @foreach($depenses as $depense)
                <tr class="hover:bg-gray-50 group transition-colors" data-depense="{{ $depense->id }}">
                    <td class="px-4 py-3">
                        <p class="font-semibold text-gray-900">{{ $depense->description }}</p>
                        @if($depense->notes)
                        <p class="text-xs text-gray-400">{{ $depense->notes }}</p>
                        @endif
                    </td>
                    <td class="px-4 py-3 hidden sm:table-cell">
                        <span class="badge badge-secondary text-xs">{{ \App\Models\Depense::categorieLabel($depense->categorie) }}</span>
                    </td>
                    <td class="px-4 py-3 text-gray-500 hidden md:table-cell text-xs">
                        {{ $depense->date->format('d/m/Y') }}
                    </td>
                    <td class="px-4 py-3 text-right font-bold text-red-600 font-mono">
                        {{ number_format($depense->montant, 0, ',', ' ') }} F
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex items-center justify-end gap-1.5">
                            <button x-data
                                    @click="$dispatch('open-edit-depense', {
                                        id: '{{ $depense->id }}',
                                        description: '{{ addslashes($depense->description) }}',
                                        categorie: '{{ $depense->categorie }}',
                                        montant: {{ $depense->montant }},
                                        date: '{{ $depense->date->format('Y-m-d') }}',
                                        notes: '{{ addslashes($depense->notes ?? '') }}',
                                        justificatif: '{{ addslashes($depense->justificatif ?? '') }}'
                                    })"
                                    class="btn-icon text-blue-500" title="Modifier">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                </svg>
                            </button>
                            <form method="POST" action="{{ route('dashboard.depenses.destroy', $depense) }}" data-ajax"
                                  data-confirm="Supprimer cette depense ?" class="inline">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn-icon text-red-500" title="Supprimer">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                    </svg>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $depenses->links() }}
        </div>
    </div>
    @else
    <div class="card p-12 text-center">
        <div class="text-4xl mb-3">💰</div>
        <p class="font-semibold text-gray-900 mb-1">Aucune depense</p>
        <p class="text-sm text-gray-500">Cliquez sur "Nouvelle depense" pour enregistrer une depense.</p>
    </div>
    @endif
