{{--
    Grille de prix par catégorie de véhicule.
    Variables : $categoriesVehicule, $valeurs (array categorie_id => prix), $prefixe ('') ou 'edition'
--}}
@if($categoriesVehicule->isEmpty())
    <div class="rounded-xl border border-dashed border-gray-300 dark:border-slate-600 px-4 py-3">
        <p class="text-xs text-gray-500 dark:text-slate-400">
            Aucune catégorie de véhicule : la formule utilisera son prix de base pour tous les véhicules.
            <span class="block mt-1">Créez vos catégories plus bas pour différencier les tarifs.</span>
        </p>
    </div>
@else
    <div class="rounded-xl border border-gray-200 dark:border-slate-600 overflow-hidden">
        <div class="px-3 py-2 bg-gray-50 dark:bg-slate-800/60 border-b border-gray-100 dark:border-slate-700">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-slate-400">Prix par catégorie de véhicule</p>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 p-3">
            @foreach($categoriesVehicule as $categorie)
                <div>
                    <label class="block text-[11px] font-medium text-gray-500 dark:text-slate-400 mb-1 truncate" title="{{ $categorie->nom }}">
                        {{ $categorie->nom }}
                    </label>
                    <input type="number" min="0" inputmode="numeric"
                           name="prix_categories[{{ $categorie->id }}]"
                           value="{{ $valeurs[$categorie->id] ?? '' }}"
                           placeholder="Prix de base"
                           class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
            @endforeach
        </div>
    </div>
@endif
