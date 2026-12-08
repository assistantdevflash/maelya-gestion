<x-dashboard-layout>
    @php $moduleRestaurant = auth()->user()->aModule('restaurant'); @endphp
    <div class="space-y-5"
         x-data="{
            selection: [],
            actionGroupee: '',
            ids: @js($produits->pluck('id')->values()),
            toast: { show: false, type: 'success', message: '' },
            _toastTimer: null,
            get tous() { return this.ids.length > 0 && this.selection.length === this.ids.length; },
            afficherToast(e) {
                this.toast = { show: true, type: e.detail.type || 'success', message: e.detail.message };
                clearTimeout(this._toastTimer);
                this._toastTimer = setTimeout(() => this.toast.show = false, 3500);
            }
         }"
         @toast.window="afficherToast($event)">
        @if(session('import_erreurs') && count(session('import_erreurs')))
        <div class="alert-error">
            <p class="font-semibold mb-1">Lignes ignorées :</p>
            <ul class="list-disc list-inside text-xs space-y-0.5">
                @foreach(session('import_erreurs') as $err)
                <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 tracking-tight">Produits</h1>
                <p class="text-sm text-gray-500 mt-1">{{ \App\Helpers\TexteHelper::pluriel($produits->total(), 'produit', 'produits') }} dans votre catalogue</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('dashboard.produits.import') }}" class="btn-outline whitespace-nowrap">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    Importer
                </a>
                <button x-data @click="$dispatch('open-categories')" class="btn-outline">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                    </svg>
                    Catégories
                    @if($categories->count() > 0)
                        <span class="ml-1 inline-flex items-center justify-center min-w-[18px] h-[18px] text-xs bg-gray-100 text-gray-600 rounded-full px-1 font-mono leading-none">{{ $categories->count() }}</span>
                    @else
                        <span class="ml-1 inline-flex items-center justify-center w-[18px] h-[18px] text-xs bg-amber-100 text-amber-600 rounded-full font-bold leading-none">!</span>
                    @endif
                </button>
                <a href="{{ route('dashboard.produits.create') }}" class="btn-primary group">
                    <svg class="w-4 h-4 transition-transform group-hover:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                    </svg>
                    Nouveau produit
                </a>
            </div>
        </div>

        {{-- Filtres --}}
        <div class="card p-4">
            <form method="GET" action="{{ route('dashboard.produits.index') }}" class="flex flex-col sm:flex-row gap-3">
                <div class="relative flex-1">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Nom, référence..."
                           class="form-input pl-9">
                </div>
                <select name="categorie" class="form-select w-auto">
                    <option value="">Toutes catégories</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}" {{ request('categorie') === $cat->id ? 'selected' : '' }}>{{ $cat->nom }}</option>
                    @endforeach
                </select>
                <select name="stock" class="form-select w-auto">
                    <option value="">Tout le stock</option>
                    <option value="bas" {{ ($stock ?? '') === 'bas' ? 'selected' : '' }}>Sous le seuil</option>
                    <option value="rupture" {{ ($stock ?? '') === 'rupture' ? 'selected' : '' }}>En rupture</option>
                </select>
                <select name="tri" class="form-select w-auto">
                    <option value="nom" {{ ($tri ?? '') === 'nom' ? 'selected' : '' }}>Nom A→Z</option>
                    <option value="stock" {{ ($tri ?? '') === 'stock' ? 'selected' : '' }}>Stock croissant</option>
                    <option value="prix" {{ ($tri ?? '') === 'prix' ? 'selected' : '' }}>Prix décroissant</option>
                    <option value="recent" {{ ($tri ?? '') === 'recent' ? 'selected' : '' }}>Plus récents</option>
                </select>
                <button type="submit" class="btn-outline">Filtrer</button>
                @if(request()->hasAny(['q', 'categorie', 'stock', 'tri']))
                    <a href="{{ route('dashboard.produits.index') }}" class="btn btn-ghost">Réinitialiser</a>
                @endif
            </form>
        </div>

        {{-- Barre d'actions groupées --}}
        <div x-show="selection.length > 0" x-cloak x-transition
             class="card p-3 flex flex-wrap items-center gap-3 border-primary-200 dark:border-primary-800 bg-primary-50/50 dark:bg-primary-950/20">
            <span class="text-sm font-semibold text-gray-800 dark:text-slate-200">
                <span x-text="selection.length"></span> produit(s) sélectionné(s)
            </span>

            <form method="POST" action="{{ route('dashboard.produits.actions-groupees') }}" class="flex flex-wrap items-center gap-2">
                @csrf
                <template x-for="id in selection" :key="id">
                    <input type="hidden" name="ids[]" :value="id">
                </template>

                <select name="action" x-model="actionGroupee" class="form-select w-auto text-sm">
                    <option value="">Choisir une action…</option>
                    <option value="boutique_on">Afficher en boutique</option>
                    <option value="boutique_off">Masquer de la boutique</option>
                    <option value="activer">Activer</option>
                    <option value="desactiver">Désactiver</option>
                    <option value="categorie">Changer de catégorie</option>
                </select>

                <select name="categorie_id" x-show="actionGroupee === 'categorie'" x-cloak class="form-select w-auto text-sm">
                    <option value="">Sans catégorie</option>
                    @foreach($categories as $cat)
                    <option value="{{ $cat->id }}">{{ $cat->nom }}</option>
                    @endforeach
                </select>

                <button type="submit" class="btn-primary text-sm" :disabled="actionGroupee === ''"
                        :class="actionGroupee === '' ? 'opacity-40 cursor-not-allowed' : ''">
                    Appliquer
                </button>
            </form>

            <button type="button" @click="selection = []" class="text-xs font-semibold text-gray-500 underline">
                Tout désélectionner
            </button>
        </div>

        {{-- Table --}}
        @if($produits->count() > 0)
        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 border-b border-gray-100">
                        <tr>
                            <th class="px-4 py-3 w-10">
                                <input type="checkbox" :checked="tous"
                                       @change="selection = $event.target.checked ? [...ids] : []"
                                       class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                                       aria-label="Tout sélectionner">
                            </th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-600">Produit</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-600 hidden md:table-cell">Catégorie</th>
                            <th class="px-4 py-3 text-right font-semibold text-gray-600">Stock</th>
                            <th class="px-4 py-3 text-right font-semibold text-gray-600 hidden sm:table-cell">Prix vente</th>
                            <th class="px-4 py-3 text-right font-semibold text-gray-600">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @foreach($produits as $produit)
                        @php
                            // null quand l'établissement n'a pas la couche restaurant :
                            // aucun bouton n'est rendu et le composant ignore l'action.
                            $urlBar = $moduleRestaurant ? route('dashboard.produits.toggle-bar', $produit) : null;
                        @endphp
                        <tr class="hover:bg-gray-50 group transition-colors"
                            x-data="ligneProduit(
                                @js(route('dashboard.produits.toggle-visible', $produit)),
                                @js(route('dashboard.produits.toggle-featured', $produit)),
                                @js($urlBar),
                                {{ $produit->visible_boutique ? 'true' : 'false' }},
                                {{ $produit->featured ? 'true' : 'false' }},
                                {{ $produit->visible_restaurant ? 'true' : 'false' }}
                            )">
                            <td class="px-4 py-3">
                                <input type="checkbox" x-model="selection" value="{{ $produit->id }}"
                                       class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                                       aria-label="Sélectionner {{ $produit->nom }}">
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    @if($produit->photo)
                                        <img src="{{ \App\Models\Produit::urlImage($produit->photo) }}" alt="{{ $produit->nom }}"
                                             class="w-10 h-10 rounded-lg object-cover border border-gray-200 dark:border-slate-700 flex-shrink-0">
                                    @else
                                        <div class="w-10 h-10 rounded-lg bg-emerald-100/40 dark:bg-emerald-400/25 flex items-center justify-center flex-shrink-0">
                                            <svg class="w-[18px] h-[18px] text-emerald-600 dark:text-emerald-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                                            </svg>
                                        </div>
                                    @endif
                                    <div>
                                        <span class="font-medium text-gray-900 dark:text-white">{{ $produit->nom }}</span>
                                        @if($produit->reference)
                                            <p class="text-xs text-gray-400">Réf: {{ $produit->reference }}</p>
                                        @endif
                                        {{-- Indicateurs boutique --}}
                                        <div class="flex items-center gap-1 mt-1 flex-wrap">
                                            <span x-show="visible" x-cloak class="inline-flex items-center gap-0.5 text-[10px] font-medium text-primary-700 bg-primary-50 dark:bg-primary-900/30 dark:text-primary-300 px-1.5 py-0.5 rounded-full">
                                                    <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                    Boutique
                                            </span>
                                            <span x-show="!visible" class="inline-flex items-center gap-0.5 text-[10px] font-medium text-gray-400 bg-gray-100 dark:bg-slate-700 px-1.5 py-0.5 rounded-full">
                                                    <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                                                    Masqué
                                            </span>
                                            <span x-show="vedette" x-cloak class="inline-flex items-center gap-0.5 text-[10px] font-medium text-amber-700 bg-amber-50 dark:bg-amber-900/30 dark:text-amber-300 px-1.5 py-0.5 rounded-full">
                                                ⭐ Vedette
                                            </span>
                                            @if(! $produit->aUneImage())
                                                <span class="inline-flex items-center gap-0.5 text-[10px] font-medium text-rose-700 bg-rose-50 dark:bg-rose-900/30 dark:text-rose-300 px-1.5 py-0.5 rounded-full"
                                                      title="Un produit sans image ne peut pas être publié en boutique">
                                                    <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                                    Sans image
                                                </span>
                                            @endif
                                        </div>
                                        {{-- Retour immédiat de l'action, sans rechargement --}}
                                        <span x-show="feedback" x-cloak x-transition.opacity
                                              x-text="feedback"
                                              :class="feedbackErreur ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'"
                                              class="mt-1 block max-w-[240px] leading-snug text-[10px] font-semibold"
                                              aria-live="polite"></span>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-gray-500 hidden md:table-cell">{{ $produit->categorie?->nom ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                @if($produit->isEnAlerte())
                                    <span class="badge badge-danger">{{ $produit->stock }} {{ $produit->unite }}</span>
                                @else
                                    <span class="font-medium text-gray-900">{{ $produit->stock }} {{ $produit->unite }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-primary-600 hidden sm:table-cell">
                                {{ number_format($produit->prix_vente, 0, ',', ' ') }} F
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-1.5">
                                    {{-- Bascule boutique (sans rechargement) --}}
                                    <button type="button" @click="basculerBoutique()" :disabled="enCours"
                                            :title="visible ? 'Visible boutique (cliquer pour masquer)' : 'Masqué boutique (cliquer pour afficher)'"
                                            :class="visible ? 'text-primary-500 hover:text-primary-700' : 'text-gray-300 hover:text-primary-400'"
                                            class="btn-icon disabled:opacity-40">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                    </button>
                                    {{-- Bascule vedette (sans rechargement) --}}
                                    <button type="button" @click="basculerVedette()" :disabled="enCours"
                                            :title="vedette ? 'En vedette (cliquer pour retirer)' : 'Pas en vedette (cliquer pour mettre en avant)'"
                                            :class="vedette ? 'text-amber-500 hover:text-amber-700' : 'text-gray-300 hover:text-amber-400'"
                                            class="btn-icon disabled:opacity-40">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                                    </button>
                                    @if($moduleRestaurant)
                                        {{-- Bascule « visible au bar » (module restaurant uniquement) --}}
                                        <button type="button" @click="basculerBar()" :disabled="enCours"
                                                :title="auBar ? 'Proposé au bar (cliquer pour retirer)' : 'Masqué au bar (cliquer pour proposer)'"
                                                :class="auBar ? 'text-emerald-500 hover:text-emerald-700' : 'text-gray-300 hover:text-emerald-400'"
                                                class="btn-icon disabled:opacity-40">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 21h8M12 15v6M6 3h12l-6 9-6-9z"/>
                                            </svg>
                                        </button>
                                    @endif
                                    <a href="{{ route('dashboard.produits.edit', $produit) }}"
                                       class="btn-icon text-gray-400 hover:text-primary-600" title="Voir / Modifier">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                        </svg>
                                    </a>
                                    {{-- <a href="{{ route('dashboard.produits.edit', $produit) }}" class="btn-icon" title="Modifier">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                    </a> --}}
                                    <form id="delete-produit-{{ $produit->id }}" method="POST" action="{{ route('dashboard.produits.destroy', $produit) }}">
                                        @csrf @method('DELETE')
                                    </form>
                                    <button x-data @click="$dispatch('confirm-delete', { formId: 'delete-produit-{{ $produit->id }}', title: 'Supprimer ce produit ?', message: '{{ addslashes($produit->nom) }} sera définitivement supprimé.' })" class="btn-icon text-red-400 hover:text-red-600">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                        </svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-gray-100">
                {{ $produits->withQueryString()->links() }}
            </div>
        </div>
        @else
        <div class="card p-8 text-center">
            <div class="text-4xl mb-3">📦</div>
            @if($categories->isEmpty())
                <p class="font-semibold text-gray-900 mb-2">Commencez par créer vos catégories</p>
                <p class="text-sm text-gray-500 mb-4">Les catégories permettent d'organiser vos produits.<br>Créez-en au moins une avant d'ajouter des produits.</p>
                <button x-data @click="$dispatch('open-categories')" class="btn-primary">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                    </svg>
                    Créer des catégories
                </button>
            @else
                <p class="font-semibold text-gray-900 mb-1">Aucun produit dans le catalogue</p>
                <p class="text-sm text-gray-500 mb-4">Ajoutez vos premiers produits pour les vendre en caisse.</p>
                <button x-data @click="$dispatch('open-produit')" class="btn-primary">Ajouter un produit</button>
            @endif
        </div>
        @endif
    </div>

    {{-- Modal Produit (création / édition) --}}
    <div x-data="{
            show: false,
            isEdit: false,
            formAction: '{{ route('dashboard.produits.store') }}',
            form: { categorie_id: '', nom: '', reference: '', code_barre: '', prix_achat: '', prix_vente: '', stock: 0, seuil_alerte: 5, unite: 'pièce', description: '', description_courte: '', visible_boutique: true, featured: false, photo_url: '' },
            resetForm() {
                this.isEdit = false;
                this.formAction = '{{ route('dashboard.produits.store') }}';
                this.form = { categorie_id: '', nom: '', reference: '', code_barre: '', prix_achat: '', prix_vente: '', stock: 0, seuil_alerte: 5, unite: 'pièce', description: '', description_courte: '', visible_boutique: true, featured: false, photo_url: '' };
            },
            init() {
                window.addEventListener('open-produit', () => { this.resetForm(); this.show = true; });
                window.addEventListener('edit-produit', (e) => {
                    this.isEdit = true;
                    this.formAction = '{{ url('dashboard/produits') }}/' + e.detail.id;
                    this.form = {
                        categorie_id: e.detail.categorie_id,
                        nom: e.detail.nom,
                        reference: e.detail.reference,
                        code_barre: e.detail.code_barre || '',
                        prix_achat: e.detail.prix_achat || '',
                        prix_vente: e.detail.prix_vente,
                        stock: e.detail.stock,
                        seuil_alerte: e.detail.seuil_alerte,
                        unite: e.detail.unite,
                        description: e.detail.description,
                        description_courte: e.detail.description_courte || '',
                        visible_boutique: e.detail.visible_boutique !== false,
                        featured: e.detail.featured === true || e.detail.featured === 'true',
                        photo_url: e.detail.photo_url || ''
                    };
                    this.show = true;
                    // Charger les images de galerie
                    setTimeout(() => loadGalerie(e.detail.id), 100);
                });
            }
         }"
         x-show="show"
         x-cloak
         class="modal-backdrop"
         @keydown.escape.window="show = false">
        <div class="modal max-w-lg" x-transition @click.stop>
            <div class="modal-header">
                <h3 class="modal-title" x-text="isEdit ? 'Modifier le produit' : 'Nouveau produit'"></h3>
                <button @click="show = false" class="btn-icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <form id="produit-form" :action="formAction" method="POST" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <template x-if="isEdit">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                   

                    <div class="form-group">
                        <label class="form-label">Catégorie *</label>
                        <select name="categorie_id" required x-model="form.categorie_id" class="form-select">
                            <option value="">Choisir une catégorie...</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->nom }}</option>
                            @endforeach
                        </select>
                        @if($categories->isEmpty())
                            <p class="text-xs text-amber-600 mt-1">Aucune catégorie. Fermez et cliquez sur « Catégories » pour en créer.</p>
                        @endif
                    </div>

                    <div class="form-group">
                        <label class="form-label">Nom du produit *</label>
                        <input type="text" name="nom" required maxlength="150"
                               x-model="form.nom" class="form-input"
                               placeholder="Ex: Shampooing kératine 500ml">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="form-group">
                            <label class="form-label text-xs">Référence</label>
                            <input type="text" name="reference" maxlength="50"
                                   x-model="form.reference" class="form-input" placeholder="SKU-001">
                        </div>
                        <div class="form-group">
                            <label class="form-label text-xs">Code-barres</label>
                            <input type="text" name="code_barre" maxlength="50"
                                   x-model="form.code_barre" class="form-input" placeholder="EAN-13">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="form-group">
                            <label class="form-label text-xs">Prix d'achat (FCFA)</label>
                            <input type="number" name="prix_achat" min="0" step="1"
                                   x-model="form.prix_achat" class="form-input" placeholder="5000">
                        </div>
                        <div class="form-group">
                            <label class="form-label text-xs">Prix de vente (FCFA) *</label>
                            <input type="number" name="prix_vente" required min="0" step="1"
                                   x-model="form.prix_vente" class="form-input" placeholder="8000">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="form-group">
                            <label class="form-label text-xs" x-text="isEdit ? 'Stock actuel' : 'Stock initial *'"></label>
                            <input type="number" name="stock" min="0"
                                   x-model="form.stock" class="form-input"
                                   :required="!isEdit" :disabled="isEdit">
                            <template x-if="isEdit">
                                <p class="text-xs text-gray-400 mt-1">Modifiable via Entrée / Correction.</p>
                            </template>
                        </div>
                        <div class="form-group">
                            <label class="form-label text-xs">Seuil d'alerte *</label>
                            <input type="number" name="seuil_alerte" required min="0"
                                   x-model="form.seuil_alerte" class="form-input">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="form-group">
                            <label class="form-label text-xs">Unité</label>
                            <select name="unite" x-model="form.unite" class="form-select">
                                <option value="pièce">pièce</option>
                                <option value="flacon">flacon</option>
                                <option value="tube">tube</option>
                                <option value="kg">kg</option>
                                <option value="litre">litre</option>
                                <option value="boîte">boîte</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label text-xs">Description</label>
                            <textarea name="description" rows="2" maxlength="500"
                                      x-model="form.description" class="form-textarea text-sm"></textarea>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label text-xs">Description courte (boutique)</label>
                        <input type="text" name="description_courte" maxlength="255"
                               x-model="form.description_courte" class="form-input text-sm"
                               placeholder="Résumé affiché dans la boutique en ligne...">
                    </div>

                    <div class="flex items-center gap-6">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="hidden" name="visible_boutique" value="0">
                            <input type="checkbox" name="visible_boutique" value="1" x-model="form.visible_boutique" class="rounded">
                            <span class="text-sm font-medium text-gray-700 dark:text-slate-300">Visible en boutique</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="hidden" name="featured" value="0">
                            <input type="checkbox" name="featured" value="1" x-model="form.featured" class="rounded">
                            <span class="text-sm font-medium text-gray-700 dark:text-slate-300">★ En vedette</span>
                        </label>
                    </div>

                     {{-- Photo principale --}}
                    <div class="form-group">
                        <label class="form-label text-xs">Photo principale</label>
                        <template x-if="isEdit && form.photo_url">
                            <div class="flex items-center gap-3 mb-2">
                                <img :src="form.photo_url" alt="Photo actuelle"
                                     class="w-16 h-16 rounded-xl object-cover ring-2 ring-gray-200">
                                <div class="flex flex-col gap-1">
                                    <span class="text-xs text-gray-400">Photo actuelle</span>
                                    <label class="flex items-center gap-1.5 text-xs text-red-500 hover:text-red-700 cursor-pointer">
                                        <input type="checkbox" name="supprimer_photo" value="1" class="rounded">
                                        Supprimer la photo
                                    </label>
                                </div>
                            </div>
                        </template>
                        <input type="file" name="photo" accept="image/*" class="form-input text-sm">
                        <p class="text-xs text-gray-400 mt-1">JPG, PNG ou WebP · Max 2 Mo · Optionnelle</p>
                    </div>

                    {{-- Galerie multi-images (uniquement en édition) --}}
                    <template x-if="isEdit">
                        <div class="form-group border-t border-gray-100 dark:border-slate-700 pt-4">
                            <div class="flex items-center justify-between mb-3">
                                <label class="form-label text-xs mb-0">Galerie photos (jusqu'à 5)</label>
                                <span class="text-[10px] text-gray-400">⭐ = couverture</span>
                            </div>
                            {{-- Images existantes --}}
                            <div class="galerie-images-container" :data-produit-id="form.id">
                                <p class="text-xs text-gray-400 italic" id="galerie-loading-msg">Chargement des images...</p>
                            </div>
                            {{-- Upload nouvelles images --}}
                            <form :action="'/dashboard/produits/' + form.id + '/images'" method="POST" enctype="multipart/form-data" class="mt-3 flex items-center gap-2">
                                @csrf
                                <input type="file" name="images[]" accept="image/*" multiple class="form-input text-xs flex-1" onchange="this.form.submit()">
                                <span class="text-xs text-gray-400 whitespace-nowrap">Max 5, 2 Mo/img</span>
                            </form>
                        </div>
                    </template>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" @click="show = false" class="btn btn-outline flex-1 justify-center">Annuler</button>
                <button type="submit" form="produit-form" class="btn-primary flex-1 justify-center">Enregistrer</button>
            </div>
        </div>
    </div>

    {{-- Modal Gestion des catégories --}}
    <div x-data="{ show: false }"
         x-show="show"
         x-cloak
         class="modal-backdrop"
         @open-categories.window="show = true"
         @keydown.escape.window="show = false">
        <div class="modal" x-transition @click.stop>
            <div class="modal-header">
                <h3 class="modal-title">Catégories de produits</h3>
                <button @click="show = false" class="btn-icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body space-y-4">
                <form method="POST" action="{{ route('dashboard.categories-produits.store') }}" class="flex gap-2">
                    @csrf
                    <input type="text" name="nom" required maxlength="100" class="form-input flex-1" placeholder="Nouvelle catégorie...">
                    <button type="submit" class="btn-primary">Ajouter</button>
                </form>

                @if($categories->count() > 0)
                <div class="divide-y divide-gray-100 border border-gray-100 rounded-xl overflow-hidden">
                    @foreach($categories as $cat)
                    <div class="flex items-center justify-between px-4 py-3 hover:bg-gray-50 group" x-data="{ editing: false, nom: '{{ addslashes($cat->nom) }}' }">
                        <template x-if="!editing">
                            <div class="flex items-center justify-between w-full">
                                <span class="text-sm font-medium text-gray-900">{{ $cat->nom }}</span>
                                <span class="text-xs text-gray-400">{{ \App\Helpers\TexteHelper::pluriel($cat->produits_count ?? $cat->produits()->count(), 'produit', 'produits') }}</span>
                            </div>
                        </template>
                        <template x-if="editing">
                            <form method="POST" action="{{ route('dashboard.categories-produits.update', $cat) }}" class="flex gap-2 w-full">
                                @csrf @method('PUT')
                                <input type="text" name="nom" x-model="nom" required maxlength="100" class="form-input flex-1 text-sm">
                                <button type="submit" class="btn-primary text-xs px-3">OK</button>
                                <button type="button" @click="editing = false" class="btn-outline text-xs px-3">×</button>
                            </form>
                        </template>
                        <div class="flex items-center gap-1 ml-2 opacity-0 group-hover:opacity-100 transition-opacity" x-show="!editing">
                            <button @click="editing = true" class="btn-icon" title="Renommer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                </svg>
                            </button>
                            <form id="delete-cat-{{ $cat->id }}" method="POST" action="{{ route('dashboard.categories-produits.destroy', $cat) }}">
                                @csrf @method('DELETE')
                            </form>
                            <button @click="$dispatch('confirm-delete', { formId: 'delete-cat-{{ $cat->id }}', title: 'Supprimer cette catégorie ?', message: 'La catégorie {{ addslashes($cat->nom) }} sera supprimée.' })" class="btn-icon text-red-400 hover:text-red-600" title="Supprimer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                    @endforeach
                </div>
                @else
                <p class="text-sm text-gray-400 text-center py-4">Aucune catégorie. Créez-en une ci-dessus.</p>
                @endif
            </div>
        </div>
    </div>

    {{-- Modal Détails produit --}}
    <div x-data="{
            show: false,
            produit: {},
            init() {
                window.addEventListener('show-produit', (e) => {
                    this.produit = e.detail;
                    this.show = true;
                });
            }
         }"
         x-show="show"
         x-cloak
         class="modal-backdrop"
         @keydown.escape.window="show = false">
        <div class="modal max-w-md" x-transition @click.stop>
            <div class="modal-header">
                <h3 class="modal-title" x-text="produit.nom"></h3>
                <button @click="show = false" class="btn-icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <template x-if="produit.photo_url">
                    <img :src="produit.photo_url" :alt="produit.nom"
                         class="w-full h-40 object-cover rounded-xl mb-4 ring-1 ring-gray-200">
                </template>
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Référence</dt>
                        <dd class="font-medium text-gray-900" x-text="produit.reference"></dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Catégorie</dt>
                        <dd class="font-medium text-gray-900" x-text="produit.categorie"></dd>
                    </div>
                    <div class="border-t border-gray-100 pt-3 flex justify-between">
                        <dt class="text-gray-500">Prix d'achat</dt>
                        <dd class="font-medium text-gray-900" x-text="produit.prix_achat"></dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Prix de vente</dt>
                        <dd class="font-semibold text-primary-600" x-text="produit.prix_vente"></dd>
                    </div>
                    <div class="border-t border-gray-100 pt-3 flex justify-between">
                        <dt class="text-gray-500">Stock actuel</dt>
                        <dd class="font-medium text-gray-900" x-text="produit.stock"></dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Seuil d'alerte</dt>
                        <dd class="font-medium text-gray-900" x-text="produit.seuil_alerte"></dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Unité</dt>
                        <dd class="font-medium text-gray-900" x-text="produit.unite"></dd>
                    </div>
                    <div class="border-t border-gray-100 pt-3">
                        <dt class="text-gray-500 mb-1">Description</dt>
                        <dd class="text-gray-700" x-text="produit.description"></dd>
                    </div>
                </dl>
                <div class="pt-4">
                    <button @click="show = false" class="btn-outline w-full justify-center">Fermer</button>
                </div>
            </div>
        </div>
    {{-- Notification flottante : les bascules ne rechargent plus la page --}}
    <div x-show="toast.show" x-cloak x-transition
         class="fixed bottom-6 right-6 z-[80] max-w-sm">
        <div class="flex items-start gap-3 px-4 py-3 rounded-xl shadow-lg text-sm font-medium"
             :class="toast.type === 'error'
                ? 'bg-rose-600 text-white'
                : 'bg-emerald-600 text-white'">
            <svg class="w-4 h-4 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path x-show="toast.type !== 'error'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                <path x-show="toast.type === 'error'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
            </svg>
            <span class="flex-1" x-text="toast.message"></span>
            <button type="button" @click="toast.show = false" class="opacity-70 hover:opacity-100" aria-label="Fermer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    </div>

    </div>

    @if(request('action') === 'categories')
    <script>
        document.addEventListener('alpine:init', () => {
            setTimeout(() => window.dispatchEvent(new CustomEvent('open-categories')), 300);
        });
    </script>
    @endif

    <script>
    function loadGalerie(produitId) {
        if (!produitId) return;
        const container = document.querySelector('.galerie-images-container[data-produit-id="' + produitId + '"]');
        if (!container) return;
        container.innerHTML = '<p class="text-xs text-gray-400 italic">Chargement...</p>';

        fetch('/dashboard/produits/' + produitId + '/images-json', {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
        .then(r => r.json())
        .then(images => {
            if (!images.length) {
                container.innerHTML = '<p class="text-xs text-gray-400 italic">Aucune image dans la galerie.</p>';
                return;
            }
            container.innerHTML = images.map(img => `
                <div class="flex items-center gap-2 p-2 bg-gray-50 dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-700">
                    <img src="${img.url}" alt="" class="w-14 h-14 rounded-lg object-cover flex-shrink-0">
                    <div class="flex-1 min-w-0">
                        ${img.is_principale ? '<span class="inline-flex items-center gap-1 text-[10px] font-bold text-amber-700 bg-amber-100 px-2 py-0.5 rounded-full">⭐ Couverture</span>' : ''}
                    </div>
                    <div class="flex items-center gap-1 flex-shrink-0">
                        ${!img.is_principale ? `
                        <form method="POST" action="/dashboard/produits/${produitId}/images/${img.id}/principale">
                            <input type="hidden" name="_token" value="${document.querySelector('meta[name=csrf-token]').content}">
                            <button type="submit" title="Définir comme couverture" class="p-1.5 text-amber-500 hover:text-amber-700 hover:bg-amber-50 rounded-lg transition-colors">
                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                            </button>
                        </form>` : ''}
                        <form method="POST" action="/dashboard/produits/${produitId}/images/${img.id}" data-confirm="Supprimer cette image ?">
                            <input type="hidden" name="_token" value="${document.querySelector('meta[name=csrf-token]').content}">
                            <input type="hidden" name="_method" value="DELETE">
                            <button type="submit" title="Supprimer" class="p-1.5 text-red-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                        </form>
                    </div>
                </div>
            `).join('<div class="h-1.5"></div>');
        })
        .catch(() => {
            container.innerHTML = '<p class="text-xs text-red-400">Erreur de chargement.</p>';
        });
    }
    </script>

@push('scripts')
<script>
/**
 * Bascules « boutique » et « vedette » d'une ligne produit, sans rechargement.
 *
 * Les deux actions étaient des formulaires POST classiques : chacun rechargeait
 * toute la liste. On appelle maintenant la même route en JSON et on met à jour
 * la ligne, avec retour arrière si le serveur refuse (produit sans image).
 */
function ligneProduit(urlBoutique, urlVedette, urlBar, visible, vedette, auBar) {
    return {
        urlBoutique,
        urlVedette,
        urlBar,
        visible,
        vedette,
        auBar,
        enCours: false,
        feedback: '',
        feedbackErreur: false,
        _feedbackTimer: null,

        /** Affiche un message court à côté de la ligne, auto-effacé. */
        signaler(texte, erreur = false) {
            this.feedback = texte;
            this.feedbackErreur = erreur;
            clearTimeout(this._feedbackTimer);
            this._feedbackTimer = setTimeout(() => this.feedback = '', 2600);
        },

        /**
         * Appelle la route en JSON. Retourne les données en cas de succès,
         * null si le serveur refuse (produit sans image) ou si le réseau
         * échoue — dans les deux cas un message est affiché.
         */
        async appeler(url) {
            if (this.enCours) return null;

            this.enCours = true;

            try {
                const reponse = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                const data = await reponse.json().catch(() => ({}));

                if (! reponse.ok || data.ok === false) {
                    this.signaler(data.message || 'Action impossible.', true);

                    window.dispatchEvent(new CustomEvent('toast', {
                        detail: { type: 'error', message: data.message || 'Action impossible.' },
                    }));

                    return null;
                }

                window.dispatchEvent(new CustomEvent('toast', {
                    detail: { type: 'success', message: data.message },
                }));

                return data;
            } catch (e) {
                window.dispatchEvent(new CustomEvent('toast', {
                    detail: { type: 'error', message: 'Connexion perdue, réessayez.' },
                }));
                return null;
            } finally {
                this.enCours = false;
            }
        },

        async basculerBoutique() {
            const data = await this.appeler(this.urlBoutique);

            if (data) {
                this.visible = data.visible_boutique;
                this.signaler(data.visible_boutique ? 'Visible en boutique' : 'Masqué de la boutique');
            }
        },

        async basculerVedette() {
            const data = await this.appeler(this.urlVedette);

            if (data) {
                this.vedette = data.featured;
                this.signaler(data.featured ? 'Mis en vedette' : 'Retiré des vedettes');
            }
        },

        /** Module restaurant absent : aucun bouton n'est rendu et urlBar vaut null. */
        async basculerBar() {
            if (! this.urlBar) return;

            const data = await this.appeler(this.urlBar);

            if (data) {
                this.auBar = data.visible_restaurant;
                this.signaler(data.visible_restaurant ? 'Proposé au bar' : 'Retiré du bar');
            }
        },
    };
}
</script>
@endpush
</x-dashboard-layout>

