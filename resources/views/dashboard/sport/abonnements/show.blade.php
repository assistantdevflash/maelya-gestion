<x-dashboard-layout>
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <a href="{{ route('dashboard.sport.abonnements.index') }}" class="text-gray-400 hover:text-gray-600 dark:hover:text-slate-300" title="Retour" aria-label="Retour">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                    </a>
                    <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight break-words">{{ $abonnement->libelle }}</h1>
                </div>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">
                    <a href="{{ route('dashboard.sport.membres.show', $abonnement->membre) }}" class="hover:underline">{{ $abonnement->membre?->nom_complet }}</a>
                    · {{ $abonnement->membre?->numero }}
                    · {{ $abonnement->date_debut?->format('d/m/Y') }} → {{ $abonnement->date_fin?->format('d/m/Y') ?? 'sans échéance' }}
                </p>
            </div>
            <div class="flex items-center gap-2 flex-nowrap">
                {{-- Impression de la fiche remise au membre : action principale,
                     elle garde son libellé sur mobile ; les actions d'administration
                     passent en icônes sous 640 px. --}}
                <div x-data="printButton()">
                    <button type="button"
                            @click="print('{{ route('dashboard.sport.abonnements.fiche', $abonnement) }}', 'fiche-abonnement-{{ $abonnement->membre?->numero }}.pdf')"
                            :disabled="loading"
                            title="Imprimer la fiche" aria-label="Imprimer la fiche"
                            class="btn-primary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed">
                        <svg x-show="!loading" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4H7v4a2 2 0 002 2zM7 9V5a2 2 0 012-2h6a2 2 0 012 2v4"/></svg>
                        <svg x-show="loading" x-cloak class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span x-text="loading ? 'Préparation…' : 'Imprimer la fiche'"></span>
                    </button>
                </div>

                @if(auth()->user()->role !== 'employe' && $abonnement->statut !== 'annule')
                    <form method="POST" action="{{ route('dashboard.sport.abonnements.basculer', $abonnement) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" title="{{ $abonnement->statut === 'actif' ? 'Suspendre' : 'Réactiver' }}"
                                aria-label="{{ $abonnement->statut === 'actif' ? 'Suspendre' : 'Réactiver' }}"
                                class="btn-secondary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 9v6m4-6v6m7-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span class="hidden sm:inline">{{ $abonnement->statut === 'actif' ? 'Suspendre' : 'Réactiver' }}</span>
                        </button>
                    </form>
                    <form method="POST" action="{{ route('dashboard.sport.abonnements.annuler', $abonnement) }}"
                          data-confirm="Annuler cet abonnement ? Les encaissements déjà enregistrés restent au chiffre d’affaires.">
                        @csrf
                        <button type="submit" title="Annuler l’abonnement" aria-label="Annuler l’abonnement"
                                class="btn-ghost text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] text-red-600 dark:text-red-400 whitespace-nowrap">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            <span class="hidden sm:inline">Annuler</span>
                        </button>
                    </form>
                @endif
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="card p-4 sm:p-5 space-y-2">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Situation</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-slate-400">Statut</dt><dd class="font-semibold text-gray-900 dark:text-white">{{ $abonnement->libelle_statut }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-slate-400">Paiement</dt><dd class="font-semibold text-gray-900 dark:text-white">{{ $abonnement->libelle_statut_paiement }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-slate-400">Montant</dt><dd class="font-semibold text-gray-900 dark:text-white">{{ number_format($abonnement->montant_total, 0, ',', ' ') }} F</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-slate-400">Payé</dt><dd class="font-semibold text-gray-900 dark:text-white">{{ number_format($abonnement->montant_paye, 0, ',', ' ') }} F</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-slate-400">Reste</dt><dd class="font-semibold {{ $abonnement->montant_restant > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400' }}">{{ number_format($abonnement->montant_restant, 0, ',', ' ') }} F</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-slate-400">Séances</dt><dd class="font-semibold text-gray-900 dark:text-white">{{ $abonnement->nb_seances !== null ? $abonnement->seances_utilisees.'/'.$abonnement->nb_seances : 'illimité' }}</dd></div>
                </dl>

                @if($abonnement->montant_restant > 0 && $abonnement->statut !== 'annule')
                    <form method="POST" action="{{ route('dashboard.sport.abonnements.paiement', $abonnement) }}" class="mt-3 space-y-2 border-t border-gray-100 dark:border-slate-700 pt-3">
                        @csrf
                        <label class="form-label" for="p-montant">Encaisser</label>
                        <input id="p-montant" type="number" name="montant" min="1" max="{{ $abonnement->montant_restant }}" value="{{ $abonnement->montant_restant }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        <select name="mode" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="cash">Espèces</option>
                            <option value="mobile_money">Mobile money</option>
                            <option value="carte">Carte</option>
                        </select>
                        <input name="reference" placeholder="Référence (facultatif)"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        <button type="submit" class="btn-primary w-full">Encaisser</button>
                    </form>
                @endif

                @if($abonnement->formule)
                    <form method="POST" action="{{ route('dashboard.sport.abonnements.renouveler', $abonnement) }}" class="mt-3 space-y-2 border-t border-gray-100 dark:border-slate-700 pt-3">
                        @csrf
                        <p class="text-xs font-semibold text-gray-700 dark:text-slate-200">Renouveler ({{ $abonnement->formule->nom }} — {{ number_format($abonnement->formule->prix, 0, ',', ' ') }} F)</p>
                        <select name="paiement_mode" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="comptant">Comptant</option>
                            <option value="partiel">Partiel</option>
                            @if(auth()->user()->aFonctionnalite('credits'))
                                <option value="echelonne">Échelonné</option>
                            @endif
                        </select>
                        <input type="number" name="montant_verse" min="0" value="0" placeholder="Montant versé"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        <button type="submit" class="btn-secondary w-full">Renouveler</button>
                    </form>
                @endif
            </div>

            <div class="card p-4 sm:p-5 lg:col-span-2 space-y-3">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Pointages</h2>
                <div class="divide-y divide-gray-100 dark:divide-slate-700">
                    @forelse($passages as $passage)
                        <div class="py-2 flex items-center justify-between gap-3 text-sm {{ $passage->annule_le ? 'opacity-50' : '' }}">
                            <div class="min-w-0">
                                <p class="text-gray-900 dark:text-white">{{ $passage->date_entree?->format('d/m/Y H:i') }}</p>
                                <p class="text-[11px] text-gray-500 dark:text-slate-400">{{ $passage->libelle_type }} · {{ $passage->libelle_statut_paiement }}</p>
                            </div>
                            <span class="font-semibold text-gray-900 dark:text-white shrink-0">{{ number_format($passage->montant_paye, 0, ',', ' ') }} F</span>
                        </div>
                    @empty
                        <p class="py-4 text-sm text-gray-500 dark:text-slate-400">Aucun pointage sur cet abonnement.</p>
                    @endforelse
                </div>

                @if($abonnement->credit)
                    <div class="border-t border-gray-100 dark:border-slate-700 pt-3">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Paiement échelonné</h3>
                            <a href="{{ route('dashboard.credits.show', $abonnement->credit) }}" class="text-xs text-primary-600 dark:text-primary-400 hover:underline">Ouvrir le crédit</a>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-slate-400 mt-1">
                            Reste à payer : <strong>{{ number_format($abonnement->credit->reste_a_payer, 0, ',', ' ') }} F</strong>
                            · {{ $abonnement->credit->nb_echeances }}
                            {{ $abonnement->credit->frequence === 'hebdomadaire' ? 'échéances hebdomadaires' : 'échéances mensuelles' }}
                        </p>
                        <ul class="mt-2 space-y-1 text-xs text-gray-600 dark:text-slate-300">
                            @foreach($abonnement->credit->echeances as $echeance)
                                <li class="flex items-center justify-between gap-2">
                                    <span>Échéance {{ $echeance->numero }} — {{ $echeance->date_prevue?->format('d/m/Y') }}</span>
                                    <span class="{{ $echeance->statut === 'payee' ? 'text-emerald-600 dark:text-emerald-400' : ($echeance->statut === 'retard' ? 'text-red-600 dark:text-red-400' : '') }}">
                                        {{ number_format($echeance->montant, 0, ',', ' ') }} F ·
                                        {{ match ($echeance->statut) { 'payee' => 'payée', 'retard' => 'en retard', 'annulee' => 'annulée', default => 'en attente' } }}
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-dashboard-layout>
