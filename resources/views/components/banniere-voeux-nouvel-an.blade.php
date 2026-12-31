@props([])

@if(\App\Support\VoeuxNouvelAn::estActif() && auth()->check())
    @php
        $voeuxAnnee = \App\Support\VoeuxNouvelAn::ANNEE;
        // Une seule fois par utilisateur et par appareil : le refus est gardé
        // dans le navigateur (clé par utilisateur, pas par poste).
        $voeuxCle = 'maelya-voeux-' . $voeuxAnnee . '-' . auth()->id();
        $voeuxInstitut = auth()->user()->institutActif?->nom;
    @endphp

    <div x-data="{
            afficher: false,
            init() {
                try {
                    this.afficher = ! localStorage.getItem(@js($voeuxCle));
                } catch (e) {
                    this.afficher = true;
                }
            },
            fermer() {
                try {
                    localStorage.setItem(@js($voeuxCle), '1');
                } catch (e) {}
                this.afficher = false;
            }
        }"
        @keydown.escape.window="afficher && fermer()"
        x-cloak>

        <template x-if="afficher">
            <div class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-sm"
                 role="dialog" aria-modal="true" aria-labelledby="voeux-nouvel-an-titre">

                <div class="relative w-full max-w-md overflow-hidden rounded-[28px] shadow-2xl ring-1 ring-white/15"
                     style="background: radial-gradient(130% 120% at 50% 0%, #5b21b6 0%, #3b0f6f 48%, #180a2f 100%);"
                     x-transition:enter="transition ease-out duration-300"
                     x-transition:enter-start="opacity-0 scale-95 translate-y-2"
                     x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                     x-transition:leave="transition ease-in duration-200"
                     x-transition:leave-start="opacity-100 scale-100"
                     x-transition:leave-end="opacity-0 scale-95">

                    {{-- Halos et étoiles décoratifs --}}
                    <div class="pointer-events-none absolute -top-24 -right-20 w-60 h-60 rounded-full bg-fuchsia-500/30 blur-3xl" aria-hidden="true"></div>
                    <div class="pointer-events-none absolute -bottom-24 -left-20 w-60 h-60 rounded-full bg-amber-400/20 blur-3xl" aria-hidden="true"></div>
                    <div class="pointer-events-none absolute inset-0" aria-hidden="true"
                         style="background-image:
                            radial-gradient(1.6px 1.6px at 14% 22%, rgba(255,255,255,0.9) 50%, transparent 51%),
                            radial-gradient(1.3px 1.3px at 82% 14%, rgba(255,255,255,0.75) 50%, transparent 51%),
                            radial-gradient(1.5px 1.5px at 68% 30%, rgba(255,255,255,0.55) 50%, transparent 51%),
                            radial-gradient(1.2px 1.2px at 26% 62%, rgba(255,255,255,0.45) 50%, transparent 51%),
                            radial-gradient(1.4px 1.4px at 90% 58%, rgba(255,255,255,0.5) 50%, transparent 51%),
                            radial-gradient(1.2px 1.2px at 42% 12%, rgba(255,255,255,0.55) 50%, transparent 51%);"></div>

                    <button type="button" @click="fermer()" aria-label="Fermer le message"
                            class="absolute top-4 right-4 z-10 w-9 h-9 rounded-full bg-white/10 hover:bg-white/20 text-white/80 hover:text-white flex items-center justify-center transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>

                    <div class="relative px-7 pt-9 pb-7 text-center text-white">
                        <p class="text-[10px] font-bold uppercase tracking-[0.32em] text-amber-200/90">
                            Nouvel an {{ $voeuxAnnee }}
                        </p>

                        <div class="mt-4 flex items-center justify-center gap-4 text-3xl" aria-hidden="true">
                            <span class="text-xl opacity-80">✨</span>
                            <span class="text-4xl leading-none">🥂</span>
                            <span class="text-xl opacity-80">🎉</span>
                        </div>

                        <h2 id="voeux-nouvel-an-titre" class="mt-3 font-display text-3xl font-extrabold tracking-tight">
                            Bonne année {{ $voeuxAnnee }} !
                        </h2>

                        <p class="mt-3 text-sm leading-relaxed text-white/75">
                            Toute l'équipe de Maëlya Gestion vous souhaite une magnifique année {{ $voeuxAnnee }},
                            pleine de réussite et de beaux projets pour
                            <span class="font-semibold text-white">{{ $voeuxInstitut ?: 'votre établissement' }}</span>.
                        </p>

                        <div class="mt-5 grid grid-cols-3 gap-2.5">
                            <div class="rounded-2xl bg-white/10 ring-1 ring-white/10 px-2 py-3">
                                <p class="text-lg leading-none" aria-hidden="true">💫</p>
                                <p class="mt-1.5 text-[11px] font-semibold text-white/90">Santé</p>
                            </div>
                            <div class="rounded-2xl bg-white/10 ring-1 ring-white/10 px-2 py-3">
                                <p class="text-lg leading-none" aria-hidden="true">🚀</p>
                                <p class="mt-1.5 text-[11px] font-semibold text-white/90">Succès</p>
                            </div>
                            <div class="rounded-2xl bg-white/10 ring-1 ring-white/10 px-2 py-3">
                                <p class="text-lg leading-none" aria-hidden="true">🤝</p>
                                <p class="mt-1.5 text-[11px] font-semibold text-white/90">Prospérité</p>
                            </div>
                        </div>

                        <button type="button" @click="fermer()"
                                class="mt-6 w-full inline-flex items-center justify-center gap-2 px-5 py-3.5 rounded-xl text-sm font-bold text-white shadow-lg shadow-fuchsia-900/40 transition hover:brightness-110 active:scale-[0.98]"
                                style="background: linear-gradient(135deg, #a855f7 0%, #ec4899 100%);">
                            Très bonne année !
                        </button>

                        <p class="mt-3 text-[11px] text-white/40">
                            Ce message ne s'affichera plus sur cet appareil.
                        </p>
                    </div>
                </div>
            </div>
        </template>
    </div>
@endif
