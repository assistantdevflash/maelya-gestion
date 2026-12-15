<x-dashboard-layout>
    @php
        $commandeEnLigne = $commande->commande_id ? $commande->commandeBoutique : null;
        $statutEnLigne = $commandeEnLigne?->statut;
        $libellesEnLigne = [
            'nouvelle' => 'Nouvelle',
            'acceptee' => 'Acceptée',
            'en_preparation' => 'En préparation',
            'en_livraison' => 'En livraison',
            'livree' => 'Livrée',
            'annulee' => 'Annulée',
            'refusee' => 'Refusée',
        ];
        // Commande en ligne pas encore acceptée : seule action possible,
        // « Accepter la commande » (envoyer en cuisine ou marquer prête n'a
        // aucun sens tant que le client n'est pas confirmé).
        $enLigneAValider = $commandeEnLigne && $statutEnLigne === 'nouvelle';
        // Pour une commande en ligne, « Commande prête » n'apparaît qu'une fois
        // les plats sortis de « en attente » (en cuisine ou déjà prêts) :
        // inutile de le proposer à côté de « Envoyer en cuisine ».
        $commandePretePossible = $commande->statut === 'en_cours'
            && ! $enLigneAValider
            && (! $commandeEnLigne || $commande->lignes->every(fn ($ligne) => $ligne->statut !== 'en_attente'));
    @endphp
    <div class="max-w-5xl mx-auto space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex items-center gap-3 min-w-0">
                <a href="{{ route('dashboard.restaurant.commandes.index') }}" class="btn-icon text-gray-400 hover:text-gray-600 shrink-0" title="Retour">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                </a>
                <div class="min-w-0">
                    <h1 class="truncate text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">#{{ $commande->numero }}</h1>
                    <p class="text-sm text-gray-500 dark:text-slate-400 mt-0.5">
                        @if($commande->commande_id)
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wide bg-primary-100 text-primary-700 dark:bg-primary-900/40 dark:text-primary-300 align-middle">En ligne</span>
                            {{ $commande->commandeBoutique?->numero }} · Livraison
                        @else
                            {{ $commande->emplacement_label }} · {{ $commande->couverts }} couvert(s) · {{ $commande->type_service_label }}
                        @endif
                    </p>
                </div>
            </div>

            {{-- Actions : libellés à partir de `sm`, icônes seules sur mobile
                 (quatre boutons de 180 px ne tiennent pas sur un téléphone). --}}
            <div class="flex items-center gap-2 flex-nowrap sm:flex-wrap">
                <div x-data="printButton()">
                    <button type="button"
                            @click="print('{{ route('dashboard.restaurant.commandes.ticket', $commande) }}', 'Commande-{{ $commande->numero }}.pdf')"
                            :disabled="loading"
                            title="Imprimer le ticket"
                            aria-label="Imprimer le ticket"
                            class="btn-secondary text-sm !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem] disabled:opacity-50 disabled:cursor-not-allowed">
                        <svg x-show="!loading" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4H7v4a2 2 0 002 2zM7 9V5a2 2 0 012-2h6a2 2 0 012 2v4"/></svg>
                        <svg x-show="loading" x-cloak class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span class="hidden sm:inline" x-text="loading ? 'Préparation…' : 'Imprimer'"></span>
                    </button>
                </div>

                @if($commande->est_ouverte && ! $enLigneAValider && $commande->lignes->contains('statut', 'en_attente'))
                    <form method="POST" action="{{ route('dashboard.restaurant.commandes.cuisine', $commande) }}">
                        @csrf
                        <button type="submit" title="Envoyer les plats en cuisine"
                                aria-label="Envoyer les plats en cuisine"
                                class="btn-secondary text-sm !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem]">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3M4 11h16M5 11a7 7 0 0114 0v1H5v-1zM5 12h14v6a2 2 0 01-2 2H7a2 2 0 01-2-2v-6z"/></svg>
                            <span class="hidden sm:inline">Envoyer en cuisine</span>
                            <span class="text-[11px] font-bold opacity-80">{{ $commande->lignes->where('statut', 'en_attente')->count() }}</span>
                        </button>
                    </form>
                @endif

                @if($commandePretePossible)
                    <form method="POST" action="{{ route('dashboard.restaurant.commandes.servie', $commande) }}"
                          data-confirm="{{ $commande->commande_id ? 'Confirmer que la commande est prête à partir en livraison ?' : 'Confirmer que les plats ont été remis au client ?' }}">
                        @csrf
                        <button type="submit" title="{{ $commande->commande_id ? 'Commande prête' : 'Plats remis au client' }}"
                                aria-label="{{ $commande->commande_id ? 'Commande prête' : 'Plats remis au client' }}"
                                class="btn-primary text-sm !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem]">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span class="hidden sm:inline">{{ $commande->commande_id ? 'Commande prête' : 'Plats remis au client' }}</span>
                        </button>
                    </form>
                @endif

                @if($commande->est_ouverte && in_array(auth()->user()->role, ['admin', 'gerant'], true))
                    <form method="POST" action="{{ route('dashboard.restaurant.commandes.annuler', $commande) }}"
                          data-confirm="Annuler cette commande ? Les encaissements deviendront des avoirs.">
                        @csrf
                        <button type="submit" title="Annuler la commande"
                                aria-label="Annuler la commande"
                                class="btn-ghost text-sm !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem] text-red-600 dark:text-red-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            <span class="hidden sm:inline">Annuler</span>
                        </button>
                    </form>
                @endif
            </div>
        </div>

        @if($commande->est_annule)
            <div class="rounded-xl border border-red-200 bg-red-50 dark:border-red-500/30 dark:bg-red-900/20 px-4 py-3 text-sm text-red-700 dark:text-red-300">
                Commande annulée{{ $commande->motif_annulation ? ' — '.$commande->motif_annulation : '' }}.
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            {{-- Lignes --}}
            <div class="lg:col-span-2 space-y-5">
                <div id="articles" class="card p-5 space-y-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Articles</h2>
                        <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-semibold
                            {{ $commande->statut === 'en_cours' ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' : '' }}
                            {{ $commande->statut === 'servie' ? 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300' : '' }}
                            {{ $commande->statut === 'payee' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : '' }}
                            {{ $commande->statut === 'annulee' ? 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300' : '' }}">
                            {{ $commande->statut_label }}
                        </span>
                    </div>

                    <div class="divide-y divide-gray-100 dark:divide-slate-700">
                        @foreach($commande->lignes as $ligne)
                            {{-- Sur mobile les actions passent sous la désignation : le
                                 libellé « Envoyer en cuisine » écraserait le nom du plat. --}}
                            <div class="py-3 flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between sm:gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-gray-900 dark:text-white break-words">
                                        {{ $ligne->quantite }} × {{ $ligne->designation }}
                                        @if($ligne->est_produit)
                                            <span class="ml-1 text-[10px] font-semibold uppercase tracking-wide text-amber-600 dark:text-amber-400">Bar</span>
                                        @endif
                                    </p>
                                    @if($ligne->notes)
                                        <p class="text-[11px] text-amber-600 dark:text-amber-400">« {{ $ligne->notes }} »</p>
                                    @endif
                                    <p class="text-[11px] text-gray-400 dark:text-slate-500">
                                        {{ $ligne->statut_label }}
                                        @if($ligne->envoye_le) · envoyé {{ $ligne->envoye_le->format('H:i') }} @endif
                                    </p>
                                </div>
                                <div class="flex items-center gap-3 shrink-0 sm:justify-end">
                                    @if($ligne->statut === 'en_attente' && $commande->est_ouverte && ! $enLigneAValider)
                                        <form method="POST" action="{{ route('dashboard.restaurant.commandes.ligne.cuisine', [$commande, $ligne]) }}">
                                            @csrf
                                            <button type="submit" title="Envoyer ce plat en cuisine"
                                                    aria-label="Envoyer ce plat en cuisine"
                                                    class="btn-secondary text-[11px] !py-1.5 !px-2 min-h-[2rem] whitespace-nowrap">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3M4 11h16M5 11a7 7 0 0114 0v1H5v-1zM5 12h14v6a2 2 0 01-2 2H7a2 2 0 01-2-2v-6z"/></svg>
                                                <span>Envoyer en cuisine</span>
                                            </button>
                                        </form>
                                    @endif
                                    <span class="ml-auto text-sm font-semibold text-gray-900 dark:text-white sm:ml-0">{{ number_format($ligne->sous_total, 0, ',', ' ') }} F</span>
                                    @if($commande->est_ouverte && ! $commande->commande_id && in_array(auth()->user()->role, ['admin', 'gerant'], true))
                                        <form method="POST" action="{{ route('dashboard.restaurant.commandes.ligne.destroy', [$commande, $ligne]) }}"
                                              data-confirm="Retirer « {{ $ligne->designation }} » de la commande ?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-gray-300 hover:text-red-500" title="Retirer la ligne">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="border-t border-gray-100 dark:border-slate-700 pt-3 space-y-1">
                        @if($commande->remise > 0)
                            <div class="flex items-center justify-between text-sm text-gray-500 dark:text-slate-400">
                                <span>Sous-total des articles</span>
                                <span class="font-semibold text-gray-900 dark:text-white">{{ number_format($commande->montant_brut, 0, ',', ' ') }} F</span>
                            </div>
                            <div class="flex items-center justify-between text-sm text-emerald-600 dark:text-emerald-400">
                                <span>
                                    Remise
                                    @if($commande->codeReduction)
                                        <span class="text-[11px] text-gray-400 dark:text-slate-500">({{ $commande->codeReduction->code }})</span>
                                    @endif
                                </span>
                                <span class="font-semibold">− {{ number_format($commande->remise, 0, ',', ' ') }} F</span>
                            </div>
                        @endif
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium text-gray-500 dark:text-slate-400">Total</span>
                            <span class="text-xl font-bold text-primary-600 dark:text-primary-400">{{ number_format($commande->montant_total, 0, ',', ' ') }} FCFA</span>
                        </div>
                    </div>
                </div>

                @if($commande->est_ouverte && $commande->commande_id)
                    <p class="text-xs text-gray-500 dark:text-slate-400">
                        Commande en ligne : la liste des articles a été fixée par le client et ne peut pas être modifiée ici.
                    </p>
                @elseif($commande->est_ouverte)
                    <div id="ajouter-plat" class="card p-5 space-y-3">
                        <div>
                            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Ajouter un article</h2>
                            <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">
                                Un plat naît « en attente » (pensez à renvoyer en cuisine) ; un produit du bar est servi d'office et sort du stock.
                            </p>
                        </div>

                        @if($errors->any() || session('error'))
                            <div class="alert-error">
                                <ul class="list-disc list-inside text-sm space-y-1">
                                    @foreach($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                    @if(session('error'))
                                        <li>{{ session('error') }}</li>
                                    @endif
                                </ul>
                            </div>
                        @endif

                        <div x-data="restaurantAjoutArticle(@js($menuData), @js($produitsData), @js((string) old('prestation_id', '')), @js((string) old('produit_id', '')))"
                             class="space-y-3">
                            {{-- Recherche : on tape « pou » ou « coca », on touche le résultat. --}}
                            <div class="relative">
                                <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                </svg>
                                <input type="text" x-model="recherche" autocomplete="off"
                                       placeholder="Rechercher un plat ou une boisson…"
                                       class="form-input pl-10 dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>

                            <div x-show="resultats.length > 0" x-cloak
                                 class="max-h-56 overflow-y-auto rounded-xl border border-gray-200 dark:border-slate-600 divide-y divide-gray-100 dark:divide-slate-700">
                                <template x-for="article in resultats" :key="article.type + article.id">
                                    <button type="button" @click="choisir(article)" :disabled="article.rupture"
                                            :class="article.rupture ? 'opacity-50 cursor-not-allowed' : 'hover:bg-primary-50/60 dark:hover:bg-slate-700/50'"
                                            class="w-full flex items-center gap-3 px-3 py-2 text-left transition">
                                        <div class="flex-1 min-w-0">
                                            <p class="text-sm font-medium text-gray-900 dark:text-white truncate">
                                                <span x-text="article.nom"></span>
                                                <span x-show="article.type === 'bar'" class="ml-1 text-[10px] font-semibold uppercase tracking-wide text-amber-600 dark:text-amber-400">Bar</span>
                                            </p>
                                            <p class="text-[11px] text-gray-400 dark:text-slate-500">
                                                <span x-text="article.section"></span>
                                                <template x-if="article.type === 'bar'">
                                                    <span x-text="article.rupture ? ' · rupture' : ' · ' + article.stock + ' en stock'"></span>
                                                </template>
                                            </p>
                                        </div>
                                        <span class="text-sm font-semibold text-gray-900 dark:text-white whitespace-nowrap" x-text="format(article.prix) + ' F'"></span>
                                        <svg class="w-4 h-4 text-gray-300 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                                    </button>
                                </template>
                            </div>

                            <p x-show="recherche.trim() !== '' && resultats.length === 0" x-cloak class="text-xs text-gray-400 dark:text-slate-500">
                                Aucun article ne correspond à cette recherche.
                            </p>

                            <form method="POST" action="{{ route('dashboard.restaurant.commandes.ligne.store', $commande) }}"
                                  class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-end">
                                @csrf
                                <input type="hidden" name="prestation_id" :value="selection && selection.type === 'carte' ? selection.id : ''">
                                <input type="hidden" name="produit_id" :value="selection && selection.type === 'bar' ? selection.id : ''">

                                <div class="sm:col-span-4 min-w-0">
                                    <label class="form-label text-xs">Article sélectionné</label>
                                    <div class="form-input flex items-center gap-2 bg-gray-50 dark:bg-slate-800/60 min-h-[42px]">
                                        <span x-show="! selection" class="text-sm text-gray-400">— Tapez une recherche —</span>
                                        <span x-show="selection" class="text-sm font-medium text-gray-900 dark:text-white truncate"
                                              x-text="selection ? selection.nom + ' · ' + format(selection.prix) + ' F' : ''"></span>
                                        <button type="button" x-show="selection" @click="effacer()"
                                                class="ml-auto text-gray-400 hover:text-gray-600 flex-shrink-0" title="Changer d'article">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </button>
                                    </div>
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="form-label text-xs">Quantité</label>
                                    <input type="number" name="quantite" value="{{ old('quantite', 1) }}" min="1" max="99" required
                                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                </div>
                                <div class="sm:col-span-3" x-show="! selection || selection.type === 'carte'">
                                    <label class="form-label text-xs">Note cuisine</label>
                                    <input type="text" name="notes" value="{{ old('notes') }}" maxlength="255" placeholder="Sans oignon…"
                                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                </div>
                                <div class="sm:col-span-3">
                                    <button type="submit" class="btn-secondary w-full text-sm" :disabled="! selection"
                                            :class="! selection ? 'opacity-50 cursor-not-allowed' : ''">Ajouter</button>
                                </div>
                            </form>
                        </div>

                        @if(in_array(auth()->user()->role, ['admin', 'gerant'], true))
                            <details class="pt-1">
                                <summary class="cursor-pointer text-xs font-medium text-primary-600 dark:text-primary-400">Plat hors carte (saisie libre)</summary>
                                <form method="POST" action="{{ route('dashboard.restaurant.commandes.ligne.store', $commande) }}"
                                      class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-end pt-2">
                                    @csrf
                                    <div class="sm:col-span-5">
                                        <label class="form-label text-xs">Désignation *</label>
                                        <input type="text" name="designation" value="{{ old('designation') }}" maxlength="150"
                                               placeholder="Plat du jour, extra…"
                                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="form-label text-xs">Quantité</label>
                                        <input type="number" name="quantite" value="{{ old('quantite', 1) }}" min="1" max="99" required
                                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    </div>
                                    <div class="sm:col-span-3">
                                        <label class="form-label text-xs">Prix unitaire (F)</label>
                                        <input type="number" name="prix_unitaire" value="{{ old('prix_unitaire', 0) }}" min="0" required
                                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    </div>
                                    <div class="sm:col-span-2">
                                        <button type="submit" class="btn-secondary w-full text-sm">Ajouter</button>
                                    </div>
                                </form>
                            </details>
                        @endif
                    </div>
                @endif
            </div>

            {{-- Paiement et historique --}}
            <div class="space-y-5">
                @if($commandeEnLigne)
                    <div class="card p-5 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Livraison</h2>
                            <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-semibold
                                {{ $statutEnLigne === 'livree' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : '' }}
                                {{ in_array($statutEnLigne, ['annulee', 'refusee'], true) ? 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300' : '' }}
                                {{ ! in_array($statutEnLigne, ['livree', 'annulee', 'refusee'], true) ? 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300' : '' }}">
                                {{ $libellesEnLigne[$statutEnLigne] ?? ucfirst((string) $statutEnLigne) }}
                            </span>
                        </div>

                        <div class="space-y-1.5 text-sm text-gray-600 dark:text-slate-300">
                            <p>Client : <strong>{{ $commandeEnLigne->client_prenom }} {{ $commandeEnLigne->client_nom }}</strong></p>
                            <p>Téléphone :
                                <a href="tel:{{ $commandeEnLigne->client_telephone }}" class="font-semibold text-primary-600 dark:text-primary-400">{{ $commandeEnLigne->client_telephone }}</a>
                            </p>
                            @if($commandeEnLigne->client_email)
                                <p class="break-all text-xs">{{ $commandeEnLigne->client_email }}</p>
                            @endif
                            <p>Adresse : <strong class="break-words">{{ $commandeEnLigne->client_adresse }}</strong></p>
                            @if($commandeEnLigne->date_livraison_prevue || $commandeEnLigne->creneau_livraison)
                                <p>
                                    Créneau :
                                    <strong>
                                        @if($commandeEnLigne->date_livraison_prevue){{ $commandeEnLigne->date_livraison_prevue->format('d/m/Y') }}@endif
                                        @if($commandeEnLigne->creneau_livraison){{ $commandeEnLigne->creneau_livraison }}@endif
                                    </strong>
                                </p>
                            @endif
                            @if((int) $commandeEnLigne->frais_livraison > 0)
                                <p>Frais de livraison : <strong>{{ number_format((int) $commandeEnLigne->frais_livraison, 0, ',', ' ') }} F</strong></p>
                            @endif
                        </div>

                        @if($statutEnLigne === 'nouvelle')
                            <form method="POST" action="{{ route('dashboard.restaurant.commandes.en-ligne.accepter', $commande) }}">
                                @csrf
                                <button type="submit" class="btn-primary w-full text-sm">Accepter la commande</button>
                            </form>
                            <p class="text-[11px] text-gray-400 dark:text-slate-500">
                                L'envoi en cuisine sera proposé dès que la commande sera acceptée.
                            </p>
                        @elseif(in_array($statutEnLigne, ['acceptee', 'en_preparation'], true))
                            <form method="POST" action="{{ route('dashboard.restaurant.commandes.en-ligne.expedier', $commande) }}"
                                  data-confirm="Confirmer le départ en livraison ?">
                                @csrf
                                <button type="submit" class="btn-primary w-full text-sm">Expédier en livraison</button>
                            </form>
                        @elseif($statutEnLigne === 'en_livraison')
                            <form method="POST" action="{{ route('dashboard.restaurant.commandes.en-ligne.livrer', $commande) }}"
                                  data-confirm="Confirmer la livraison de la commande ?">
                                @csrf
                                <button type="submit" class="btn-primary w-full text-sm">Marquer livrée</button>
                            </form>
                        @elseif($statutEnLigne === 'livree')
                            <p class="text-xs text-emerald-600 dark:text-emerald-400">Commande livrée au client.</p>
                        @else
                            <p class="text-xs text-red-600 dark:text-red-400">Commande en ligne annulée.</p>
                        @endif

                        @if(! in_array($statutEnLigne, ['livree', 'annulee', 'refusee'], true))
                            <p class="text-[11px] text-gray-400 dark:text-slate-500">
                                Le client suit l'avancement sur son lien de suivi.
                            </p>
                        @endif
                    </div>
                @endif

                <div class="card p-5 space-y-3">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Paiement</h2>

                    <div class="space-y-1.5 text-sm">
                        @if($commande->remise > 0)
                            <div class="flex justify-between">
                                <span class="text-gray-500 dark:text-slate-400">Remise</span>
                                <span class="font-semibold text-emerald-600 dark:text-emerald-400">− {{ number_format($commande->remise, 0, ',', ' ') }} F</span>
                            </div>
                        @endif
                        <div class="flex justify-between">
                            <span class="text-gray-500 dark:text-slate-400">Total</span>
                            <span class="font-semibold text-gray-900 dark:text-white">{{ number_format($commande->montant_total, 0, ',', ' ') }} F</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-500 dark:text-slate-400">Encaissé</span>
                            <span class="font-semibold text-emerald-600 dark:text-emerald-400">{{ number_format($commande->montant_paye, 0, ',', ' ') }} F</span>
                        </div>
                        <div class="flex justify-between pt-1.5 border-t border-gray-100 dark:border-slate-700">
                            <span class="text-gray-500 dark:text-slate-400">Reste</span>
                            <span class="font-bold {{ $commande->est_impaye ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400' }}">{{ number_format($commande->montant_restant, 0, ',', ' ') }} F</span>
                        </div>
                    </div>

                    @if($commande->statut !== 'annulee' && $commande->montant_restant > 0)
                        <form method="POST" action="{{ route('dashboard.restaurant.commandes.paiement', $commande) }}" class="space-y-2 pt-2 border-t border-gray-100 dark:border-slate-700">
                            @csrf
                            <div>
                                <label class="form-label text-xs">Montant à encaisser</label>
                                <input type="number" name="montant" min="1" max="{{ $commande->montant_restant }}" value="{{ $commande->montant_restant }}" required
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
                            <div>
                                <label class="form-label text-xs">Référence (facultatif)</label>
                                <input type="text" name="reference_paiement" maxlength="100"
                                       class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <button type="submit" class="btn-primary w-full text-sm">Encaisser</button>
                        </form>
                    @endif
                </div>

                <div class="card p-5 space-y-3">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Informations</h2>
                    <div class="space-y-1.5 text-sm text-gray-600 dark:text-slate-300">
                        <p>Ouverte le <strong>{{ $commande->ouverte_le?->format('d/m/Y à H:i') }}</strong></p>
                        <p>Par <strong>{{ $commande->user?->nom_complet ?? '—' }}</strong></p>
                        @if($commande->servie_le)
                            <p>Servie le <strong>{{ $commande->servie_le->format('d/m/Y à H:i') }}</strong></p>
                        @endif
                        @if($commande->encaissee_le)
                            <p>Encaissée le <strong>{{ $commande->encaissee_le->format('d/m/Y à H:i') }}</strong></p>
                        @endif
                        @if($commande->client)
                            <p>Client : <strong>{{ $commande->client->nom_affichage }}</strong></p>
                        @endif
                        @if($commande->notes)
                            <p class="text-xs text-gray-500 dark:text-slate-400">Note : {{ $commande->notes }}</p>
                        @endif
                    </div>

                    @if($commande->ventes->isNotEmpty())
                        <div class="pt-2 border-t border-gray-100 dark:border-slate-700 space-y-1">
                            <p class="text-[11px] uppercase tracking-wider text-gray-400 dark:text-slate-500 font-semibold">Encaissements</p>
                            @foreach($commande->ventes as $vente)
                                <a href="{{ route('dashboard.ventes.show', $vente) }}"
                                   class="flex items-center justify-between text-xs text-gray-600 dark:text-slate-300 hover:text-primary-600">
                                    <span>{{ $vente->created_at?->format('d/m/Y H:i') }}</span>
                                    <span class="font-semibold">{{ number_format($vente->total, 0, ',', ' ') }} F</span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('restaurantAjoutArticle', (menu, produits, oldPrestation, oldProduit) => ({
                menu: menu || [],
                produits: produits || [],
                recherche: '',
                selection: null,

                init() {
                    // Après une erreur de validation, on remet l'article choisi.
                    const id = oldProduit || oldPrestation;
                    if (id) this.selection = this.tous.find((a) => a.id === id) ?? null;
                },

                get tous() {
                    return [
                        ...this.menu.map((plat) => ({ ...plat, type: 'carte', rupture: false })),
                        ...this.produits.map((produit) => ({ ...produit, type: 'bar', rupture: produit.stock <= 0 })),
                    ];
                },

                get resultats() {
                    const q = this.recherche.trim().toLowerCase();
                    if (q === '') return [];

                    return this.tous
                        .filter((a) => a.nom.toLowerCase().includes(q) || a.section.toLowerCase().includes(q))
                        .slice(0, 8);
                },

                choisir(article) {
                    if (article.rupture) return;
                    this.selection = article;
                    this.recherche = '';
                },

                effacer() {
                    this.selection = null;
                },

                format(montant) {
                    return new Intl.NumberFormat('fr-FR').format(parseInt(montant) || 0);
                },
            }));
        });
    </script>
    @endpush
</x-dashboard-layout>
