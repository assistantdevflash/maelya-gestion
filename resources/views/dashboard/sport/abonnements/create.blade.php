<x-dashboard-layout>
    <div class="space-y-5"
         x-data="souscriptionSport(
            @js($formules->map(fn ($f) => [
                'id' => $f->id,
                'nom' => $f->nom,
                'prix' => (int) $f->prix,
                'type' => $f->libelle_type,
                'duree' => $f->libelle_duree,
                'seances' => $f->libelle_seances,
                'cours' => (bool) $f->acces_cours,
            ])->values()),
            @js($membre ? [
                'id' => $membre->id,
                'nom' => $membre->nom_complet,
                'numero' => $membre->numero,
                'telephone' => $membre->client?->telephone,
                'abonnement' => $abonnementActif?->libelle,
                'abonnements' => $abonnementsEnCours->pluck('libelle')->values()->all(),
            ] : null),
            {{ auth()->user()->aFonctionnalite('credits') ? 'true' : 'false' }}
         )">

        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <a href="{{ route('dashboard.sport.abonnements.index') }}" class="text-gray-400 hover:text-gray-600 dark:hover:text-slate-300" title="Retour" aria-label="Retour">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                    </a>
                    <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Nouvelle souscription</h1>
                </div>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Membre, formule puis paiement : l’abonnement et la vente sont créés ensemble.</p>
            </div>
            @if($formules->isEmpty())
                <a href="{{ route('dashboard.sport.formules') }}"
                   title="Créer une formule" aria-label="Créer une formule"
                   class="btn-secondary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                    <span>Formules</span>
                </a>
            @endif
        </div>

        @if($errors->any())
            <div class="alert-error">
                <ul class="list-disc list-inside text-sm space-y-1">
                    @foreach($errors->all() as $erreur)
                        <li>{{ $erreur }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if($formules->isEmpty())
            <div class="card p-6 text-center">
                <p class="text-sm text-gray-600 dark:text-slate-300">
                    Aucune formule active : créez d’abord une séance à l’unité ou un abonnement mensuel dans
                    <a href="{{ route('dashboard.sport.formules') }}" class="text-primary-600 dark:text-primary-400 hover:underline">Formules</a>.
                </p>
            </div>
        @else
        <form method="POST" action="{{ route('dashboard.sport.abonnements.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="membre_id" :value="membreId" required>
            <input type="hidden" name="formule_id" :value="formuleId" required>
            <input type="hidden" name="paiement_mode" :value="mode">
            <input type="hidden" name="montant_verse" :value="verseEffectif">
            <input type="hidden" name="nb_echeances" :value="nbEcheances">
            <input type="hidden" name="frequence" :value="frequence">
            <input type="hidden" name="mode" :value="modeEncaissement" x-show="mode !== 'echelonne'">
            <input type="hidden" name="forcer_plafond" :value="forcerPlafond ? 1 : 0">

            <div class="grid gap-4 lg:grid-cols-3">
                {{-- 1. Membre --}}
                <div class="card p-4 sm:p-5 space-y-3">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">1. Membre</h2>

                    <div x-show="!membreId" x-cloak>
                        <label class="form-label" for="sous-recherche">Rechercher</label>
                        <input id="sous-recherche" type="search" x-model="q" @input.debounce.250ms="chercher()"
                               placeholder="Nom, téléphone ou n° de membre…" autocomplete="off"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        <div x-show="resultats.length" x-cloak class="mt-2 divide-y divide-gray-100 dark:divide-slate-700 rounded-xl border border-gray-200 dark:border-slate-600 overflow-hidden">
                            <template x-for="m in resultats" :key="m.id">
                                <button type="button" @click="choisir(m)" class="w-full text-left px-3 py-2 hover:bg-gray-50 dark:hover:bg-slate-700/60">
                                    <span class="block text-sm font-medium text-gray-900 dark:text-white" x-text="m.nom"></span>
                                    <span class="block text-[11px] text-gray-500 dark:text-slate-400">
                                        <span x-text="m.numero"></span> · <span x-text="m.telephone || 'sans téléphone'"></span>
                                    </span>
                                </button>
                            </template>
                        </div>
                        <p x-show="!resultats.length && q.length >= 2" x-cloak class="mt-2 text-xs text-gray-500 dark:text-slate-400">
                            Aucun membre trouvé pour « <span x-text="q"></span> ».
                        </p>

                        <button type="button" @click="ouvrirCreation()"
                                class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-primary-600 hover:text-primary-700 dark:text-primary-400 dark:hover:text-primary-300">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                            Ajouter nouveau membre
                        </button>
                    </div>

                    <div x-show="membreId" x-cloak class="rounded-xl border border-primary-200 bg-primary-50/60 p-3 dark:border-primary-500/30 dark:bg-primary-500/10">
                        <p class="text-sm font-semibold text-gray-900 dark:text-white" x-text="membreNom"></p>
                        <p class="text-[11px] text-gray-500 dark:text-slate-400">
                            <span x-text="membreNumero"></span> · <span x-text="membreTelephone || 'sans téléphone'"></span>
                        </p>
                        <p x-show="abonnementsEnCours.length" x-cloak class="mt-1 text-[11px] text-emerald-600 dark:text-emerald-400">
                            <span x-text="abonnementsEnCours.length > 1
                                ? abonnementsEnCours.length + ' abonnements en cours : ' + abonnementsEnCours.join(', ')
                                : 'Abonnement en cours : ' + abonnementsEnCours[0]"></span>
                        </p>
                        <p x-show="abonnementsEnCours.length > 1" x-cloak class="mt-0.5 text-[11px] text-gray-500 dark:text-slate-400">
                            Ils sont décomptés l’un après l’autre (le plus proche de son échéance d’abord) :
                            le nouvel abonnement ne sera utilisé qu’ensuite.
                        </p>
                        <button type="button" @click="reinitialiser()" class="mt-2 text-xs text-gray-500 dark:text-slate-400 hover:underline">Changer de membre</button>
                    </div>
                </div>

                {{-- 2. Formule --}}
                <div class="card p-4 sm:p-5 space-y-3 lg:col-span-2">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">2. Formule</h2>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <template x-for="f in formules" :key="f.id">
                            <button type="button" @click="choisirFormule(f)"
                                    class="text-left rounded-xl border p-3 transition-colors"
                                    :class="formuleId === f.id
                                        ? 'border-primary-500 bg-primary-50 dark:bg-primary-500/10 dark:border-primary-400'
                                        : 'border-gray-200 dark:border-slate-600 hover:border-primary-300'">
                                <span class="flex items-center justify-between gap-2">
                                    <span class="text-sm font-semibold text-gray-900 dark:text-white" x-text="f.nom"></span>
                                    <span class="text-sm font-bold text-primary-600 dark:text-primary-400" x-text="fcfa(f.prix)"></span>
                                </span>
                                <span class="mt-1 block text-[11px] text-gray-500 dark:text-slate-400">
                                    <span x-text="f.type"></span> · <span x-text="f.duree"></span> · <span x-text="f.seances"></span>
                                    <template x-if="f.cours"><span> · cours inclus</span></template>
                                </span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>

            {{-- 3. Paiement --}}
            <div class="card p-4 sm:p-5 space-y-4">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">3. Paiement</h2>

                <div class="grid gap-3 sm:grid-cols-4">
                    <div>
                        <label class="form-label" for="sous-mode">Mode *</label>
                        <select id="sous-mode" x-model="mode" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="comptant">Comptant</option>
                            <option value="partiel">Acompte (partiel)</option>
                            <option value="echelonne" x-show="credits" x-cloak>Échelonné (crédit)</option>
                        </select>
                    </div>
                    <div x-show="mode !== 'comptant'" x-cloak>
                        <label class="form-label" for="sous-verse">Montant versé</label>
                        <input id="sous-verse" type="number" min="0" x-model.number="verse" :max="total"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div x-show="mode === 'echelonne'" x-cloak>
                        <label class="form-label" for="sous-echeances">Échéances</label>
                        <input id="sous-echeances" type="number" min="2" max="36" x-model.number="nbEcheances"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div x-show="mode === 'echelonne'" x-cloak>
                        <label class="form-label" for="sous-frequence">Fréquence</label>
                        <select id="sous-frequence" x-model="frequence" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="mensuelle">Mensuelle</option>
                            <option value="hebdomadaire">Hebdomadaire</option>
                        </select>
                    </div>
                    <div x-show="mode !== 'echelonne'" x-cloak>
                        <label class="form-label" for="sous-encaissement">Encaissement</label>
                        <select id="sous-encaissement" x-model="modeEncaissement" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="cash">Espèces</option>
                            <option value="mobile_money">Mobile money</option>
                            <option value="carte">Carte bancaire</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="sous-debut">Début</label>
                        <input id="sous-debut" type="date" name="date_debut" value="{{ now()->toDateString() }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                </div>

                <div x-show="mode === 'echelonne' && credits" x-cloak class="rounded-xl bg-slate-50 dark:bg-slate-700/40 p-3 text-xs text-gray-600 dark:text-slate-300">
                    Un crédit est ouvert dans « Crédits clients » : échéancier suivi, relances et impayés compris.
                    <label class="mt-2 flex items-center gap-2">
                        <input type="checkbox" x-model="forcerPlafond" class="rounded"> Passer outre le plafond d’encours du client
                    </label>
                </div>

                <div class="grid gap-3 sm:grid-cols-4 border-t border-gray-100 dark:border-slate-700 pt-3">
                    <div>
                        <p class="text-[11px] uppercase tracking-wider text-gray-500 dark:text-slate-400">Total</p>
                        <p class="text-lg font-bold text-gray-900 dark:text-white" x-text="fcfa(total)"></p>
                    </div>
                    <div>
                        <p class="text-[11px] uppercase tracking-wider text-gray-500 dark:text-slate-400">Versé</p>
                        <p class="text-lg font-bold text-gray-900 dark:text-white" x-text="fcfa(verseEffectif)"></p>
                    </div>
                    <div>
                        <p class="text-[11px] uppercase tracking-wider text-gray-500 dark:text-slate-400">Reste</p>
                        <p class="text-lg font-bold" :class="reste > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400'" x-text="fcfa(reste)"></p>
                    </div>
                    <div class="flex items-end">
                        <button type="submit" class="btn-primary w-full" :disabled="!membreId || !formuleId">
                            Valider la souscription
                        </button>
                    </div>
                </div>

                <p x-show="mode === 'echelonne' && reste > 0" x-cloak class="text-[11px] text-gray-500 dark:text-slate-400">
                    <span x-text="nbEcheances"></span> échéance(s) de <span x-text="fcfa(parEcheance)"></span> — première échéance dans
                    <span x-text="frequence === 'hebdomadaire' ? '1 semaine' : '1 mois'"></span>.
                </p>
            </div>
        </form>
        @endif

        {{-- Création éclair d'un membre, sélectionné dès l'enregistrement --}}
        <div x-show="creation" x-cloak class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto p-4 sm:items-center"
             style="background: rgba(0,0,0,0.5);" @keydown.escape.window="creation = false">
            <div class="w-full max-w-lg rounded-2xl bg-white shadow-xl dark:bg-slate-800" @click.outside="creation = false">
                <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3 dark:border-slate-700">
                    <h2 class="text-sm font-semibold uppercase tracking-wider text-gray-900 dark:text-white">Nouveau membre</h2>
                    <button type="button" @click="creation = false" class="text-gray-400 hover:text-gray-600 dark:hover:text-slate-300" title="Fermer" aria-label="Fermer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form @submit.prevent="enregistrerMembre()" class="grid gap-3 p-4 sm:grid-cols-2">
                    <div>
                        <label class="form-label" for="nv-prenom">Prénom *</label>
                        <input id="nv-prenom" x-model="nouveau.prenom" required
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label" for="nv-nom">Nom</label>
                        <input id="nv-nom" x-model="nouveau.nom"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label" for="nv-tel">Téléphone *</label>
                        <input id="nv-tel" x-model="nouveau.telephone" inputmode="tel" required
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label" for="nv-email">E-mail</label>
                        <input id="nv-email" type="email" x-model="nouveau.email"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label" for="nv-objectif">Objectif</label>
                        <select id="nv-objectif" x-model="nouveau.objectif" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="">—</option>
                            @foreach(\App\Models\SportMembre::OBJECTIFS as $code => $libelle)
                                <option value="{{ $code }}">{{ $libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="nv-niveau">Niveau</label>
                        <select id="nv-niveau" x-model="nouveau.niveau" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="">—</option>
                            @foreach(\App\Models\SportMembre::NIVEAUX as $code => $libelle)
                                <option value="{{ $code }}">{{ $libelle }}</option>
                            @endforeach
                        </select>
                    </div>

                    <p x-show="erreurNouveau" x-cloak class="sm:col-span-2 text-sm text-red-600 dark:text-red-400" x-text="erreurNouveau"></p>

                    <div class="sm:col-span-2 flex items-center justify-end gap-2 pt-1">
                        <button type="button" @click="creation = false" class="btn-secondary text-sm">Annuler</button>
                        <button type="submit" class="btn-primary text-sm" :disabled="envoiNouveau">
                            <span x-text="envoiNouveau ? 'Enregistrement…' : 'Créer et sélectionner'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        function souscriptionSport(formules, membre, credits) {
            return {
                formules,
                credits,
                q: '',
                resultats: [],
                membreId: membre?.id ?? '',
                membreNom: membre?.nom ?? '',
                membreNumero: membre?.numero ?? '',
                membreTelephone: membre?.telephone ?? '',
                abonnementEnCours: membre?.abonnement ?? null,
                abonnementsEnCours: membre?.abonnements ?? [],
                formuleId: '',
                total: 0,
                mode: 'comptant',
                verse: 0,
                nbEcheances: 3,
                frequence: 'mensuelle',
                modeEncaissement: 'cash',
                forcerPlafond: false,

                get verseEffectif() {
                    if (this.mode === 'comptant') return this.total;
                    if (this.mode === 'echelonne') return Math.min(this.verse, this.total);
                    return Math.min(Math.max(this.verse, 0), this.total);
                },
                get reste() {
                    return Math.max(0, this.total - this.verseEffectif);
                },
                get parEcheance() {
                    const n = Math.max(2, this.nbEcheances || 2);
                    return Math.round(this.reste / n);
                },

                fcfa(montant) {
                    return new Intl.NumberFormat('fr-FR').format(montant || 0) + ' F';
                },
                choisirFormule(f) {
                    this.formuleId = f.id;
                    this.total = f.prix;
                    if (this.mode === 'comptant') this.verse = f.prix;
                },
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
                    this.abonnementEnCours = m.abonnement;
                    this.abonnementsEnCours = m.abonnements ?? (m.abonnement ? [m.abonnement] : []);
                    this.resultats = [];
                    this.q = '';
                },
                reinitialiser() {
                    this.membreId = '';
                    this.membreNom = '';
                    this.membreNumero = '';
                    this.membreTelephone = '';
                    this.abonnementEnCours = null;
                    this.abonnementsEnCours = [];
                },

                // Création éclair d'un membre depuis l'écran de souscription
                creation: false,
                envoiNouveau: false,
                erreurNouveau: '',
                nouveau: { prenom: '', nom: '', telephone: '', email: '', objectif: '', niveau: '' },

                ouvrirCreation() {
                    this.erreurNouveau = '';
                    this.creation = true;
                },

                async enregistrerMembre() {
                    this.envoiNouveau = true;
                    this.erreurNouveau = '';

                    try {
                        const reponse = await fetch('{{ route('dashboard.sport.membres.rapide') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                            },
                            body: JSON.stringify(this.nouveau),
                        });

                        const data = await reponse.json().catch(() => ({}));

                        if (! reponse.ok) {
                            this.erreurNouveau = data.message
                                || Object.values(data.errors || {}).flat()[0]
                                || 'Impossible d’enregistrer ce membre.';
                            return;
                        }

                        this.choisir(data);
                        this.creation = false;
                        this.nouveau = { prenom: '', nom: '', telephone: '', email: '', objectif: '', niveau: '' };
                    } catch (e) {
                        this.erreurNouveau = 'Connexion perdue : réessayez.';
                    } finally {
                        this.envoiNouveau = false;
                    }
                },
            };
        }
    </script>
    @endpush
</x-dashboard-layout>
