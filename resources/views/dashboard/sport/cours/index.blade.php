<x-dashboard-layout>
    <div class="space-y-5" x-data="{ creation: {{ $errors->any() ? 'true' : 'false' }} }">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Cours collectifs</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Planning hebdomadaire, réservations et feuille de présence.</p>
            </div>
            @if(auth()->user()->role !== 'employe')
                <div class="flex items-center gap-2 flex-nowrap">
                    <button type="button" @click="creation = !creation"
                            class="btn-primary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap"
                            title="Nouveau cours" aria-label="Nouveau cours">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                        <span>Nouveau cours</span>
                    </button>
                </div>
            @endif
        </div>

        @if($errors->any())
            <div class="alert-error">
                <ul class="list-disc list-inside text-sm space-y-1">
                    @foreach($errors->all() as $erreur)<li>{{ $erreur }}</li>@endforeach
                </ul>
            </div>
        @endif

        @if($prixSeance <= 0)
            <div class="alert-warning">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm">
                        @if($seanceRetiree)
                            La formule « Séance à l’unité » a été retirée du comptoir : les séances de membre sans
                            abonnement ne sont plus facturées. Réactivez-la pour les encaisser.
                        @else
                            Aucune formule « Séance à l’unité » active : une présence de membre sans abonnement
                            n’est pas facturée et ne peut donc pas être encaissée.
                        @endif
                    </p>
                    @if(auth()->user()->role !== 'employe')
                        <a href="{{ $seanceRetiree
                                ? route('dashboard.sport.formules')
                                : route('dashboard.sport.formules', ['type' => 'seance']) }}"
                           class="btn-secondary text-xs sm:text-sm !px-3 min-h-[2.5rem] whitespace-nowrap">
                            {{ $seanceRetiree ? 'Réactiver le tarif' : 'Configurer le tarif' }}
                        </a>
                    @endif
                </div>
            </div>
        @endif

        @if(auth()->user()->role !== 'employe')
            <div x-show="creation" x-cloak class="card p-4 sm:p-5">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Ajouter un créneau</h2>
                <div class="mt-4">
                    @include('dashboard.sport.cours._form', ['cours' => null])
                </div>
            </div>
        @endif

        {{-- Journée observée --}}
        <form method="GET" action="{{ route('dashboard.sport.cours.index') }}" class="flex flex-wrap items-center gap-3">
            <label class="form-label !mb-0" for="c-date">Journée</label>
            <input id="c-date" type="date" name="date" value="{{ $date->toDateString() }}"
                   class="form-input w-auto dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
            <button type="submit" class="btn-secondary">Afficher</button>
            <a href="{{ route('dashboard.sport.cours.index') }}" class="text-xs text-gray-500 dark:text-slate-400 hover:underline">Aujourd’hui</a>
            <span class="text-sm text-gray-600 dark:text-slate-300">
                {{ $date->translatedFormat('l d F') }} — {{ $coursDuJour->count() }} cours
            </span>
        </form>

        <div class="space-y-4">
            @forelse($coursDuJour as $c)
                @php
                    $liste = $inscriptions->get($c->id, collect());
                    $dejaInscrits = $liste->pluck('membre_id')->all();
                    $disponibles = $membres->reject(fn ($m) => in_array($m->id, $dejaInscrits, true));
                @endphp
                <div class="card p-4 sm:p-5" x-data="{ inscription: false }">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-gray-900 dark:text-white break-words">
                                {{ $c->nom }}
                                <span class="ml-1 text-[11px] font-normal text-gray-500 dark:text-slate-400">{{ $c->horaires }}</span>
                            </p>
                            <p class="text-[11px] text-gray-500 dark:text-slate-400">
                                {{ $c->coach?->nom_complet ?? 'Coach non assigné' }}
                                @if($c->salle) · {{ $c->salle }} @endif
                                · {{ $liste->count() }}/{{ $c->capacite }} places
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="inscription = !inscription"
                                    class="btn-secondary text-xs !px-3 min-h-[2rem] whitespace-nowrap"
                                    {{ $liste->count() >= $c->capacite || $disponibles->isEmpty() ? 'disabled' : '' }}>
                                Inscrire
                            </button>
                            @if(auth()->user()->role !== 'employe')
                                <form method="POST" action="{{ route('dashboard.sport.cours.destroy', $c) }}"
                                      data-confirm="Supprimer le cours « {{ $c->nom }} » du planning ?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs text-red-500 hover:underline">Supprimer</button>
                                </form>
                            @endif
                        </div>
                    </div>

                    <form method="POST" action="{{ route('dashboard.sport.cours.inscrire', $c) }}" x-show="inscription" x-cloak
                          class="mt-3 flex flex-wrap items-end gap-2 border-t border-gray-100 dark:border-slate-700 pt-3">
                        @csrf
                        <input type="hidden" name="date_seance" value="{{ $date->toDateString() }}">
                        <div class="flex-1 min-w-[220px]">
                            @if($disponibles->isEmpty())
                                <p class="text-[11px] text-gray-500 dark:text-slate-400">
                                    {{ $membres->isEmpty()
                                        ? 'Aucun membre actif : créez une fiche membre pour l’inscrire à ce cours.'
                                        : 'Tous les membres actifs sont déjà inscrits à cette séance.' }}
                                </p>
                            @else
                                <label class="form-label" for="ins-{{ $c->id }}">Membre</label>
                                <select id="ins-{{ $c->id }}" name="membre_id" required class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    <option value="">Choisir un membre…</option>
                                    @foreach($disponibles as $m)
                                        <option value="{{ $m->id }}">{{ $m->numero }} — {{ $m->nom_complet }}</option>
                                    @endforeach
                                </select>
                                <label class="mt-1 flex items-center gap-1.5 text-[11px] text-gray-500 dark:text-slate-400">
                                    <input type="checkbox" name="forcer" value="1" class="rounded">
                                    Inscrire malgré la formule (séance facturée à l’unité)
                                </label>
                            @endif
                        </div>
                        <button type="submit" class="btn-primary text-sm" @if($disponibles->isEmpty()) disabled @endif>Inscrire</button>
                    </form>

                    <div class="mt-3 divide-y divide-gray-100 dark:divide-slate-700">
                        @forelse($liste as $ins)
                            <div class="py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                                <div class="min-w-0">
                                    <span class="font-medium text-gray-900 dark:text-white">{{ $ins->membre?->nom_complet }}</span>
                                    <span class="text-[11px] text-gray-400">({{ $ins->membre?->numero }})</span>
                                    @if($ins->statut === 'present' && $ins->passage)
                                        @php $entree = $ins->passage; @endphp
                                        @if($entree->montant_restant > 0)
                                            <span class="ml-1 text-[11px] font-semibold text-amber-600 dark:text-amber-400">
                                                · {{ number_format($entree->montant_restant, 0, ',', ' ') }} F à encaisser
                                            </span>
                                        @elseif($entree->abonnement_id)
                                            <span class="ml-1 text-[11px] text-emerald-600 dark:text-emerald-400">
                                                · couvert par l’abonnement
                                            </span>
                                        @elseif((int) $entree->montant_paye > 0)
                                            <span class="ml-1 text-[11px] text-emerald-600 dark:text-emerald-400">
                                                · payé {{ number_format($entree->montant_paye, 0, ',', ' ') }} F
                                            </span>
                                        @else
                                            <span class="ml-1 text-[11px] font-medium text-amber-600 dark:text-amber-400">
                                                · non facturé : aucun tarif « Séance à l’unité »
                                                <a href="{{ route('dashboard.sport.formules', ['type' => 'seance']) }}" class="underline">configurer</a>
                                            </span>
                                        @endif
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full
                                        {{ $ins->statut === 'present' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : '' }}
                                        {{ $ins->statut === 'inscrit' ? 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-200' : '' }}
                                        {{ in_array($ins->statut, ['absent', 'annule'], true) ? 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300' : '' }}">
                                        {{ $ins->libelle_statut }}
                                    </span>
                                    @if($ins->statut === 'inscrit')
                                        <form method="POST" action="{{ route('dashboard.sport.cours.presence', $ins) }}">
                                            @csrf
                                            <input type="hidden" name="statut" value="present">
                                            <button type="submit" class="text-xs text-emerald-600 dark:text-emerald-400 hover:underline">Présent</button>
                                        </form>
                                        <form method="POST" action="{{ route('dashboard.sport.cours.presence', $ins) }}">
                                            @csrf
                                            <input type="hidden" name="statut" value="absent">
                                            <button type="submit" class="text-xs text-gray-400 hover:underline">Absent</button>
                                        </form>
                                    @endif
                                    @if($ins->statut === 'present' && $ins->passage && $ins->passage->montant_restant > 0)
                                        <form method="POST" action="{{ route('dashboard.sport.passages.paiement', $ins->passage) }}"
                                              class="flex items-center gap-1.5">
                                            @csrf
                                            <input type="number" name="montant" value="{{ $ins->passage->montant_restant }}" min="1" max="{{ $ins->passage->montant_restant }}"
                                                   class="form-input !w-24 !py-1 text-xs dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                            <select name="mode" class="form-select !w-auto !py-1 text-xs dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                                <option value="cash">Espèces</option>
                                                <option value="mobile_money">Mobile</option>
                                                <option value="carte">Carte</option>
                                            </select>
                                            <button type="submit" class="btn-primary !py-1 !px-2 text-xs">Encaisser</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="py-3 text-sm text-gray-500 dark:text-slate-400">Aucune réservation pour cette séance.</p>
                        @endforelse
                    </div>
                </div>
            @empty
                <div class="card p-6 text-center">
                    <p class="text-sm text-gray-500 dark:text-slate-400">Aucun cours ce jour-là.</p>
                </div>
            @endforelse
        </div>

        {{-- Planning de la semaine --}}
        <div class="card overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-100 dark:border-slate-700">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Planning de la semaine</h2>
            </div>
            <div class="divide-y divide-gray-100 dark:divide-slate-700">
                @forelse($cours as $c)
                    <div x-data="{ edition: false }" class="{{ $c->actif ? '' : 'opacity-50' }}">
                        <div class="px-4 py-2.5 flex flex-wrap items-center justify-between gap-3 text-sm">
                            <div class="min-w-0">
                                <span class="font-medium text-gray-900 dark:text-white">{{ $c->libelle_jour }} {{ $c->heure_debut }}</span>
                                <span class="text-gray-500 dark:text-slate-400"> · {{ $c->nom }}</span>
                                <span class="text-[11px] text-gray-400"> · {{ $c->capacite }} places @if($c->salle) · {{ $c->salle }} @endif @if($c->coach) · {{ $c->coach->nom_complet }} @endif</span>
                            </div>
                            @if(auth()->user()->role !== 'employe')
                                <div class="flex items-center gap-3">
                                    <button type="button" @click="edition = !edition"
                                            class="text-xs text-primary-600 dark:text-primary-400 hover:underline">Modifier</button>
                                    <form method="POST" action="{{ route('dashboard.sport.cours.toggle', $c) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="text-xs text-gray-500 dark:text-slate-400 hover:underline">
                                            {{ $c->actif ? 'Retirer' : 'Remettre' }}
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </div>
                        @if(auth()->user()->role !== 'employe')
                            <div x-show="edition" x-cloak class="px-4 pb-3">
                                @include('dashboard.sport.cours._form', ['cours' => $c])
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="p-6 text-center text-sm text-gray-500 dark:text-slate-400">Aucun créneau défini.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-dashboard-layout>
