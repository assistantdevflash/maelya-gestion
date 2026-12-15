@auth
{{-- Son de « nouvelle commande » (boutique en ligne, y compris les commandes
     en ligne du restaurant). Deux déclencheurs :
       1. le service worker, qui relaie chaque push reçu aux onglets ouverts
          (message `maelya:notification-son`) ;
       2. le compteur de commandes « nouvelle » (polling 15 s), utile quand
          les notifications push ne sont pas autorisées.
     Le son système de la notification (Android/iOS) reste celui de l'appareil :
     le navigateur n'expose aucun réglage de son personnalisé. --}}
<audio id="maelya-son-commande" src="{{ asset('sounds/nouvelle-commande.wav') }}" preload="auto" aria-hidden="true"></audio>
<script>
(function () {
    const audio = document.getElementById('maelya-son-commande');
    if (! audio) return;

    const URL_COMPTEUR = @json(route('dashboard.boutique.commandes.count-nouvelles'));
    // Clé par établissement : deux établissements ouverts dans le même
    // navigateur ne se marchent pas dessus.
    const CLE = 'maelya_commandes_vues_' + @json((string) session('current_institut_id', auth()->user()->institut_id ?? ''));

    let dernier = null;
    let dernierSon = 0;
    let enAttente = false;

    // Reprend le dernier compteur vu : une commande arrivée pendant la
    // navigation entre deux pages déclenche le son à la vérification suivante.
    try {
        const memo = JSON.parse(sessionStorage.getItem(CLE) || 'null');
        if (memo && typeof memo.count === 'number') dernier = memo.count;
    } catch (e) {}

    function memoriser(n) {
        try { sessionStorage.setItem(CLE, JSON.stringify({ count: n })); } catch (e) {}
    }

    function jouer() {
        const maintenant = Date.now();
        // Anti-doublon : le push et le polling peuvent signaler la même commande.
        if (maintenant - dernierSon < 4000) return;
        dernierSon = maintenant;

        audio.currentTime = 0;
        const lecture = audio.play();
        if (lecture && lecture.catch) {
            // Autoplay refusé tant qu'aucun geste n'a eu lieu : on rejouera
            // au premier clic / touche de l'utilisateur.
            lecture.catch(() => { enAttente = true; });
        }
    }

    // Déverrouille la lecture au premier geste (règle d'autoplay des
    // navigateurs, stricte sur Safari/iOS) : sans cela, tout `play()`
    // déclenché plus tard est refusé silencieusement.
    function deverrouiller() {
        try {
            audio.muted = true;
            const lecture = audio.play();
            const fin = () => {
                audio.pause();
                audio.currentTime = 0;
                audio.muted = false;
                if (enAttente) { enAttente = false; jouer(); }
            };
            if (lecture && lecture.then) {
                lecture.then(fin).catch(() => { audio.muted = false; });
            } else {
                fin();
            }
        } catch (e) {
            audio.muted = false;
        }
        document.removeEventListener('pointerdown', deverrouiller);
        document.removeEventListener('keydown', deverrouiller);
    }
    document.addEventListener('pointerdown', deverrouiller);
    document.addEventListener('keydown', deverrouiller);

    // Push reçu pendant que l'application est ouverte.
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.addEventListener('message', function (event) {
            if (event.data && event.data.type === 'maelya:notification-son') jouer();
        });
    }

    // Restaurant : badge compteur de l'entrée « Commandes » de la sidebar.
    // Le compteur serveur (rendu à l'ouverture de la page) est rafraîchi à
    // chaque passage, dans les deux sens : une nouvelle commande fait
    // apparaître le badge, son acceptation le fait disparaître.
    function majBadgeCommandes(n) {
        const badge = document.querySelector('[data-sidebar-badge-commandes]');
        if (! badge || n === null || n === undefined) return;
        badge.textContent = n > 99 ? '99+' : String(n);
        badge.classList.toggle('hidden', n <= 0);
    }

    // Polling de secours : sans abonnement push (permission refusée, navigateur
    // sans Push), le compteur des commandes « nouvelle » sert de déclencheur.
    async function verifier() {
        try {
            const res = await fetch(URL_COMPTEUR, {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
            });
            if (! res.ok) return;
            const data = await res.json();
            const n = Number(data.count) || 0;

            if (dernier !== null && n > dernier) jouer();

            dernier = n;
            memoriser(n);
            majBadgeCommandes(data.restaurant);
        } catch (e) { /* hors ligne : nouvel essai au prochain tour */ }
    }

    verifier();
    setInterval(verifier, 15000);
})();
</script>
@endauth
