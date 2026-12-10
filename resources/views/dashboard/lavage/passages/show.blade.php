<x-dashboard-layout>
    <div class="max-w-5xl mx-auto space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
            <div class="flex items-start gap-3">
                <a href="{{ route('dashboard.lavage.passages.index') }}" class="btn-icon text-gray-400 hover:text-gray-600 mt-1" title="Retour">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                </a>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Lavage #{{ $passage->numero }}</h1>
                        <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ match($passage->statut) {
                            'en_attente' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300',
                            'en_cours' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300',
                            'termine' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
                            'annule' => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
                            default => 'bg-gray-100 text-gray-600',
                        } }}">{{ $passage->statut_label }}</span>
                    </div>
                    <p class="text-sm text-gray-500 dark:text-slate-400 mt-0.5">
                        {{ $passage->date_passage?->format('d/m/Y à H:i') }}
                        · saisi par {{ $passage->user?->nom_complet ?? '—' }}
                    </p>
                </div>
            </div>

            {{-- Libellés à partir de `sm`, icônes seules sur mobile. --}}
            <div class="flex items-center gap-2 flex-nowrap sm:flex-wrap">
                <div x-data="printButton()">
                    <button type="button"
                            @click="print('{{ route('dashboard.lavage.passages.ticket', $passage) }}', 'Lavage-{{ $passage->numero }}.pdf')"
                            :disabled="loading"
                            title="Imprimer le ticket"
                            aria-label="Imprimer le ticket"
                            class="btn-secondary text-sm !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem] disabled:opacity-50 disabled:cursor-not-allowed">
                        <svg x-show="!loading" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4H7v4a2 2 0 002 2zM7 9V5a2 2 0 012-2h6a2 2 0 012 2v4"/></svg>
                        <svg x-show="loading" x-cloak class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span class="hidden sm:inline" x-text="loading ? 'Impression…' : 'Imprimer'"></span>
                    </button>
                </div>
                <a href="{{ $suiviUrl }}" target="_blank" rel="noopener"
                   title="Lien de suivi client" aria-label="Lien de suivi client"
                   class="btn-secondary text-sm !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem]">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                    <span class="hidden sm:inline">Lien de suivi</span>
                </a>
            </div>
        </div>

        {{-- Stepper --}}
        @php
            $etapes = ['en_attente' => 'En attente', 'en_cours' => 'En cours', 'termine' => 'Terminé'];
            $position = array_search($passage->statut, array_keys($etapes), true);
        @endphp
        @if($passage->statut !== 'annule')
        <div class="card p-4">
            <div class="flex items-center gap-2 overflow-x-auto">
                @foreach($etapes as $code => $label)
                    @php
                        $index = array_search($code, array_keys($etapes), true);
                        $fait = $position !== false && $index <= $position;
                    @endphp
                    <div class="flex items-center gap-2 flex-shrink-0">
                        <span class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold {{ $fait ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-400 dark:bg-slate-700 dark:text-slate-500' }}">{{ $index + 1 }}</span>
                        <span class="text-xs font-medium {{ $fait ? 'text-gray-900 dark:text-white' : 'text-gray-400 dark:text-slate-500' }}">{{ $label }}</span>
                        @if(!$loop->last)
                            <span class="w-8 h-0.5 {{ $position !== false && $index < $position ? 'bg-primary-600' : 'bg-gray-200 dark:bg-slate-700' }}"></span>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            {{-- Formules --}}
            <div class="card p-5 lg:col-span-2 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Formules</h2>
                    <span class="text-xs text-gray-400 dark:text-slate-500">{{ $passage->lignes->sum('quantite') }} prestation(s)</span>
                </div>

                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-[11px] uppercase tracking-wider text-gray-400 dark:text-slate-500">
                            <th class="pb-2">Désignation</th>
                            <th class="pb-2 text-center">Qté</th>
                            <th class="pb-2 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                        @foreach($passage->lignes as $ligne)
                        <tr>
                            <td class="py-2">
                                <p class="font-medium text-gray-900 dark:text-white">{{ $ligne->designation }}</p>
                                @if($ligne->observations)
                                    <p class="text-[11px] text-gray-400 dark:text-slate-500">{{ $ligne->observations }}</p>
                                @endif
                            </td>
                            <td class="py-2 text-center text-gray-600 dark:text-slate-300">{{ $ligne->quantite }}</td>
                            <td class="py-2 text-right font-medium text-gray-900 dark:text-white">{{ number_format($ligne->sous_total, 0, ',', ' ') }} F</td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-bold">
                            <td colspan="2" class="pt-3 text-gray-900 dark:text-white">TOTAL</td>
                            <td class="pt-3 text-right text-gray-900 dark:text-white">{{ number_format($passage->montant_total, 0, ',', ' ') }} FCFA</td>
                        </tr>
                        @if($passage->est_annule)
                        <tr class="text-gray-500 dark:text-slate-400">
                            <td colspan="2" class="pt-1 text-sm">
                                Lavage annulé{{ $passage->abonnement ? ' — carnet recrédité' : '' }}
                            </td>
                            <td class="pt-1 text-right text-sm">Aucun montant dû</td>
                        </tr>
                        @else
                            @if($passage->montant_paye > 0)
                            <tr class="text-emerald-600">
                                <td colspan="2" class="pt-1 text-sm">{{ $passage->abonnement ? 'Payé (carnet)' : 'Payé' }}</td>
                                <td class="pt-1 text-right text-sm">{{ number_format($passage->montant_paye, 0, ',', ' ') }} FCFA</td>
                            </tr>
                            @endif
                        @endif
                        @if($passage->est_impaye)
                        <tr class="text-red-600">
                            <td colspan="2" class="pt-1 text-sm font-semibold">Reste à payer</td>
                            <td class="pt-1 text-right text-sm font-semibold">{{ number_format($passage->montant_restant, 0, ',', ' ') }} FCFA</td>
                        </tr>
                        @endif
                    </tfoot>
                </table>

                @if($passage->notes)
                    <p class="text-xs text-gray-500 dark:text-slate-400 border-t border-gray-100 dark:border-slate-700 pt-3">{{ $passage->notes }}</p>
                @endif
            </div>

            {{-- Véhicule / client --}}
            <div class="space-y-5">
                <div class="card p-5 space-y-3">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Véhicule</h2>
                    <div>
                        <p class="text-lg font-bold text-gray-900 dark:text-white">{{ $passage->vehicule?->plaque_formatee ?? '—' }}</p>
                        <p class="text-xs text-gray-500 dark:text-slate-400">{{ $passage->vehicule?->description }}</p>
                        @if($passage->vehicule?->couleur)
                            <p class="text-xs text-gray-400 dark:text-slate-500">{{ $passage->vehicule->couleur }}</p>
                        @endif
                    </div>
                    <div class="text-sm text-gray-600 dark:text-slate-300 border-t border-gray-100 dark:border-slate-700 pt-3">
                        <p class="text-xs text-gray-400 dark:text-slate-500">Client</p>
                        <p>{{ $passage->client?->nom_affichage ?? 'Client de passage' }}</p>
                        @if($passage->client?->telephone)
                            <p class="text-xs text-gray-400 dark:text-slate-500">{{ $passage->client->telephone }}</p>
                        @endif
                    </div>
                    <div class="text-sm text-gray-600 dark:text-slate-300">
                        <p class="text-xs text-gray-400 dark:text-slate-500">Laveur</p>
                        <p>{{ $passage->employe?->nom_complet ?? 'Non affecté' }}</p>
                    </div>
                    @if($passage->abonnement)
                    <div class="rounded-xl border p-3 {{ $passage->est_annule
                        ? 'bg-gray-50 dark:bg-slate-800/60 border-gray-200 dark:border-slate-600'
                        : 'bg-emerald-50 dark:bg-emerald-950/20 border-emerald-200 dark:border-emerald-800/40' }}">
                        <p class="text-xs font-semibold {{ $passage->est_annule ? 'text-gray-600 dark:text-slate-300' : 'text-emerald-700 dark:text-emerald-300' }}">
                            {{ $passage->abonnement->libelle }}
                        </p>
                        <p class="text-[11px] {{ $passage->est_annule ? 'text-gray-500 dark:text-slate-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                            @if($passage->est_annule)
                                Lavage annulé : le carnet a été recrédité — solde {{ $passage->abonnement->solde }} lavage(s)
                            @else
                                Solde : {{ $passage->abonnement->solde }} lavage(s)
                            @endif
                        </p>
                    </div>
                    @endif
                </div>

                {{-- Actions --}}
                @if(! $passage->estTermine())
                <div class="card p-5 space-y-3">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Actions</h2>

                    @if($passage->statut === 'en_attente')
                        <form method="POST" action="{{ route('dashboard.lavage.passages.statut', $passage) }}" class="space-y-2">
                            @csrf
                            <input type="hidden" name="statut" value="en_cours">
                            <label class="form-label text-xs">Laveur</label>
                            <select name="employe_id" class="form-select text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                <option value="">— Non affecté —</option>
                                @foreach($employes as $employe)
                                    <option value="{{ $employe->id }}" @selected($passage->employe_id === $employe->id)>{{ $employe->nom_complet }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn-primary w-full text-sm">Démarrer le lavage</button>
                        </form>
                    @elseif($passage->statut === 'en_cours')
                        <form method="POST" action="{{ route('dashboard.lavage.passages.statut', $passage) }}" class="space-y-2">
                            @csrf
                            <input type="hidden" name="statut" value="termine">
                            <label class="form-label text-xs">Laveur</label>
                            <select name="employe_id" class="form-select text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                <option value="">— Non affecté —</option>
                                @foreach($employes as $employe)
                                    <option value="{{ $employe->id }}" @selected($passage->employe_id === $employe->id)>{{ $employe->nom_complet }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn-primary w-full text-sm">Marquer terminé</button>
                        </form>
                    @endif

                    @if($passage->statut !== 'annule')
                    <form method="POST" action="{{ route('dashboard.lavage.passages.annuler', $passage) }}"
                          data-confirm="Annuler ce lavage ?">
                        @csrf
                        <button type="submit" class="btn-ghost text-xs text-red-600 dark:text-red-400 w-full">Annuler le lavage</button>
                    </form>
                    @endif
                </div>
                @endif

                {{-- Encaissement --}}
                @if($passage->statut !== 'annule' && $passage->montant_restant > 0)
                <div class="card p-5 space-y-3">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Encaisser le solde</h2>
                    <form method="POST" action="{{ route('dashboard.lavage.passages.paiement', $passage) }}" class="space-y-2">
                        @csrf
                        <div>
                            <label class="form-label text-xs">Montant (FCFA)</label>
                            <input type="number" name="montant" min="1" max="{{ $passage->montant_restant }}"
                                   value="{{ $passage->montant_restant }}" required
                                   class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        </div>
                        <div>
                            <label class="form-label text-xs">Mode</label>
                            <select name="mode_paiement" class="form-select text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                <option value="cash">Espèces</option>
                                <option value="mobile_money">Mobile Money</option>
                                <option value="carte">Carte</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label text-xs">Référence</label>
                            <input type="text" name="reference_paiement" maxlength="100"
                                   class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        </div>
                        <button type="submit" class="btn-primary w-full text-sm">Encaisser</button>
                    </form>
                </div>
                @endif
            </div>
        </div>

        {{--Historique--}}
        <div class="card p-5">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-3">Historique</h2>
            <div class="space-y-2">
                @foreach($passage->statuts as $statut)
                    <div class="flex items-start gap-3 text-sm">
                        <span class="w-2 h-2 rounded-full bg-primary-500 mt-1.5 flex-shrink-0"></span>
                        <div class="min-w-0">
                            <p class="font-medium text-gray-800 dark:text-slate-200">{{ $statut->statut_label }}</p>
                            <p class="text-[11px] text-gray-400 dark:text-slate-500">
                                {{ $statut->created_at?->format('d/m/Y à H:i') }}
                                @if($statut->user) · {{ $statut->user->nom_complet }} @endif
                                @if($statut->commentaire) · {{ $statut->commentaire }} @endif
                            </p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</x-dashboard-layout>
