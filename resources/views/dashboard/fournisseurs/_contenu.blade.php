    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-display font-bold text-gray-900">Fournisseurs</h1>
            <p class="text-xs sm:text-sm text-gray-500 mt-0.5 sm:mt-1">{{ \App\Helpers\TexteHelper::pluriel($fournisseurs->total(), 'fournisseur', 'fournisseurs') }}</p>
        </div>
        <button @click="showForm = true; editing = null" class="btn-primary self-start sm:self-auto">+ Nouveau fournisseur</button>
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto -webkit-overflow-scrolling:touch">
        <table class="w-full text-sm min-w-[550px]">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr>
                    <th class="px-3 sm:px-4 py-3 text-left">Nom</th>
                    <th class="px-3 sm:px-4 py-3 text-left">Contact</th>
                    <th class="px-3 sm:px-4 py-3 text-left">Téléphone</th>
                    <th class="px-3 sm:px-4 py-3 text-left">Email</th>
                    <th class="px-3 sm:px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($fournisseurs as $f)
                    <tr class="{{ $f->actif ? '' : 'opacity-50' }}" data-fournisseur="{{ $f->id }}">
                        <td class="px-3 sm:px-4 py-3 font-semibold text-xs sm:text-sm">{{ $f->nom }}</td>
                        <td class="px-3 sm:px-4 py-3 text-xs text-gray-600">{{ $f->contact_principal ?? '—' }}</td>
                        <td class="px-3 sm:px-4 py-3 text-xs whitespace-nowrap">{{ $f->telephone ?? '—' }}</td>
                        <td class="px-3 sm:px-4 py-3 text-xs">{{ $f->email ?? '—' }}</td>
                        <td class="px-3 sm:px-4 py-3 text-right whitespace-nowrap">
                            <button @click="showForm = true; editing = {{ Js::from($f->toArray()) }}" class="text-primary-600 text-xs hover:underline">Éditer</button>
                            <form method="POST" action="{{ route('dashboard.fournisseurs.destroy', $f) }}" id="form-del-fourn-{{ $f->id }}" data-ajax class="inline">
                                @csrf @method('DELETE')
                                <button type="button"
                                        onclick="window.dispatchEvent(new CustomEvent('confirm-delete',{detail:{formId:'form-del-fourn-{{ $f->id }}',title:'Supprimer ce fournisseur ?',message:'Ce fournisseur sera d\u00e9finitivement supprim\u00e9.'}}))"
                                        class="text-red-600 text-xs ml-2">Suppr.</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-gray-400">Aucun fournisseur</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>
    {{ $fournisseurs->links() }}
