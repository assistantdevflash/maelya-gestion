@php
    $formulaireErreur = old('_formulaire');
    $modaleInitiale = $formulaireErreur === 'plat' ? 'plat' : ($formulaireErreur ? 'section' : null);
    $ongletInitial = $formulaireErreur === 'rattacher' ? 'rattacher' : 'creer';
@endphp

<x-dashboard-layout>
    <div class="max-w-5xl mx-auto space-y-5"
         x-data="{ modale: @js($modaleInitiale), onglet: @js($ongletInitial) }">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Menu</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Sections de la carte, plats et prix.</p>
            </div>
            {{-- Une seule action dans l'en-tête : les formulaires restent fermés tant qu'on n'en a pas besoin. --}}
            @if($sections->isNotEmpty())
                <div class="flex items-center gap-2 flex-nowrap">
                    <button type="button"
                            @click="modale = 'plat'; $nextTick(() => $refs.platNom?.focus())"
                            title="Nouveau plat" aria-label="Nouveau plat"
                            class="btn-primary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                        <span>Nouveau plat</span>
                    </button>
                </div>
            @endif
        </div>

        @if($errors->any())
            <div class="alert-error">
                <ul class="list-disc list-inside text-sm space-y-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if(! ($boutiquePrete ?? false))
            <div class="rounded-xl border border-amber-200 dark:border-amber-700/50 bg-amber-50/60 dark:bg-amber-900/20 px-3 py-2">
                <p class="text-xs text-amber-700 dark:text-amber-300">
                    La <strong>boutique en ligne</strong> n'est pas active : les plats marqués
                    « En ligne » ne sont visibles par personne. Activez la boutique pour vendre
                    la carte en ligne.
                </p>
            </div>
        @elseif(($platsEnLigne ?? 0) === 0)
            <div class="rounded-xl border border-gray-200 dark:border-slate-600 bg-gray-50 dark:bg-slate-800/60 px-3 py-2">
                <p class="text-xs text-gray-600 dark:text-slate-300">
                    Boutique en ligne prête : cliquez <strong>« En ligne »</strong> sur un plat
                    pour le proposer à la commande en ligne.
                </p>
            </div>
        @endif

        {{-- Sections de la carte --}}
        <div class="card p-5 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Sections de la carte</h2>
                    <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">Entrées, plats, grillades, boissons, desserts…</p>
                </div>
                <button type="button"
                        @click="modale = 'section'; onglet = 'creer'; $nextTick(() => $refs.sectionNom?.focus())"
                        class="btn-secondary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap"
                        title="Ajouter une section" aria-label="Ajouter une section">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                    <span>Ajouter une section</span>
                </button>
            </div>

            @unless($carteCadree)
                <div class="rounded-xl border border-amber-200 dark:border-amber-700/50 bg-amber-50/60 dark:bg-amber-900/20 px-3 py-2">
                    <p class="text-xs text-amber-700 dark:text-amber-300">
                        La carte n'est pas encore cadrée : la commande propose <strong>tout</strong> le catalogue de
                        l'établissement. Rattachez les sections ci-dessous pour ne garder que celles du restaurant.
                    </p>
                </div>
            @endunless

            @if($sections->isEmpty())
                <div class="rounded-xl border border-dashed border-gray-200 dark:border-slate-600 px-4 py-6 text-center space-y-3">
                    <p class="text-sm text-gray-500 dark:text-slate-400">Aucune section sur la carte pour l’instant.</p>
                    <p class="text-xs text-gray-400 dark:text-slate-500">
                        Commencez par les sections standard (Entrées, Plats, Grillades, Boissons, Desserts) ou ajoutez la vôtre.
                    </p>
                    <form method="POST" action="{{ route('dashboard.restaurant.menu.sections.defaut') }}">
                        @csrf
                        <button type="submit" title="Créer les sections standard" aria-label="Créer les sections standard"
                                class="btn-secondary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap">
                            <span>Créer les sections standard</span>
                        </button>
                    </form>
                </div>
            @else
                <div class="flex flex-wrap gap-2">
                    @foreach($sections as $section)
                        <div class="inline-flex flex-wrap items-center gap-1.5 rounded-xl border border-gray-200 dark:border-slate-600 bg-gray-50 dark:bg-slate-800 pl-3 pr-1.5 py-1.5 text-xs">
                            <span class="font-medium text-gray-700 dark:text-slate-200">{{ $section->nom }}</span>
                            <span class="text-gray-400 dark:text-slate-500">{{ $section->prestations->count() }}</span>

                            @if($section->module_metier === \App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController::MODULE)
                                <form method="POST" action="{{ route('dashboard.restaurant.menu.sections.detacher', $section) }}"
                                      data-confirm="Retirer « {{ $section->nom }} » de la carte ? Les plats et la catégorie sont conservés.">
                                    @csrf
                                    <button type="submit"
                                            class="btn btn-ghost btn-sm !px-2 !py-1 min-h-[2rem] text-amber-700 hover:bg-amber-100 dark:text-amber-300 dark:hover:bg-amber-900/30 whitespace-nowrap"
                                            title="Retirer de la carte" aria-label="Retirer « {{ $section->nom }} » de la carte">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12H9m12 0a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                        </svg>
                                        Retirer de la carte
                                    </button>
                                </form>
                            @endif

                            <form method="POST" action="{{ route('dashboard.restaurant.menu.sections.destroy', $section) }}"
                                  data-confirm="Supprimer la section « {{ $section->nom }} » ?">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                        class="btn btn-ghost btn-sm !px-2 !py-1 min-h-[2rem] text-red-600 hover:bg-red-50 hover:text-red-700 dark:text-red-400 dark:hover:bg-red-900/30 whitespace-nowrap"
                                        title="Supprimer la section" aria-label="Supprimer la section « {{ $section->nom }} »">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                    </svg>
                                    Supprimer
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Liste groupée --}}
        @forelse($sections as $section)
            @if($section->prestations->isNotEmpty())
                <div class="card overflow-hidden">
                    <div class="px-5 py-3 bg-gray-50 dark:bg-slate-800/60 border-b border-gray-100 dark:border-slate-700 flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-gray-900 dark:text-white">{{ $section->nom }}</h2>
                        <span class="text-[11px] text-gray-400 dark:text-slate-500">{{ $section->prestations->count() }} plat(s)</span>
                    </div>

                    <div class="divide-y divide-gray-100 dark:divide-slate-700">
                        @foreach($section->prestations as $plat)
                            <div class="px-5 py-3 space-y-2">
                                {{-- Mobile : photo + nom sur toute la largeur, puis prix et
                                     actions sur une seconde ligne (sinon le nom est écrasé
                                     et le prix se chevauche avec lui). Desktop : une ligne. --}}
                                <div class="flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-3"
                                     x-data="platLigneMenu"
                                     data-url-jour="{{ route('dashboard.restaurant.menu.plats.menu-du-jour', $plat) }}"
                                     data-jour="{{ $plat->menu_du_jour ? '1' : '0' }}"
                                     data-url-actif="{{ route('dashboard.restaurant.menu.plats.toggle', $plat) }}"
                                     data-actif="{{ $plat->actif ? '1' : '0' }}">
                                    <div class="flex items-center gap-3 min-w-0 flex-1">
                                        @if($plat->photo)
                                            <img src="{{ \App\Services\ImageVariants::url($plat->photo, 'thumb') }}" alt=""
                                                 width="44" height="44" loading="lazy" decoding="async"
                                                 class="w-11 h-11 rounded-lg object-cover shrink-0 border border-gray-100 dark:border-slate-700">
                                        @endif
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                                <p class="text-sm font-medium"
                                                   :class="actif ? 'text-gray-900 dark:text-white' : 'text-gray-400 dark:text-slate-500 line-through'">
                                                    {{ $plat->nom }}
                                                </p>
                                                <span x-show="jour" x-cloak
                                                      class="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-700 bg-amber-50 dark:text-amber-300 dark:bg-amber-900/30 px-1.5 py-0.5 rounded-full">★ Menu du jour</span>
                                                <span x-show="erreur" x-text="erreur" x-cloak
                                                      class="text-[11px] font-medium text-rose-600 dark:text-rose-400"></span>
                                            </div>
                                            @if($plat->duree || $plat->description)
                                                <p class="text-[11px] text-gray-400 dark:text-slate-500">
                                                    @if($plat->duree) {{ $plat->duree }} min @endif
                                                    @if($plat->duree && $plat->description) · @endif
                                                    {{ $plat->description }}
                                                </p>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="flex items-center justify-between sm:justify-end gap-2 sm:gap-3 shrink-0">
                                        <div class="text-left sm:text-right">
                                            <span class="block text-sm font-semibold text-gray-900 dark:text-white whitespace-nowrap">{{ number_format($plat->prix, 0, ',', ' ') }} F</span>
                                            @if($plat->visible_boutique)
                                                <span class="block text-[10px] font-semibold text-emerald-600 dark:text-emerald-400 whitespace-nowrap">En ligne · {{ number_format($plat->prixBoutique(), 0, ',', ' ') }} F</span>
                                            @endif
                                        </div>
                                        <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                                            <form method="POST" action="{{ route('dashboard.restaurant.menu.plats.en-ligne', $plat) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit"
                                                        class="btn btn-ghost btn-sm !px-2 !py-1 min-h-[2rem] whitespace-nowrap {{ $plat->visible_boutique ? 'text-emerald-700 bg-emerald-50 dark:text-emerald-300 dark:bg-emerald-900/30' : 'text-gray-500 dark:text-slate-300' }}"
                                                        title="{{ $plat->visible_boutique ? 'Retirer de la boutique en ligne' : 'Proposer sur la boutique en ligne' }}"
                                                        aria-label="{{ $plat->visible_boutique ? 'Retirer « ' . $plat->nom . ' » de la boutique en ligne' : 'Proposer « ' . $plat->nom . ' » sur la boutique en ligne' }}">
                                                    En ligne
                                                </button>
                                            </form>
                                            <button type="button"
                                                    @click="basculerJour()"
                                                    :disabled="enCours"
                                                    class="px-1 transition-colors disabled:opacity-40"
                                                    :class="jour ? 'text-amber-500 hover:text-amber-600' : 'text-gray-400 hover:text-amber-500'"
                                                    :title="jour ? 'Retirer du menu du jour' : 'Mettre au menu du jour'"
                                                    :aria-label="jour
                                                        ? {{ \Illuminate\Support\Js::from('Retirer « ' . $plat->nom . ' » du menu du jour') }}
                                                        : {{ \Illuminate\Support\Js::from('Mettre « ' . $plat->nom . ' » au menu du jour') }}"
                                                    :aria-pressed="jour ? 'true' : 'false'">
                                                <svg class="w-4 h-4" viewBox="0 0 24 24" :fill="jour ? 'currentColor' : 'none'" stroke="currentColor" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3l2.9 5.9 6.5.9-4.7 4.6 1.1 6.5L12 17.8 6.2 20.9l1.1-6.5L2.6 9.8l6.5-.9L12 3z"/>
                                                </svg>
                                            </button>
                                            <button type="button" class="text-gray-400 hover:text-primary-600 px-1" title="Modifier"
                                                    onclick="document.getElementById('plat-edit-{{ $plat->id }}').classList.toggle('hidden')">✏️</button>
                                            <button type="button"
                                                    @click="basculerActif()"
                                                    :disabled="enCours"
                                                    class="text-gray-400 hover:text-amber-600 px-1 transition-colors disabled:opacity-40"
                                                    :title="actif ? 'Désactiver' : 'Activer'"
                                                    :aria-label="actif
                                                        ? {{ \Illuminate\Support\Js::from('Désactiver « ' . $plat->nom . ' »') }}
                                                        : {{ \Illuminate\Support\Js::from('Activer « ' . $plat->nom . ' »') }}"
                                                    :aria-pressed="actif ? 'true' : 'false'"
                                                    x-text="actif ? '⏸' : '▶'"></button>
                                            <form method="POST" action="{{ route('dashboard.restaurant.menu.plats.destroy', $plat) }}"
                                                  data-confirm="Supprimer « {{ $plat->nom }} » du menu ?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-gray-400 hover:text-red-600 px-1" title="Supprimer">🗑</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>

                                <form id="plat-edit-{{ $plat->id }}" method="POST" enctype="multipart/form-data"
                                      action="{{ route('dashboard.restaurant.menu.plats.update', $plat) }}"
                                      class="hidden grid grid-cols-1 sm:grid-cols-12 gap-2 items-end pt-2 border-t border-gray-100 dark:border-slate-700">
                                    @csrf
                                    @method('PUT')
                                    <div class="sm:col-span-4">
                                        <input type="text" name="nom" value="{{ $plat->nom }}" required maxlength="150"
                                               aria-label="Désignation"
                                               class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    </div>
                                    <div class="sm:col-span-2">
                                        <select name="categorie_id" aria-label="Section"
                                                class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                            @foreach($sections as $choix)
                                                <option value="{{ $choix->id }}" @selected($choix->id === $plat->categorie_id)>{{ $choix->nom }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <input type="number" name="prix" value="{{ $plat->prix }}" min="0" required
                                               aria-label="Prix sur place" title="Prix sur place"
                                               class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    </div>
                                    <div class="sm:col-span-2">
                                        <input type="number" name="prix_boutique" value="{{ $plat->prix_boutique }}" min="0"
                                               placeholder="Prix en ligne" aria-label="Prix en ligne"
                                               title="Prix en ligne (vide : prix sur place)"
                                               class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    </div>
                                    <div class="sm:col-span-2">
                                        <button type="submit" class="btn-primary w-full text-xs py-1.5">Enregistrer</button>
                                    </div>
                                    <div class="sm:col-span-7">
                                        <label class="form-label text-xs" for="plat-description-{{ $plat->id }}">Description (carte en ligne)</label>
                                        <textarea id="plat-description-{{ $plat->id }}" name="description" rows="2" maxlength="500"
                                                  placeholder="Ingrédients, accompagnement, allergènes…"
                                                  class="form-textarea text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">{{ $plat->description }}</textarea>
                                    </div>
                                    <div class="sm:col-span-5 space-y-1">
                                        <label class="form-label text-xs" for="plat-photo-{{ $plat->id }}">Photo du plat</label>
                                        <input id="plat-photo-{{ $plat->id }}" type="file" name="photo" accept="image/*"
                                               class="form-input text-xs file:mr-2 file:py-1 file:px-2 file:rounded-lg file:border-0 file:text-xs file:bg-gray-100 dark:file:bg-slate-700 dark:file:text-slate-200 dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                        <input type="text" name="photo_url" maxlength="2048" placeholder="ou adresse https://…"
                                               aria-label="Adresse de la photo" title="Adresse de la photo (https://…)"
                                               class="form-input text-xs dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                        @if($plat->photo)
                                            <label class="inline-flex items-center gap-1.5 text-[11px] text-gray-500 dark:text-slate-400 cursor-pointer">
                                                <input type="checkbox" name="supprimer_photo" value="1"
                                                       class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:bg-slate-700 dark:border-slate-600">
                                                <span>Retirer la photo actuelle</span>
                                            </label>
                                        @endif
                                    </div>
                                    <div class="sm:col-span-12 flex flex-wrap items-center gap-x-5 gap-y-1">
                                        <label class="inline-flex items-center gap-2 text-xs text-gray-600 dark:text-slate-300 cursor-pointer">
                                            <input type="checkbox" name="visible_boutique" value="1" @checked($plat->visible_boutique)
                                                   class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:bg-slate-700 dark:border-slate-600">
                                            <span>Proposer sur la boutique en ligne (prix en ligne si renseigné, sinon prix sur place)</span>
                                        </label>
                                        <label class="inline-flex items-center gap-2 text-xs text-gray-600 dark:text-slate-300 cursor-pointer">
                                            <input type="hidden" name="menu_du_jour" value="0">
                                            <input type="checkbox" name="menu_du_jour" value="1" @checked($plat->menu_du_jour)
                                                   class="rounded border-gray-300 text-amber-500 focus:ring-amber-500 dark:bg-slate-700 dark:border-slate-600">
                                            <span>Menu du jour</span>
                                        </label>
                                    </div>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        @empty
            <div class="card p-8 text-center space-y-2">
                <p class="text-sm text-gray-500 dark:text-slate-400">Le menu est vide.</p>
                <p class="text-xs text-gray-400 dark:text-slate-500">Commencez par créer les sections standard, puis ajoutez vos plats.</p>
            </div>
        @endforelse

        {{-- Fiche de menu publique : le lien et le QR code à afficher (§3.12).
             Même générateur et même présentation que le QR de la vitrine. --}}
        @if(! empty($menuUrl))
            @php
                // Version haute résolution (600 px) pour l'impression, mêmes
                // paramètres que le téléchargement du QR de la vitrine.
                $qrMenuUrl = 'https://api.qrserver.com/v1/create-qr-code/?'.http_build_query([
                    'size' => '600x600',
                    'data' => $menuUrl,
                    'bgcolor' => 'ffffff',
                    'color' => '1a1a1a',
                    'margin' => 20,
                ]);
                $qrMenuNom = 'qr-menu-'.\Illuminate\Support\Str::slug($institut?->nom ?? 'menu').'.png';
            @endphp
            <div class="card p-5" data-fiche-menu>
                <div class="flex flex-col sm:flex-row sm:items-center gap-4">
                    <div class="min-w-0 flex-1 space-y-2">
                        <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Fiche de menu</h2>
                        <p class="text-xs text-gray-500 dark:text-slate-400">
                            Le lien et le QR code à faire scanner : vos clients ouvrent la carte
                            sur leur téléphone, sans compte ni application.
                        </p>
                        <a href="{{ $menuUrl }}" target="_blank" rel="noopener"
                           class="flex items-center gap-2 text-xs font-medium text-primary-600 hover:underline break-all">
                            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                            {{ $menuUrl }}
                        </a>
                        <div class="flex flex-wrap items-center gap-2 pt-1" x-data="{ copie: false }">
                            <a href="{{ $menuUrl }}" target="_blank" rel="noopener"
                               class="btn-secondary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap">
                                Ouvrir la fiche
                            </a>
                            <button type="button"
                                    @click="navigator.clipboard.writeText(@js($menuUrl)); copie = true; setTimeout(() => copie = false, 2000)"
                                    class="btn-secondary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap">
                                <span x-show="!copie">Copier le lien</span>
                                <span x-show="copie" x-cloak>Lien copié</span>
                            </button>
                            <a href="{{ $qrMenuUrl }}"
                               download="{{ $qrMenuNom }}"
                               target="_blank" rel="noopener"
                               @click.prevent="maelyaTelechargerQr(@js($qrMenuUrl), @js($qrMenuNom))"
                               class="btn text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap text-white shadow-md hover:shadow-lg hover:opacity-90"
                               style="background: linear-gradient(135deg, #9333ea, #ec4899);">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                Télécharger
                            </a>
                        </div>
                    </div>
                    <div class="text-center flex-shrink-0 self-start sm:self-center">
                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=160x160&margin=0&data={{ urlencode($menuUrl) }}"
                             alt="QR code de la fiche de menu de {{ $institut?->nom }}"
                             width="120" height="120"
                             style="background:#ffffff;"
                             class="mx-auto rounded-lg border border-gray-200 dark:border-slate-700 p-1.5">
                        <p class="text-[10px] text-gray-400 mt-1">Scannez pour ouvrir la carte</p>
                    </div>
                </div>
            </div>
        @endif

        {{-- Modale : section de la carte (créer ou rattacher une section existante) --}}
        <div x-show="modale === 'section'" x-cloak
             class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto p-4 sm:items-center"
             style="background: rgba(0,0,0,0.5);" @keydown.escape.window="modale = null">
            <div class="w-full max-w-lg rounded-2xl bg-white shadow-xl dark:bg-slate-800"
                 role="dialog" aria-modal="true" aria-labelledby="titre-modale-section"
                 @click.outside="modale = null">
                <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3 dark:border-slate-700">
                    <h2 id="titre-modale-section" class="text-sm font-semibold uppercase tracking-wider text-gray-900 dark:text-white">Section de la carte</h2>
                    <button type="button" @click="modale = null" class="text-gray-400 hover:text-gray-600 dark:hover:text-slate-300" title="Fermer" aria-label="Fermer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="p-4 space-y-4">
                    @if($sectionsDisponibles->isNotEmpty())
                        <div class="inline-flex flex-wrap rounded-xl bg-gray-100 p-1 text-xs dark:bg-slate-700" role="tablist">
                            <button type="button" @click="onglet = 'creer'" role="tab" :aria-selected="onglet === 'creer'"
                                    :class="onglet === 'creer' ? 'bg-white text-gray-900 shadow dark:bg-slate-800 dark:text-white' : 'text-gray-500 dark:text-slate-300'"
                                    class="rounded-lg px-3 py-1.5 font-semibold transition">Nouvelle section</button>
                            <button type="button" @click="onglet = 'rattacher'" role="tab" :aria-selected="onglet === 'rattacher'"
                                    :class="onglet === 'rattacher' ? 'bg-white text-gray-900 shadow dark:bg-slate-800 dark:text-white' : 'text-gray-500 dark:text-slate-300'"
                                    class="rounded-lg px-3 py-1.5 font-semibold transition">Rattacher une section existante</button>
                        </div>
                    @endif

                    <form x-show="onglet === 'creer'" method="POST" action="{{ route('dashboard.restaurant.menu.sections.store') }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="_formulaire" value="section">
                        <div>
                            <label class="form-label" for="section-nom">Nom de la section *</label>
                            <input id="section-nom" x-ref="sectionNom" type="text" name="nom" required maxlength="50"
                                   value="{{ old('_formulaire') === 'section' ? old('nom') : '' }}"
                                   placeholder="Ex : Grillades, Cocktails…"
                                   class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        </div>
                        <div class="flex items-center justify-end gap-2 pt-1">
                            <button type="button" @click="modale = null" class="btn-secondary text-sm">Annuler</button>
                            <button type="submit" class="btn-primary text-sm">Créer la section</button>
                        </div>
                    </form>

                    @if($sectionsDisponibles->isNotEmpty())
                        <form x-show="onglet === 'rattacher'" x-cloak method="POST" action="{{ route('dashboard.restaurant.menu.sections.rattacher') }}" class="space-y-3">
                            @csrf
                            <input type="hidden" name="_formulaire" value="rattacher">
                            <div>
                                <label class="form-label" for="section-rattacher">Section du catalogue</label>
                                <select id="section-rattacher" name="categorie_id" required
                                        class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    <option value="">— Choisir dans le catalogue —</option>
                                    @foreach($sectionsDisponibles as $disponible)
                                        <option value="{{ $disponible->id }}"
                                                @selected(old('_formulaire') === 'rattacher' && old('categorie_id') === $disponible->id)>
                                            {{ $disponible->nom }}{{ $disponible->module_metier ? ' (' . $disponible->module_metier . ')' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                                <p class="mt-1 text-[11px] text-gray-500 dark:text-slate-400">
                                    Une section déjà créée côté Prestations rejoint la carte sans être recréée.
                                </p>
                            </div>
                            <div class="flex items-center justify-end gap-2 pt-1">
                                <button type="button" @click="modale = null" class="btn-secondary text-sm">Annuler</button>
                                <button type="submit" class="btn-primary text-sm">Rattacher à la carte</button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        {{-- Modale : nouveau plat --}}
        @if($sections->isNotEmpty())
            <div x-show="modale === 'plat'" x-cloak
                 class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto p-4 sm:items-center"
                 style="background: rgba(0,0,0,0.5);" @keydown.escape.window="modale = null">
                <div class="w-full max-w-lg sm:max-w-xl rounded-2xl bg-white shadow-xl dark:bg-slate-800"
                     role="dialog" aria-modal="true" aria-labelledby="titre-modale-plat"
                     @click.outside="modale = null">
                    <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3 dark:border-slate-700">
                        <h2 id="titre-modale-plat" class="text-sm font-semibold uppercase tracking-wider text-gray-900 dark:text-white">Nouveau plat</h2>
                        <button type="button" @click="modale = null" class="text-gray-400 hover:text-gray-600 dark:hover:text-slate-300" title="Fermer" aria-label="Fermer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form method="POST" action="{{ route('dashboard.restaurant.menu.plats.store') }}" enctype="multipart/form-data"
                          class="grid gap-3 p-4 sm:grid-cols-2">
                        @csrf
                        <input type="hidden" name="_formulaire" value="plat">
                        <div class="sm:col-span-2">
                            <label class="form-label" for="plat-nom">Désignation *</label>
                            <input id="plat-nom" x-ref="platNom" type="text" name="nom" required maxlength="150"
                                   value="{{ old('_formulaire') === 'plat' ? old('nom') : '' }}"
                                   placeholder="Poulet braisé, Attiéké poisson…"
                                   class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        </div>
                        <div class="sm:col-span-2 grid gap-3 sm:grid-cols-3 items-end">
                            <div>
                                <label class="form-label whitespace-nowrap" for="plat-section">Section *</label>
                                <select id="plat-section" name="categorie_id" required
                                        class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    @foreach($sections as $section)
                                        <option value="{{ $section->id }}"
                                                @selected(old('_formulaire') === 'plat' && old('categorie_id') === $section->id)>
                                            {{ $section->nom }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="form-label whitespace-nowrap" for="plat-prix">Prix (FCFA) *</label>
                                <input id="plat-prix" type="number" name="prix" required min="0"
                                       value="{{ old('_formulaire') === 'plat' ? old('prix', 0) : 0 }}"
                                       class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div>
                                <label class="form-label whitespace-nowrap" for="plat-duree">Préparation (min)</label>
                                <input id="plat-duree" type="number" name="duree" min="0" max="480"
                                       value="{{ old('_formulaire') === 'plat' ? old('duree') : '' }}"
                                       class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="form-label" for="plat-description">Description</label>
                            <textarea id="plat-description" name="description" rows="2" maxlength="500"
                                      placeholder="Ingrédients, accompagnement, allergènes…"
                                      class="form-textarea dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">{{ old('_formulaire') === 'plat' ? old('description') : '' }}</textarea>
                        </div>
                        <div class="sm:col-span-2 grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="form-label" for="plat-photo">Photo du plat</label>
                                <input id="plat-photo" type="file" name="photo" accept="image/*"
                                       class="form-input text-xs file:mr-2 file:py-1 file:px-2 file:rounded-lg file:border-0 file:text-xs file:bg-gray-100 dark:file:bg-slate-700 dark:file:text-slate-200 dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div>
                                <label class="form-label" for="plat-photo-url">ou adresse d'image (https://…)</label>
                                <input id="plat-photo-url" type="text" name="photo_url" maxlength="2048"
                                       placeholder="https://exemple.com/plat.jpg"
                                       value="{{ old('_formulaire') === 'plat' ? old('photo_url') : '' }}"
                                       class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                        </div>
                        <div class="sm:col-span-2 grid gap-3 sm:grid-cols-3 sm:items-end">
                            <div>
                                <label class="form-label whitespace-nowrap" for="plat-prix-boutique">Prix en ligne (FCFA)</label>
                                <input id="plat-prix-boutique" type="number" name="prix_boutique" min="0"
                                       placeholder="Prix de la carte"
                                       value="{{ old('_formulaire') === 'plat' ? old('prix_boutique') : '' }}"
                                       class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <label class="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-slate-200 min-h-[2.5rem] cursor-pointer">
                                <input type="checkbox" name="visible_boutique" value="1" @checked(old('_formulaire') === 'plat' && old('visible_boutique'))
                                       class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:bg-slate-700 dark:border-slate-600">
                                <span>Proposer en ligne</span>
                            </label>
                            <label class="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-slate-200 min-h-[2.5rem] cursor-pointer">
                                <input type="checkbox" name="menu_du_jour" value="1" @checked(old('_formulaire') === 'plat' && old('menu_du_jour'))
                                       class="rounded border-gray-300 text-amber-500 focus:ring-amber-500 dark:bg-slate-700 dark:border-slate-600">
                                <span>Menu du jour</span>
                            </label>
                        </div>
                        <div class="sm:col-span-2 flex items-center justify-end gap-2 pt-1">
                            <button type="button" @click="modale = null" class="btn-secondary text-sm">Annuler</button>
                            <button type="submit" class="btn-primary text-sm">Ajouter au menu</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>

    @push('scripts')
        <script>
        /*
         * Ligne d'un plat : bascules « menu du jour » (§3.13) et
         * « activer / désactiver ».
         *
         * Ces bascules passaient par des formulaires qui rechargeaient tout
         * l'écran à chaque clic : on appelle maintenant les mêmes routes en
         * JSON (PATCH) et on met la ligne à jour (badge, étoile, état actif,
         * libellés), sans rechargement.
         */
        document.addEventListener('alpine:init', () => {
            Alpine.data('platLigneMenu', () => ({
                urlJour: '',
                urlActif: '',
                jour: false,
                actif: true,
                enCours: false,
                erreur: '',
                _erreurTimer: null,

                init() {
                    this.urlJour = this.$el.dataset.urlJour || '';
                    this.urlActif = this.$el.dataset.urlActif || '';
                    this.jour = this.$el.dataset.jour === '1';
                    this.actif = this.$el.dataset.actif === '1';
                },

                async basculerJour() {
                    await this.basculer(this.urlJour, 'jour', 'menu_du_jour');
                },

                async basculerActif() {
                    await this.basculer(this.urlActif, 'actif', 'actif');
                },

                /** Appelle la route en JSON et affecte `data.<cle>` à l'état `propriete`. */
                async basculer(url, propriete, cle) {
                    if (this.enCours || ! url) return;

                    this.enCours = true;
                    this.erreur = '';

                    try {
                        const reponse = await fetch(url, {
                            method: 'PATCH',
                            headers: {
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                        });

                        const data = await reponse.json().catch(() => ({}));

                        if (! reponse.ok || data.ok === false) {
                            throw new Error(data.message || 'Action impossible.');
                        }

                        this[propriete] = !! data[cle];
                    } catch (e) {
                        this.signalerErreur(e.message || 'Connexion perdue, réessayez.');
                    } finally {
                        this.enCours = false;
                    }
                },

                signalerErreur(texte) {
                    this.erreur = texte;
                    clearTimeout(this._erreurTimer);
                    this._erreurTimer = setTimeout(() => this.erreur = '', 4000);
                },
            }));
        });
        </script>

        @include('partials.telecharger-qr')
    @endpush
</x-dashboard-layout>
