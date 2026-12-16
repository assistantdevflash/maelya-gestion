{{-- Téléchargement d'un QR code en PNG (fiche de menu, §3.12 de
     docs/MODULE-METIER-RESTAURANT.md).

     L'image vient d'un générateur externe (api.qrserver.com) : sur une URL
     cross-origin, les navigateurs ignorent l'attribut `download` d'un lien.
     On récupère donc l'image en Blob (CORS autorisé par le service) puis on
     déclenche un vrai téléchargement nommé ; si la requête échoue (hors ligne,
     service indisponible), on ouvre l'image dans un nouvel onglet. --}}
<script>
window.maelyaTelechargerQr = function (url, nom) {
    fetch(url, { mode: 'cors' })
        .then(function (reponse) {
            if (! reponse.ok) throw new Error('QR indisponible');
            return reponse.blob();
        })
        .then(function (blob) {
            var lien = document.createElement('a');
            var objet = URL.createObjectURL(blob);
            lien.href = objet;
            lien.download = nom;
            document.body.appendChild(lien);
            lien.click();
            lien.remove();
            setTimeout(function () { URL.revokeObjectURL(objet); }, 1000);
        })
        .catch(function () {
            window.open(url, '_blank', 'noopener');
        });
};
</script>
