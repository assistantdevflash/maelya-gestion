{{-- Fenêtre de confirmation personnalisée (remplace window.confirm) --}}
<div id="maelya-confirm" class="fixed inset-0 z-[60] hidden items-center justify-center p-4"
     style="background: rgba(15,23,42,0.55);">
    <div class="w-full max-w-sm rounded-2xl bg-white dark:bg-slate-800 shadow-2xl overflow-hidden"
         role="dialog" aria-modal="true" aria-labelledby="maelya-confirm-titre">
        <div class="px-5 pt-5 pb-4">
            <div class="flex items-start gap-3">
                <div id="maelya-confirm-icone"
                     class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0 bg-red-100 text-red-600 dark:bg-red-900/30 dark:text-red-300">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <h3 id="maelya-confirm-titre" class="text-base font-semibold text-gray-900 dark:text-white">Confirmation</h3>
                    <p id="maelya-confirm-message" class="mt-1 text-sm text-gray-500 dark:text-slate-400"></p>
                </div>
            </div>
        </div>
        <div class="flex items-center justify-end gap-2 px-5 py-3.5 bg-gray-50 dark:bg-slate-800/60 border-t border-gray-100 dark:border-slate-700">
            <button type="button" id="maelya-confirm-annuler"
                    class="inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 transition dark:bg-slate-700 dark:text-gray-200 dark:border-slate-600 dark:hover:bg-slate-600">
                Annuler
            </button>
            <button type="button" id="maelya-confirm-ok" class="btn-danger text-sm">Confirmer</button>
        </div>
    </div>
</div>

<script>
    (function () {
        if (window.maelyaConfirm) return;

        var resolution = null;
        var dernierFocus = null;

        function racine() {
            return document.getElementById('maelya-confirm');
        }

        function fermer(resultat) {
            var el = racine();
            if (el) {
                el.classList.add('hidden');
                el.classList.remove('flex');
            }
            document.documentElement.style.removeProperty('overflow');

            if (dernierFocus && typeof dernierFocus.focus === 'function') {
                dernierFocus.focus();
                dernierFocus = null;
            }

            if (resolution) {
                resolution(resultat);
                resolution = null;
            }
        }

        window.maelyaConfirm = function (message, options) {
            options = options || {};

            var el = racine();

            // Repli si le partial n'est pas présent sur la page.
            if (!el) {
                return Promise.resolve(window.confirm(message));
            }

            var danger = options.danger !== false;
            var bouton = document.getElementById('maelya-confirm-ok');
            var icone = document.getElementById('maelya-confirm-icone');

            document.getElementById('maelya-confirm-titre').textContent = options.titre || 'Confirmation';
            document.getElementById('maelya-confirm-message').textContent = message || '';
            bouton.textContent = options.confirmer || 'Confirmer';

            bouton.classList.toggle('btn-danger', danger);
            bouton.classList.toggle('btn-primary', !danger);
            icone.classList.toggle('bg-red-100', danger);
            icone.classList.toggle('text-red-600', danger);
            icone.classList.toggle('bg-amber-100', !danger);
            icone.classList.toggle('text-amber-600', !danger);

            dernierFocus = document.activeElement;
            el.classList.remove('hidden');
            el.classList.add('flex');
            document.documentElement.style.overflow = 'hidden';

            setTimeout(function () { bouton.focus(); }, 30);

            return new Promise(function (resolve) {
                resolution = resolve;
            });
        };

        document.addEventListener('click', function (e) {
            if (!resolution) return;

            if (e.target.closest('#maelya-confirm-ok')) {
                fermer(true);
            } else if (e.target.closest('#maelya-confirm-annuler')) {
                fermer(false);
            } else if (e.target.id === 'maelya-confirm') {
                fermer(false);
            }
        });

        document.addEventListener('keydown', function (e) {
            if (!resolution) return;

            if (e.key === 'Escape') {
                e.preventDefault();
                fermer(false);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                fermer(true);
            }
        });

        // Confirmations déclaratives : attribut data-confirm sur le formulaire.
        //
        // Écoute en phase de CAPTURE : resources/js/app.js branche lui aussi un
        // listener `submit` sur document (barre de progression + bouton
        // désactivé + spinner). Sans `stopPropagation`, une annulation
        // laisserait la page en chargement indéfini, bouton bloqué.
        document.addEventListener('submit', function (e) {
            var form = e.target;

            if (!form.matches || !form.matches('form[data-confirm]')) return;

            // Deuxième passage : l'utilisateur a confirmé. On laisse l'événement
            // aller jusqu'à app.js pour l'état de chargement habituel.
            if (form.dataset.confirme === '1') {
                delete form.dataset.confirme;
                return;
            }

            e.preventDefault();
            e.stopPropagation();

            var submitter = e.submitter || null;

            window.maelyaConfirm(form.dataset.confirm, {
                titre: form.dataset.confirmTitre || undefined,
                confirmer: form.dataset.confirmBouton || undefined,
                danger: form.dataset.confirmDanger !== 'false',
            }).then(function (ok) {
                if (!ok) return;

                form.dataset.confirme = '1';

                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit(submitter || undefined);
                } else {
                    form.submit();
                }
            });
        }, true);
    })();
</script>
