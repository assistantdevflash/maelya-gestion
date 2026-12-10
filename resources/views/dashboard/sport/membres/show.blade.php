<x-dashboard-layout>
    <div class="space-y-5" x-data="{ souscription: false }">
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <a href="{{ route('dashboard.sport.membres.index') }}" class="text-gray-400 hover:text-gray-600 dark:hover:text-slate-300" title="Retour" aria-label="Retour">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                    </a>
                    <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight break-words">{{ $membre->nom_complet }}</h1>
                </div>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">
                    {{ $membre->numero }} · inscrit le {{ $membre->date_inscription?->format('d/m/Y') }}
                    @if($membre->libelle_objectif) · {{ $membre->libelle_objectif }} @endif
                </p>
            </div>
            <div class="flex items-center gap-2 flex-nowrap">
                <a href="{{ route('dashboard.sport.accueil') }}"
                   title="Pointer une entrée" aria-label="Pointer une entrée"
                   class="btn-secondary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/></svg>
                    <span>Pointage</span>
                </a>
                <button type="button" @click="souscription = !souscription"
                        class="btn-primary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap"
                        title="Souscrire un abonnement" aria-label="Souscrire un abonnement">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                    <span>Abonnement</span>
                </button>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            {{-- Coordonnées --}}
            <div class="card p-4 sm:p-5 lg:col-span-1 space-y-3">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Coordonnées</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-slate-400">Téléphone</dt><dd class="font-medium text-gray-900 dark:text-white">{{ $membre->client?->telephone ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-slate-400">E-mail</dt><dd class="font-medium text-gray-900 dark:text-white truncate">{{ $membre->client?->email ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-slate-400">Niveau</dt><dd class="font-medium text-gray-900 dark:text-white">{{ $membre->libelle_niveau ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-slate-400">Certificat médical</dt><dd class="font-medium text-gray-900 dark:text-white">{{ $membre->certificat_medical_le?->format('d/m/Y') ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-slate-400">Urgence</dt><dd class="font-medium text-gray-900 dark:text-white text-right">{{ $membre->contact_urgence_nom ?? '—' }}<br><span class="text-xs text-gray-500">{{ $membre->contact_urgence_telephone }}</span></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-slate-400">Total encaissé</dt><dd class="font-semibold text-gray-900 dark:text-white">{{ number_format($totalPaye, 0, ',', ' ') }} F</dd></div>
                </dl>

                @if(auth()->user()->role !== 'employe')
                    <details class="pt-2 border-t border-gray-100 dark:border-slate-700">
                        <summary class="text-xs font-semibold text-primary-600 dark:text-primary-400 cursor-pointer">Modifier la fiche</summary>
                        <form method="POST" action="{{ route('dashboard.sport.membres.update', $membre) }}" class="mt-3 space-y-2">
                            @csrf
                            @method('PUT')
                            <input name="telephone" value="{{ $membre->client?->telephone }}" placeholder="Téléphone"
                                   class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <select name="objectif" class="form-select text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                <option value="">Objectif…</option>
                                @foreach(\App\Models\SportMembre::OBJECTIFS as $code => $libelle)
                                    <option value="{{ $code }}" @selected($membre->objectif === $code)>{{ $libelle }}</option>
                                @endforeach
                            </select>
                            <select name="niveau" class="form-select text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                <option value="">Niveau…</option>
                                @foreach(\App\Models\SportMembre::NIVEAUX as $code => $libelle)
                                    <option value="{{ $code }}" @selected($membre->niveau === $code)>{{ $libelle }}</option>
                                @endforeach
                            </select>
                            <input type="date" name="certificat_medical_le" value="{{ $membre->certificat_medical_le?->toDateString() }}"
                                   class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <input name="contact_urgence_nom" value="{{ $membre->contact_urgence_nom }}" placeholder="Contact d’urgence"
                                   class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <input name="contact_urgence_telephone" value="{{ $membre->contact_urgence_telephone }}" placeholder="Téléphone d’urgence"
                                   class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <textarea name="notes" rows="2" placeholder="Notes" class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">{{ $membre->notes }}</textarea>
                            <label class="flex items-center gap-2 text-xs text-gray-600 dark:text-slate-300">
                                <input type="checkbox" name="actif" value="1" @checked($membre->actif) class="rounded"> Membre actif
                            </label>
                            <button type="submit" class="btn-primary w-full text-sm">Enregistrer</button>
                        </form>
                    </details>
                @endif
            </div>

            {{-- Abonnements --}}
            <div class="card p-4 sm:p-5 lg:col-span-2 space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Formules souscrites</h2>
                    @php $aboValide = $membre->abonnementValide(); @endphp
                    @if($aboValide)
                        <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">
                            En cours : {{ $aboValide->libelle }}
                        </span>
                    @endif
                </div>

                <div class="divide-y divide-gray-100 dark:divide-slate-700">
                    @forelse($abonnements as $abonnement)
                        <div class="py-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <a href="{{ route('dashboard.sport.abonnements.show', $abonnement) }}" class="text-sm font-medium text-gray-900 dark:text-white hover:underline break-words">
                                    {{ $abonnement->libelle }}
                                </a>
                                <p class="text-[11px] text-gray-500 dark:text-slate-400">
                                    {{ $abonnement->date_debut?->format('d/m/Y') }} → {{ $abonnement->date_fin?->format('d/m/Y') ?? 'sans échéance' }}
                                    @if($abonnement->nb_seances !== null) · {{ $abonnement->seances_utilisees }}/{{ $abonnement->nb_seances }} séances @endif
                                </p>
                            </div>
                            <div class="flex items-center gap-2 text-xs">
                                <span class="inline-flex px-2 py-0.5 rounded-full font-semibold
                                    {{ $abonnement->statut === 'actif' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : '' }}
                                    {{ $abonnement->statut === 'suspendu' ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' : '' }}
                                    {{ in_array($abonnement->statut, ['expire', 'annule'], true) ? 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300' : '' }}">
                                    {{ $abonnement->libelle_statut }}
                                </span>
                                <span class="text-gray-500 dark:text-slate-400">{{ number_format($abonnement->montant_paye, 0, ',', ' ') }} / {{ number_format($abonnement->montant_total, 0, ',', ' ') }} F</span>
                            </div>
                        </div>
                    @empty
                        <p class="py-4 text-sm text-gray-500 dark:text-slate-400">Aucune formule souscrite.</p>
                    @endforelse
                </div>

                {{-- Souscription --}}
                <div x-show="souscription" x-cloak class="pt-3 border-t border-gray-100 dark:border-slate-700">
                    @if($formules->isEmpty())
                        <p class="text-sm text-gray-500 dark:text-slate-400">
                            Aucune formule active : créez-en une dans <a href="{{ route('dashboard.sport.formules') }}" class="text-primary-600 dark:text-primary-400 hover:underline">Formules</a>.
                        </p>
                    @else
                        <form method="POST" action="{{ route('dashboard.sport.abonnements.store') }}" class="grid gap-3 sm:grid-cols-2"
                              x-data="{ mode: 'comptant' }">
                            @csrf
                            <input type="hidden" name="membre_id" value="{{ $membre->id }}">
                            <div class="sm:col-span-2">
                                <label class="form-label" for="a-formule">Formule *</label>
                                <select id="a-formule" name="formule_id" required class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    @foreach($formules as $formule)
                                        <option value="{{ $formule->id }}">
                                            {{ $formule->nom }} — {{ number_format($formule->prix, 0, ',', ' ') }} F ({{ $formule->libelle_duree }}, {{ $formule->libelle_seances }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="form-label" for="a-mode">Paiement *</label>
                                <select id="a-mode" name="paiement_mode" x-model="mode" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    <option value="comptant">Comptant</option>
                                    <option value="partiel">Partiel (acompte)</option>
                                    @if(auth()->user()->aFonctionnalite('credits'))
                                        <option value="echelonne">Échelonné (crédit)</option>
                                    @endif
                                </select>
                            </div>
                            <div x-show="mode !== 'comptant'" x-cloak>
                                <label class="form-label" for="a-verse">Montant versé</label>
                                <input id="a-verse" type="number" name="montant_verse" min="0" value="0"
                                       class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div x-show="mode === 'echelonne'" x-cloak>
                                <label class="form-label" for="a-echeances">Échéances</label>
                                <input id="a-echeances" type="number" name="nb_echeances" min="2" max="36" value="3"
                                       class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div x-show="mode === 'echelonne'" x-cloak>
                                <label class="form-label" for="a-freq">Fréquence</label>
                                <select id="a-freq" name="frequence" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    <option value="mensuelle">Mensuelle</option>
                                    <option value="hebdomadaire">Hebdomadaire</option>
                                </select>
                            </div>
                            <div x-show="mode !== 'echelonne'" x-cloak>
                                <label class="form-label" for="a-paymode">Encaissement</label>
                                <select id="a-paymode" name="mode" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    <option value="cash">Espèces</option>
                                    <option value="mobile_money">Mobile money</option>
                                    <option value="carte">Carte</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label" for="a-debut">Début</label>
                                <input id="a-debut" type="date" name="date_debut" value="{{ now()->toDateString() }}"
                                       class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div class="sm:col-span-2 flex items-center gap-2">
                                <button type="submit" class="btn-primary">Souscrire</button>
                                <button type="button" @click="souscription = false" class="btn-secondary">Annuler</button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        {{-- Historique --}}
        <div class="grid gap-4 lg:grid-cols-2">
            <div class="card p-4 sm:p-5">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Derniers passages</h2>
                <div class="mt-3 divide-y divide-gray-100 dark:divide-slate-700">
                    @forelse($passages as $passage)
                        <div class="py-2 flex items-center justify-between gap-3 text-sm {{ $passage->annule_le ? 'opacity-50' : '' }}">
                            <div class="min-w-0">
                                <p class="text-gray-900 dark:text-white">{{ $passage->date_entree?->format('d/m/Y H:i') }}</p>
                                <p class="text-[11px] text-gray-500 dark:text-slate-400">{{ $passage->libelle_type }} · {{ $passage->libelle_statut_paiement }}</p>
                            </div>
                            <span class="font-semibold text-gray-900 dark:text-white shrink-0">{{ number_format($passage->montant_paye, 0, ',', ' ') }} F</span>
                        </div>
                    @empty
                        <p class="py-4 text-sm text-gray-500 dark:text-slate-400">Aucun passage enregistré.</p>
                    @endforelse
                </div>
            </div>

            <div class="card p-4 sm:p-5">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Cours réservés</h2>
                <div class="mt-3 divide-y divide-gray-100 dark:divide-slate-700">
                    @forelse($inscriptions as $inscription)
                        <div class="py-2 flex items-center justify-between gap-3 text-sm">
                            <div class="min-w-0">
                                <p class="text-gray-900 dark:text-white">{{ $inscription->cours?->nom ?? 'Cours supprimé' }}</p>
                                <p class="text-[11px] text-gray-500 dark:text-slate-400">{{ $inscription->date_seance?->format('d/m/Y') }}</p>
                            </div>
                            <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-200">{{ $inscription->libelle_statut }}</span>
                        </div>
                    @empty
                        <p class="py-4 text-sm text-gray-500 dark:text-slate-400">Aucune réservation de cours.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</x-dashboard-layout>
