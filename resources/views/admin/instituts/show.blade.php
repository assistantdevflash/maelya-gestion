@extends('layouts.admin')
@section('page-title', $institut->nom)

@section('content')
<div class="space-y-6">

    <div class="flex items-center gap-3">
        <a href="{{ route('admin.instituts.index') }}" class="text-gray-400 hover:text-gray-700 text-sm">← Instituts</a>
    </div>

    <div class="grid lg:grid-cols-3 gap-6">

        {{-- Fiche institut --}}
        <div class="lg:col-span-2 space-y-5 min-w-0">
            <div class="card p-6 space-y-4">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex items-center gap-4 min-w-0">
                        @if($institut->aUnLogo())
                            <img src="{{ $institut->logo_url }}" alt="Logo de {{ $institut->nom }}"
                                 class="w-16 h-16 rounded-xl object-cover flex-shrink-0 border border-gray-100 dark:border-slate-700">
                        @else
                            <span class="w-16 h-16 rounded-xl flex items-center justify-center text-gray-400 text-sm font-bold flex-shrink-0 border border-dashed border-gray-200 dark:border-slate-700"
                                  title="Cet établissement n'a pas encore de logo">
                                {{ mb_strtoupper(mb_substr($institut->nom, 0, 2)) }}
                            </span>
                        @endif
                        <div class="min-w-0">
                            <h1 class="page-title mb-0.5">{{ $institut->nom }}</h1>
                            <p class="text-sm text-gray-500">{{ \App\Models\EtablissementType::libellePour($institut->type) }} — {{ $institut->ville ?? '' }}</p>
                        </div>
                    </div>
                    <span class="badge {{ $institut->actif ? 'badge-success' : 'bg-red-100 text-red-700' }} flex-shrink-0">
                        {{ $institut->actif ? 'Actif' : 'Suspendu' }}
                    </span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                    <div class="min-w-0"><span class="text-gray-400">Email</span><p class="font-medium break-all">{{ $institut->email ?? '—' }}</p></div>
                    <div class="min-w-0"><span class="text-gray-400">Téléphone</span><p class="font-medium">{{ $institut->telephone ?? '—' }}</p></div>
                    <div class="min-w-0"><span class="text-gray-400">Pays</span><p class="font-medium break-words">{{ $institut->pays ?? '—' }}</p></div>
                    <div class="min-w-0"><span class="text-gray-400">Ville</span><p class="font-medium break-words">{{ $institut->ville ?? '—' }}</p></div>
                    <div class="min-w-0 sm:col-span-2"><span class="text-gray-400">Adresse</span><p class="font-medium break-words">{{ $institut->adresse ?: '—' }}</p></div>
                    <div class="min-w-0"><span class="text-gray-400">Inscrit le</span><p class="font-medium">{{ $institut->created_at->format('d/m/Y') }}</p></div>
                </div>

                {{-- Renommage : seul le super admin peut corriger un nom
                     (le propriétaire passe par « Mes établissements »). --}}
                <form action="{{ route('admin.instituts.renommer', $institut) }}" method="POST"
                      class="pt-3 border-t border-gray-100 dark:border-slate-700 space-y-2">
                    @csrf @method('PATCH')
                    <label class="text-gray-400 text-xs block" for="admin-nom-institut">Nom de l'établissement</label>
                    <div class="flex flex-wrap items-center gap-2">
                        <input id="admin-nom-institut" type="text" name="nom" required maxlength="100"
                               value="{{ old('nom', $institut->nom) }}"
                               class="form-input text-sm flex-1 min-w-[200px]">
                        <button type="submit" class="btn-outline text-sm py-2 px-4 whitespace-nowrap">Renommer</button>
                    </div>
                    @error('nom')
                        <p class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </form>

                {{-- Le type d'activité n'est modifiable que par le super admin :
                     côté établissement, le champ est en lecture seule. --}}
                <form action="{{ route('admin.instituts.type', $institut) }}" method="POST"
                      class="pt-3 border-t border-gray-100 dark:border-slate-700 flex flex-wrap items-end gap-2"
                      data-confirm="Changer le type d'activité de « {{ $institut->nom }} » ? Le module métier et les écrans de l'établissement suivront le nouveau type.">
                    @csrf @method('PATCH')
                    <div class="flex-1 min-w-[200px]">
                        <label class="text-gray-400 text-xs block mb-1" for="admin-type-institut">Type d'établissement</label>
                        <select id="admin-type-institut" name="type" required class="form-input text-sm">
                            @foreach($etablissementTypes as $type)
                                <option value="{{ $type->code }}" @selected($institut->type === $type->code)>{{ $type->libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn-primary text-sm py-2 px-4 whitespace-nowrap">Changer le type</button>
                </form>

                <form action="{{ route('admin.instituts.toggle', $institut) }}" method="POST" class="pt-2 border-t border-gray-100">
                    @csrf @method('PATCH')
                    <button class="{{ $institut->actif ? 'bg-red-100 text-red-700 hover:bg-red-200' : 'badge-success hover:opacity-80' }} px-4 py-2 rounded-lg text-sm font-medium transition">
                        {{ $institut->actif ? "Suspendre l'accès" : "Réactiver l'accès" }}
                    </button>
                </form>
            </div>

            {{-- Utilisateurs --}}
            <div class="card overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-700 font-medium text-sm text-gray-700 dark:text-gray-200">Utilisateurs ({{ $institut->users->count() }})</div>
                
                {{-- Version mobile : cartes empilées --}}
                <div class="sm:hidden divide-y divide-gray-100 dark:divide-gray-700">
                    @foreach($institut->users as $u)
                    <div class="p-4 space-y-2">
                        <div class="flex items-center justify-between">
                            <p class="font-medium text-gray-900 dark:text-white">{{ $u->prenom }} {{ $u->nom_famille }}</p>
                            <span class="badge bg-indigo-100 text-indigo-700 dark:bg-indigo-900/60 dark:text-indigo-300 text-xs capitalize">{{ $u->role }}</span>
                        </div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $u->email }}</p>
                        <p class="text-xs text-gray-400 dark:text-gray-500">Inscrit le {{ $u->created_at->format('d/m/Y') }}</p>
                    </div>
                    @endforeach
                </div>
                
                {{-- Version tablette/desktop : tableau --}}
                <div class="hidden sm:block overflow-x-auto">
                    <table class="table-auto w-full">
                        <thead class="bg-gray-50 dark:bg-slate-800">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Nom</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Rôle</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Email</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider hidden md:table-cell">Inscrit</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-slate-900 divide-y divide-gray-100 dark:divide-gray-700">
                            @foreach($institut->users as $u)
                            <tr class="hover:bg-gray-50 dark:hover:bg-slate-800 transition">
                                <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $u->prenom }} {{ $u->nom_famille }}</td>
                                <td class="px-4 py-3"><span class="badge bg-indigo-100 text-indigo-700 dark:bg-indigo-900/60 dark:text-indigo-300 text-xs capitalize">{{ $u->role }}</span></td>
                                <td class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">{{ $u->email }}</td>
                                <td class="px-4 py-3 text-sm text-gray-400 dark:text-gray-500 hidden md:table-cell">{{ $u->created_at->format('d/m/Y') }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- 📊 Statistiques de l'établissement --}}
            <div class="card p-5" x-data="statsFilter()">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="font-bold text-sm text-gray-700 dark:text-gray-200">Statistiques</h2>
                    <div class="flex rounded-lg bg-gray-100 dark:bg-slate-700 p-0.5 text-xs">
                        <button @click="periode = 'jour'" :class="periode === 'jour' ? 'bg-white dark:bg-slate-500 shadow-sm font-semibold text-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-400 dark:hover:text-gray-200'" class="px-3 py-1.5 rounded-md transition">Jour</button>
                        <button @click="periode = 'mois'" :class="periode === 'mois' ? 'bg-white dark:bg-slate-500 shadow-sm font-semibold text-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-400 dark:hover:text-gray-200'" class="px-3 py-1.5 rounded-md transition">Mois</button>
                        <button @click="periode = 'total'" :class="periode === 'total' ? 'bg-white dark:bg-slate-500 shadow-sm font-semibold text-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-400 dark:hover:text-gray-200'" class="px-3 py-1.5 rounded-md transition">Total</button>
                    </div>
                </div>

                {{-- Ligne 1 : 8 stats (4 par ligne sur desktop) --}}
                @php
                    $cartesStats = [
                        ['label' => 'Produits',           'total' => $totalProduits,    'mois' => null,          'jour' => null],
                        ['label' => 'Prestations',        'total' => $totalPrestations, 'mois' => null,          'jour' => null],
                        ['label' => 'Clients',            'total' => $totalClients,     'mois' => $clientsMois,  'jour' => $clientsJour],
                        ['label' => 'Commandes en ligne', 'total' => $totalCommandes,   'mois' => $commandesMois,'jour' => $commandesJour],
                        ['label' => 'Factures',           'total' => $totalFactures,    'mois' => $facturesMois, 'jour' => $facturesJour],
                        ['label' => 'Devis',              'total' => $totalDevis,       'mois' => $devisMois,    'jour' => $devisJour],
                        ['label' => 'Rendez-vous',        'total' => $totalRdv,         'mois' => $rdvMois,      'jour' => $rdvJour],
                        ['label' => 'Crédits',            'total' => $totalCredits,     'mois' => $creditsMois,  'jour' => $creditsJour],
                    ];
                @endphp
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-3">
                    @foreach($cartesStats as $carte)
                    <div class="rounded-xl p-3 border border-gray-200 dark:border-slate-700 bg-gray-50 dark:bg-slate-900/60">
                        <p class="text-xs text-gray-500 dark:text-gray-400 font-medium mb-1.5">{{ $carte['label'] }}</p>
                        <p class="text-2xl font-bold text-gray-900 dark:text-white">
                            @if($carte['mois'] === null)
                                {{ $carte['total'] }}
                            @else
                                <span x-show="periode === 'total'" x-cloak>{{ $carte['total'] }}</span>
                                <span x-show="periode === 'mois'" x-cloak>{{ $carte['mois'] }}</span>
                                <span x-show="periode === 'jour'" x-cloak>{{ $carte['jour'] }}</span>
                            @endif
                        </p>
                    </div>
                    @endforeach
                </div>

                {{-- Ligne 2 : Ventes (filtrable) --}}
                <div class="rounded-xl p-4 mb-3 border border-gray-200 dark:border-slate-700 bg-gray-50 dark:bg-slate-900/60">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-xs text-gray-500 dark:text-gray-400 font-medium mb-1">Ventes validées</p>
                            <p class="text-2xl font-bold text-gray-900 dark:text-white">
                                <span x-show="periode === 'total'" x-cloak>{{ number_format($statsVentes->ca_total, 0, ',', ' ') }} FCFA</span>
                                <span x-show="periode === 'mois'" x-cloak>{{ number_format($statsVentes->ca_mois, 0, ',', ' ') }} FCFA</span>
                                <span x-show="periode === 'jour'" x-cloak>{{ number_format($statsVentes->ca_jour, 0, ',', ' ') }} FCFA</span>
                            </p>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                <span x-show="periode === 'total'" x-cloak>{{ \App\Helpers\TexteHelper::pluriel($statsVentes->nb_total, 'vente', 'ventes') }}</span>
                                <span x-show="periode === 'mois'" x-cloak>{{ \App\Helpers\TexteHelper::pluriel($statsVentes->nb_mois, 'vente', 'ventes') }} ce mois</span>
                                <span x-show="periode === 'jour'" x-cloak>{{ \App\Helpers\TexteHelper::pluriel($statsVentes->nb_jour, 'vente', 'ventes') }} aujourd'hui</span>
                            </p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-gray-100 dark:bg-slate-700 flex items-center justify-center flex-shrink-0">
                            <svg class="w-6 h-6 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                    </div>
                </div>

                {{-- Ligne 3 : Boutique en ligne (filtrable) --}}
                <div class="rounded-xl p-4 border border-gray-200 dark:border-slate-700 bg-gray-50 dark:bg-slate-900/60">
                    <div class="flex items-center justify-between mb-3">
                        <div class="flex items-center gap-2">
                            <p class="text-xs text-gray-500 dark:text-gray-400 font-medium">Boutique en ligne</p>
                            <span class="badge text-[10px] {{ $boutiqueActive ? 'badge-success' : 'bg-gray-100 text-gray-600 dark:bg-slate-700 dark:text-gray-300' }}">
                                {{ $boutiqueActive ? 'Activée' : 'Désactivée' }}
                            </span>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-gray-100 dark:bg-slate-700 flex items-center justify-center flex-shrink-0">
                            <svg class="w-6 h-6 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
                        </div>
                    </div>
                    <p class="text-2xl font-bold text-gray-900 dark:text-white">
                        <span x-show="periode === 'total'" x-cloak>{{ number_format($statsCommandes->ca_total, 0, ',', ' ') }} FCFA</span>
                        <span x-show="periode === 'mois'" x-cloak>{{ number_format($statsCommandes->ca_mois, 0, ',', ' ') }} FCFA</span>
                        <span x-show="periode === 'jour'" x-cloak>{{ number_format($statsCommandes->ca_jour, 0, ',', ' ') }} FCFA</span>
                    </p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                        <span x-show="periode === 'total'" x-cloak>{{ \App\Helpers\TexteHelper::pluriel($statsCommandes->nb_total, 'commande', 'commandes') }}</span>
                        <span x-show="periode === 'mois'" x-cloak>{{ \App\Helpers\TexteHelper::pluriel($statsCommandes->nb_mois, 'commande', 'commandes') }} ce mois</span>
                        <span x-show="periode === 'jour'" x-cloak>{{ \App\Helpers\TexteHelper::pluriel($statsCommandes->nb_jour, 'commande', 'commandes') }} aujourd'hui</span>
                    </p>
                    @if($boutiqueActive)
                    <div class="mt-3 pt-3 border-t border-gray-200 dark:border-slate-700 flex items-center gap-2" x-data="{ copied: false }">
                        <a href="{{ route('shop.index', $institut->slug) }}" target="_blank" class="text-xs text-primary-600 dark:text-primary-400 hover:underline font-mono truncate flex-1">{{ route('shop.index', $institut->slug) }}</a>
                        <button @click="navigator.clipboard.writeText('{{ route('shop.index', $institut->slug) }}'); copied = true; setTimeout(() => copied = false, 2000)"
                                class="text-xs px-3 py-1.5 rounded-lg bg-gray-100 dark:bg-slate-700 text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-slate-600 transition flex-shrink-0 font-medium">
                            <span x-show="!copied">Copier</span>
                            <span x-show="copied" x-cloak>Copié</span>
                        </button>
                    </div>
                    @endif
                </div>
            </div>

            {{-- 🍽️ Statistiques du module métier (pressing, lavage, restaurant, salle de sport) --}}
            @if(! empty($moduleStats))
                @php
                    $fmtModule = fn ($valeur, $format) => $format === 'montant'
                        ? number_format((int) $valeur, 0, ',', ' ').' FCFA'
                        : number_format((int) $valeur, 0, ',', ' ');
                @endphp
                <div class="card p-5" x-data="statsFilter()" data-module-stats="{{ $moduleStats['module'] }}">
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="font-bold text-sm text-gray-700 dark:text-gray-200">
                            {{ $moduleStats['emoji'] }} Module {{ $moduleStats['libelle'] }}
                        </h2>
                        <div class="flex rounded-lg bg-gray-100 dark:bg-slate-700 p-0.5 text-xs">
                            <button @click="periode = 'jour'" :class="periode === 'jour' ? 'bg-white dark:bg-slate-500 shadow-sm font-semibold text-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-400 dark:hover:text-gray-200'" class="px-3 py-1.5 rounded-md transition">Jour</button>
                            <button @click="periode = 'mois'" :class="periode === 'mois' ? 'bg-white dark:bg-slate-500 shadow-sm font-semibold text-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-400 dark:hover:text-gray-200'" class="px-3 py-1.5 rounded-md transition">Mois</button>
                            <button @click="periode = 'total'" :class="periode === 'total' ? 'bg-white dark:bg-slate-500 shadow-sm font-semibold text-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-400 dark:hover:text-gray-200'" class="px-3 py-1.5 rounded-md transition">Total</button>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 {{ ! empty($moduleStats['instantanes']) ? 'mb-3' : '' }}">
                        @foreach($moduleStats['cartes'] as $carte)
                            <div class="rounded-xl p-3 border border-gray-200 dark:border-slate-700 bg-gray-50 dark:bg-slate-900/60">
                                <p class="text-xs text-gray-500 dark:text-gray-400 font-medium mb-1.5">{{ $carte['label'] }}</p>
                                <p class="text-2xl font-bold text-gray-900 dark:text-white">
                                    <span x-show="periode === 'total'" x-cloak>{{ $fmtModule($carte['total'], $carte['format']) }}</span>
                                    <span x-show="periode === 'mois'" x-cloak>{{ $fmtModule($carte['mois'], $carte['format']) }}</span>
                                    <span x-show="periode === 'jour'" x-cloak>{{ $fmtModule($carte['jour'], $carte['format']) }}</span>
                                </p>
                            </div>
                        @endforeach
                    </div>

                    @if(! empty($moduleStats['instantanes']))
                        <div class="flex flex-wrap gap-2 pt-3 border-t border-gray-200 dark:border-slate-700">
                            @foreach($moduleStats['instantanes'] as $info)
                                <span class="inline-flex items-center gap-1.5 text-xs px-2.5 py-1.5 rounded-lg bg-gray-100 dark:bg-slate-700 text-gray-500 dark:text-gray-300">
                                    {{ $info['label'] }}
                                    <strong class="text-gray-900 dark:text-white">{{ $info['valeur'] }}</strong>
                                </span>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif
        </div>

        {{-- Abonnements --}}
        <div class="space-y-5 min-w-0">
            {{-- 🕒 Activité --}}
            <div class="card p-5">
                <h2 class="font-bold text-sm text-gray-700 dark:text-gray-200 mb-3">Dernière activité</h2>

                <div class="flex items-center gap-2 mb-3">
                    <span class="badge text-xs
                        @if($niveauActivite['code'] === 'actif') badge-success
                        @elseif($niveauActivite['code'] === 'recent') bg-amber-100 text-amber-700
                        @elseif($niveauActivite['code'] === 'dormant') bg-red-100 text-red-700
                        @else bg-gray-100 text-gray-600 @endif">
                        {{ $niveauActivite['label'] }}
                    </span>
                    @if(!is_null($niveauActivite['jours']))
                    <span class="text-xs text-gray-400">
                        {{ \App\Helpers\TexteHelper::pluriel($niveauActivite['jours'], 'jour', 'jours') }} sans activité
                    </span>
                    @endif
                </div>

                @if($institut->derniere_activite_le)
                <p class="text-sm font-semibold text-gray-900 dark:text-white">
                    {{ $institut->derniere_activite_formatee }}
                </p>
                <p class="text-xs text-gray-400 mt-0.5">{{ $institut->derniere_activite_humaine }}</p>
                <p class="text-xs text-gray-500 mt-2">
                    Dernière opération&nbsp;: <strong>{{ $libelleActivite }}</strong>
                    @if($auteurActivite)
                    <br>Par&nbsp;: {{ $auteurActivite->nom_complet }}
                    @endif
                </p>
                @else
                <p class="text-sm text-gray-400 italic">
                    Aucune activité métier enregistrée depuis la mise en place du suivi.
                </p>
                @endif
            </div>

            <div class="card p-5">
                <h2 class="font-bold text-sm text-gray-700 mb-3">Abonnement actuel</h2>

                @if(!$owner)
                    <p class="text-sm text-gray-400 italic">Aucun compte propriétaire (admin) lié à cet établissement.</p>

                @elseif($abonnementActif)
                    <div class="flex items-start justify-between gap-2 mb-2">
                        <p class="font-bold text-primary-600 text-lg">{{ $abonnementActif->plan->nom }}</p>
                        <span class="badge badge-success text-xs flex-shrink-0">Actif</span>
                    </div>
                    <p class="text-xs text-gray-500">Expire le <strong>{{ $abonnementActif->expire_le?->format('d/m/Y') ?? '—' }}</strong></p>
                    <p class="text-xs text-gray-400 mt-2 flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                        </svg>
                        Propriétaire&nbsp;: <strong>{{ $owner->nom_complet }}</strong>
                    </p>

                @elseif($abonnementSursis)
                    <div class="flex items-start justify-between gap-2 mb-2">
                        <p class="font-bold text-amber-600 text-lg">{{ $abonnementSursis->plan->nom }}</p>
                        <span class="badge bg-amber-100 text-amber-700 text-xs flex-shrink-0">Sursis</span>
                    </div>
                    <p class="text-xs text-amber-700">
                        Expiré depuis {{ \App\Helpers\TexteHelper::pluriel($abonnementSursis->joursDepuisExpiration(), 'jour', 'jours') }}
                        ({{ $abonnementSursis->expire_le?->format('d/m/Y') }}).
                    </p>
                    <p class="text-xs text-gray-500 mt-1">Période de grâce de 2 jours — accès restreint en écriture.</p>
                    <p class="text-xs text-gray-400 mt-2 flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                        </svg>
                        Propriétaire&nbsp;: <strong>{{ $owner->nom_complet }}</strong>
                    </p>

                @else
                    <p class="text-sm text-gray-400">Aucun abonnement actif.</p>
                    <p class="text-xs text-gray-400 mt-2 flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                        </svg>
                        Propriétaire&nbsp;: <strong>{{ $owner->nom_complet }}</strong>
                    </p>
                @endif
            </div>

            <div class="card p-5">
                <h2 class="font-bold text-sm text-gray-700 mb-3">Attribuer un abonnement</h2>
                <form action="{{ route('admin.instituts.offrir', $institut) }}" method="POST" class="space-y-3">
                    @csrf
                    <div>
                        <label class="form-label">Plan</label>
                        <select name="plan_id" class="form-input" required>
                            @foreach($plans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->nom }} — {{ number_format($plan->prix, 0, ',', ' ') }} FCFA/mois</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Durée (jours)</label>
                        <input type="number" name="jours" class="form-input" value="30" min="1" max="1095" required>
                    </div>
                    <label class="flex items-start gap-3 cursor-pointer p-3 rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50 dark:bg-slate-900/60">
                        <input type="checkbox" name="option_boutique" value="1"
                               @checked($institut->hasBoutiqueOption())
                               class="mt-0.5 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                        <span class="text-sm text-gray-700 dark:text-gray-300">
                            <span class="font-medium">Option boutique en ligne</span>
                            <span class="block text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                Active la boutique publique de cet établissement jusqu'à la même date (@ 3 900 F/mois, offerte).
                            </span>
                        </span>
                    </label>
                    <button class="btn-primary w-full">Attribuer</button>
                </form>
            </div>

            <div class="card overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-100 text-sm font-medium">Historique</div>
                <div class="divide-y divide-gray-50">
                    @forelse($historique as $ab)
                    <div class="px-4 py-3 text-sm">
                        <div class="flex items-center justify-between">
                            <span class="font-medium">{{ $ab->plan->nom ?? '—' }}</span>
                            @php
                                $c = ['en_attente' => 'bg-amber-100 text-amber-700', 'actif' => 'badge-success', 'expire' => 'bg-red-100 text-red-700', 'rejete' => 'bg-gray-100 text-gray-500'];
                            @endphp
                            <span class="badge {{ $c[$ab->statut] ?? 'bg-gray-100 text-gray-500' }} text-xs">{{ $ab->statut }}</span>
                        </div>
                        <p class="text-xs text-gray-400 mt-0.5">{{ $ab->debut_le?->format('d/m/Y') ?? '—' }} → {{ $ab->expire_le?->format('d/m/Y') ?? '—' }}</p>
                    </div>
                    @empty
                    <p class="px-4 py-4 text-sm text-gray-400 text-center">Aucun historique.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- Zone de danger --}}
    <div class="card border border-red-200 p-6" x-data="{ confirmer: false }">
        <h2 class="font-bold text-red-700 text-sm mb-1">Zone de danger</h2>
        <p class="text-sm text-gray-500 mb-4">La suppression est <strong>irréversible</strong>. Elle efface l'établissement, tous ses utilisateurs, clients, ventes et abonnements.</p>

        <div x-show="!confirmer">
            <button @click="confirmer = true" type="button"
                class="px-4 py-2 rounded-lg text-sm font-medium bg-red-600 text-white hover:bg-red-700 transition">
                Supprimer définitivement cet établissement
            </button>
        </div>

        <div x-show="confirmer" class="space-y-3">
            <p class="text-sm font-semibold text-red-700">
                Confirmez-vous la suppression de <em>{{ $institut->nom }}</em> et de <strong>toutes ses données</strong> ?
            </p>
            <div class="flex gap-3">
                <form action="{{ route('admin.instituts.destroy', $institut) }}" method="POST">
                    @csrf @method('DELETE')
                    <button type="submit"
                        class="px-4 py-2 rounded-lg text-sm font-medium bg-red-600 text-white hover:bg-red-700 transition">
                        Oui, supprimer définitivement
                    </button>
                </form>
                <button @click="confirmer = false" type="button"
                    class="px-4 py-2 rounded-lg text-sm font-medium bg-gray-100 text-gray-700 hover:bg-gray-200 transition">
                    Annuler
                </button>
            </div>
        </div>
    </div>

</div>

@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('statsFilter', () => ({
            periode: 'mois'
        }));
    });
</script>
@endpush
@endsection
