<x-landing-layout :title="$title ?? null" :meta-description="$metaDescription ?? null">

{{-- ═══ EN-TÊTE ═══ --}}
<section class="relative overflow-hidden bg-white dark:bg-slate-950">
    <div class="pointer-events-none absolute inset-0" aria-hidden="true">
        <div class="absolute -top-24 right-[-10%] h-[400px] w-[400px] rounded-full bg-primary-100/70 blur-3xl dark:bg-primary-500/10"></div>
        <div class="absolute bottom-[-30%] left-[-10%] h-[320px] w-[320px] rounded-full bg-secondary-100/50 blur-3xl dark:bg-secondary-500/10"></div>
    </div>

    <div class="lp-container relative pb-14 pt-16 text-center sm:pb-16 sm:pt-24">
        <div class="lp-fade-up mx-auto max-w-2xl">
            <span class="lp-eyebrow">Contactez-nous</span>
            <h1 class="lp-h1 mt-5">
                Une question ? <span class="text-primary-600 dark:text-primary-400">Écrivez-nous !</span>
            </h1>
            <p class="lp-lead mt-5">Nous répondons sous 24 heures.</p>
        </div>
    </div>
</section>

{{-- ═══ CONTENU ═══ --}}
<section class="lp-section border-t border-slate-200/70 dark:border-slate-800/70">
    <div class="lp-container">
        <div class="grid gap-10 lg:grid-cols-5 lg:gap-14">

            {{-- Coordonnées --}}
            <div class="space-y-4 lg:col-span-2">
                @foreach([
                    ['bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-300', 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z', 'Email', 'contact@maelyagestion.com'],
                    ['bg-secondary-50 text-secondary-600 dark:bg-secondary-500/10 dark:text-secondary-300', 'M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z', 'WhatsApp', '07 09 87 40 67'],
                    ['bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-300', 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z', 'Horaires', 'Lun–Ven, 8h–18h (GMT)'],
                    ['bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-300', 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z M15 11a3 3 0 11-6 0 3 3 0 016 0z', 'Localisation', 'Abidjan, Côte d\'Ivoire'],
                ] as [$tint, $icon, $title, $desc])
                <div class="lp-card lp-card-hover flex items-start gap-4 p-4">
                    <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-xl {{ $tint }}">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="{{ $icon }}"/></svg>
                    </span>
                    <span>
                        <span class="block text-sm font-bold text-slate-900 dark:text-white">{{ $title }}</span>
                        <span class="mt-0.5 block text-sm text-slate-500 dark:text-slate-400">{{ $desc }}</span>
                    </span>
                </div>
                @endforeach

                <div class="pt-2">
                    <p class="mb-3 text-xs font-semibold uppercase tracking-[0.14em] text-slate-400">Suivez-nous</p>
                    <div class="flex gap-2.5">
                        @foreach(['Facebook', 'Instagram', 'TikTok'] as $social)
                        <a href="#" target="_blank" rel="noopener noreferrer" aria-label="{{ $social }}"
                           class="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-500 transition hover:border-primary-200 hover:text-primary-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400 dark:hover:border-primary-400/30 dark:hover:text-primary-300">
                            {{ strtoupper(substr($social, 0, 2)) }}
                        </a>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- Formulaire --}}
            <div class="lg:col-span-3">
                <div class="lp-card p-6 sm:p-8">
                    @if(session('success'))
                        <div class="mb-6 flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:text-emerald-300">
                            <span class="flex h-7 w-7 flex-shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            </span>
                            Votre message a été envoyé. Nous reviendrons vers vous rapidement !
                        </div>
                    @endif

                    <form method="POST" action="{{ route('contact.send') }}" class="space-y-5">
                        @csrf
                        {{-- Leurres anti-robot : masqués et hors du parcours clavier --}}
                        <div class="hidden" aria-hidden="true">
                            <input type="text" name="website" tabindex="-1" autocomplete="off" value="">
                        </div>
                        <input type="hidden" name="_t" value="{{ \App\Services\AntiSpamService::jetonHorodatage() }}">

                        <div class="grid gap-5 sm:grid-cols-2">
                            <div>
                                <label for="nom" class="lp-label">Votre nom <span class="text-red-400">*</span></label>
                                <input type="text" id="nom" name="nom" required maxlength="100"
                                       value="{{ old('nom') }}"
                                       class="lp-field @error('nom') !border-red-300 @enderror"
                                       placeholder="Aicha Koné">
                                @error('nom') <p class="mt-1.5 text-xs text-red-500">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="email" class="lp-label">Email <span class="text-red-400">*</span></label>
                                <input type="email" id="email" name="email" required maxlength="150"
                                       value="{{ old('email') }}"
                                       class="lp-field @error('email') !border-red-300 @enderror"
                                       placeholder="aicha@exemple.com">
                                @error('email') <p class="mt-1.5 text-xs text-red-500">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <div>
                            <label for="telephone" class="lp-label">Téléphone</label>
                            <input type="tel" id="telephone" name="telephone" maxlength="20"
                                   value="{{ old('telephone') }}"
                                   class="lp-field"
                                   placeholder="+225 07 00 00 00 00">
                        </div>

                        <div>
                            <label for="message" class="lp-label">Message <span class="text-red-400">*</span></label>
                            <textarea id="message" name="message" required minlength="10" maxlength="2000" rows="5"
                                      class="lp-field resize-none @error('message') !border-red-300 @enderror"
                                      placeholder="Décrivez votre question ou besoin...">{{ old('message') }}</textarea>
                            @error('message') <p class="mt-1.5 text-xs text-red-500">{{ $message }}</p> @enderror
                        </div>

                        <button type="submit" class="lp-btn-primary w-full py-3.5 text-base">
                            Envoyer le message
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

</x-landing-layout>
