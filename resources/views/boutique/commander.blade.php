@extends('boutique.layouts.app')

@section('title', 'Commander — ' . $institut->nom)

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

            {{-- Récapitulatif --}}
            <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm p-4 space-y-2">
                <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Votre commande</p>
                <template x-for="item in panier">
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-700 dark:text-slate-300" x-text="item.quantite + 'x ' + item.nom"></span>
                        <span class="font-medium text-gray-900 dark:text-white" x-text="new Intl.NumberFormat('fr-FR').format(item.prix * item.quantite) + ' F'"></span>
                    </div>
                </template>
                <template x-if="fraisLivraison > 0">
                    <div class="flex justify-between text-sm text-gray-500 dark:text-gray-400">
                        <span>Livraison</span>
                        <span x-text="new Intl.NumberFormat('fr-FR').format(fraisLivraison) + ' F'"></span>
                    </div>
                </template>
                <div class="border-t border-gray-200 dark:border-slate-700 pt-2 mt-2 flex justify-between font-bold">
                    <span class="text-gray-900 dark:text-white">Total</span>
                    <span class="boutique-accent" x-text="new Intl.NumberFormat('fr-FR').format(total) + ' F'"></span>
                </div>
            </div>

            {{-- Zone de livraison --}}
            <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm p-5 space-y-4">
                <div x-show="zones.length > 0">
                    <label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Zone de livraison</label>
                    <select x-model="zoneIndex" @change="updateFrais()" class="form-input">
                        <option value="">-- Choisir une zone --</option>
                        <template x-for="(z, i) in zones" :key="i">
                            <option :value="i" x-text="z.nom + ' — ' + new Intl.NumberFormat('fr-FR').format(z.frais) + ' F' + (z.delai ? ' ('+z.delai+')' : '')"></option>
                        </template>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div><label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Prénom *</label><input type="text" name="prenom" required class="form-input"></div>
                    <div><label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Nom *</label><input type="text" name="nom" required class="form-input"></div>
                </div>
                <div><label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Téléphone *</label><input type="tel" name="telephone" required placeholder="07 XX XX XX XX" class="form-input"></div>
                <div><label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Email (optionnel)</label><input type="email" name="email" class="form-input"></div>
                <div><label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Adresse de livraison *</label><textarea name="adresse" rows="3" required placeholder="Quartier, commune, ville..." class="form-textarea"></textarea></div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Date de livraison souhaitée</label>
                        <input type="date" name="date_livraison_prevue" min="{{ now()->toDateString() }}" class="form-input">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Créneau</label>
                        <select name="creneau_livraison" class="form-input">
                            <option value="">Peu importe</option>
                            <option value="Matin (8h-12h)">Matin (8h-12h)</option>
                            <option value="Après-midi (12h-16h)">Après-midi (12h-16h)</option>
                            <option value="Soir (16h-19h)">Soir (16h-19h)</option>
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
        panier: [],
        submitting: false,
        zones: zonesData || [],
        zoneIndex: '',
        fraisLivraison: fraisDefaut || 0,
        alertePanier: '',

        init() {
            const raw = localStorage.getItem('panier_{{ $institut->id }}');
            if (raw) { try { this.panier = JSON.parse(raw); } catch(e) {} }

            this.reconcilierPanier();
        },

        /**
         * Aligne le panier local sur le catalogue réel.
         *
         * Un panier peut survivre plusieurs jours dans le navigateur : un
         * produit supprimé ou en rupture ne doit pas bloquer la commande, et
         * un prix modifié doit être appliqué avant l'envoi côté serveur.
         */
        reconcilierPanier() {
            const catalogue = @json($catalogue ?? []);
            const conserve = [];
            const retires = [];
            const prixChanges = [];

            this.panier.forEach(item => {
                const fiche = catalogue[item.id];

                // Produit retiré de la boutique (ou plus visible)
                if (!fiche) { retires.push(item.nom || 'un article'); return; }

                // Rupture de stock
                if (fiche.stock !== null && fiche.stock <= 0) {
                    retires.push(fiche.nom);
                    return;
                }

                // Prix modifié depuis l'ajout au panier
                if (item.prix !== fiche.prix) {
                    prixChanges.push(fiche.nom);
                    item.prix = fiche.prix;
                }

                // Quantité plafonnée au stock disponible
                if (fiche.stock !== null && item.quantite > fiche.stock) {
                    item.quantite = fiche.stock;
                }

                item.nom = fiche.nom;
                item.type = fiche.type || item.type || 'produit';
                conserve.push(item);
            });

            this.panier = conserve;
            localStorage.setItem('panier_{{ $institut->id }}', JSON.stringify(conserve));

            if (retires.length > 0) {
                this.alertePanier = retires.length === 1
                    ? retires[0] + ' n\'est plus disponible et a été retiré de votre panier.'
                    : retires.length + ' articles ne sont plus disponibles et ont été retirés de votre panier.';
            } else if (prixChanges.length > 0) {
                this.alertePanier = 'Le prix de certains articles a été mis à jour.';
            }
        },

        get sousTotal() { return this.panier.reduce((sum, item) => sum + (item.prix * item.quantite), 0); },
        get total() { return this.sousTotal + this.fraisLivraison; },

        updateFrais() {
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
