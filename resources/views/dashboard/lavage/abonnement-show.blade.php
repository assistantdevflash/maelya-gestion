<x-dashboard-layout>
    <div class="max-w-3xl mx-auto space-y-5">
        <div class="flex items-center gap-3">
            <a href="{{ route('dashboard.lavage.abonnements.index') }}" class="btn-icon text-gray-400 hover:text-gray-600" title="Retour">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <div class="flex-1">
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">{{ $abonnement->libelle }}</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-0.5">{{ $abonnement->vehicule?->plaque_formatee }} · acheté le {{ $abonnement->achete_le?->format('d/m/Y') }}</p>
            </div>
            {{-- Icônes seules sur mobile, libellés à partir de `sm`. --}}
            <div class="flex items-center gap-2 flex-nowrap sm:flex-wrap">
                <div x-data="printButton()">
                    <button type="button"
                            @click="print('{{ route('dashboard.lavage.abonnements.fiche', $abonnement) }}', 'Carnet-{{ $abonnement->vehicule?->plaque ?? $abonnement->id }}.pdf')"
                            :disabled="loading"
                            title="Imprimer la fiche" aria-label="Imprimer la fiche"
                            class="btn-secondary text-sm !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem] disabled:opacity-50 disabled:cursor-not-allowed">
                        <svg x-show="!loading" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4H7v4a2 2 0 002 2zM7 9V5a2 2 0 012-2h6a2 2 0 012 2v4"/></svg>
                        <svg x-show="loading" x-cloak class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span class="hidden sm:inline" x-text="loading ? 'Préparation…' : 'Imprimer la fiche'"></span>
                    </button>
                </div>

                <div x-data="carnetPartage(@js($suiviUrl))">
                    <button type="button" @click="partager()"
                            title="Partager le lien de suivi" aria-label="Partager le lien de suivi"
                            class="btn-secondary text-sm !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem]">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342a3 3 0 100-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/></svg>
                        <span class="hidden sm:inline" x-text="message || 'Partager le lien'"></span>
                    </button>
                </div>

                @if($abonnement->statut !== 'annule')
                    <form method="POST" action="{{ route('dashboard.lavage.abonnements.annuler', $abonnement) }}"
                          data-confirm="Annuler ce carnet ?">
                        @csrf
                        <button type="submit" title="Annuler le carnet" aria-label="Annuler le carnet"
                                class="btn-ghost text-sm !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem] text-red-600 dark:text-red-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            <span class="hidden sm:inline">Annuler le carnet</span>
                        </button>
                    </form>
                @endif
            </div>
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

        <div class="card p-5 grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div>
                <p class="text-xs text-gray-400 dark:text-slate-500">Solde</p>
                <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ $abonnement->solde }}</p>
                <p class="text-[11px] text-gray-400 dark:text-slate-500">sur {{ $abonnement->nb_lavages }}</p>
            </div>
            <div>
                <p class="text-xs text-gray-400 dark:text-slate-500">Utilisés</p>
                <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ $abonnement->lavages_utilises }}</p>
            </div>
            <div>
                <p class="text-xs text-gray-400 dark:text-slate-500">Prix total</p>
                <p class="text-lg font-bold text-gray-900 dark:text-white">{{ number_format($abonnement->prix_total, 0, ',', ' ') }} F</p>
            </div>
            <div>
                <p class="text-xs text-gray-400 dark:text-slate-500">Statut</p>
                <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ $abonnement->statut_label }}</p>
                @if($abonnement->expire_le)
                    <p class="text-[11px] text-gray-400 dark:text-slate-500">Expire le {{ $abonnement->expire_le->format('d/m/Y') }}</p>
                @endif
            </div>
        </div>

        <div class="card p-5 space-y-3">
            <div>
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Lien de suivi client</h2>
                <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">
                    Le client consulte son solde et l'historique de ses lavages, sans créer de compte.
                </p>
            </div>

            <div class="flex flex-col sm:flex-row gap-2">
                <input type="text" readonly value="{{ $suiviUrl }}" x-on:focus="$event.target.select()"
                       class="form-input flex-1 text-xs font-mono dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                @if($abonnement->client?->email)
                    <span class="self-center text-[11px] text-gray-400 dark:text-slate-500">{{ $abonnement->client->email }}</span>
                @endif
            </div>

            <form method="POST" action="{{ route('dashboard.lavage.abonnements.envoyer-lien', $abonnement) }}"
                  class="flex flex-wrap items-end gap-2 pt-1 border-t border-gray-100 dark:border-slate-700">
                @csrf
                <div class="flex-1 min-w-[200px]">
                    <label class="form-label text-xs">Envoyer par e-mail</label>
                    <input type="email" name="email" required maxlength="150"
                           value="{{ old('email', $abonnement->client?->email) }}"
                           placeholder="client@exemple.ci"
                           class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <button type="submit" class="btn-primary text-sm">Envoyer le lien</button>
            </form>
        </div>

        <div class="card p-5">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-3">Lavages consommés</h2>
            @if($abonnement->utilisations->isEmpty())
                <p class="text-sm text-gray-400 dark:text-slate-500">Aucun lavage consommé pour le moment.</p>
            @else
                <div class="divide-y divide-gray-100 dark:divide-slate-700">
                    @foreach($abonnement->utilisations as $utilisation)
                        <div class="py-2 flex items-center justify-between gap-3 text-sm">
                            <div class="min-w-0">
                                @if($utilisation->passage)
                                    <a href="{{ route('dashboard.lavage.passages.show', $utilisation->passage) }}" class="font-medium text-gray-900 dark:text-white hover:text-primary-600">
                                        #{{ $utilisation->passage->numero }}
                                    </a>
                                @else
                                    <span class="font-medium text-gray-900 dark:text-white">Lavage supprimé</span>
                                @endif
                                <p class="text-[11px] text-gray-400 dark:text-slate-500">
                                    {{ $utilisation->created_at?->format('d/m/Y H:i') }}
                                    @if($utilisation->user) · {{ $utilisation->user->nom_complet }} @endif
                                </p>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
    @push('scripts')
    <script>
        /**
         * Partage du lien de suivi : feuille de partage native (WhatsApp, SMS…)
         * sur mobile, copie dans le presse-papiers ailleurs.
         */
        function carnetPartage(url) {
            return {
                url,
                message: '',

                async partager() {
                    const texte = 'Suivez votre carnet de lavage';

                    if (navigator.share) {
                        try {
                            await navigator.share({ title: texte, text: texte, url: this.url });
                            return;
                        } catch (e) {
                            // Partage annulé : on n'enchaîne pas sur la copie.
                            if (e && e.name === 'AbortError') return;
                        }
                    }

                    try {
                        await navigator.clipboard.writeText(this.url);
                        this.flash('Lien copié !');
                    } catch (e) {
                        this.flash('Copiez le lien ci-dessous');
                    }
                },

                flash(texte) {
                    this.message = texte;
                    setTimeout(() => { this.message = ''; }, 2000);
                },
            };
        }
    </script>
    @endpush
</x-dashboard-layout>
