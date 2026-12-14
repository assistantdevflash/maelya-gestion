<x-dashboard-layout>
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Accueil / pointage</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Pointage des entrées du {{ now()->translatedFormat('d F Y') }}.</p>
            </div>
            {{-- Deux actions maximum : boutons entiers, sur une seule ligne. --}}
            <div class="flex items-center gap-2 flex-nowrap">
                <a href="{{ route('dashboard.sport.membres.index') }}"
                   title="Liste des membres" aria-label="Liste des membres"
                   class="btn-secondary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span>Membres</span>
                </a>
                <a href="{{ route('dashboard.sport.abonnements.index') }}"
                   title="Abonnements" aria-label="Abonnements"
                   class="btn-primary group text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                    <span>Abonnements</span>
                </a>
            </div>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @php
                $cartes = [
                    ['label' => 'Entrées du jour', 'valeur' => $passages->whereNull('annule_le')->count(), 'couleur' => 'bg-primary-100 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300', 'aide' => 'Pointages du jour, annulations exclues.'],
                    ['label' => 'Recette du jour', 'valeur' => number_format($recetteJour, 0, ',', ' ').' F', 'couleur' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300', 'aide' => 'Encaissements des ventes de la salle aujourd’hui (crédit compté au versement). Même valeur que dans Statistiques.'],
                    ['label' => 'Reste à encaisser', 'valeur' => number_format($enAttente, 0, ',', ' ').' F', 'couleur' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300', 'aide' => 'Séances à l’unité pointées aujourd’hui et non encore payées.'],
                    ['label' => 'Séance à l’unité', 'valeur' => $prixSeance > 0 ? number_format($prixSeance, 0, ',', ' ').' F' : '—', 'couleur' => 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200', 'aide' => 'Prix de la formule « Séance à l’unité » (aucune si « — »).'],
                ];
            @endphp
            @foreach($cartes as $carte)
                <div class="card p-4" title="{{ $carte['aide'] ?? '' }}">
                    <p class="text-xs font-medium text-gray-500 dark:text-slate-400 truncate">{{ $carte['label'] }}</p>
                    <p class="mt-1 inline-flex px-2.5 py-1 rounded-lg text-lg font-bold {{ $carte['couleur'] }}">{{ $carte['valeur'] }}</p>
                </div>
            @endforeach
        </div>

        <p class="text-[11px] text-gray-500 dark:text-slate-400">
            La recette du jour compte les encaissements des ventes de la salle (abonnements et séances) ;
            une vente à crédit est comptée au versement, pas au montant facturé.
            @if($prixSeance <= 0)
                <span class="block mt-1 text-amber-600 dark:text-amber-400">
                    Aucune formule « Séance à l’unité » active : indiquez le montant à encaisser, ou
                    <a href="{{ route('dashboard.sport.formules') }}" class="underline">créez-la</a>.
                </span>
            @endif
        </p>

        {{-- Comptoir : 1) choisir le membre, 2) pointer, puis les cours du jour --}}
        <div class="space-y-5" x-data="sportPointage(@js($membreInitial))">
            <div class="card p-4 sm:p-5">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Pointer une entrée</h2>
                        <p class="text-xs text-gray-500 dark:text-slate-400 mt-1">
                            Un abonnement en cours couvre l’entrée ; sinon la séance à l’unité est encaissée
                            ({{ $prixSeance > 0 ? number_format($prixSeance, 0, ',', ' ').' F' : 'montant libre' }}).
                        </p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                        {{ $passages->whereNull('annule_le')->count() }} entrée(s) aujourd’hui
                    </span>
                </div>

                {{-- Étape 1 : le membre --}}
                <div class="mt-4 flex items-start gap-3">
                    <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-primary-100 text-xs font-bold text-primary-700 dark:bg-primary-900/40 dark:text-primary-300">1</span>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-slate-400">Choisir le membre</p>

                        <div x-show="!membreId" x-cloak class="mt-2">
                            <input id="sport-recherche" type="search" x-model="q" @input.debounce.250ms="chercher()"
                                   placeholder="Nom, téléphone ou n° de membre…"
                                   class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100" autocomplete="off">

                            <div x-show="resultats.length" x-cloak class="mt-2 divide-y divide-gray-100 dark:divide-slate-700 rounded-xl border border-gray-200 dark:border-slate-600 overflow-hidden">
                                <template x-for="m in resultats" :key="m.id">
                                    <button type="button" @click="choisir(m)"
                                            class="w-full text-left px-3 py-2 hover:bg-gray-50 dark:hover:bg-slate-700/60">
                                        <span class="block text-sm font-medium text-gray-900 dark:text-white" x-text="m.nom"></span>
                                        <span class="block text-[11px] text-gray-500 dark:text-slate-400">
                                            <span x-text="m.numero"></span>
                                            · <span x-text="m.telephone || 'sans téléphone'"></span>
                                            <template x-if="m.abonnement"><span> · <span x-text="m.abonnement"></span></span></template>
                                        </span>
                                    </button>
                                </template>
                            </div>

                            @if($recents->isNotEmpty())
                                <div class="mt-3">
                                    <p class="text-[11px] font-medium uppercase tracking-wider text-gray-400 dark:text-slate-500">Accès rapide</p>
                                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                                        @foreach($recents as $recent)
                                            @php
                                                $abosRecents = $recent->abonnementsValides();
                                                $aboRecent = $abosRecents->first();
                                                $payloadRecent = [
                                                    'id' => $recent->id,
                                                    'nom' => $recent->nom_complet,
                                                    'numero' => $recent->numero,
                                                    'telephone' => $recent->client?->telephone,
                                                    'abonnement' => $aboRecent?->libelle,
                                                    'seances_restantes' => $aboRecent?->seancesRestantes(),
                                                    'abonnements' => $abosRecents->pluck('libelle')->values()->all(),
                                                ];
                                            @endphp
                                            <button type="button" @click="choisir(@js($payloadRecent))"
                                                    class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-medium transition
                                                           {{ $aboRecent ? 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 dark:border-emerald-500/30 dark:bg-emerald-900/20 dark:text-emerald-300' : 'border-gray-200 bg-gray-50 text-gray-600 hover:bg-gray-100 dark:border-slate-600 dark:bg-slate-700/40 dark:text-slate-300' }}">
                                                <span class="font-semibold">{{ $recent->numero }}</span>
                                                <span class="truncate max-w-[9rem]">{{ $recent->nom_complet }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div x-show="membreId" x-cloak class="mt-2 rounded-xl border border-primary-200 bg-primary-50/60 p-3 dark:border-primary-500/30 dark:bg-primary-500/10">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-gray-900 dark:text-white">
                                        <span x-text="membreNom"></span>
                                        <span class="ml-1 text-[11px] font-normal text-gray-500 dark:text-slate-400" x-text="membreNumero"></span>
                                    </p>
                                    <p class="text-[11px] text-gray-500 dark:text-slate-400" x-text="membreTelephone || 'Sans téléphone'"></p>
                                </div>
                                <button type="button" @click="reinitialiser()"
                                        class="btn-secondary text-xs !px-2 min-h-[2rem] whitespace-nowrap">Changer</button>
                            </div>

                            <p x-show="abonnement" x-cloak
                               class="mt-2 inline-flex flex-wrap items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">
                                ✓ Couvert par <span x-text="abonnement"></span>
                                <span x-text="seances === null ? ' · séances illimitées' : ' · ' + seances + ' séance(s) restante(s)'"></span>
                            </p>
                            <p x-show="autresAbonnements > 0" x-cloak
                               class="mt-1 text-[11px] text-gray-500 dark:text-slate-400">
                                <span x-text="autresAbonnements === 1 ? '1 autre abonnement en cours' : autresAbonnements + ' autres abonnements en cours'"></span>,
                                utilisé ensuite.
                            </p>
                            <p x-show="membreId && !abonnement" x-cloak
                               class="mt-2 block text-[11px] font-semibold text-amber-600 dark:text-amber-400">
                                Aucun abonnement en cours → séance à l’unité à encaisser.
                            </p>
                        </div>
                    </div>
                </div>

                {{-- Étape 2 : l'entrée (affichée seulement quand un membre est choisi) --}}
                <form method="POST" action="{{ route('dashboard.sport.passages.store') }}"
                      x-show="membreId" x-cloak class="mt-4 border-t border-gray-100 dark:border-slate-700 pt-4">
                    @csrf
                    <input type="hidden" name="membre_id" :value="membreId" required>
                    <div class="flex items-start gap-3">
                        <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-primary-100 text-xs font-bold text-primary-700 dark:bg-primary-900/40 dark:text-primary-300">2</span>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-slate-400">Enregistrer l’entrée</p>

                            <p x-show="abonnement" x-cloak class="mt-2 text-[11px] text-emerald-600 dark:text-emerald-400">
                                Rien à encaisser : l’entrée est couverte par l’abonnement.
                            </p>

                            <div x-show="!abonnement" x-cloak class="mt-2 grid gap-3 sm:grid-cols-2 sm:max-w-md">
                                <div>
                                    <label class="form-label" for="sport-montant">Montant séance</label>
                                    <input id="sport-montant" type="number" name="montant" min="0" value="{{ $prixSeance }}"
                                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                </div>
                                <div>
                                    <label class="form-label" for="sport-mode">Encaisser</label>
                                    <select id="sport-mode" name="mode" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                        <option value="">Plus tard</option>
                                        <option value="cash">Espèces</option>
                                        <option value="mobile_money">Mobile money</option>
                                        <option value="carte">Carte</option>
                                    </select>
                                </div>
                            </div>

                            <button type="submit" class="btn-primary mt-3 w-full sm:w-auto">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/></svg>
                                <span x-text="abonnement ? 'Pointer l’entrée' : 'Encaisser et pointer'"></span>
                            </button>
                        </div>
                    </div>
                </form>

                <p x-show="!membreId" x-cloak
                   class="mt-4 border-t border-gray-100 dark:border-slate-700 pt-3 text-xs text-gray-500 dark:text-slate-400">
                    Choisissez d’abord un membre : sa situation (abonnement ou séance à l’unité) s’affichera ici.
                </p>
            </div>

            {{-- Cours du jour : inscription autonome, sans passer par le pointage --}}
            <div class="card overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-100 dark:border-slate-700 flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0">
                        <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Cours du jour</h2>
                        <p class="text-[11px] text-gray-500 dark:text-slate-400">
                            {{ now()->translatedFormat('l d F') }} —
                            @if($coursJour->isEmpty())
                                aucun cours au planning
                            @else
                                {{ $coursJour->count() }} cours : cliquez sur « Inscrire » pour y ajouter un membre
                            @endif
                        </p>
                    </div>
                    <a href="{{ route('dashboard.sport.cours.index') }}"
                       class="text-xs font-medium text-primary-600 dark:text-primary-400 hover:underline whitespace-nowrap">Planning complet</a>
                </div>

                <div class="divide-y divide-gray-100 dark:divide-slate-700">
                    @forelse($coursJour as $c)
                        @php
                            $restantes = max(0, (int) $c->capacite - (int) $c->inscrits_du_jour);
                            $complet = $restantes === 0;
                        @endphp
                        <div x-data="coursInscription('{{ $c->id }}', '{{ now()->toDateString() }}')">
                            <div class="px-4 py-2.5 flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-1 items-center gap-3 min-w-0">
                                    <span class="inline-flex shrink-0 items-center justify-center rounded-lg bg-slate-100 px-2 py-1 text-xs font-bold text-gray-700 dark:bg-slate-700 dark:text-slate-200">
                                        {{ substr((string) $c->heure_debut, 0, 5) }}
                                    </span>
                                    <div class="min-w-0">
                                        <p class="text-sm font-medium text-gray-900 dark:text-white break-words">{{ $c->nom }}</p>
                                        <p class="text-[11px] text-gray-500 dark:text-slate-400">
                                            {{ $c->coach?->nom_complet ?? 'Coach non assigné' }}
                                            <span class="mx-1">·</span>
                                            <span class="{{ $complet ? 'font-semibold text-red-600 dark:text-red-400' : '' }}">
                                                {{ $c->inscrits_du_jour }}/{{ $c->capacite }} places
                                            </span>
                                            @if($complet)
                                                <span class="ml-1 rounded-full bg-red-100 px-1.5 py-0.5 text-[10px] font-semibold text-red-700 dark:bg-red-900/30 dark:text-red-300">complet</span>
                                            @else
                                                <span class="text-gray-400 dark:text-slate-500">· {{ $restantes }} restante(s)</span>
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                <button type="button" @click="ouvert = !ouvert" @if($complet) disabled @endif
                                        class="btn-secondary text-xs !px-2 min-h-[2rem] whitespace-nowrap">
                                    {{ $complet ? 'Complet' : 'Inscrire' }}
                                </button>
                            </div>

                            @unless($complet)
                                <div x-show="ouvert" x-cloak class="px-4 pb-3">
                                    <form method="POST" action="{{ route('dashboard.sport.cours.inscrire-rapide') }}"
                                          x-ref="formulaire" class="rounded-xl border border-gray-200 dark:border-slate-600 p-3">
                                        @csrf
                                        <input type="hidden" name="cours_id" value="{{ $c->id }}">
                                        <input type="hidden" name="date_seance" value="{{ now()->toDateString() }}">
                                        <input type="hidden" name="membre_id" :value="membreId" required>

                                        <label class="form-label" for="cours-membre-{{ $c->id }}">
                                            Membre à inscrire à « {{ $c->nom }} »
                                        </label>
                                        <input id="cours-membre-{{ $c->id }}" type="search" x-model="q" @input.debounce.250ms="chercher()"
                                               placeholder="Nom, téléphone ou n° de membre…" autocomplete="off"
                                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">

                                        <div x-show="resultats.length" x-cloak
                                             class="mt-2 divide-y divide-gray-100 dark:divide-slate-700 rounded-xl border border-gray-200 dark:border-slate-600 overflow-hidden">
                                            <template x-for="m in resultats" :key="m.id">
                                                <button type="button" @click="choisir(m)"
                                                        class="w-full text-left px-3 py-2 hover:bg-gray-50 dark:hover:bg-slate-700/60">
                                                    <span class="block text-sm font-medium text-gray-900 dark:text-white" x-text="m.nom"></span>
                                                    <span class="block text-[11px] text-gray-500 dark:text-slate-400">
                                                        <span x-text="m.numero"></span>
                                                        · <span x-text="m.telephone || 'sans téléphone'"></span>
                                                        <template x-if="m.abonnement"><span> · <span x-text="m.abonnement"></span></span></template>
                                                    </span>
                                                </button>
                                            </template>
                                        </div>

                                        <p x-show="q.length >= 2 && !resultats.length" x-cloak
                                           class="mt-2 text-[11px] text-gray-500 dark:text-slate-400">Aucun membre trouvé.</p>

                                        <label class="mt-2 flex items-center gap-1.5 text-[11px] text-gray-500 dark:text-slate-400">
                                            <input type="checkbox" name="forcer" value="1" class="rounded">
                                            Inscrire malgré la formule (séance facturée à l’unité)
                                        </label>

                                        <p class="mt-2 text-[11px] text-gray-400 dark:text-slate-500">
                                            Le membre est inscrit dès que vous le sélectionnez dans la liste.
                                        </p>
                                    </form>
                                </div>
                            @endunless
                        </div>
                    @empty
                        <p class="px-4 py-4 text-sm text-gray-500 dark:text-slate-400">
                            Aucun cours prévu aujourd’hui.
                            <a href="{{ route('dashboard.sport.cours.index') }}" class="text-primary-600 dark:text-primary-400 hover:underline">Ajouter un créneau</a>.
                        </p>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- Entrées du jour --}}
        <div class="card overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-100 dark:border-slate-700 flex items-center justify-between">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Entrées du jour</h2>
                <span class="text-xs text-gray-500 dark:text-slate-400">{{ $passages->whereNull('annule_le')->count() }} entrée(s)</span>
            </div>

            <div class="sm:hidden divide-y divide-gray-100 dark:divide-slate-700">
                @forelse($passages as $passage)
                    <div class="p-4 {{ $passage->annule_le ? 'opacity-50' : '' }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-900 dark:text-white break-words">
                                    {{ $passage->membre?->nom_complet }} <span class="text-[11px] text-gray-400">({{ $passage->membre?->numero }})</span>
                                </p>
                                <p class="text-[11px] text-gray-500 dark:text-slate-400">
                                    {{ $passage->date_entree?->format('H:i') }} · {{ $passage->libelle_type }}
                                    @if($passage->abonnement) · {{ $passage->abonnement->libelle }} @endif
                                </p>
                            </div>
                            <span class="text-sm font-semibold text-gray-900 dark:text-white shrink-0">
                                {{ number_format($passage->montant_paye, 0, ',', ' ') }} F
                            </span>
                        </div>
                        <div class="mt-2 flex items-center justify-between gap-2">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold
                                {{ $passage->statut_paiement === 'solde' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : '' }}
                                {{ $passage->statut_paiement === 'sans_objet' ? 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-200' : '' }}
                                {{ in_array($passage->statut_paiement, ['impaye', 'partiel'], true) ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' : '' }}">
                                {{ $passage->libelle_statut_paiement }}
                                @if($passage->montant_restant > 0) · {{ number_format($passage->montant_restant, 0, ',', ' ') }} F dû @endif
                            </span>
                            @if(! $passage->annule_le && $passage->montant_restant > 0)
                                <form method="POST" action="{{ route('dashboard.sport.passages.paiement', $passage) }}" class="flex items-center gap-1.5">
                                    @csrf
                                    <input type="number" name="montant" value="{{ $passage->montant_restant }}" min="1" max="{{ $passage->montant_restant }}"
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
                    <p class="p-6 text-center text-sm text-gray-500 dark:text-slate-400">Aucune entrée pointée aujourd’hui.</p>
                @endforelse
            </div>

            <div class="hidden sm:block overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-slate-700/40 text-left text-xs uppercase tracking-wider text-gray-500 dark:text-slate-300">
                        <tr>
                            <th class="px-4 py-3">Heure</th>
                            <th class="px-4 py-3">Membre</th>
                            <th class="px-4 py-3">Type</th>
                            <th class="px-4 py-3 text-right">Payé</th>
                            <th class="px-4 py-3">Paiement</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                        @forelse($passages as $passage)
                            <tr class="{{ $passage->annule_le ? 'opacity-50' : '' }}">
                                <td class="px-4 py-3 whitespace-nowrap">{{ $passage->date_entree?->format('H:i') }}</td>
                                <td class="px-4 py-3">
                                    <span class="font-medium text-gray-900 dark:text-white">{{ $passage->membre?->nom_complet }}</span>
                                    <span class="text-xs text-gray-400">({{ $passage->membre?->numero }})</span>
                                </td>
                                <td class="px-4 py-3">{{ $passage->libelle_type }}</td>
                                <td class="px-4 py-3 text-right font-semibold">{{ number_format($passage->montant_paye, 0, ',', ' ') }} F</td>
                                <td class="px-4 py-3">
                                    {{ $passage->libelle_statut_paiement }}
                                    @if($passage->montant_restant > 0)
                                        <span class="text-xs text-amber-600 dark:text-amber-400">· {{ number_format($passage->montant_restant, 0, ',', ' ') }} F dû</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @if(! $passage->annule_le && $passage->montant_restant > 0)
                                        <form method="POST" action="{{ route('dashboard.sport.passages.paiement', $passage) }}" class="inline-flex items-center gap-1.5">
                                            @csrf
                                            <input type="number" name="montant" value="{{ $passage->montant_restant }}" min="1" max="{{ $passage->montant_restant }}"
                                                   class="form-input !w-24 !py-1 text-xs dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                            <select name="mode" class="form-select !w-auto !py-1 text-xs dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                                <option value="cash">Espèces</option>
                                                <option value="mobile_money">Mobile</option>
                                                <option value="carte">Carte</option>
                                            </select>
                                            <button type="submit" class="btn-primary !py-1 !px-2 text-xs">Encaisser</button>
                                        </form>
                                    @elseif(! $passage->annule_le && (int) $passage->montant_paye === 0)
                                        <form method="POST" action="{{ route('dashboard.sport.passages.annuler', $passage) }}">
                                            @csrf
                                            <button type="submit" class="text-xs text-gray-400 hover:text-red-500" title="Annuler l’entrée">Annuler</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500 dark:text-slate-400">Aucune entrée pointée aujourd’hui.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        function coursInscription(coursId, dateSeance) {
            return {
                ouvert: false,
                q: '',
                resultats: [],
                membreId: '',
                async chercher() {
                    if (this.q.trim().length < 2) { this.resultats = []; return; }
                    const params = new URLSearchParams({ q: this.q, cours_id: coursId, date_seance: dateSeance });
                    const r = await fetch(`{{ route('dashboard.sport.membres.recherche') }}?${params}`, {
                        headers: { 'Accept': 'application/json' },
                    });
                    this.resultats = r.ok ? await r.json() : [];
                },
                choisir(m) {
                    this.membreId = m.id;
                    this.$nextTick(() => this.$refs.formulaire.requestSubmit());
                },
            };
        }

        function sportPointage(initial) {
            return {
                q: '',
                resultats: [],
                membreId: initial?.id ?? '',
                membreNom: initial?.nom ?? '',
                membreNumero: initial?.numero ?? '',
                membreTelephone: initial?.telephone ?? '',
                abonnement: initial?.abonnement ?? null,
                seances: initial?.seances_restantes ?? null,
                autresAbonnements: initial?.autres_abonnements ?? 0,
                async chercher() {
                    if (this.q.trim().length < 2) { this.resultats = []; return; }
                    const r = await fetch(`{{ route('dashboard.sport.membres.recherche') }}?q=${encodeURIComponent(this.q)}`, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                    });
                    this.resultats = r.ok ? await r.json() : [];
                },
                choisir(m) {
                    this.membreId = m.id;
                    this.membreNom = m.nom;
                    this.membreNumero = m.numero;
                    this.membreTelephone = m.telephone;
                    this.abonnement = m.abonnement;
                    this.seances = m.seances_restantes ?? null;
                    this.autresAbonnements = Math.max(0, (m.abonnements?.length ?? 0) - 1);
                    this.resultats = [];
                    this.q = '';
                },
                reinitialiser() {
                    this.membreId = '';
                    this.membreNom = '';
                    this.membreNumero = '';
                    this.membreTelephone = '';
                    this.abonnement = null;
                    this.seances = null;
                    this.autresAbonnements = 0;
                    this.q = '';
                    this.resultats = [];
                },
            };
        }
    </script>
    @endpush
</x-dashboard-layout>
