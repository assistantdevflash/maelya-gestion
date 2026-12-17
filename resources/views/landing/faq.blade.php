<x-landing-layout :title="$title ?? null" :meta-description="$metaDescription ?? null">

{{-- ═══ EN-TÊTE ═══ --}}
<section class="relative overflow-hidden bg-white dark:bg-slate-950">
    <div class="pointer-events-none absolute inset-0" aria-hidden="true">
        <div class="absolute -top-24 right-[-10%] h-[400px] w-[400px] rounded-full bg-primary-100/70 blur-3xl dark:bg-primary-500/10"></div>
        <div class="absolute bottom-[-30%] left-[-10%] h-[320px] w-[320px] rounded-full bg-secondary-100/50 blur-3xl dark:bg-secondary-500/10"></div>
    </div>

    <div class="lp-container relative pb-14 pt-16 text-center sm:pb-16 sm:pt-24">
        <div class="lp-fade-up mx-auto max-w-2xl">
            <span class="lp-eyebrow">FAQ</span>
            <h1 class="lp-h1 mt-5">
                Tout ce que vous <span class="text-primary-600 dark:text-primary-400">voulez savoir</span>
            </h1>
            <p class="lp-lead mt-5">
                Vous ne trouvez pas votre réponse ? <a href="{{ route('contact') }}" class="lp-link underline underline-offset-4">Contactez-nous</a>
            </p>
        </div>
    </div>
</section>

