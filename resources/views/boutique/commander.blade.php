@extends('boutique.layouts.app')

@section('title', 'Commander — ' . $institut->nom)
{{-- Tunnel de commande : pas de bandeau de réassurance, il repousse le formulaire. --}}
@section('sans_confiance')
@endsection

@php $zones = $zones ?? []; @endphp

@section('content')
<div class="min-h-screen bg-purple-50 dark:bg-gray-900 py-8" x-data="checkout(@js($zones), {{ $institut->boutique_frais_livraison ?? 0 }})">
<div class="max-w-lg mx-auto px-4">

    {{-- Header --}}
    <div class="flex items-center gap-3 mb-6">
        <a href="{{ route('shop.index', $institut->slug) }}" class="p-2 text-gray-400 hover:text-gray-600 rounded-xl hover:bg-white dark:hover:bg-slate-800 transition">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        </a>
        <div class="min-w-0">
            <h1 class="text-lg font-bold text-gray-900 dark:text-white">Finaliser la commande</h1>
            <a href="{{ route('shop.index', $institut->slug) }}" class="text-xs text-gray-500 dark:text-gray-400 hover:underline">
                {{ $institut->nom }}
            </a>
        </div>
    </div>

    {{-- Panier vide --}}
    <div x-show="panier.length === 0" class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm p-6 text-center">
        <div class="w-16 h-16 bg-gray-100 dark:bg-slate-700 rounded-full flex items-center justify-center mx-auto mb-4">
            <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
        </div>
        <p class="text-gray-500 dark:text-gray-400 mb-4">Votre panier est vide.</p>
        <a href="{{ route('shop.index', $institut->slug) }}" class="boutique-btn inline-block px-6 py-3 rounded-xl font-semibold transition">Parcourir la boutique</a>
    </div>

    {{-- Formulaire --}}
    <div x-show="panier.length > 0">
        <form method="POST" action="{{ route('shop.commander', $institut->slug) }}" class="space-y-5">
            @csrf
            <input type="hidden" name="code_promo" :value="$store.panier.codePromo">

            {{-- Récapitulatif --}}
            <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm p-4 space-y-3">
                <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Votre commande</p>
                <template x-for="item in panier" :key="(item.type || 'produit') + ':' + item.id">
                    <div class="flex gap-3">
                        <div class="w-12 h-12 rounded-lg overflow-hidden bg-gray-100 dark:bg-slate-700 flex-shrink-0 flex items-center justify-center">
                            <template x-if="item.photo">
                                <img :src="item.photo" :alt="item.nom" class="w-full h-full object-cover" loading="lazy" decoding="async"
                                     x-on:error="$el.style.display = 'none'">
                            </template>
                            <template x-if="! item.photo">
                                <svg class="w-5 h-5 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            </template>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm text-gray-700 dark:text-slate-300 truncate" x-text="item.nom"></p>
                            <p class="text-xs text-gray-500 dark:text-slate-400">
                                <span x-text="window.formatFcfa(item.prix) + ' F'"></span> × <span x-text="item.quantite"></span>
                            </p>
                        </div>
                        <span class="font-medium text-gray-900 dark:text-white text-sm whitespace-nowrap" x-text="window.formatFcfa(item.prix * item.quantite) + ' F'"></span>
                    </div>
                </template>

                <div class="border-t border-gray-200 dark:border-slate-700 pt-3 space-y-1.5">
                    <div class="flex justify-between text-sm text-gray-600 dark:text-slate-400">
                        <span>Sous-total</span>
                        <span x-text="window.formatFcfa(sousTotal) + ' F'"></span>
                    </div>
                    <template x-if="$store.panier.remiseAppliquee > 0">
                        <div class="flex justify-between text-sm text-emerald-600 dark:text-emerald-400">
                            <span>Remise <span class="font-semibold" x-text="$store.panier.codePromo"></span></span>
                            <span x-text="'-' + window.formatFcfa($store.panier.remiseAppliquee) + ' F'"></span>
                        </div>
                    </template>
                    <div class="flex justify-between text-sm text-gray-600 dark:text-slate-400">
                        <span>Livraison</span>
                        <template x-if="estRetrait">
                            <span class="text-emerald-600 dark:text-emerald-400 font-medium">Retrait en boutique : gratuit</span>
                        </template>
                        <template x-if="! estRetrait && livraisonOfferte">
                            <span class="text-emerald-600 dark:text-emerald-400 font-medium">
                                Offerte 🎉<span class="block text-[11px] text-gray-400" x-text="'panier ≥ ' + window.formatFcfa(seuilOffert) + ' F'"></span>
                            </span>
                        </template>
                        <template x-if="! estRetrait && ! livraisonOfferte">
                            <span x-text="fraisAppliques > 0 ? window.formatFcfa(fraisAppliques) + ' F' : 'Gratuite'"></span>
                        </template>
                    </div>
                    <div class="flex justify-between font-bold pt-2 border-t border-gray-200 dark:border-slate-700">
                        <span class="text-gray-900 dark:text-white">Total</span>
                        <span class="boutique-accent" x-text="window.formatFcfa(total) + ' F'"></span>
                    </div>
                </div>
            </div>

            {{-- Code promo --}}
            <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm p-5 space-y-2">
                <label for="code-promo" class="block text-sm font-medium text-gray-700 dark:text-slate-300">Code promo</label>
                <div class="flex gap-2">
                    <input id="code-promo" type="text" x-model="codeSaisi" @keydown.enter.prevent="appliquerCode()"
                           placeholder="Ex. BIENVENUE10" autocomplete="off"
                           class="form-input flex-1 uppercase">
                    <button type="button" @click="appliquerCode()"
                            class="px-4 py-2 rounded-xl border border-gray-300 dark:border-slate-600 text-sm font-semibold text-gray-700 dark:text-slate-200 hover:bg-gray-50">
                        Appliquer
                    </button>
                </div>
                <template x-if="$store.panier.codePromo && $store.panier.remiseAppliquee > 0">
                    <p class="text-xs text-emerald-600 dark:text-emerald-400">
                        Code <span class="font-semibold" x-text="$store.panier.codePromo"></span> appliqué
                        <button type="button" @click="retirerCode()" class="underline ml-1">retirer</button>
                    </p>
                </template>
            </div>

            {{-- Mode de réception (click & collect) --}}
            @if($aRetrait ?? false)
            <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm p-5 space-y-3">
                <p class="text-sm font-semibold text-gray-900 dark:text-white">Comment souhaitez-vous recevoir votre commande ?</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="flex items-start gap-3 p-4 rounded-xl border cursor-pointer transition"
                           :class="estRetrait ? 'border-gray-200 dark:border-slate-700' : 'border-primary-400 dark:border-primary-600 bg-primary-50 dark:bg-primary-950/30'">
                        <input type="radio" name="mode_reception" value="livraison" x-model="modeReception" class="mt-0.5 text-primary-600 focus:ring-primary-500">
                        <span>
                            <span class="block text-sm font-semibold text-gray-900 dark:text-white">Livraison à domicile</span>
                            <span class="block text-xs text-gray-500 dark:text-slate-400">Chez vous, frais selon votre zone</span>
                        </span>
                    </label>
                    <label class="flex items-start gap-3 p-4 rounded-xl border cursor-pointer transition"
                           :class="estRetrait ? 'border-primary-400 dark:border-primary-600 bg-primary-50 dark:bg-primary-950/30' : 'border-gray-200 dark:border-slate-700'">
                        <input type="radio" name="mode_reception" value="retrait" x-model="modeReception" class="mt-0.5 text-primary-600 focus:ring-primary-500">
                        <span>
                            <span class="block text-sm font-semibold text-gray-900 dark:text-white">Retrait en boutique</span>
                            <span class="block text-xs text-gray-500 dark:text-slate-400">Gratuit — votre commande vous attend</span>
                        </span>
                    </label>
                </div>

                <div x-show="estRetrait" x-cloak class="rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 p-4 text-sm text-emerald-900 dark:text-emerald-200 space-y-1">
                    <p class="font-semibold">Retrait gratuit en boutique</p>
                    @if($institut->adresse)<p>{{ $institut->adresse }}</p>@endif
                    @if($institut->ville)<p>{{ $institut->ville }}</p>@endif
                    @if($institut->telephone)
                    <p><a href="tel:{{ preg_replace('/\s+/', '', $institut->telephone) }}" class="underline font-medium">{{ $institut->telephone }}</a></p>
                    @endif
                </div>
            </div>
            @endif

            {{-- Coordonnées + livraison (zone et adresse masquées en retrait) --}}
            <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm p-5 space-y-4">
                <div x-show="! estRetrait && zones.length > 0">
                    <label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Zone de livraison</label>
                    <select x-model="zoneIndex" @change="updateFrais()" class="form-input">
                        <option value="">-- Choisir une zone --</option>
                        <template x-for="(z, i) in zones" :key="i">
                            <option :value="i" x-text="z.nom + ' — ' + new Intl.NumberFormat('fr-FR').format(z.frais) + ' F' + (z.delai ? ' ('+z.delai+')' : '')"></option>
                        </template>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div><label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Prénom *</label><input type="text" name="prenom" value="{{ $client?->prenom }}" required class="form-input"></div>
                    <div><label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Nom *</label><input type="text" name="nom" value="{{ $client?->nom }}" required class="form-input"></div>
                </div>
                <div><label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Téléphone *</label><input type="tel" name="telephone" x-model="telephone" @blur="capturerPanier()" value="{{ $client?->telephone }}" required placeholder="07 XX XX XX XX" class="form-input"></div>
                <div><label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Email (optionnel)</label><input type="email" name="email" x-model="email" @blur="capturerPanier()" value="{{ $client?->email }}" class="form-input"></div>
                <label class="flex items-start gap-2 text-sm text-gray-600 dark:text-slate-300">
                    <input type="checkbox" name="newsletter" value="1" class="mt-0.5 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                    <span>Je souhaite recevoir les offres et nouveautés de {{ $institut->nom }}.</span>
                </label>
                <div x-show="! estRetrait">
                    <label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Adresse de livraison *</label>
                    <textarea name="adresse" rows="3" :required="! estRetrait" placeholder="Quartier, commune, ville..." class="form-textarea">{{ $client?->adresse }}</textarea>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">
                            <span x-text="estRetrait ? 'Date de retrait souhaitée' : 'Date de livraison souhaitée'">Date de livraison souhaitée</span>
                        </label>
                        <input type="date" name="date_livraison_prevue" min="{{ now()->toDateString() }}" class="form-input">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">
                            <span x-text="estRetrait ? 'Créneau de retrait' : 'Créneau de livraison'">Créneau</span>
                        </label>
                        <select name="creneau_livraison" class="form-input">
                            <option value="">Peu importe</option>
                            @foreach($creneaux ?? \App\Models\Commande::CRENEAUX_LIVRAISON as $creneau)
                            <option value="{{ $creneau }}">{{ $creneau }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div><label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Notes (optionnel)</label><textarea name="notes" rows="2" placeholder="Instructions..." class="form-textarea"></textarea></div>
            </div>

            @php
                // Réglé par le super admin (Moyens de paiement → Checkout boutique).
                $paiementEnLigneDisponible = $paiementEnLigneDisponible ?? false;
            @endphp
            <div x-data="{ enLigne: false }" class="space-y-3">
                <label class="flex items-center gap-3 p-4 rounded-xl border cursor-pointer transition"
                       :class="enLigne ? 'border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800' : 'border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/30'">
                    <input type="radio" name="paiement_en_ligne" value="0" x-model="enLigne" :value="false" class="text-primary-600 focus:ring-primary-500">
                    <span>
                        <span class="block text-sm font-semibold text-emerald-900 dark:text-emerald-300">Paiement à la livraison</span>
                        <span class="block text-xs text-emerald-700 dark:text-emerald-400">Vous réglez à la réception de la commande</span>
                    </span>
                </label>

                @if($paiementEnLigneDisponible)
                <label class="flex items-center gap-3 p-4 rounded-xl border cursor-pointer transition"
                       :class="enLigne ? 'border-primary-300 dark:border-primary-700 bg-primary-50 dark:bg-primary-950/30' : 'border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800'">
                    <input type="radio" name="paiement_en_ligne" value="1" x-model="enLigne" :value="true" class="text-primary-600 focus:ring-primary-500">
                    <span>
                        <span class="block text-sm font-semibold text-gray-900 dark:text-white">Payer maintenant en ligne</span>
                        <span class="block text-xs text-gray-500 dark:text-slate-400">Mobile Money via GeniusPay — commande confirmée immédiatement</span>
                    </span>
                </label>
                @endif

                <input type="hidden" name="mode_paiement" :value="enLigne ? 'mobile_money' : 'cash'">
            </div>
            <input type="hidden" name="zone_index" :value="zoneIndex">

            <template x-for="(item, index) in panier" :key="index">
                <div>
                    {{-- Un article est soit un produit, soit un plat de la carte
                         (§3.11). Le champ caché vide est ignoré par la validation. --}}
                    <input type="hidden" :name="'panier[' + index + '][type]'" :value="item.type || 'produit'">
                    <input type="hidden"
                           x-show="(item.type || 'produit') === 'produit'"
                           :disabled="(item.type || 'produit') !== 'produit'"
                           :name="'panier[' + index + '][produit_id]'" :value="item.id">
                    <input type="hidden"
                           x-show="item.type === 'plat'"
                           :disabled="item.type !== 'plat'"
                           :name="'panier[' + index + '][prestation_id]'" :value="item.id">
                    <input type="hidden" :name="'panier[' + index + '][quantite]'" :value="item.quantite">
                </div>
            </template>

            {{-- Panier désynchronisé : articles retirés ou prix mis à jour --}}
            <template x-if="alertePanier !== ''">
                <div class="flex items-start gap-3 p-4 bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/40 rounded-xl text-sm text-amber-800 dark:text-amber-300">
                    <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <p x-text="alertePanier"></p>
                </div>
            </template>

            @if(session('error') || $errors->any())
            <div class="flex items-start gap-3 p-4 bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800/40 rounded-xl text-sm text-red-700 dark:text-red-300">
                <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <div>@if(session('error'))<p>{{ session('error') }}</p>@endif @foreach($errors->all() as $e)<p>• {{ $e }}</p>@endforeach</div>
            </div>
            @endif

            <button type="submit" @click="handleSubmit($event)" class="boutique-btn w-full py-4 rounded-xl font-bold text-lg shadow-lg transition-all flex items-center justify-center gap-3">
                <span x-show="!submitting">Confirmer la commande</span>
                <span x-show="submitting" class="flex items-center gap-2"><svg class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>Envoi en cours...</span>
            </button>
            <p class="text-center text-xs text-gray-400 dark:text-gray-500">{{ $institut->boutique_delai_livraison ? 'Livraison : ' . $institut->boutique_delai_livraison : 'Délai selon disponibilité' }}</p>
            <p class="text-center text-xs text-gray-400 dark:text-gray-500">
                En confirmant, vous acceptez les
                <a href="{{ route('shop.conditions', $institut->slug) }}" target="_blank" rel="noopener" class="underline font-medium">
                    conditions de commande
                </a>.
            </p>
            <p class="text-center text-xs text-gray-400 dark:text-gray-500">
                Vous avez déjà commandé ?
                <a href="{{ route('shop.commandes.form', $institut->slug) }}" class="underline font-medium">
                    Retrouver mes commandes
                </a>
            </p>
        </form>
    </div>
</div>
</div>
@endsection

@push('scripts')
<script>
function checkout(zonesData, fraisDefaut) {
    return {
        submitting: false,
        zones: zonesData || [],
        zoneIndex: '',
        fraisLivraison: fraisDefaut || 0,
        modeReception: 'livraison',
        email: @js($client?->email),
        telephone: @js($client?->telephone),
        codeSaisi: '',
        alertePanier: '',

        // Le panier est le store global : tiroir, fiche produit et checkout
        // manipulent le même état (plus de lecture/écriture parallèle).
        get panier() { return Alpine.store('panier').articles; },

        init() {
            this.reconcilierPanier();

            // Code promo mémorisé : on le revalide (prix et minimum ont pu changer).
            this.codeSaisi = Alpine.store('panier').codePromo;
            if (this.codeSaisi) this.appliquerCode(true);
        },

        /**
         * Capture silencieuse du panier (relance e-mail si la commande n'est
         * finalement pas confirmée). Aucun blocage en cas d'échec.
         */
        capturerPanier() {
            const contact = (this.email || '').trim() || (this.telephone || '').trim();
            const articles = Alpine.store('panier').articles;

            if (contact.length < 5 || articles.length === 0) return;

            fetch('{{ route('shop.panier-abandonne', $institut->slug) }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                },
                body: JSON.stringify({
                    contact: contact,
                    panier: articles.map((a) => ({ id: a.id, nom: a.nom, prix: a.prix, quantite: a.quantite })),
                }),
            }).catch(() => {});
        },

        /** Vérifie le code auprès du serveur et met à jour la remise du panier. */
        async appliquerCode(silencieux = false) {
            const code = (this.codeSaisi || '').trim().toUpperCase();

            if (! code) {
                this.retirerCode();
                return;
            }

            try {
                const reponse = await fetch('{{ route('shop.code-promo', $institut->slug) }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        code: code,
                        panier: Alpine.store('panier').articles.map((article) => ({
                            type: article.type || 'produit',
                            produit_id: (article.type || 'produit') === 'produit' ? article.id : null,
                            prestation_id: article.type === 'plat' ? article.id : null,
                            quantite: article.quantite,
                        })),
                    }),
                });

                const data = await reponse.json().catch(() => ({}));

                if (! reponse.ok || ! data.ok) {
                    Alpine.store('panier').retirerCode();
                    this.codeSaisi = '';
                    if (! silencieux) window.boutiqueToast(data.message || 'Code promo invalide.', 'error');
                    return;
                }

                Alpine.store('panier').appliquerCode(data.code, data.remise, data.libelle);
                this.codeSaisi = data.code;
                if (! silencieux) window.boutiqueToast(`Code ${data.code} appliqué : -${window.formatFcfa(data.remise)} F`);
            } catch (e) {
                if (! silencieux) window.boutiqueToast('Impossible de vérifier le code pour le moment.', 'error');
            }
        },

        retirerCode() {
            Alpine.store('panier').retirerCode();
            this.codeSaisi = '';
        },

        /**
         * Aligne le panier local sur le catalogue réel.
         *
         * Un panier peut survivre plusieurs jours dans le navigateur : un
         * produit supprimé ou en rupture ne doit pas bloquer la commande, et
         * un prix modifié doit être appliqué avant l'envoi côté serveur.
         */
        reconcilierPanier() {
            const { retires, prixChanges } = Alpine.store('panier').synchroniser(
                @json($catalogue ?? []),
                { retirerInconnus: true }
            );

            if (retires.length > 0) {
                this.alertePanier = retires.length === 1
                    ? retires[0] + ' n\'est plus disponible et a été retiré de votre panier.'
                    : retires.length + ' articles ne sont plus disponibles et ont été retirés de votre panier.';
            } else if (prixChanges.length > 0) {
                this.alertePanier = 'Le prix de certains articles a été mis à jour.';
            }
        },

        get estRetrait() { return this.modeReception === 'retrait'; },
        get sousTotal() { return Alpine.store('panier').sousTotal; },

        /** Seuil de livraison offerte configuré par l'établissement (0 = aucun). */
        get seuilOffert() { return Alpine.store('panier').seuilLivraisonGratuite || 0; },

        /** Le panier atteint-il le seuil de livraison offerte ? */
        get livraisonOfferte() {
            return ! this.estRetrait && this.seuilOffert > 0 && this.sousTotal >= this.seuilOffert;
        },

        /** Frais réellement facturés : 0 en retrait ou au-delà du seuil. */
        get fraisAppliques() {
            return this.livraisonOfferte ? 0 : this.fraisLivraison;
        },

        get total() {
            return Math.max(0, this.sousTotal - Alpine.store('panier').remiseAppliquee)
                + (this.estRetrait ? 0 : this.fraisAppliques);
        },

        updateFrais() {
            if (this.estRetrait) {
                return;
            }
            if (this.zoneIndex !== '' && this.zoneIndex !== null && this.zones[this.zoneIndex]) {
                this.fraisLivraison = parseInt(this.zones[this.zoneIndex].frais) || 0;
            } else {
                this.fraisLivraison = fraisDefaut || 0;
            }
        },

        handleSubmit(event) {
            if (this.panier.length === 0) { event.preventDefault(); return; }
            if (this.submitting) { event.preventDefault(); return; }
            this.submitting = true;
            if(typeof fbq !== 'undefined') fbq('track','InitiateCheckout',{value:this.total,currency:'XOF',content_ids:this.panier.map(p=>p.id),content_type:'product',num_items:this.panier.reduce((s,p)=>s+p.quantite,0)});
            fetch('{{ route('fb.event.log', $institut->slug) }}',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({event:'InitiateCheckout',data:{value:this.total,content_ids:this.panier.map(p=>p.id),num_items:this.panier.reduce((s,p)=>s+p.quantite,0)}})}).catch(()=>{});
            // Le panier n'est PAS vidé ici : en cas d'erreur de validation, la
            // page revient avec un panier vide et le client perd sa sélection.
            // Il est vidé sur la page de suivi, une fois la commande créée.
        }
    };
}
</script>
@endpush
