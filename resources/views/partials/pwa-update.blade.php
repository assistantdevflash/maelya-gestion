{{--
    Mise à jour du Service Worker.

    Objectif : quand une nouvelle version de l'application est déployée,
    l'utilisateur bascule dessus rapidement, sans vider son cache à la main.

    1. Le SW est enregistré avec `updateViaCache: 'none'` → le navigateur
       contourne le cache HTTP pour aller chercher /sw.js.
    2. Vérification d'une nouvelle version : toutes les 30 min, au retour sur
       l'onglet, au retour du réseau et au focus de la fenêtre.
    3. Quand un nouveau SW prend le contrôle (skipWaiting côté sw.js) :
       rechargement automatique silencieux (garde anti-boucle de 15 s).
    4. Si un SW reste « en attente » (waiting) :
         - onglet en arrière-plan → activation + rechargement immédiats ;
         - onglet visible      → bannière discrète « Nouvelle version ».
    5. Clic sur « Télécharger » : la bannière disparaît aussitôt, le SW en
       attente reçoit SKIP_WAITING et la page est rechargée de force. Si, après
       ce rechargement, le SW est encore en attente (activation impossible),
       l'application réinitialise le SW (unregister + caches) une seule fois
       au lieu de réafficher la bannière indéfiniment.
--}}
<script>
(function () {
    if (!('serviceWorker' in navigator)) return;

    var RELOAD_KEY     = 'pwa-last-reload';
    var CLICK_KEY      = 'pwa-click-update';
    var CHECK_INTERVAL = 30 * 60 * 1000; // 30 minutes
    var GARDE_RECHARGEMENT = 15000;      // anti-boucle (rechargement auto)
    var DELAI_CLIC = 10000;              // clic récent + SW encore en attente
    var DELAI_BANNIERE = 600;            // laisse l'auto-activation se faire

    // La page était-elle déjà contrôlée au chargement ? Sert à distinguer une
    // première installation (pas de rechargement) d'une mise à jour.
    var avaitControleur = !!navigator.serviceWorker.controller;
    var rechargementEnCours = false;

    function lire(cle) {
        try { return parseInt(sessionStorage.getItem(cle) || '0', 10) || 0; } catch (e) { return 0; }
    }
    function ecrire(cle) {
        try { sessionStorage.setItem(cle, String(Date.now())); } catch (e) {}
    }

    // ── Réparation manuelle : /?reset-pwa=1 ──
    // Ouvre cette URL si l'application affiche une page blanche ou reste
    // coincée sur une ancienne version : on désinscrit le SW et on vide
    // tous les caches, puis on recharge proprement.
    if (new URLSearchParams(location.search).get('reset-pwa') === '1') {
        (async function () {
            try {
                var regs = await navigator.serviceWorker.getRegistrations();
                await Promise.all(regs.map(function (r) { return r.unregister(); }));
                var keys = await caches.keys();
                await Promise.all(keys.map(function (k) { return caches.delete(k); }));
            } catch (e) {
                console.warn('[PWA] Réinitialisation partielle :', e);
            }
            location.replace(location.origin + location.pathname);
        })();
        return;
    }

    // ── Rechargement ──
    // `force` = clic explicite de l'utilisateur (ou action de l'application) :
    // jamais ignoré. Sans force, une garde de 15 s empêche une boucle.
    // Retourne true si le rechargement a été déclenché.
    function reloadPage(force) {
        if (!force && Date.now() - lire(RELOAD_KEY) < GARDE_RECHARGEMENT) {
            return false;
        }
        ecrire(RELOAD_KEY);
        window.location.reload();
        return true;
    }

    // ── Bannière « nouvelle version disponible » ──
    function montrerBanniere() {
        if (document.getElementById('pwa-update-banner')) return;

        var box = document.createElement('div');
        box.id = 'pwa-update-banner';
        box.className = 'pwa-update';
        box.setAttribute('role', 'status');
        box.innerHTML =
            '<span class="pwa-update__texte">Une nouvelle version est disponible</span>' +
            '<button type="button" id="pwa-update-download" class="pwa-update__bouton">Télécharger</button>';

        document.body.appendChild(box);
        document.getElementById('pwa-update-download')
            .addEventListener('click', activerEtRecharger);
    }

    function masquerBanniere() {
        var box = document.getElementById('pwa-update-banner');
        if (box && box.parentNode) box.parentNode.removeChild(box);
    }

    // ── Réinitialisation forcée (filet de sécurité) ──
    // Un SW qui reste en attente après un clic + rechargement ne peut pas être
    // activé par message : on désinscrit, on vide les caches et on recharge
    // une seule fois — la page réenregistre alors le sw.js frais du serveur.
    function reinitialiserPwa() {
        if (rechargementEnCours) return;
        rechargementEnCours = true;
        masquerBanniere();

        (async function () {
            try {
                var regs = await navigator.serviceWorker.getRegistrations();
                await Promise.all(regs.map(function (r) { return r.unregister(); }));
                var keys = await caches.keys();
                await Promise.all(keys.map(function (k) { return caches.delete(k); }));
            } catch (e) {
                console.warn('[PWA] Réinitialisation partielle :', e);
            }
            reloadPage(true);
        })();
    }

    // ── Clic « Télécharger » / activation d'un SW en attente ──
    function activerEtRecharger() {
        if (rechargementEnCours) return;
        rechargementEnCours = true;

        var bouton = document.getElementById('pwa-update-download');
        if (bouton) {
            bouton.disabled = true;
            bouton.textContent = 'Téléchargement…';
        }
        ecrire(CLICK_KEY);

        var dejaRelance = false;
        function relancer() {
            if (dejaRelance) return;
            dejaRelance = true;
            masquerBanniere();
            reloadPage(true);
        }

        navigator.serviceWorker.addEventListener('controllerchange', relancer, { once: true });

        navigator.serviceWorker.getRegistration().then(function (reg) {
            if (!reg) { relancer(); return; }

            var workers = [reg.waiting, reg.installing].filter(Boolean);
            workers.forEach(function (worker) {
                try { worker.postMessage({ type: 'SKIP_WAITING' }); } catch (e) {}
            });

            // Le worker est déjà actif : plus rien à activer, on recharge.
            if (workers.length === 0) relancer();
        }).catch(function () { relancer(); });

        // Filet de sécurité : le bouton ne doit jamais rester sans effet.
        setTimeout(relancer, 1500);
    }

    // ── Une nouvelle version est prête (SW en attente) ──
    function nouvelleVersionPrete() {
        if (rechargementEnCours) return;

        // Personne ne regarde l'écran → activation et rechargement immédiats.
        if (document.visibilityState === 'hidden') {
            activerEtRecharger();
            return;
        }

        // Court délai : un SW qui appelle skipWaiting s'active tout seul dans
        // la foulée (controllerchange recharge la page) ; inutile de faire
        // clignoter la bannière dans ce cas.
        setTimeout(function () {
            if (!rechargementEnCours) montrerBanniere();
        }, DELAI_BANNIERE);
    }

    navigator.serviceWorker.register('/sw.js', {
        scope: '/',
        // Indispensable : sans ça le navigateur peut servir un /sw.js
        // vieux de plusieurs mois (Cache-Control immutable côté serveur).
        updateViaCache: 'none',
    }).then(function (reg) {
        // Un SW attend déjà (installation terminée pendant une autre visite).
        if (reg.waiting && navigator.serviceWorker.controller) {
            // L'utilisateur vient de cliquer et le SW est toujours là : le
            // message SKIP_WAITING n'a pas abouti. On réinitialise pour de bon
            // au lieu de réafficher la bannière en boucle.
            if (Date.now() - lire(CLICK_KEY) < DELAI_CLIC) {
                reinitialiserPwa();
                return;
            }
            nouvelleVersionPrete();
        }

        reg.addEventListener('updatefound', function () {
            var nouveau = reg.installing;
            if (!nouveau) return;

            function etat() {
                // « installed » + contrôleur existant = mise à jour, pas une
                // première installation.
                if (nouveau.state === 'installed' && navigator.serviceWorker.controller) {
                    nouvelleVersionPrete();
                }
            }

            nouveau.addEventListener('statechange', etat);
            // Le worker a pu atteindre « installed » avant l'attachement de
            // l'écouteur (installation très rapide) : on vérifie tout de suite.
            etat();
        });

        // Vérifications régulières
        setInterval(function () { reg.update().catch(function () {}); }, CHECK_INTERVAL);
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') reg.update().catch(function () {});
        });
        window.addEventListener('online', function () { reg.update().catch(function () {}); });
        window.addEventListener('focus',  function () { reg.update().catch(function () {}); });
    }).catch(function (err) {
        console.warn('[PWA] Échec enregistrement SW :', err);
    });

    // Un nouveau SW prend le contrôle (skipWaiting dans sw.js, ou SKIP_WAITING).
    navigator.serviceWorker.addEventListener('controllerchange', function () {
        if (rechargementEnCours) return;   // le clic gère son propre rechargement
        if (!avaitControleur) return;      // première installation : rien à faire

        // Mise à jour silencieuse : recharger pour exécuter le nouveau code.
        // Si la garde anti-boucle diffère le rechargement, on propose la
        // bannière : l'utilisateur la déclenchera (rechargement forcé).
        if (!reloadPage()) {
            montrerBanniere();
        }
    });
})();
</script>
