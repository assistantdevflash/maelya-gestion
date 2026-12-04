<x-dashboard-layout>
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Carnets de lavages</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Abonnements payés d'avance et solde restant par véhicule.</p>
            </div>
            <a href="{{ route('dashboard.lavage.passages.create') }}" class="btn-primary">Nouveau lavage</a>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @php
                $cartes = [
                    ['label' => 'Carnets actifs', 'valeur' => $stats['actifs']],
                    ['label' => 'Lavages restants', 'valeur' => $stats['solde_total']],
                    ['label' => 'Vendus ce mois', 'valeur' => $stats['vendus_mois']],
                    ['label' => 'CA carnets (mois)', 'valeur' => number_format($stats['ca_mois'], 0, ',', ' ').' F'],
                ];
            @endphp
            @foreach($cartes as $carte)
            <div class="card p-4">
                <p class="text-xs font-medium text-gray-500 dark:text-slate-400 truncate">{{ $carte['label'] }}</p>
                <p class="text-xl font-bold text-gray-900 dark:text-white leading-tight mt-1">{{ $carte['valeur'] }}</p>
            </div>
            @endforeach
        </div>

        {{-- Vente d'un carnet --}}
        <div class="card p-5 space-y-4" x-data="{ nb: 10, prix: 0 }">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Vendre un carnet</h2>
            <form method="POST" action="{{ route('dashboard.lavage.abonnements.store') }}" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="form-label">Plaque du véhicule *</label>
                        <input type="text" name="vehicule_plaque" required maxlength="20" value="{{ old('vehicule_plaque') }}"
                               placeholder="Ex : AB 123 CD" class="form-input uppercase dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Marque</label>
                        <input type="text" name="vehicule_marque" maxlength="50" value="{{ old('vehicule_marque') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Modèle</label>
                        <input type="text" name="vehicule_modele" maxlength="50" value="{{ old('vehicule_modele') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Client (nom)</label>
                        <input type="text" name="client_nom" maxlength="100" value="{{ old('client_nom') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Téléphone</label>
                        <input type="text" name="client_telephone" maxlength="30" value="{{ old('client_telephone') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Formule</label>
                        <select name="prestation_id" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="">— Toutes formules —</option>
                            @foreach($prestations as $prestation)
                                <option value="{{ $prestation->id }}" @selected(old('prestation_id') === $prestation->id)>
                                    {{ $prestation->nom }} ({{ number_format($prestation->prix, 0, ',', ' ') }} F)
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Libellé *</label>
                        <input type="text" name="libelle" required maxlength="150"
                               value="{{ old('libelle', 'Carnet de 10 lavages') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Nombre de lavages *</label>
                        <input type="number" name="nb_lavages" required min="1" max="200" x-model.number="nb"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Prix total (FCFA) *</label>
                        <input type="number" name="prix_total" required min="0" value="{{ old('prix_total', 0) }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Mode de paiement</label>
                        <select name="mode_paiement" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="cash">Espèces</option>
                            <option value="mobile_money">Mobile Money</option>
                            <option value="carte">Carte</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Référence paiement</label>
                        <input type="text" name="reference_paiement" maxlength="100" value="{{ old('reference_paiement') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Expire le</label>
                        <input type="date" name="expire_le" value="{{ old('expire_le') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="btn-primary">Enregistrer le carnet</button>
                </div>
            </form>
        </div>

        <form method="GET" action="{{ route('dashboard.lavage.abonnements.index') }}" class="flex flex-wrap gap-3 items-center">
            <input type="text" name="q" value="{{ $search }}" placeholder="Plaque, client, libellé…"
                   class="form-input flex-1 min-w-[220px] dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
            <select name="statut" class="form-select w-auto dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                <option value="">Tous les statuts</option>
                @foreach(\App\Models\LavageAbonnement::STATUTS as $code => $label)
                    <option value="{{ $code }}" @selected($statut === $code)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn-primary">Filtrer</button>
        </form>

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-slate-800/60">
                        <tr class="text-left text-[11px] uppercase tracking-wider text-gray-500 dark:text-slate-400">
                            <th class="px-4 py-3">Carnet</th>
                            <th class="px-4 py-3">Véhicule</th>
                            <th class="px-4 py-3">Client</th>
                            <th class="px-4 py-3 text-center">Solde</th>
                            <th class="px-4 py-3 text-right">Prix</th>
                            <th class="px-4 py-3">Statut</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                        @forelse($abonnements as $abonnement)
                        <tr class="hover:bg-gray-50 dark:hover:bg-slate-800/40 transition">
                            <td class="px-4 py-3">
                                <a href="{{ route('dashboard.lavage.abonnements.show', $abonnement) }}" class="font-semibold text-gray-900 dark:text-white hover:text-primary-600">
                                    {{ $abonnement->libelle }}
                                </a>
                                <p class="text-[11px] text-gray-400 dark:text-slate-500">{{ $abonnement->achete_le?->format('d/m/Y') }}</p>
                            </td>
                            <td class="px-4 py-3 text-gray-600 dark:text-slate-300">{{ $abonnement->vehicule?->plaque ?? '—' }}</td>
                            <td class="px-4 py-3 text-gray-600 dark:text-slate-300">{{ $abonnement->client?->nom_affichage ?? '—' }}</td>
                            <td class="px-4 py-3 text-center">
                                <span class="font-bold text-gray-900 dark:text-white">{{ $abonnement->solde }}</span>
                                <span class="text-xs text-gray-400 dark:text-slate-500">/{{ $abonnement->nb_lavages }}</span>
                            </td>
                            <td class="px-4 py-3 text-right text-gray-600 dark:text-slate-300">{{ number_format($abonnement->prix_total, 0, ',', ' ') }} F</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $abonnement->statut === 'actif' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : ($abonnement->statut === 'epuise' ? 'bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-400' : 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300') }}">
                                    {{ $abonnement->statut_label }}
                                </span>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-sm text-gray-400 dark:text-slate-500">Aucun carnet enregistré.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div>{{ $abonnements->links() }}</div>
    </div>
</x-dashboard-layout>
