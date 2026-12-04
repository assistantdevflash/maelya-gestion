<x-dashboard-layout>
    <div class="max-w-5xl mx-auto space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
            <div class="flex items-start gap-3">
                <a href="{{ route('dashboard.pressing.depots.index') }}" class="btn-icon text-gray-400 hover:text-gray-600 mt-1" title="Retour">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                </a>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Dépôt #{{ $depot->numero }}</h1>
                        @php
                            $badge = match($depot->statut) {
                                'depose' => 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200',
                                'en_traitement' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300',
                                'pret' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
                                'retire' => 'bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-400',
                                'annule' => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
                            };
                        @endphp
                        <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $badge }}">{{ $depot->statut_label }}</span>
                    </div>
                    <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">
                        Créé le {{ $depot->date_depot?->format('d/m/Y à H:i') }}
                        par {{ $depot->user?->nom_complet ?? '—' }}
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <a href="{{ route('dashboard.pressing.depots.ticket', $depot) }}" target="_blank" rel="noopener" class="btn-secondary text-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4H7v4a2 2 0 002 2zM7 9V5a2 2 0 012-2h6a2 2 0 012 2v4"/></svg>
                    Imprimer
                </a>
                <a href="{{ $suiviUrl }}" target="_blank" rel="noopener" class="btn-secondary text-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                    Lien de suivi
                </a>
            </div>
        </div>

        @if($depot->statut === 'annule')
            <div class="rounded-xl border border-red-200 bg-red-50 dark:border-red-800/40 dark:bg-red-950/30 px-4 py-3">
                <p class="text-sm font-semibold text-red-800 dark:text-red-300">Dépôt annulé</p>
                <p class="text-xs text-red-600 dark:text-red-400 mt-1">
                    {{ $depot->motif_annulation ?: 'Aucun motif renseigné.' }}
                    @if($depot->annule_le) · le {{ $depot->annule_le->format('d/m/Y à H:i') }} @endif
                    @if($depot->annulePar) par {{ $depot->annulePar->nom_complet }} @endif
                </p>
            </div>
        @endif

        {{-- Étapes --}}
        <div class="card p-4">
            @php
                $etapes = ['depose' => 'Déposé', 'en_traitement' => 'En traitement', 'pret' => 'Prêt', 'retire' => 'Retiré'];
                $position = array_search($depot->statut, array_keys($etapes), true);
            @endphp
            <div class="flex items-center gap-2 sm:gap-4 overflow-x-auto">
                @foreach($etapes as $code => $label)
                    @php
                        $index = array_search($code, array_keys($etapes), true);
                        $fait = $position !== false && $index <= $position;
                        $actif = $depot->statut === $code;
                    @endphp
                    <div class="flex items-center gap-2 flex-shrink-0">
                        <span class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold
                            {{ $fait ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-400 dark:bg-slate-700 dark:text-slate-500' }}
                            {{ $actif ? 'ring-4 ring-primary-100 dark:ring-primary-900/40' : '' }}">
                            {{ $index + 1 }}
                        </span>
                        <span class="text-xs font-medium {{ $fait ? 'text-gray-900 dark:text-white' : 'text-gray-400 dark:text-slate-500' }}">{{ $label }}</span>
                        @if(!$loop->last)
                            <span class="hidden sm:block w-8 h-0.5 {{ $position !== false && $index < $position ? 'bg-primary-500' : 'bg-gray-200 dark:bg-slate-700' }}"></span>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            {{-- Colonne principale --}}
            <div class="lg:col-span-2 space-y-5">
                {{-- Lignes --}}
                <div class="card overflow-hidden">
                    <div class="px-5 py-3 border-b border-gray-100 dark:border-slate-700 flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Pièces déposées</h2>
                        <span class="text-xs text-gray-400 dark:text-slate-500">{{ $depot->total_pieces }} pièce(s)</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-100 dark:divide-slate-700">
                            <thead class="bg-gray-50 dark:bg-slate-800">
                                <tr>
                                    <th class="px-5 py-2.5 text-left text-[11px] font-medium text-gray-500 dark:text-slate-400 uppercase">Désignation</th>
                                    <th class="px-5 py-2.5 text-left text-[11px] font-medium text-gray-500 dark:text-slate-400 uppercase">Options</th>
                                    <th class="px-5 py-2.5 text-center text-[11px] font-medium text-gray-500 dark:text-slate-400 uppercase">Qté</th>
                                    <th class="px-5 py-2.5 text-right text-[11px] font-medium text-gray-500 dark:text-slate-400 uppercase">P.U.</th>
                                    <th class="px-5 py-2.5 text-right text-[11px] font-medium text-gray-500 dark:text-slate-400 uppercase">Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                                @foreach($depot->lignes as $ligne)
                                <tr>
                                    <td class="px-5 py-3">
                                        <p class="text-sm font-medium text-gray-900 dark:text-white">{{ $ligne->designation }}</p>
                                        @if($ligne->type_piece)
                                            <p class="text-[11px] text-gray-400 dark:text-slate-500">{{ $ligne->type_piece }}</p>
                                        @endif
                                        @if($ligne->observations)
                                            <p class="text-[11px] text-amber-600 dark:text-amber-400 mt-0.5">{{ $ligne->observations }}</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-xs text-gray-500 dark:text-slate-400">{{ $ligne->options_libelle }}</td>
                                    <td class="px-5 py-3 text-center text-sm text-gray-700 dark:text-slate-300">{{ $ligne->quantite }}</td>
                                    <td class="px-5 py-3 text-right text-sm text-gray-700 dark:text-slate-300">{{ number_format($ligne->prix_unitaire, 0, ',', ' ') }} F</td>
                                    <td class="px-5 py-3 text-right text-sm font-semibold text-gray-900 dark:text-white">{{ number_format($ligne->sous_total, 0, ',', ' ') }} F</td>
                                </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="bg-gray-50 dark:bg-slate-800">
                                    <td colspan="4" class="px-5 py-3 text-right text-sm font-semibold text-gray-700 dark:text-slate-300">TOTAL</td>
                                    <td class="px-5 py-3 text-right text-base font-bold text-primary-600 dark:text-primary-400">{{ number_format($depot->montant_total, 0, ',', ' ') }} F</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                {{-- Historique --}}
                <div class="card p-5">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-4">Historique des statuts</h2>
                    <div class="relative ml-3 border-l-2 border-gray-100 dark:border-slate-700 space-y-4">
                        @forelse($depot->statuts as $statut)
                        <div class="ml-5 relative">
                            <span class="absolute -left-[29px] w-4 h-4 rounded-full bg-primary-500 ring-4 ring-white dark:ring-slate-900"></span>
                            <p class="text-sm font-medium text-gray-900 dark:text-white">{{ $statut->statut_label }}</p>
                            <p class="text-[11px] text-gray-400 dark:text-slate-500">
                                {{ $statut->created_at?->format('d/m/Y à H:i') }}
                                @if($statut->user) · {{ $statut->user->nom_complet }} @endif
                            </p>
                            @if($statut->commentaire)
                                <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">{{ $statut->commentaire }}</p>
                            @endif
                        </div>
                        @empty
                        <p class="text-sm text-gray-400 dark:text-slate-500">Aucun historique.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- Colonne latérale --}}
            <div class="space-y-5">
                {{-- Client --}}
                <div class="card p-5 space-y-2">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Client</h2>
                    @if($depot->client)
                        <p class="text-base font-semibold text-gray-900 dark:text-white">{{ $depot->client->nom_affichage }}</p>
                        <p class="text-sm text-gray-500 dark:text-slate-400">{{ $depot->client->telephone ?? '—' }}</p>
                        @if($depot->client->email)
                            <p class="text-sm text-gray-500 dark:text-slate-400">{{ $depot->client->email }}</p>
                        @endif
                        <a href="{{ route('dashboard.clients.show', $depot->client) }}" class="text-xs text-primary-600 dark:text-primary-400 hover:underline">Voir la fiche client</a>
                    @else
                        <p class="text-sm text-gray-500 dark:text-slate-400">Client de passage (non rattaché à une fiche).</p>
                    @endif
                </div>

                {{-- Retrait --}}
                <div class="card p-5 space-y-2">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Retrait</h2>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500 dark:text-slate-400">Date promise</span>
                        <span class="font-medium {{ $depot->est_en_retard ? 'text-red-600' : 'text-gray-900 dark:text-white' }}">
                            {{ $depot->date_retrait_prevue?->format('d/m/Y') ?? '—' }}
                        </span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500 dark:text-slate-400">Code de retrait</span>
                        <span class="font-mono font-semibold text-gray-900 dark:text-white">{{ $depot->code_retrait }}</span>
                    </div>
                    @if($depot->retire_le)
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500 dark:text-slate-400">Retiré le</span>
                        <span class="font-medium text-gray-900 dark:text-white">{{ $depot->retire_le->format('d/m/Y H:i') }}</span>
                    </div>
                    @endif
                    @if($depot->notes)
                        <p class="text-xs text-gray-500 dark:text-slate-400 pt-2 border-t border-gray-100 dark:border-slate-700">{{ $depot->notes }}</p>
                    @endif
                </div>

                {{-- Paiement --}}
                <div class="card p-5 space-y-3">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Paiement</h2>

                    <div class="space-y-1.5 text-sm">
                        <div class="flex justify-between">
                            <span class="text-gray-500 dark:text-slate-400">Total</span>
                            <span class="font-semibold text-gray-900 dark:text-white">{{ number_format($depot->montant_total, 0, ',', ' ') }} F</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-500 dark:text-slate-400">Encaissé</span>
                            <span class="font-semibold text-emerald-600 dark:text-emerald-400">{{ number_format($depot->montant_paye, 0, ',', ' ') }} F</span>
                        </div>
                        <div class="flex justify-between pt-1.5 border-t border-gray-100 dark:border-slate-700">
                            <span class="text-gray-500 dark:text-slate-400">Reste</span>
                            <span class="font-bold {{ $depot->est_impaye ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400' }}">{{ number_format($depot->montant_restant, 0, ',', ' ') }} F</span>
                        </div>
                    </div>

                    @if($depot->statut !== 'annule' && $depot->montant_restant > 0)
                    <form method="POST" action="{{ route('dashboard.pressing.depots.paiement', $depot) }}" class="space-y-2 pt-2 border-t border-gray-100 dark:border-slate-700">
                        @csrf
                        <div>
                            <label class="form-label text-xs">Montant à encaisser</label>
                            <input type="number" name="montant" min="1" max="{{ $depot->montant_restant }}" value="{{ $depot->montant_restant }}" required
                                   class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        </div>
                        <div>
                            <label class="form-label text-xs">Mode</label>
                            <select name="mode_paiement" class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                <option value="cash">Espèces</option>
                                <option value="mobile_money">Mobile money</option>
                                <option value="carte">Carte bancaire</option>
                            </select>
                        </div>
                        <input type="text" name="reference_paiement" maxlength="100" placeholder="Référence (facultatif)"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        <button type="submit" class="btn-primary w-full text-sm">Encaisser</button>
                    </form>
                    @endif

                    @if($depot->ventes->isNotEmpty())
                    <div class="pt-2 border-t border-gray-100 dark:border-slate-700 space-y-1.5">
                        @foreach($depot->ventes as $vente)
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-gray-500 dark:text-slate-400">{{ $vente->created_at?->format('d/m/Y H:i') }} · {{ $vente->libelle_mode_paiement }}</span>
                                <span class="font-medium {{ $vente->statut === 'annulee' ? 'line-through text-gray-400' : 'text-gray-900 dark:text-white' }}">{{ number_format($vente->total, 0, ',', ' ') }} F</span>
                            </div>
                        @endforeach
                    </div>
                    @endif
                </div>

                {{-- Actions --}}
                @if($depot->statut !== 'annule' && $depot->statut !== 'retire')
                <div class="card p-5 space-y-2">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Actions</h2>

                    @if($depot->peutPasserA('en_traitement'))
                        <form method="POST" action="{{ route('dashboard.pressing.depots.statut', $depot) }}">
                            @csrf
                            <input type="hidden" name="statut" value="en_traitement">
                            <button type="submit" class="btn-secondary w-full text-sm">Marquer en traitement</button>
                        </form>
                    @endif

                    @if($depot->peutPasserA('pret'))
                        <form method="POST" action="{{ route('dashboard.pressing.depots.statut', $depot) }}">
                            @csrf
                            <input type="hidden" name="statut" value="pret">
                            <button type="submit" class="btn-primary w-full text-sm">Marquer prêt</button>
                        </form>
                    @endif

                    @if($depot->peutPasserA('retire'))
                        <form method="POST" action="{{ route('dashboard.pressing.depots.statut', $depot) }}"
                              onsubmit="return confirm('Confirmer le retrait de ce dépôt ?{{ $depot->est_impaye ? ' Il reste ' . number_format($depot->montant_restant, 0, ',', ' ') . ' F à payer.' : '' }}')">
                            @csrf
                            <input type="hidden" name="statut" value="retire">
                            <button type="submit" class="btn-primary w-full text-sm">Marquer retiré</button>
                        </form>
                    @endif

                    <details class="pt-2 border-t border-gray-100 dark:border-slate-700">
                        <summary class="text-xs font-medium text-red-600 dark:text-red-400 cursor-pointer">Annuler le dépôt</summary>
                        <form method="POST" action="{{ route('dashboard.pressing.depots.annuler', $depot) }}" class="mt-2 space-y-2"
                              onsubmit="return confirm('Annuler ce dépôt ? Les encaissements seront transformés en avoir.')">
                            @csrf
                            <input type="text" name="motif_annulation" maxlength="255" placeholder="Motif (facultatif)"
                                   class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <button type="submit" class="btn-danger w-full text-sm">Confirmer l'annulation</button>
                        </form>
                    </details>
                </div>
                @endif

                {{-- Partage --}}
                <div class="card p-5 space-y-2">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Partager</h2>
                    <p class="text-xs text-gray-500 dark:text-slate-400">Lien de suivi pour le client :</p>
                    <div class="flex gap-2">
                        <input id="lien-suivi" type="text" readonly value="{{ $suiviUrl }}"
                               class="form-input text-xs flex-1 dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        <button type="button" onclick="copierLien('lien-suivi')" class="btn-secondary text-xs px-3">Copier</button>
                    </div>
                    <a href="https://wa.me/?text={{ urlencode('Suivi de votre dépôt pressing #' . $depot->numero . ' : ' . $suiviUrl) }}"
                       target="_blank" rel="noopener" class="btn-secondary w-full text-sm text-center">
                        Partager par WhatsApp
                    </a>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        function copierLien(id) {
            const input = document.getElementById(id);
            if (!input) return;

            input.select();
            input.setSelectionRange(0, 99999);

            if (navigator.clipboard) {
                navigator.clipboard.writeText(input.value);
            } else {
                document.execCommand('copy');
            }
        }
    </script>
    @endpush
</x-dashboard-layout>