{{-- ═══ QUESTIONS FRÉQUENTES ═══ --}}
<section class="lp-section border-t border-slate-200/70 dark:border-slate-800/70">
    <div class="lp-container">
        <div class="mx-auto max-w-3xl">


            @php
            $categories = [
                ['Démarrage & Inscription', 'bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-300', 'M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z', [
                    ['Est-ce que je peux essayer gratuitement ?', 'Oui ! À l\'inscription, vous bénéficiez de <strong>14 jours d\'essai gratuit</strong> avec accès à toutes les fonctionnalités de base. Pendant cet essai, la limite est de <strong>1 employé(e)</strong>. Après cette période, choisissez un plan payant pour continuer.'],
                    ['Comment créer mon compte ?', 'Cliquez sur « Créer mon compte », renseignez votre nom, email, mot de passe et les informations de votre établissement (nom, ville). Votre compte sera actif immédiatement avec la période d\'essai gratuit de 14 jours.'],
                    ['Combien de temps prend la configuration ?', 'Moins de 2 minutes ! Après l\'inscription, ajoutez vos prestations, vos produits et invitez votre équipe. L\'interface est intuitive, aucune formation n\'est nécessaire.'],
                ]],
                ['Abonnements & Paiement', 'bg-secondary-50 text-secondary-600 dark:bg-secondary-500/10 dark:text-secondary-300', 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z', [
                    ['Quels sont les plans disponibles ?', 'Nous proposons 5 plans :<br>• <strong>Essai gratuit</strong> — 0 FCFA/mois (14 jours, 1 employé, toutes les fonctionnalités)<br>• <strong>Premium</strong> — 4 900 FCFA/mois (1 établissement, jusqu\'à 3 employés, caisse illimitée, agenda & RDV, stock)<br>• <strong>Premium+</strong> — 9 900 FCFA/mois (jusqu\'à 3 établissements, jusqu\'à 10 employés par établissement, vente à crédit & échéanciers)<br>• <strong>Ultra</strong> — 24 900 FCFA/mois (établissements illimités, employés illimités, toutes les fonctionnalités)<br>Des réductions sont disponibles : <strong>−10% en annuel</strong> et <strong>−20% en triennal</strong>.'],
                    ['Comment fonctionne le paiement ?', 'Le paiement se fait par <strong>transfert Mobile Money</strong> (Orange Money, Wave, MTN Money). Vous envoyez le montant, joignez la référence ou capture de la transaction, et notre équipe valide votre abonnement sous 24h.'],
                    ['Que se passe-t-il si mon abonnement expire ?', 'Votre accès sera <strong>restreint</strong> : vous ne pourrez plus enregistrer de nouvelles ventes, ajouter des clients ou modifier vos données. Pour reprendre l\'activité complète, il suffit de <strong>renouveler votre abonnement</strong>.'],
                    ['Puis-je changer de plan ?', 'Oui ! Vous pouvez <strong>passer à un plan supérieur</strong> (mise à niveau) à tout moment depuis la page « Plans ». La rétrogradation vers un plan inférieur n\'est pas disponible.'],
                ]],
                ['Fonctionnalités', 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-300', 'M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z', [
                    ['Combien d\'employés puis-je ajouter ?', 'Cela dépend de votre plan :<br>• <strong>Essai gratuit</strong> : 1 employé<br>• <strong>Premium</strong> : jusqu\'à 3 employés<br>• <strong>Premium+</strong> : jusqu\'à 10 employés par établissement (3 établissements max)<br>• <strong>Ultra</strong> : employés illimités<br>Chaque membre de l\'équipe a ses propres identifiants et un accès limité selon votre configuration.'],
                    ['L\'application fonctionne-t-elle sur mobile ?', 'Oui ! Maëlya Gestion est conçue <strong>mobile-first</strong>. L\'interface est entièrement responsive et optimisée pour une utilisation confortable sur smartphone Android ou iPhone, même avec un petit écran.'],
                    ['Comment imprimer les tickets de caisse ?', 'Connectez une imprimante thermique Bluetooth ou WiFi à votre appareil. Maëlya Gestion génère des <strong>tickets en PDF</strong> que vous pouvez imprimer en un clic. Compatible avec la plupart des imprimantes de caisse.'],
                    ['Puis-je gérer plusieurs établissements ?', 'Oui, avec les plans <strong>Premium+</strong> (jusqu\'à 3 établissements) ou <strong>Ultra</strong> (établissements illimités) ! Vous pouvez créer et gérer plusieurs établissements depuis le même compte, chacun avec ses propres employés, produits et statistiques.'],
                    ['Puis-je vendre mes produits en ligne ?', 'Oui ! Avec le module <strong>Boutique en ligne</strong> (option à 3 900 F/mois), vos clientes peuvent commander vos produits directement depuis une page web dédiée. Vous gérez les commandes depuis le dashboard : accepter, préparer, livrer. Frais et zones de livraison personnalisables.'],
                    ['Comment créer des devis et factures ?', 'Le module <strong>Devis & Factures</strong> (disponible dès Premium+) vous permet de créer des devis professionnels en quelques clics. Choisissez parmi vos prestations et produits, ajoutez remises et TVA, puis partagez un PDF par WhatsApp ou email. Transformez un devis accepté en facture en un clic, et suivez les paiements.'],
                ]],
                ['Technique & Sécurité', 'bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-300', 'M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z', [
                    ['Mes données sont-elles en sécurité ?', 'Absolument. Toutes les communications sont <strong>chiffrées en HTTPS</strong>. Vos données sont hébergées sur des serveurs sécurisés et ne sont <strong>jamais partagées avec des tiers</strong>. Des sauvegardes automatiques protègent vos informations.'],
                    ['L\'application fonctionne-t-elle sans internet ?', 'Une connexion internet est nécessaire pour utiliser Maëlya Gestion. Cependant, l\'application est <strong>optimisée pour les connexions modestes</strong>. Les pages sont légères et rapides à charger.'],
                    ['Dans quelle langue est l\'application ?', 'L\'application est <strong>100% en francais</strong>. Tous les menus, messages, rapports et documents sont en francais pour faciliter l\'utilisation par les etablissements de service.'],
                ]],
            ];
            @endphp

            <div class="space-y-10" x-data="{ openItem: null }">
                @foreach($categories as $catIdx => [$catTitle, $tint, $icon, $questions])
                <div>
                    <div class="mb-5 flex items-center gap-3">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl {{ $tint }}">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="{{ $icon }}"/></svg>
                        </span>
                        <h2 class="text-lg font-bold text-slate-900 dark:text-white">{{ $catTitle }}</h2>
                    </div>

                    <div class="space-y-3">
                        @foreach($questions as $qIdx => [$q, $a])
                        @php $key = $catIdx . '_' . $qIdx; @endphp
                        <div class="lp-card overflow-hidden p-0">
                            <button type="button"
                                class="flex w-full items-center justify-between gap-4 px-5 py-4 text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/40"
                                @click="openItem === '{{ $key }}' ? openItem = null : openItem = '{{ $key }}'"
                                :aria-expanded="openItem === '{{ $key }}'"
                            >
                                <span class="pr-2 text-sm font-semibold text-slate-900 dark:text-white">{{ $q }}</span>
                                <span class="flex h-7 w-7 flex-shrink-0 items-center justify-center rounded-lg transition-colors"
                                      :class="openItem === '{{ $key }}' ? 'bg-primary-50 text-primary-600 dark:bg-primary-500/15 dark:text-primary-300' : 'bg-slate-100 text-slate-400 dark:bg-slate-800 dark:text-slate-400'">
                                    <svg class="h-4 w-4 transition-transform duration-200"
                                         :class="openItem === '{{ $key }}' ? 'rotate-180' : ''"
                                         fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </span>
                            </button>
                            <div
                                x-show="openItem === '{{ $key }}'"
                                x-cloak
                                x-transition:enter="transition ease-out duration-200"
                                x-transition:enter-start="opacity-0 -translate-y-1"
                                x-transition:enter-end="opacity-100 translate-y-0"
                                x-transition:leave="transition ease-in duration-150"
                                x-transition:leave-start="opacity-100"
                                x-transition:leave-end="opacity-0 -translate-y-1"
                                class="px-5 pb-5"
                            >
                                <div class="border-t border-slate-100 pt-4 text-sm leading-relaxed text-slate-600 dark:border-slate-800 dark:text-slate-300">{!! $a !!}</div>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
                @endforeach
            </div>
        </div>

        {{-- Autre question : panneau discret --}}
        <div class="lp-cta-panel mx-auto mt-16 max-w-3xl">
            <div class="pointer-events-none absolute -top-24 right-[-10%] h-64 w-64 rounded-full bg-primary-200/40 blur-3xl dark:bg-primary-500/10" aria-hidden="true"></div>
            <div class="relative">
                <h2 class="lp-h2">Vous avez une autre question ?</h2>
                <p class="lp-lead mx-auto mt-3 max-w-md">Notre équipe vous répond sous 24 heures.</p>
                <div class="mt-7 flex flex-col justify-center gap-3 sm:flex-row">
                    <a href="{{ route('contact') }}" class="lp-btn-primary px-6 py-3 text-base">
                        Nous contacter
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                    </a>
                    <a href="{{ route('inscription') }}" class="lp-btn-secondary px-6 py-3 text-base">Créer mon compte</a>
                </div>
            </div>
        </div>
    </div>
</section>

@push('jsonld')
<script type="application/ld+json">
{
    "@@context": "https://schema.org",
    "@@type": "FAQPage",
    "mainEntity": [
        @php $allQuestions = collect($categories)->flatMap(fn($c) => collect($c[3])); @endphp
        @foreach($allQuestions as $i => $qa)
        {
            "@@type": "Question",
            "name": @json($qa[0]),
            "acceptedAnswer": {
                "@@type": "Answer",
                "text": @json(strip_tags($qa[1]))
            }
        }@if(!$loop->last),@endif
        @endforeach
    ]
}
</script>
@endpush

</x-landing-layout>
