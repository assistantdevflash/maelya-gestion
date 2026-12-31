<?php

use App\Http\Controllers\LandingController;
use App\Http\Controllers\Dashboard\CodeReductionController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Dashboard\ClientController;
use App\Http\Controllers\Dashboard\PrestationController;
use App\Http\Controllers\Dashboard\CategoriePrestationController;
use App\Http\Controllers\Dashboard\CategorieProduitController;
use App\Http\Controllers\Dashboard\ProduitController;
use App\Http\Controllers\Dashboard\VenteController;
use App\Http\Controllers\Dashboard\StockController;
use App\Http\Controllers\Dashboard\FinanceController;
use App\Http\Controllers\Dashboard\AbonnementController;
use App\Http\Controllers\Dashboard\EmployeController;
use App\Http\Controllers\Dashboard\MesInstitutsController;
use App\Http\Controllers\Dashboard\ParrainageController;
use App\Http\Controllers\Dashboard\FideliteController;
use App\Http\Controllers\Dashboard\ProfilController;
use App\Http\Controllers\Dashboard\AuditLogController;
use App\Http\Controllers\Dashboard\RdvController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminInstitutController;
use App\Http\Controllers\Admin\AdminAbonnementController;
use App\Http\Controllers\Admin\AdminPlanController;
use App\Http\Controllers\Admin\AdminConfigController;
use App\Http\Controllers\Admin\AdminMessageController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AdminOffreController;
use App\Http\Controllers\Admin\AdminCommercialController;
use App\Http\Controllers\Admin\AdminEmailController;
use App\Http\Controllers\Admin\AdminLogsController;
use App\Http\Controllers\Admin\AdminPushDebugController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\Commercial\CommercialController;
use App\Http\Controllers\Auth\InscriptionController;
use App\Http\Controllers\VitrineController;
use App\Http\Controllers\BoutiqueController;
use App\Http\Controllers\Dashboard\BoutiqueConfigController;
use App\Http\Controllers\Dashboard\CommandeController;
use App\Http\Controllers\Dashboard\Pressing\PressingDepotController;
use App\Http\Controllers\Dashboard\Pressing\PressingRetraitController;
use App\Http\Controllers\Dashboard\Pressing\PressingStatistiqueController;
use App\Http\Controllers\Dashboard\Pressing\PressingTarifController;
use App\Http\Controllers\PressingPublicController;
use Illuminate\Support\Facades\Route;

// ─── Landing Page ─────────────────────────────────────────────────────────────
Route::get('/', [LandingController::class, 'index'])->name('home');

// ─── Push Notifications ───────────────────────────────────────────────────────
Route::middleware('auth')->group(function () {
    Route::post('/push/subscribe',   [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::post('/push/unsubscribe', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');
    Route::get('/notifications', [\App\Http\Controllers\NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/tout-lire', [\App\Http\Controllers\NotificationController::class, 'toutLire'])->name('notifications.tout-lire');
});
Route::get('/a-propos', [LandingController::class, 'apropos'])->name('about');
Route::get('/faq', [LandingController::class, 'faq'])->name('faq');
Route::get('/contact', [LandingController::class, 'contact'])->name('contact');
Route::post('/contact', [LandingController::class, 'sendContact'])->name('contact.send')->middleware('throttle:contact');
Route::get('/mentions-legales', [LandingController::class, 'mentionsLegales'])->name('mentions');
Route::get('/sitemap.xml', [LandingController::class, 'sitemap'])->name('sitemap');

// ─── Pages « secteur » : une page publique par type d'établissement actif ─────
// Le slug vient du code du type géré depuis l'espace super admin.
Route::get('/logiciel-de-gestion/{slug}', [LandingController::class, 'secteur'])->name('secteur');

// ─── Vitrine publique des établissements ──────────────────────────────────────
Route::get('/e/{slug}', [VitrineController::class, 'show'])->name('vitrine.show');
Route::post('/e/{slug}/reserver', [VitrineController::class, 'reserver'])->name('vitrine.reserver');

// ─── Fiche de menu publique d'un restaurant (QR code de la carte, §3.12) ─────
// Le préfixe de nom `public.` exclut la page du scope multi-tenant : un gérant
// connecté qui scanne son propre QR code doit voir la même carte qu'un client.
Route::get('/menu/{slug}', [\App\Http\Controllers\MenuPublicController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('public.menu');

// ─── Boutique en ligne publique ──────────────────────────────────────────────
Route::prefix('shop')->name('shop.')->group(function () {
    Route::get('/{slug}', [BoutiqueController::class, 'index'])->name('index');
    Route::get('/{slug}/produit/{id}', [BoutiqueController::class, 'produit'])->name('produit');
    // Conditions de commande (CGV simplifiées) : la page était absente et le
    // champ `boutique_conditions` n'était affiché nulle part.
    Route::get('/{slug}/conditions', [BoutiqueController::class, 'conditions'])->name('conditions');
    // Compte client optionnel (lien magique, sans mot de passe).
    Route::get('/{slug}/compte', [BoutiqueController::class, 'compte'])->name('compte.index');
    Route::post('/{slug}/compte/lien', [BoutiqueController::class, 'compteLien'])
        ->middleware('throttle:5,1')
        ->name('compte.lien');
    Route::get('/{slug}/compte/entrer/{client}', [BoutiqueController::class, 'compteEntrer'])
        ->middleware('signed')
        ->name('compte.entrer');
    Route::post('/{slug}/compte/deconnexion', [BoutiqueController::class, 'compteDeconnexion'])
        ->name('compte.deconnexion');

    // Newsletter (opt-in) et capture de panier abandonné.
    Route::post('/{slug}/newsletter', [BoutiqueController::class, 'newsletterInscrire'])
        ->middleware('throttle:10,1')
        ->name('newsletter.inscrire');
    Route::get('/{slug}/newsletter/desinscrire', [BoutiqueController::class, 'newsletterDesinscrire'])
        ->middleware('signed')
        ->name('newsletter.desinscrire');
    Route::get('/{slug}/panier/{token}', [BoutiqueController::class, 'restaurerPanier'])->name('panier.restaurer');
    Route::post('/{slug}/panier-abandonne', [BoutiqueController::class, 'panierAbandonne'])
        ->middleware('throttle:10,1')
        ->name('panier-abandonne');

    // SEO : catégorie et fiche produit par slug, sitemap.
    Route::get('/{slug}/c/{categorieSlug}', [BoutiqueController::class, 'categorie'])->name('categorie');
    Route::get('/{slug}/sitemap.xml', [BoutiqueController::class, 'sitemap'])->name('sitemap');

    // Alerte de retour en stock (e-mail unique).
    Route::post('/{slug}/produit/{id}/alerte-stock', [BoutiqueController::class, 'alerteStock'])
        ->middleware('throttle:5,1')
        ->name('alerte-stock');

    // Favoris (liste conservée dans le navigateur) et lecture JSON du panier.
    Route::get('/{slug}/favoris', [BoutiqueController::class, 'favoris'])->name('favoris');
    Route::get('/{slug}/produits.json', [BoutiqueController::class, 'produitsJson'])->name('produits.json');

    // « Commander à nouveau » : lien signé, lecture seule.
    Route::get('/{slug}/commande/{numero}/panier', [BoutiqueController::class, 'recommander'])
        ->middleware('signed')
        ->name('recommander');

    // Formulaire d'avis prérempli, atteint depuis le suivi d'une commande
    // livrée : le lien est signé (le numéro de commande est devinable).
    Route::get('/{slug}/produit/{id}/avis', [BoutiqueController::class, 'formulaireAvis'])
        ->middleware('signed')
        ->name('avis.form');

    // Avis produit (modération a priori) : seuls les clients ayant une
    // commande livrée du produit peuvent déposer un avis.
    Route::post('/{slug}/produit/{id}/avis', [BoutiqueController::class, 'storeAvis'])
        ->middleware('throttle:5,1')
        ->name('avis.store');

    // Code promo du panier (AJAX) : vérification avant l'envoi de la commande.
    Route::post('/{slug}/code-promo', [BoutiqueController::class, 'codePromo'])
        ->middleware('throttle:30,1')
        ->name('code-promo');

    // Suggestions de recherche (AJAX) : lecture seule, throttle généreux.
    Route::get('/{slug}/suggestions', [BoutiqueController::class, 'suggestions'])
        ->middleware('throttle:60,1')
        ->name('suggestions');
    Route::get('/{slug}/commander', [BoutiqueController::class, 'commanderForm'])->name('commander.form');
    Route::post('/{slug}/commander', [BoutiqueController::class, 'commander'])
        ->middleware('throttle:10,1')
        ->name('commander');
    // Lien signé : le numéro de commande est séquentiel, donc devinable.
    // Sans signature, n'importe qui pouvait énumérer les commandes des clients.
    Route::get('/{slug}/commande/{numero}', [BoutiqueController::class, 'suivreCommande'])
        ->middleware('signed')
        ->name('suivi');

    // Retrouver ses liens de suivi (client sans compte) : rien n'est affiché
    // à l'écran, les liens partent sur l'email enregistré.
    Route::get('/{slug}/mes-commandes', [BoutiqueController::class, 'formulaireCommandes'])
        ->name('commandes.form');
    Route::post('/{slug}/mes-commandes', [BoutiqueController::class, 'envoyerLiensCommandes'])
        ->middleware('throttle:5,1')
        ->name('commandes.envoyer');

    // Le client peut annuler sa commande tant qu'elle n'est pas acceptée/livrée.
    Route::post('/{slug}/commande/{numero}/annuler', [BoutiqueController::class, 'annulerParClient'])
        ->middleware('signed')
        ->name('annuler');

    // Retour du prestataire de paiement (lien signé, etat = succes|echec)
    Route::get('/{slug}/commande/{numero}/paiement/{etat}', [BoutiqueController::class, 'retourPaiement'])
        ->middleware('signed')
        ->name('paiement.retour');
});

// ─── Logging événements Facebook (navigateur → serveur) ──────────────────────
Route::post('/fb-event/{slug}', [\App\Http\Controllers\FacebookEventController::class, 'log'])->name('fb.event.log');


// ─── Avis client public (sondage post-visite) ────────────────────────────────
Route::get('/avis/{token}', [\App\Http\Controllers\AvisPublicController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('public.avis.show');
Route::post('/avis/{token}', [\App\Http\Controllers\AvisPublicController::class, 'submit'])
    ->middleware('throttle:10,1')
    ->name('public.avis.submit');

// ─── Carte fidélité publique (QR partageable) ────────────────────────────────
Route::get('/carte/{token}', [\App\Http\Controllers\CarteFideliteController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('public.carte-fidelite');

// ─── Ticket PDF public (lien partageable, accès par UUID) ─────────────────────
Route::get('/ticket/{id}', [VenteController::class, 'ticketPdfPublic'])
    ->middleware('throttle:30,1')
    ->name('ticket.public');

// ─── Fiche crédit PDF publique (lien signé, non falsifiable) ────────────────
Route::get('/fiche-credit/{id}', [\App\Http\Controllers\Dashboard\CreditController::class, 'fichePdfPublic'])
    ->middleware(['signed', 'throttle:30,1'])
    ->name('credit.fiche.public');

// ─── Suivi de crédit public pour le client (lien signé) ──────────────────
Route::get('/suivi-credit/{id}', [\App\Http\Controllers\CreditPublicController::class, 'show'])
    ->middleware(['signed', 'throttle:60,1'])
    ->name('credit.suivi.public');

// ─── Devis PDF public (lien partageable, accès par UUID) ─────────────────────
Route::get('/devis/{id}/{token?}', [\App\Http\Controllers\Dashboard\DevisController::class, 'pdfPublic'])
    ->middleware('throttle:30,1')
    ->name('devis.public');

// ─── Facture PDF publique (lien partageable, accès par UUID) ─────────────────
Route::get('/facture/{id}/{token?}', [\App\Http\Controllers\Dashboard\FactureController::class, 'pdfPublic'])
    ->middleware('throttle:30,1')
    ->name('facture.public');

// ─── Pressing : ticket de dépôt et suivi public (liens signés) ──────────────
// Le dépôt n'appartient à aucun compte : la signature empêche l'énumération.
Route::get('/pressing/ticket/{depot}', [PressingPublicController::class, 'ticket'])
    ->middleware(['signed', 'throttle:30,1'])
    ->name('pressing.ticket.public');
Route::get('/pressing/suivi/{depot}', [PressingPublicController::class, 'suivi'])
    ->middleware(['signed', 'throttle:60,1'])
    ->name('pressing.suivi.public');

// ─── Lavage auto : ticket et suivi public (liens signés) ────────────────────
Route::get('/lavage/ticket/{passage}', [\App\Http\Controllers\LavagePublicController::class, 'ticket'])
    ->middleware(['signed', 'throttle:30,1'])
    ->name('lavage.ticket.public');
Route::get('/lavage/suivi/{passage}', [\App\Http\Controllers\LavagePublicController::class, 'suivi'])
    ->middleware(['signed', 'throttle:60,1'])
    ->name('lavage.suivi.public');
Route::get('/lavage/carnet/{abonnement}', [\App\Http\Controllers\LavagePublicController::class, 'carnet'])
    ->middleware(['signed', 'throttle:60,1'])
    ->name('lavage.carnet.public');

// ─── Inscription personnalisée (remplace Breeze) ─────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/inscription', [InscriptionController::class, 'index'])->name('inscription');
    Route::post('/inscription', [InscriptionController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('inscription.store');
    Route::get('/inscription/pays', [InscriptionController::class, 'paysDepuisIp'])
        ->middleware('throttle:30,1')
        ->name('inscription.pays');
    // Contrôle du nom d'établissement avant de passer à l'étape 2.
    Route::post('/inscription/verifier-nom', [InscriptionController::class, 'verifierNom'])
        ->middleware('throttle:30,1')
        ->name('inscription.nom');
});

// ─── Vérification email ─────────────────────────────────────────────────────
Route::middleware('auth')->group(function () {
    Route::get('/verification-email', [\App\Http\Controllers\Auth\EmailVerificationController::class, 'index'])->name('verification.email');
    Route::post('/verification-email/envoyer', [\App\Http\Controllers\Auth\EmailVerificationController::class, 'envoyer'])->name('verification.email.envoyer');
    Route::post('/verification-email/verifier', [\App\Http\Controllers\Auth\EmailVerificationController::class, 'verifier'])->name('verification.email.verifier');
});

// ─── Dashboard Institut ───────────────────────────────────────────────────────
Route::middleware(['auth', 'abonnement.actif', 'email.verifie'])->prefix('dashboard')->name('dashboard.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('index');

    // Marquer une bannière admin comme lue (accessible à tous les utilisateurs connectés)
    Route::post('banniere/{annonce}/lue', [\App\Http\Controllers\Admin\AdminEmailController::class, 'marquerBanniereLue'])->name('banniere.lue');

    // Recherche globale
    Route::get('search', \App\Http\Controllers\Dashboard\SearchController::class)->name('search');

    // ─── Module métier Pressing / Laverie ──────────────────────────────────
    // Le groupe est protégé par `module:pressing` : un établissement dont le
    // type n'est pas rattaché au module reçoit un 404, sans aucune régression
    // sur ses écrans existants.
    Route::prefix('pressing')->name('pressing.')->middleware('module:pressing')->group(function () {
        // Routes statiques avant le paramètre {depot}.
        Route::get('depots', [PressingDepotController::class, 'index'])->name('depots.index');
        Route::get('depots/creer', [PressingDepotController::class, 'create'])->name('depots.create');
        Route::post('depots', [PressingDepotController::class, 'store'])->name('depots.store');
        Route::get('depots/{depot}', [PressingDepotController::class, 'show'])->name('depots.show');
        Route::post('depots/{depot}/statut', [PressingDepotController::class, 'changerStatut'])->name('depots.statut');
        Route::post('depots/{depot}/retrait', [PressingDepotController::class, 'retirer'])->name('depots.retrait');
        Route::post('depots/{depot}/paiement', [PressingDepotController::class, 'payer'])->name('depots.paiement');
        Route::post('depots/{depot}/annuler', [PressingDepotController::class, 'annuler'])->name('depots.annuler');
        Route::get('depots/{depot}/ticket', [PressingDepotController::class, 'ticket'])->name('depots.ticket');

        Route::get('clients/recherche', [PressingDepotController::class, 'rechercheClients'])->name('clients.recherche');
        Route::post('depots/verifier-code', [PressingDepotController::class, 'validerCodeReduction'])->name('depots.code-reduction');

        Route::get('retraits', [PressingRetraitController::class, 'index'])->name('retraits');

        Route::middleware('role:admin,gerant')->group(function () {
            Route::post('categories-tarif/defaut', [\App\Http\Controllers\Dashboard\Pressing\PressingCategorieTarifController::class, 'creerParDefaut'])->name('categories-tarif.defaut');
            Route::post('categories-tarif', [\App\Http\Controllers\Dashboard\Pressing\PressingCategorieTarifController::class, 'store'])->name('categories-tarif.store');
            Route::put('categories-tarif/{categorieTarif}', [\App\Http\Controllers\Dashboard\Pressing\PressingCategorieTarifController::class, 'update'])->name('categories-tarif.update');
            Route::patch('categories-tarif/{categorieTarif}/toggle', [\App\Http\Controllers\Dashboard\Pressing\PressingCategorieTarifController::class, 'toggle'])->name('categories-tarif.toggle');
            Route::delete('categories-tarif/{categorieTarif}', [\App\Http\Controllers\Dashboard\Pressing\PressingCategorieTarifController::class, 'destroy'])->name('categories-tarif.destroy');

            Route::get('tarifs', [PressingTarifController::class, 'index'])->name('tarifs');
            Route::post('tarifs', [PressingTarifController::class, 'store'])->name('tarifs.store');
            Route::put('tarifs/{prestation}', [PressingTarifController::class, 'update'])->name('tarifs.update');
            Route::patch('tarifs/{prestation}/toggle', [PressingTarifController::class, 'toggle'])->name('tarifs.toggle');
            Route::delete('tarifs/{prestation}', [PressingTarifController::class, 'destroy'])->name('tarifs.destroy');
            Route::get('statistiques', [PressingStatistiqueController::class, 'index'])->name('statistiques');
        });
    });

    // ─── Module métier Lavage auto ─────────────────────────────────────────
    // Même principe que le pressing : un type non rattaché reçoit un 404 et
    // conserve tous ses écrans habituels.
    Route::prefix('lavage')->name('lavage.')->middleware('module:lavage_auto')->group(function () {
        Route::get('lavages', [\App\Http\Controllers\Dashboard\Lavage\LavagePassageController::class, 'index'])->name('passages.index');
        Route::get('lavages/creer', [\App\Http\Controllers\Dashboard\Lavage\LavagePassageController::class, 'create'])->name('passages.create');
        Route::post('lavages', [\App\Http\Controllers\Dashboard\Lavage\LavagePassageController::class, 'store'])->name('passages.store');
        Route::get('lavages/{passage}', [\App\Http\Controllers\Dashboard\Lavage\LavagePassageController::class, 'show'])->name('passages.show');
        Route::post('lavages/{passage}/statut', [\App\Http\Controllers\Dashboard\Lavage\LavagePassageController::class, 'changerStatut'])->name('passages.statut');
        Route::post('lavages/{passage}/paiement', [\App\Http\Controllers\Dashboard\Lavage\LavagePassageController::class, 'payer'])->name('passages.paiement');
        Route::post('lavages/{passage}/annuler', [\App\Http\Controllers\Dashboard\Lavage\LavagePassageController::class, 'annuler'])->name('passages.annuler');
        Route::get('lavages/{passage}/ticket', [\App\Http\Controllers\Dashboard\Lavage\LavagePassageController::class, 'ticket'])->name('passages.ticket');

        Route::get('vehicules', [\App\Http\Controllers\Dashboard\Lavage\LavageVehiculeController::class, 'index'])->name('vehicules.index');
        Route::post('vehicules', [\App\Http\Controllers\Dashboard\Lavage\LavageVehiculeController::class, 'store'])->name('vehicules.store');
        Route::put('vehicules/{vehicule}', [\App\Http\Controllers\Dashboard\Lavage\LavageVehiculeController::class, 'update'])->name('vehicules.update');
        Route::patch('vehicules/{vehicule}/toggle', [\App\Http\Controllers\Dashboard\Lavage\LavageVehiculeController::class, 'toggle'])->name('vehicules.toggle');
        Route::delete('vehicules/{vehicule}', [\App\Http\Controllers\Dashboard\Lavage\LavageVehiculeController::class, 'destroy'])
            ->middleware('role:admin,gerant')
            ->name('vehicules.destroy');

        Route::get('clients/recherche', [\App\Http\Controllers\Dashboard\Lavage\LavagePassageController::class, 'rechercheClients'])->name('clients.recherche');
        Route::get('vehicules/recherche', [\App\Http\Controllers\Dashboard\Lavage\LavagePassageController::class, 'rechercheVehicules'])->name('vehicules.recherche');

        Route::get('file', [\App\Http\Controllers\Dashboard\Lavage\LavageFileController::class, 'index'])->name('file');

        Route::get('carnets', [\App\Http\Controllers\Dashboard\Lavage\LavageAbonnementController::class, 'index'])->name('abonnements.index');
        Route::post('carnets', [\App\Http\Controllers\Dashboard\Lavage\LavageAbonnementController::class, 'store'])->name('abonnements.store');
        Route::get('carnets/{abonnement}', [\App\Http\Controllers\Dashboard\Lavage\LavageAbonnementController::class, 'show'])->name('abonnements.show');
        Route::put('carnets/{abonnement}', [\App\Http\Controllers\Dashboard\Lavage\LavageAbonnementController::class, 'update'])->name('abonnements.update');
        Route::patch('carnets/{abonnement}/toggle', [\App\Http\Controllers\Dashboard\Lavage\LavageAbonnementController::class, 'toggle'])->name('abonnements.toggle');
        Route::delete('carnets/{abonnement}', [\App\Http\Controllers\Dashboard\Lavage\LavageAbonnementController::class, 'destroy'])->name('abonnements.destroy');
        Route::post('carnets/{abonnement}/annuler', [\App\Http\Controllers\Dashboard\Lavage\LavageAbonnementController::class, 'annuler'])->name('abonnements.annuler');
        Route::get('carnets/{abonnement}/fiche', [\App\Http\Controllers\Dashboard\Lavage\LavageAbonnementController::class, 'fiche'])->name('abonnements.fiche');
        Route::post('carnets/{abonnement}/envoyer-lien', [\App\Http\Controllers\Dashboard\Lavage\LavageAbonnementController::class, 'envoyerLien'])->name('abonnements.envoyer-lien');

        Route::middleware('role:admin,gerant')->group(function () {
            Route::post('categories-vehicules/defaut', [\App\Http\Controllers\Dashboard\Lavage\LavageCategorieVehiculeController::class, 'creerParDefaut'])->name('categories-vehicules.defaut');
            Route::post('categories-vehicules', [\App\Http\Controllers\Dashboard\Lavage\LavageCategorieVehiculeController::class, 'store'])->name('categories-vehicules.store');
            Route::put('categories-vehicules/{categorieVehicule}', [\App\Http\Controllers\Dashboard\Lavage\LavageCategorieVehiculeController::class, 'update'])->name('categories-vehicules.update');
            Route::patch('categories-vehicules/{categorieVehicule}/toggle', [\App\Http\Controllers\Dashboard\Lavage\LavageCategorieVehiculeController::class, 'toggle'])->name('categories-vehicules.toggle');
            Route::delete('categories-vehicules/{categorieVehicule}', [\App\Http\Controllers\Dashboard\Lavage\LavageCategorieVehiculeController::class, 'destroy'])->name('categories-vehicules.destroy');

            Route::get('formules', [\App\Http\Controllers\Dashboard\Lavage\LavageFormuleController::class, 'index'])->name('formules');
            Route::post('formules', [\App\Http\Controllers\Dashboard\Lavage\LavageFormuleController::class, 'store'])->name('formules.store');
            Route::put('formules/{prestation}', [\App\Http\Controllers\Dashboard\Lavage\LavageFormuleController::class, 'update'])->name('formules.update');
            Route::patch('formules/{prestation}/toggle', [\App\Http\Controllers\Dashboard\Lavage\LavageFormuleController::class, 'toggle'])->name('formules.toggle');
            Route::delete('formules/{prestation}', [\App\Http\Controllers\Dashboard\Lavage\LavageFormuleController::class, 'destroy'])->name('formules.destroy');
            Route::get('statistiques', [\App\Http\Controllers\Dashboard\Lavage\LavageStatistiqueController::class, 'index'])->name('statistiques');
        });
    });

    // ─── Module métier Restaurant ──────────────────────────────────────────
    // Même principe que le pressing et le lavage : un type non rattaché reçoit
    // un 404 et conserve tous ses écrans habituels.
    Route::prefix('restaurant')->name('restaurant.')->middleware('module:restaurant')->group(function () {
        // Doit précéder les routes à paramètre : "commandes/{commande}".
        Route::get('commandes/creer', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'create'])->name('commandes.create');
        // Vérification d'un code de réduction avant l'ouverture (route fixe,
        // déclarée avant les routes à paramètre `commandes/{commande}`).
        Route::post('commandes/verifier-code', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'validerCodeReduction'])->name('commandes.code-reduction');
        Route::get('commandes', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'index'])->name('commandes.index');
        Route::post('commandes', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'store'])->name('commandes.store');
        Route::get('commandes/{commande}', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'show'])->name('commandes.show');
        Route::post('commandes/{commande}/ligne', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'ajouterLigne'])->name('commandes.ligne.store');
        Route::delete('commandes/{commande}/lignes/{ligne}', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'supprimerLigne'])
            ->middleware('role:admin,gerant')
            ->name('commandes.ligne.destroy');
        Route::post('commandes/{commande}/envoyer-cuisine', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'envoyerEnCuisine'])->name('commandes.cuisine');
        Route::post('commandes/{commande}/lignes/{ligne}/envoyer-cuisine', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'envoyerLigne'])->name('commandes.ligne.cuisine');
        Route::post('commandes/{commande}/servie', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'servie'])->name('commandes.servie');
        Route::post('commandes/{commande}/paiement', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'payer'])->name('commandes.paiement');
        Route::post('commandes/{commande}/annuler', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'annuler'])
            ->middleware('role:admin,gerant')
            ->name('commandes.annuler');
        // Parcours d'une commande en ligne (miroir boutique) — §3.11.
        Route::post('commandes/{commande}/en-ligne/accepter', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'enLigneAccepter'])->name('commandes.en-ligne.accepter');
        Route::post('commandes/{commande}/en-ligne/expedier', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'enLigneExpedier'])->name('commandes.en-ligne.expedier');
        Route::post('commandes/{commande}/en-ligne/livrer', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'enLigneLivrer'])->name('commandes.en-ligne.livrer');
        Route::get('commandes/{commande}/ticket', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'ticket'])->name('commandes.ticket');

        Route::get('clients/recherche', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCommandeController::class, 'rechercheClients'])->name('clients.recherche');

        Route::get('salle', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantTableController::class, 'index'])->name('salle');

        Route::get('cuisine', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCuisineController::class, 'index'])->name('cuisine');
        Route::patch('cuisine/lignes/{ligne}', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCuisineController::class, 'statut'])->name('cuisine.ligne');
        Route::post('cuisine/commandes/{commande}/prete', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantCuisineController::class, 'commandePrete'])->name('cuisine.commande.prete');

        Route::get('menu', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController::class, 'index'])->name('menu');

        Route::middleware('role:admin,gerant')->group(function () {
            Route::post('tables', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantTableController::class, 'store'])->name('tables.store');
            Route::put('tables/{table}', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantTableController::class, 'update'])->name('tables.update');
            Route::patch('tables/{table}/toggle', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantTableController::class, 'toggle'])->name('tables.toggle');
            Route::delete('tables/{table}', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantTableController::class, 'destroy'])->name('tables.destroy');

            Route::post('menu/plats', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController::class, 'storePlat'])->name('menu.plats.store');
            Route::put('menu/plats/{plat}', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController::class, 'updatePlat'])->name('menu.plats.update');
            Route::patch('menu/plats/{plat}/toggle', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController::class, 'togglePlat'])->name('menu.plats.toggle');
            Route::patch('menu/plats/{plat}/en-ligne', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController::class, 'toggleEnLigne'])->name('menu.plats.en-ligne');
            Route::patch('menu/plats/{plat}/menu-du-jour', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController::class, 'toggleMenuDuJour'])->name('menu.plats.menu-du-jour');
            Route::delete('menu/plats/{plat}', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController::class, 'destroyPlat'])->name('menu.plats.destroy');

            Route::post('menu/sections/defaut', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController::class, 'sectionsParDefaut'])->name('menu.sections.defaut');
            Route::post('menu/sections/rattacher', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController::class, 'rattacherSection'])->name('menu.sections.rattacher');
            Route::post('menu/sections/{section}/detacher', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController::class, 'detacherSection'])->name('menu.sections.detacher');
            Route::post('menu/sections', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController::class, 'storeSection'])->name('menu.sections.store');
            Route::put('menu/sections/{section}', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController::class, 'updateSection'])->name('menu.sections.update');
            Route::delete('menu/sections/{section}', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController::class, 'destroySection'])->name('menu.sections.destroy');

            Route::get('statistiques', [\App\Http\Controllers\Dashboard\Restaurant\RestaurantStatistiqueController::class, 'index'])->name('statistiques');
        });
    });

    // ─── Module métier Salle de sport ──────────────────────────────────────
    // Même principe que les modules pressing, lavage et restaurant : un type
    // non rattaché reçoit un 404 et conserve tous ses écrans habituels.
    // Voir docs/MODULE-METIER-SALLE-DE-SPORT.md.
    Route::prefix('sport')->name('sport.')->middleware('module:salle_de_sport')->group(function () {
        Route::get('/', [\App\Http\Controllers\Dashboard\Sport\SportPassageController::class, 'index'])->name('accueil');

        // Routes fixes déclarées avant les routes à paramètre.
        Route::get('membres/recherche', [\App\Http\Controllers\Dashboard\Sport\SportMembreController::class, 'recherche'])->name('membres.recherche');
        // Création éclair depuis l'écran de souscription (réponse JSON).
        Route::post('membres/rapide', [\App\Http\Controllers\Dashboard\Sport\SportMembreController::class, 'creerRapide'])->name('membres.rapide');
        Route::get('membres', [\App\Http\Controllers\Dashboard\Sport\SportMembreController::class, 'index'])->name('membres.index');
        Route::post('membres', [\App\Http\Controllers\Dashboard\Sport\SportMembreController::class, 'store'])->name('membres.store');
        Route::get('membres/{membre}', [\App\Http\Controllers\Dashboard\Sport\SportMembreController::class, 'show'])->name('membres.show');

        Route::get('abonnements', [\App\Http\Controllers\Dashboard\Sport\SportAbonnementController::class, 'index'])->name('abonnements.index');
        // Écran dédié à la souscription (doit précéder `abonnements/{abonnement}`).
        Route::get('abonnements/creer', [\App\Http\Controllers\Dashboard\Sport\SportAbonnementController::class, 'create'])->name('abonnements.create');
        Route::post('abonnements', [\App\Http\Controllers\Dashboard\Sport\SportAbonnementController::class, 'store'])->name('abonnements.store');
        Route::get('abonnements/{abonnement}', [\App\Http\Controllers\Dashboard\Sport\SportAbonnementController::class, 'show'])->name('abonnements.show');
        Route::get('abonnements/{abonnement}/fiche', [\App\Http\Controllers\Dashboard\Sport\SportAbonnementController::class, 'fiche'])->name('abonnements.fiche');
        Route::post('abonnements/{abonnement}/paiement', [\App\Http\Controllers\Dashboard\Sport\SportAbonnementController::class, 'paiement'])->name('abonnements.paiement');
        Route::post('abonnements/{abonnement}/renouveler', [\App\Http\Controllers\Dashboard\Sport\SportAbonnementController::class, 'renouveler'])->name('abonnements.renouveler');

        Route::post('passages', [\App\Http\Controllers\Dashboard\Sport\SportPassageController::class, 'store'])->name('passages.store');
        Route::post('passages/{passage}/paiement', [\App\Http\Controllers\Dashboard\Sport\SportPassageController::class, 'paiement'])->name('passages.paiement');

        Route::get('cours', [\App\Http\Controllers\Dashboard\Sport\SportCoursController::class, 'index'])->name('cours.index');
        Route::post('cours/{cours}/inscrire', [\App\Http\Controllers\Dashboard\Sport\SportCoursController::class, 'inscrire'])->name('cours.inscrire');
        Route::post('cours/inscrire', [\App\Http\Controllers\Dashboard\Sport\SportCoursController::class, 'inscrireRapide'])->name('cours.inscrire-rapide');
        Route::post('cours/inscriptions/{inscription}/presence', [\App\Http\Controllers\Dashboard\Sport\SportCoursController::class, 'presence'])->name('cours.presence');

        Route::middleware('role:admin,gerant')->group(function () {
            Route::put('membres/{membre}', [\App\Http\Controllers\Dashboard\Sport\SportMembreController::class, 'update'])->name('membres.update');
            Route::patch('membres/{membre}/toggle', [\App\Http\Controllers\Dashboard\Sport\SportMembreController::class, 'basculer'])->name('membres.toggle');

            Route::get('formules', [\App\Http\Controllers\Dashboard\Sport\SportFormuleController::class, 'index'])->name('formules');
            Route::post('formules', [\App\Http\Controllers\Dashboard\Sport\SportFormuleController::class, 'store'])->name('formules.store');
            Route::put('formules/{formule}', [\App\Http\Controllers\Dashboard\Sport\SportFormuleController::class, 'update'])->name('formules.update');
            Route::patch('formules/{formule}/toggle', [\App\Http\Controllers\Dashboard\Sport\SportFormuleController::class, 'basculer'])->name('formules.toggle');
            Route::delete('formules/{formule}', [\App\Http\Controllers\Dashboard\Sport\SportFormuleController::class, 'destroy'])->name('formules.destroy');

            Route::patch('abonnements/{abonnement}/basculer', [\App\Http\Controllers\Dashboard\Sport\SportAbonnementController::class, 'basculer'])->name('abonnements.basculer');
            Route::post('abonnements/{abonnement}/annuler', [\App\Http\Controllers\Dashboard\Sport\SportAbonnementController::class, 'annuler'])->name('abonnements.annuler');

            Route::post('passages/{passage}/annuler', [\App\Http\Controllers\Dashboard\Sport\SportPassageController::class, 'annuler'])->name('passages.annuler');

            Route::post('cours', [\App\Http\Controllers\Dashboard\Sport\SportCoursController::class, 'store'])->name('cours.store');
            Route::put('cours/{cours}', [\App\Http\Controllers\Dashboard\Sport\SportCoursController::class, 'update'])->name('cours.update');
            Route::patch('cours/{cours}/toggle', [\App\Http\Controllers\Dashboard\Sport\SportCoursController::class, 'basculer'])->name('cours.toggle');
            Route::delete('cours/{cours}', [\App\Http\Controllers\Dashboard\Sport\SportCoursController::class, 'destroy'])->name('cours.destroy');

            Route::get('statistiques', [\App\Http\Controllers\Dashboard\Sport\SportStatistiqueController::class, 'index'])->name('statistiques');
        });
    });

    // Caisse & Ventes (tous les rôles)
    Route::get('caisse', [VenteController::class, 'caisse'])->name('caisse');
    // La caisse simplifiée repose entièrement sur le scan code-barres : elle est
    // réservée à Premium+, mais reste accessible pendant la période d'essai
    // (vérification dans le contrôleur via User::peutUtiliserCaisseSimplifiee()).
    Route::get('caisse/simplifiee', [VenteController::class, 'caisseSimplifiee'])
        ->name('caisse.simplifiee');
    Route::get('caisse/brouillons', [\App\Http\Controllers\Dashboard\CaisseBrouillonController::class, 'index'])->name('caisse.brouillons.index');
    Route::post('caisse/brouillons', [\App\Http\Controllers\Dashboard\CaisseBrouillonController::class, 'store'])->name('caisse.brouillons.store');
    Route::delete('caisse/brouillons/{brouillon}', [\App\Http\Controllers\Dashboard\CaisseBrouillonController::class, 'destroy'])->name('caisse.brouillons.destroy');
    Route::post('ventes', [VenteController::class, 'store'])->name('ventes.store');
    // Doit précéder les routes à paramètre : "ventes/{vente}".
    Route::get('ventes/export', [VenteController::class, 'export'])->name('ventes.export');
    Route::get('ventes/derniere-json', [VenteController::class, 'derniereJson'])
        ->name('ventes.derniere-json');
    Route::post('ventes/annuler-derniere', [VenteController::class, 'annulerDerniere'])
        ->name('ventes.annuler-derniere');
    Route::get('ventes', [VenteController::class, 'index'])->name('ventes.index');
    Route::get('ventes/{vente}', [VenteController::class, 'show'])->name('ventes.show');
    Route::post('ventes/{vente}/annuler', [VenteController::class, 'annuler'])->name('ventes.annuler');
    Route::get('ventes/{vente}/ticket-pdf', [VenteController::class, 'ticketPdf'])
        ->middleware('feature:caisse_impression')
        ->name('ventes.ticket-pdf');
    Route::get('ventes/{vente}/facture-pdf', [VenteController::class, 'facturePdf'])
        ->middleware('feature:caisse_impression')
        ->name('ventes.facture-pdf');
    Route::post('ventes/{vente}/sondage/generer', [VenteController::class, 'genererSondage'])
        ->name('ventes.sondage.generer');
    Route::post('ventes/{vente}/sondage/envoyer-email', [VenteController::class, 'envoyerSondageEmail'])
        ->name('ventes.sondage.envoyer-email');

    // Validation code réduction (caisse - feature: caisse_code_promo)
    Route::post('codes-reduction/valider', [CodeReductionController::class, 'valider'])
        ->middleware('feature:caisse_code_promo')
        ->name('codes-reduction.valider');

    // Stock consultation (tous les rôles)
    Route::get('stock', [StockController::class, 'index'])->name('stock.index');
    Route::get('stock/mouvements', [StockController::class, 'mouvements'])->name('stock.mouvements');
    Route::get('stock/reapprovisionnement', [StockController::class, 'reapprovisionnement'])->name('stock.reappro');
    Route::post('stock/generer-bons-commande', [StockController::class, 'genererBonsCommande'])->name('stock.generer-bc');

    // Boutique en ligne (admin uniquement pour la config, tous pour la consultation)
    Route::prefix('boutique')->name('boutique.')->group(function () {
        Route::middleware('role:admin')->group(function () {
            Route::get('config', [BoutiqueConfigController::class, 'index'])->name('config.index');
            Route::post('config', [BoutiqueConfigController::class, 'update'])->name('config.update');
            Route::post('config/vider-cache', [BoutiqueConfigController::class, 'viderCache'])->name('config.vider-cache');

            // Marketing
            Route::get('config/marketing', [BoutiqueConfigController::class, 'marketing'])->name('config.marketing');
            Route::get('newsletter/export', [BoutiqueController::class, 'newsletterExport'])->name('newsletter.export');
            Route::post('config/marketing/facebook', [BoutiqueConfigController::class, 'saveFacebook'])->name('config.facebook.save');
            Route::delete('config/marketing/facebook', [BoutiqueConfigController::class, 'disconnectFacebook'])->name('config.facebook.disconnect');
        });

        // Tableau de bord de la boutique (pilotage propriétaire).
        Route::middleware('role:admin,gerant')->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\BoutiqueDashboardController::class, 'index'])->name('dashboard');
        });

        Route::get('commandes', [CommandeController::class, 'index'])->name('commandes.index');
        Route::get('commandes/export', [CommandeController::class, 'export'])->name('commandes.export');
        Route::get('commandes/count-nouvelles', [CommandeController::class, 'countNouvelles'])->name('commandes.count-nouvelles');
        Route::get('commandes/kanban', [CommandeController::class, 'kanban'])->name('commandes.kanban');
        Route::get('commandes/tournee', [CommandeController::class, 'tournee'])->name('commandes.tournee');
        Route::get('commandes/{commande}', [CommandeController::class, 'show'])->name('commandes.show');
        Route::get('commandes/{commande}/facture', [CommandeController::class, 'facturePdf'])->name('commandes.facture');
        Route::get('commandes/{commande}/bon-livraison', [CommandeController::class, 'bonLivraison'])->name('commandes.bon-livraison');

        // Modération des avis produits (a priori).
        Route::get('avis', [\App\Http\Controllers\Dashboard\AvisController::class, 'index'])->name('avis.index');

        Route::middleware('role:admin,gerant')->group(function () {
            Route::post('avis/{avis}/approuver', [\App\Http\Controllers\Dashboard\AvisController::class, 'approuver'])->name('avis.approuver');
            Route::post('avis/{avis}/refuser', [\App\Http\Controllers\Dashboard\AvisController::class, 'refuser'])->name('avis.refuser');
            Route::post('avis/{avis}/repondre', [\App\Http\Controllers\Dashboard\AvisController::class, 'repondre'])->name('avis.repondre');
            Route::delete('avis/{avis}', [\App\Http\Controllers\Dashboard\AvisController::class, 'destroy'])->name('avis.destroy');

            Route::post('commandes/{commande}/statut', [CommandeController::class, 'updateStatut'])->name('commandes.statut');
            Route::post('commandes/{commande}/payer', [CommandeController::class, 'marquerPayee'])->name('commandes.payer');
            Route::post('commandes/{commande}/notes', [CommandeController::class, 'updateNotes'])->name('commandes.notes');
            Route::post('commandes/{commande}/modifier', [CommandeController::class, 'update'])->name('commandes.update');
            Route::delete('commandes/{commande}', [CommandeController::class, 'destroy'])->name('commandes.destroy');
            Route::post('commandes/actions-groupees', [CommandeController::class, 'actionsGroupees'])->name('commandes.actions-groupees');
        });
    });

    // ─── Devis & Factures (essai + premium-plus + ultra) ────────────────────
    Route::middleware('feature:devis_factures')->group(function () {
        Route::resource('devis', \App\Http\Controllers\Dashboard\DevisController::class)
            ->except(['index'])
            ->parameters(['devis' => 'devis']);
        Route::get('devis', [\App\Http\Controllers\Dashboard\DevisController::class, 'index'])->name('devis.index');
        Route::post('devis/{devis}/envoyer', [\App\Http\Controllers\Dashboard\DevisController::class, 'envoyer'])->name('devis.envoyer');
        Route::post('devis/{devis}/transformer', [\App\Http\Controllers\Dashboard\DevisController::class, 'transformerEnFacture'])->name('devis.transformer');
        Route::get('devis/{devis}/pdf', [\App\Http\Controllers\Dashboard\DevisController::class, 'pdf'])->name('devis.pdf');
        Route::get('devis/{devis}/dupliquer', [\App\Http\Controllers\Dashboard\DevisController::class, 'dupliquer'])->name('devis.dupliquer');
        Route::post('devis/{devis}/envoyer-email', [\App\Http\Controllers\Dashboard\DevisController::class, 'envoyerEmail'])->name('devis.envoyer-email');
        Route::post('devis/{devis}/statut', [\App\Http\Controllers\Dashboard\DevisController::class, 'marquerStatut'])->name('devis.statut');

        Route::resource('factures', \App\Http\Controllers\Dashboard\FactureController::class)
            ->except(['index', 'edit', 'update'])
            ->parameters(['factures' => 'facture']);
        Route::get('factures', [\App\Http\Controllers\Dashboard\FactureController::class, 'index'])->name('factures.index');
        Route::get('factures/{facture}/pdf', [\App\Http\Controllers\Dashboard\FactureController::class, 'pdf'])->name('factures.pdf');
        Route::post('factures/{facture}/payer', [\App\Http\Controllers\Dashboard\FactureController::class, 'ajouterPaiement'])->name('factures.payer');
        Route::post('factures/{facture}/marquer-payee', [\App\Http\Controllers\Dashboard\FactureController::class, 'marquerPayee'])->name('factures.marquer-payee');
        Route::post('factures/{facture}/annuler', [\App\Http\Controllers\Dashboard\FactureController::class, 'annuler'])->name('factures.annuler');
        Route::post('factures/{facture}/envoyer-email', [\App\Http\Controllers\Dashboard\FactureController::class, 'envoyerEmail'])->name('factures.envoyer-email');
        Route::patch('factures/{facture}/pied-page', [\App\Http\Controllers\Dashboard\FactureController::class, 'updatePiedPage'])->name('factures.pied-page');
        Route::get('factures/{facture}/dupliquer', [\App\Http\Controllers\Dashboard\FactureController::class, 'dupliquer'])->name('factures.dupliquer');
        Route::post('factures/{facture}/relancer', [\App\Http\Controllers\Dashboard\FactureController::class, 'relancer'])->name('factures.relancer');
        Route::get('factures/depuis-vente/{vente}', [\App\Http\Controllers\Dashboard\FactureController::class, 'creerDepuisVente'])->name('factures.depuis-vente');
    });

    // Crédits clients & échéanciers (essai 14j + Premium+ uniquement)
    Route::middleware('feature:credits')->group(function () {
        Route::get('credits', [\App\Http\Controllers\Dashboard\CreditController::class, 'index'])->name('credits.index');
        Route::get('credits/export-encours', [\App\Http\Controllers\Dashboard\CreditController::class, 'exportEncours'])->name('credits.export-encours');
        Route::get('credits/parametres', [\App\Http\Controllers\Dashboard\CreditController::class, 'parametres'])->name('credits.parametres');
        Route::post('credits/parametres', [\App\Http\Controllers\Dashboard\CreditController::class, 'enregistrerParametres'])->name('credits.parametres.store');
        Route::get('credits/create', [\App\Http\Controllers\Dashboard\CreditController::class, 'create'])->name('credits.create');
        Route::get('credits/client/{client}/encours', [\App\Http\Controllers\Dashboard\CreditController::class, 'encoursClient'])->name('credits.client-encours');
        Route::post('credits', [\App\Http\Controllers\Dashboard\CreditController::class, 'store'])->name('credits.store');
        Route::get('credits/{credit}/edit', [\App\Http\Controllers\Dashboard\CreditController::class, 'edit'])->name('credits.edit');
        Route::put('credits/{credit}', [\App\Http\Controllers\Dashboard\CreditController::class, 'update'])->name('credits.update');
        Route::delete('credits/{credit}', [\App\Http\Controllers\Dashboard\CreditController::class, 'destroy'])->name('credits.destroy');
        Route::get('credits/{credit}/fiche-pdf', [\App\Http\Controllers\Dashboard\CreditController::class, 'fichePdf'])->name('credits.fiche-pdf');
        Route::post('credits/{credit}/reechelonner', [\App\Http\Controllers\Dashboard\CreditController::class, 'reechelonner'])->name('credits.reechelonner');
        Route::post('credits/{credit}/echeances/{echeance}/reporter', [\App\Http\Controllers\Dashboard\CreditController::class, 'reporterEcheance'])->name('credits.echeances.reporter');
        Route::post('credits/{credit}/relancer', [\App\Http\Controllers\Dashboard\CreditController::class, 'relancer'])->name('credits.relancer');
        Route::get('credits/{credit}', [\App\Http\Controllers\Dashboard\CreditController::class, 'show'])->name('credits.show');
        Route::post('credits/{credit}/payer', [\App\Http\Controllers\Dashboard\CreditController::class, 'payer'])->name('credits.payer');
    });

    // Profil (tous les rôles)
    Route::get('profil', [ProfilController::class, 'edit'])->name('profil.edit');
    Route::put('profil', [ProfilController::class, 'update'])->name('profil.update');

    // ── Admin & Gérant ─────────────────────────────────────────────────
    Route::middleware('role:admin,gerant')->group(function () {
        // Journal d'activité — intégré dans la page profil
        Route::get('audit', fn() => redirect()->route('dashboard.profil.edit'))->name('audit.index');

        // Comparatif multi-instituts (feature: multi_instituts) — admin uniquement
        Route::get('comparatif', [\App\Http\Controllers\Dashboard\ComparatifInstitutsController::class, 'index'])
            ->middleware(['feature:multi_instituts', 'role:admin'])->name('comparatif.index');
        Route::get('comparatif/export', [\App\Http\Controllers\Dashboard\ComparatifInstitutsController::class, 'export'])
            ->middleware(['feature:multi_instituts', 'role:admin'])->name('comparatif.export');

        // Fournisseurs (admin)
        Route::resource('fournisseurs', \App\Http\Controllers\Dashboard\FournisseurController::class)
            ->except(['create', 'show', 'edit']);

        // Bons de commande — actions sensibles (admin)
        Route::post('bons-commande/{bonsCommande}/envoyer', [\App\Http\Controllers\Dashboard\BonCommandeController::class, 'envoyer'])
            ->name('bons-commande.envoyer');
        Route::post('bons-commande/{bonsCommande}/annuler', [\App\Http\Controllers\Dashboard\BonCommandeController::class, 'annuler'])
            ->name('bons-commande.annuler');

        // Inventaires — validation (admin)
        Route::post('inventaires/{inventaire}/valider', [\App\Http\Controllers\Dashboard\InventaireController::class, 'valider'])
            ->name('inventaires.valider');

        // Codes de réduction (feature: codes_reduction)
        Route::middleware('feature:codes_reduction')->group(function () {
            Route::get('codes-reduction', [CodeReductionController::class, 'index'])->name('codes-reduction.index');
            Route::get('codes-reduction/export', [CodeReductionController::class, 'export'])->name('codes-reduction.export');
            Route::post('codes-reduction', [CodeReductionController::class, 'store'])->name('codes-reduction.store');
            Route::post('codes-reduction/generer', [CodeReductionController::class, 'generer'])->name('codes-reduction.generer');
            Route::get('codes-reduction/{codeReduction}/print', [CodeReductionController::class, 'print'])->name('codes-reduction.print');
            Route::get('codes-reduction/{codeReduction}/utilisations', [CodeReductionController::class, 'utilisations'])->name('codes-reduction.utilisations');
            Route::post('codes-reduction/{codeReduction}/dupliquer', [CodeReductionController::class, 'dupliquer'])->name('codes-reduction.dupliquer');
            Route::patch('codes-reduction/{codeReduction}/toggle', [CodeReductionController::class, 'toggle'])->name('codes-reduction.toggle');
            Route::put('codes-reduction/{codeReduction}', [CodeReductionController::class, 'update'])->name('codes-reduction.update');
            Route::delete('codes-reduction/{codeReduction}', [CodeReductionController::class, 'destroy'])->name('codes-reduction.destroy');
        });

        // Avoirs — redirigé vers la page Remises & Avoirs (onglet avoirs)
        Route::get('avoirs', fn() => redirect()->route('dashboard.codes-reduction.index', ['tab' => 'avoirs']))->name('avoirs.index');
        Route::get('avoirs/export', [\App\Http\Controllers\Dashboard\AvoirController::class, 'export'])->name('avoirs.export');
        Route::post('ventes/{vente}/avoirs', [\App\Http\Controllers\Dashboard\AvoirController::class, 'store'])->name('ventes.avoirs.store');
        Route::patch('avoirs/{avoir}/marquer-utilise', [\App\Http\Controllers\Dashboard\AvoirController::class, 'marquerUtilise'])->name('avoirs.marquer-utilise');

        // Avis clients (modération)
        Route::get('avis', [\App\Http\Controllers\Dashboard\AvisClientController::class, 'index'])->name('avis.index');
        Route::post('avis/{avis}/approuver', [\App\Http\Controllers\Dashboard\AvisClientController::class, 'approuver'])->name('avis.approuver');
        Route::post('avis/{avis}/rejeter', [\App\Http\Controllers\Dashboard\AvisClientController::class, 'rejeter'])->name('avis.rejeter');

        // Prestations (Basic + Premium)
        Route::resource('prestations', PrestationController::class)->except(['show']);
        Route::resource('categories-prestations', CategoriePrestationController::class)->except(['show', 'edit']);
        Route::patch('prestations/{prestation}/toggle', [PrestationController::class, 'toggle'])->name('prestations.toggle');

        // Produits + Stock (feature: produits / stock)
        Route::middleware('feature:produits')->group(function () {
            // ⚠️ Routes STATIQUES avant le resource : `produits/{produit}`
            // capturerait `produits/import` sinon (404 systématique).
            Route::get('produits/import', [ProduitController::class, 'importForm'])->name('produits.import');
            Route::get('produits/import/modele', [ProduitController::class, 'importModele'])->name('produits.import.modele');
            Route::post('produits/import', [ProduitController::class, 'import'])->name('produits.import.store');
            Route::post('produits/actions-groupees', [ProduitController::class, 'actionsGroupees'])->name('produits.actions-groupees');

            Route::resource('produits', ProduitController::class);
            Route::post('produits/{produit}/toggle-visible', [ProduitController::class, 'toggleVisible'])->name('produits.toggle-visible');
            Route::post('produits/{produit}/toggle-featured', [ProduitController::class, 'toggleFeatured'])->name('produits.toggle-featured');
            Route::post('produits/{produit}/toggle-bar', [ProduitController::class, 'toggleBar'])->name('produits.toggle-bar');
            // Images produit
            Route::post('produits/{produit}/images', [\App\Http\Controllers\Dashboard\ProduitImageController::class, 'store'])->name('produits.images.store');
            Route::get('produits/{produit}/images-json', [\App\Http\Controllers\Dashboard\ProduitImageController::class, 'indexJson'])->name('produits.images.json');
            Route::delete('produits/{produit}/images/{image}', [\App\Http\Controllers\Dashboard\ProduitImageController::class, 'destroy'])->name('produits.images.destroy');
            Route::post('produits/{produit}/images/{image}/principale', [\App\Http\Controllers\Dashboard\ProduitImageController::class, 'setPrincipale'])->name('produits.images.principale');
            Route::resource('categories-produits', CategorieProduitController::class)->except(['show', 'create', 'edit']);
        });

        // Scan code-barres (essai + premium-plus uniquement)
        Route::get('produits-scan/recherche', [ProduitController::class, 'rechercheParCodeBarre'])
            ->middleware('feature:scan_code_barre')
            ->name('produits.scan');

        // Finances (feature: finances) — dashboard complet admin
        Route::middleware('feature:finances')->group(function () {
            Route::get('finances', [FinanceController::class, 'index'])->name('finances.index');
            Route::get('finances/rapport', [FinanceController::class, 'rapport'])->name('finances.rapport');
            Route::get('finances/export-ventes', [FinanceController::class, 'exportVentes'])->name('finances.export-ventes');
            Route::get('finances/export-depenses', [FinanceController::class, 'exportDepenses'])->name('finances.export-depenses');
            Route::get('finances/export-pdf', [FinanceController::class, 'exportPdf'])->name('finances.export-pdf');
        });

        // Employés (feature: equipe)
        Route::middleware('feature:equipe')->group(function () {
            Route::resource('employes', EmployeController::class)->except(['show']);
            Route::patch('employes/{employe}/toggle', [EmployeController::class, 'toggle'])->name('employes.toggle');
            Route::patch('employes/{employe}/reactiver', [EmployeController::class, 'reactiver'])->name('employes.reactiver');
        });

        // Mes instituts : paramètres & config → admin uniquement
        Route::middleware('role:admin')->group(function () {
            Route::get('mes-instituts', [MesInstitutsController::class, 'index'])->name('mes-instituts.index');

            // ⚠️ Routes STATIQUES d'abord : sinon `mes-instituts/{institut}`
            // capte « apparence » et la liaison de modèle échoue en 404.
            Route::get('mes-instituts/apparence', [MesInstitutsController::class, 'apparence'])->name('mes-instituts.apparence');
            Route::put('mes-instituts/apparence', [MesInstitutsController::class, 'updateApparence'])->name('mes-instituts.apparence.update');
            Route::post('mes-instituts/apparence/reset', [MesInstitutsController::class, 'resetApparence'])->name('mes-instituts.apparence.reset');

            // Routes dynamiques
            Route::get('mes-instituts/{institut}', [MesInstitutsController::class, 'show'])->name('mes-instituts.show');
            Route::get('mes-instituts/{institut}/edit', [MesInstitutsController::class, 'edit'])->name('mes-instituts.edit');
            Route::put('mes-instituts/{institut}', [MesInstitutsController::class, 'update'])->name('mes-instituts.update');
            Route::post('mes-instituts/{institut}/logo', [MesInstitutsController::class, 'updateLogo'])->name('mes-instituts.logo');
            Route::patch('mes-instituts/{institut}/vitrine', [MesInstitutsController::class, 'toggleVitrine'])->name('mes-instituts.vitrine');
            Route::patch('mes-instituts/{institut}/reservation', [MesInstitutsController::class, 'toggleReservation'])->name('mes-instituts.reservation');
            // Réactivation d'un établissement en sommeil : accessible même sans
            // multi_instituts, pour afficher un message clair de quota atteint.
            Route::patch('mes-instituts/{institut}/reactiver', [MesInstitutsController::class, 'reactiver'])->name('mes-instituts.reactiver');
            Route::middleware('feature:multi_instituts')->group(function () {
                Route::post('mes-instituts', [MesInstitutsController::class, 'store'])->name('mes-instituts.store');
                Route::post('mes-instituts/{institut}/switch', [MesInstitutsController::class, 'switch'])->name('mes-instituts.switch');
            });

            // Parrainage (Basic + Premium)
            Route::get('parrainage', [ParrainageController::class, 'index'])->name('parrainage.index');
        });

        // FAQ & documentation
        Route::get('faq', [DashboardController::class, 'faq'])->name('faq');
        Route::get('faq/pdf', [DashboardController::class, 'faqPdf'])->name('faq.pdf');

        // Fidélité (feature: fidelite)
        Route::middleware('feature:fidelite')->group(function () {
            Route::get('fidelite', [FideliteController::class, 'index'])->name('fidelite.index');
            Route::get('fidelite/export', [FideliteController::class, 'export'])->name('fidelite.export');
            Route::post('fidelite/configurer', [FideliteController::class, 'configurer'])->name('fidelite.configurer');
            Route::post('fidelite/{client}/recompenser', [FideliteController::class, 'recompenser'])->name('fidelite.recompenser');
            Route::post('fidelite/{client}/ajuster', [FideliteController::class, 'ajuster'])->name('fidelite.ajuster');
            Route::get('fidelite/{client}/historique', [FideliteController::class, 'historique'])->name('fidelite.historique');
            Route::get('fidelite/imprimer-code/{codeReduction}', [FideliteController::class, 'imprimerCode'])->name('fidelite.imprimer-code');
        });
    });

    // ── Clients & RDV (accessibles aux employés) ──────────────────────────
    Route::middleware('feature:clients')->group(function () {
        // Doit précéder le resource : sinon « clients/{client} » capturerait
        // « clients/recherche-json ».
        Route::get('clients/recherche-json', [ClientController::class, 'rechercheJson'])
            ->name('clients.recherche-json');
        Route::resource('clients', ClientController::class)->except(['show', 'edit']);
        Route::get('clients-fidelite/recherche', [ClientController::class, 'rechercheParTokenFidelite'])->name('clients.fidelite.recherche');
        Route::get('clients/{client}', [ClientController::class, 'show'])->name('clients.show');
        Route::post('clients/{client}/archiver', [ClientController::class, 'archiver'])->name('clients.archiver');
        Route::post('clients/{client}/cadeau-anniversaire', [ClientController::class, 'cadeauAnniversaire'])->name('clients.cadeau-anniversaire');
        Route::post('clients/{client}/fidelite/regenerer', [ClientController::class, 'regenererTokenFidelite'])->name('clients.fidelite.regenerer');
        Route::get('clients/{client}/fidelite/pdf', [ClientController::class, 'carteFidelitePdf'])->name('clients.fidelite.pdf');
        Route::get('clients/{client}/fiche-pdf', [ClientController::class, 'fichePdf'])->name('clients.fiche-pdf');
        Route::post('clients/quick-store', [ClientController::class, 'quickStore'])->name('clients.quick-store');
        Route::post('clients/{client}/photos', [\App\Http\Controllers\Dashboard\ClientPhotoController::class, 'store'])->name('clients.photos.store');
        Route::delete('clients/{client}/photos/{photo}', [\App\Http\Controllers\Dashboard\ClientPhotoController::class, 'destroy'])->name('clients.photos.destroy');
    });

    Route::middleware('feature:rdv')->group(function () {
        Route::get('rdv', [RdvController::class, 'index'])->name('rdv.index');
        Route::get('rdv/calendrier', [RdvController::class, 'calendrier'])->name('rdv.calendrier');
        Route::get('rdv/calendrier/events', [RdvController::class, 'events'])->name('rdv.events');
        Route::post('rdv/{rdv}/move', [RdvController::class, 'move'])->name('rdv.move');
        Route::get('rdv/create', [RdvController::class, 'create'])->name('rdv.create');
        Route::post('rdv', [RdvController::class, 'store'])->name('rdv.store');
        Route::get('rdv/{rdv}', [RdvController::class, 'show'])->name('rdv.show');
        Route::get('rdv/{rdv}/edit', [RdvController::class, 'edit'])->name('rdv.edit');
        Route::patch('rdv/{rdv}', [RdvController::class, 'update'])->name('rdv.update');
        Route::post('rdv/{rdv}/confirmer', [RdvController::class, 'confirmer'])->name('rdv.confirmer');
        Route::post('rdv/{rdv}/annuler', [RdvController::class, 'annuler'])->name('rdv.annuler');
        Route::post('rdv/{rdv}/terminer', [RdvController::class, 'terminer'])->name('rdv.terminer');
    });

    // ── Stock (accessibles aux employés) ──────────────────────────────────
    Route::middleware('feature:stock')->group(function () {
        Route::post('stock/{produit}/entree', [StockController::class, 'entree'])->name('stock.entree');
        Route::post('stock/{produit}/correction', [StockController::class, 'correction'])->name('stock.correction');
    });

    // ── Dépenses (accessibles aux employés, feature: finances) ────────────
    Route::middleware('feature:finances')->group(function () {
        Route::get('depenses', [FinanceController::class, 'depenses'])->name('depenses.index');
        Route::resource('depenses', FinanceController::class)->only(['store', 'update', 'destroy']);
    });

    // ── Bons de commande & Inventaires (accessibles aux employés) ──────────
    Route::resource('bons-commande', \App\Http\Controllers\Dashboard\BonCommandeController::class)
        ->except(['edit', 'update']);
    Route::get('bons-commande/{bonsCommande}/pdf', [\App\Http\Controllers\Dashboard\BonCommandeController::class, 'pdf'])
        ->name('bons-commande.pdf');
    Route::post('bons-commande/{bonsCommande}/envoyer-email', [\App\Http\Controllers\Dashboard\BonCommandeController::class, 'envoyerEmail'])
        ->name('bons-commande.envoyer-email');
    Route::post('bons-commande/{bonsCommande}/recevoir', [\App\Http\Controllers\Dashboard\BonCommandeController::class, 'recevoir'])
        ->name('bons-commande.recevoir');

    // Un inventaire en brouillon doit pouvoir être corrigé : il fallait
    // jusqu'ici le supprimer et tout ressaisir.
    Route::resource('inventaires', \App\Http\Controllers\Dashboard\InventaireController::class)
        ->except(['edit']);
    Route::get('inventaires/{inventaire}/modifier', [\App\Http\Controllers\Dashboard\InventaireController::class, 'edit'])
        ->name('inventaires.edit');
});

// ─── Abonnement (accessible même sans abonnement actif) ───────────────────────
Route::middleware('auth')->prefix('abonnement')->name('abonnement.')->group(function () {
    Route::get('/expire', [AbonnementController::class, 'expire'])->name('expire');
    Route::get('/plans', [AbonnementController::class, 'plans'])->name('plans');
    Route::get('/upgrade', [AbonnementController::class, 'upgrade'])->name('upgrade');
    Route::get('/historique', [AbonnementController::class, 'historique'])->name('historique');
    Route::get('/facture/abonnement/{abonnement}', [AbonnementController::class, 'factureAbonnement'])->name('facture-abonnement');
    Route::get('/facture/transaction/{paymentTransaction}', [AbonnementController::class, 'factureTransaction'])->name('facture-transaction');
    Route::get('/souscrire/{plan}', [AbonnementController::class, 'showSouscrire'])->name('souscrire.show');
    Route::post('/souscrire/{plan}', [AbonnementController::class, 'souscrire'])->name('souscrire');
    Route::post('/ajouter-option-boutique', [AbonnementController::class, 'ajouterOptionBoutique'])->name('ajouter-boutique');
});

// ─── Webhooks ─────────────────────────────────────────────────────────────────
// (Réservé pour usage futur)

// ─── Espace Super-Admin ───────────────────────────────────────────────────────
Route::middleware(['auth', 'role:super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::resource('instituts', AdminInstitutController::class)->only(['index', 'show', 'update']);
    Route::patch('instituts/{institut}/toggle', [AdminInstitutController::class, 'toggle'])->name('instituts.toggle');
    // Seul le super admin peut changer le type d'activité d'un établissement.
    Route::patch('instituts/{institut}/type', [AdminInstitutController::class, 'changerType'])->name('instituts.type');
    // Renommage : corrige les noms de test ou fautifs laissés par un compte.
    Route::patch('instituts/{institut}/renommer', [AdminInstitutController::class, 'renommer'])->name('instituts.renommer');
    Route::post('instituts/{institut}/offrir-abonnement', [AdminInstitutController::class, 'offrirAbonnement'])->name('instituts.offrir');
    Route::patch('instituts/{institut}/commercial', [AdminInstitutController::class, 'attribuerCommercial'])->name('instituts.commercial');
    Route::delete('instituts/{institut}', [AdminInstitutController::class, 'destroy'])->name('instituts.destroy');
    Route::resource('abonnements', AdminAbonnementController::class)->only(['index', 'show']);
    Route::patch('abonnements/{abonnement}/valider', [AdminAbonnementController::class, 'valider'])->name('abonnements.valider');
    Route::patch('abonnements/{abonnement}/rejeter', [AdminAbonnementController::class, 'rejeter'])->name('abonnements.rejeter');
    Route::patch('abonnements/{abonnement}/prolonger', [AdminAbonnementController::class, 'prolongerEssai'])->name('abonnements.prolonger');
    Route::resource('plans', AdminPlanController::class);
    Route::post('plans/{plan}/mettre-en-avant', [AdminPlanController::class, 'featurer'])->name('plans.featurer');
    Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
    Route::post('users', [AdminUserController::class, 'store'])->name('users.store');
    Route::patch('users/{user}/toggle', [AdminUserController::class, 'toggleActif'])->name('users.toggle');
    Route::patch('users/{user}/verifier-email', [AdminUserController::class, 'verifierEmail'])->name('users.verifier-email');
    Route::get('config', [AdminConfigController::class, 'edit'])->name('config.edit');
    Route::put('config', [AdminConfigController::class, 'update'])->name('config.update');
    Route::get('messages', [AdminMessageController::class, 'index'])->name('messages.index');
    Route::patch('messages/tout-lire', [AdminMessageController::class, 'marquerToutLu'])->name('messages.tout-lire');
    Route::delete('messages/spam', [AdminMessageController::class, 'viderSpam'])->name('messages.vider-spam');
    Route::get('messages/{message}', [AdminMessageController::class, 'show'])->name('messages.show');
    Route::patch('messages/{message}/lire', [AdminMessageController::class, 'marquerLu'])->name('messages.lire');
    Route::delete('messages/{message}', [AdminMessageController::class, 'destroy'])->name('messages.destroy');
    Route::get('emails', [AdminEmailController::class, 'index'])->name('emails.index');
    Route::get('emails/composer', [AdminEmailController::class, 'composer'])->name('emails.composer');
    // Envoi par tranches : la campagne est créée, puis chaque appel traite
    // un lot de destinataires. Aucune requête ne bloque sur trente envois.
    Route::post('emails/campagne', [AdminEmailController::class, 'demarrer'])->name('emails.campagne.demarrer');
    Route::post('emails/campagne/{campagne}/lot', [AdminEmailController::class, 'lot'])->name('emails.campagne.lot');
    Route::post('emails/test', [AdminEmailController::class, 'tester'])->name('emails.test');
    Route::patch('banniere/{annonce}/toggle', [AdminEmailController::class, 'toggleBanniere'])->name('emails.toggle-banniere');
    Route::delete('banniere/{annonce}', [AdminEmailController::class, 'deleteBanniere'])->name('emails.delete-banniere');
    Route::get('logs', [AdminLogsController::class, 'index'])->name('logs.index');
    Route::post('logs/clear', [AdminLogsController::class, 'clear'])->name('logs.clear');
    Route::get('push-debug', [AdminPushDebugController::class, 'index'])->name('push.debug');
    Route::post('push-debug/test', [AdminPushDebugController::class, 'sendTest'])->name('push.debug.test');
    Route::get('finance', fn () => redirect()->route('admin.finance-dashboard.index'))->name('finance.index');
    Route::get('finance-dashboard', [\App\Http\Controllers\Admin\AdminFinanceDashboardController::class, 'index'])->name('finance-dashboard.index');
    Route::get('offres', [AdminOffreController::class, 'index'])->name('offres.index');
    Route::post('offres', [AdminOffreController::class, 'store'])->name('offres.store');
    Route::get('offres/{offre}', fn () => redirect()->route('admin.offres.index'));
    Route::put('offres/{offre}', [AdminOffreController::class, 'update'])->name('offres.update');
    Route::patch('offres/{offre}/toggle', [AdminOffreController::class, 'toggleActif'])->name('offres.toggle');
    Route::delete('offres/{offre}', [AdminOffreController::class, 'destroy'])->name('offres.destroy');

    // ─── Commerciaux ──────────────────────────────────────────────────────────
    Route::patch('commerciaux/config', [AdminCommercialController::class, 'updateConfig'])->name('commerciaux.config');
    Route::patch('commerciaux/commissions/{commission}/payer', [AdminCommercialController::class, 'payerCommission'])->name('commerciaux.commissions.payer');
    Route::patch('commerciaux/commissions/{commission}/annuler', [AdminCommercialController::class, 'annulerPaiement'])->name('commerciaux.commissions.annuler');
    Route::get('commerciaux', [AdminCommercialController::class, 'index'])->name('commerciaux.index');
    Route::post('commerciaux', [AdminCommercialController::class, 'store'])->name('commerciaux.store');
    Route::get('commerciaux/{commercial}', [AdminCommercialController::class, 'show'])->name('commerciaux.show');
    Route::post('commerciaux/{commercial}/attribuer', [AdminCommercialController::class, 'attribuerEtablissement'])->name('commerciaux.attribuer');
    Route::patch('commerciaux/{commercial}', [AdminCommercialController::class, 'update'])->name('commerciaux.update');
    Route::patch('commerciaux/{commercial}/toggle', [AdminCommercialController::class, 'toggle'])->name('commerciaux.toggle');
    Route::delete('commerciaux/{commercial}', [AdminCommercialController::class, 'destroy'])->name('commerciaux.destroy');
});

// ─── Espace Commercial ────────────────────────────────────────────────────────
Route::middleware(['auth', 'compte.actif', 'role:commercial'])->prefix('commercial')->name('commercial.')->group(function () {
    Route::get('/', [CommercialController::class, 'dashboard'])->name('dashboard');

    // ── Prospection ──
    Route::get('/prospection', [CommercialController::class, 'prospection'])->name('prospection');
    Route::post('/prospection', [CommercialController::class, 'storeProspect'])->name('prospection.store');
    Route::patch('/prospection/{prospect}', [CommercialController::class, 'updateProspect'])->name('prospection.update');
    Route::patch('/prospection/{prospect}/statut', [CommercialController::class, 'changerStatutProspect'])->name('prospection.statut');
    Route::patch('/prospection/{prospect}/relance', [CommercialController::class, 'planifierRelance'])->name('prospection.relance');
    Route::post('/prospection/{prospect}/activite', [CommercialController::class, 'ajouterActivite'])->name('prospection.activite');
    Route::delete('/prospection/{prospect}', [CommercialController::class, 'destroyProspect'])->name('prospection.destroy');

    // ── Relances & échéances ──
    Route::get('/relances', [CommercialController::class, 'relances'])->name('relances');

    Route::get('/parrainages', [CommercialController::class, 'parrainages'])->name('parrainages');
    Route::get('/commissions', [CommercialController::class, 'commissions'])->name('commissions');
    Route::get('/guide', [CommercialController::class, 'guide'])->name('guide');
    Route::get('/guide/pdf', [CommercialController::class, 'guidePdf'])->name('guide.pdf');
    Route::get('/profil', [CommercialController::class, 'profil'])->name('profil');
    Route::post('/profil', [CommercialController::class, 'updateProfil'])->name('profil.update');
    Route::post('/profil/password', [CommercialController::class, 'updatePassword'])->name('profil.password');
});

// ─── Webhooks (sans CSRF) ──────────────────────────────────────────────────────
Route::post('/webhooks/geniuspay', [\App\Http\Controllers\Webhook\GeniusPayWebhookController::class, 'handle'])
    ->name('webhooks.geniuspay')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class]);

// ─── Callbacks paiement (publics - GeniusPay redirige des utilisateurs potentiellement déconnectés) ───
Route::prefix('payment')->name('payment.')->group(function () {
    Route::get('/success', [\App\Http\Controllers\Dashboard\PaymentController::class, 'success'])->name('success');
    Route::get('/error',   [\App\Http\Controllers\Dashboard\PaymentController::class, 'error'])->name('error');
    Route::get('/pending', [\App\Http\Controllers\Dashboard\PaymentController::class, 'pending'])->name('pending');
    Route::get('/bank-transfer', [\App\Http\Controllers\Dashboard\PaymentController::class, 'bankTransfer'])->name('bank-transfer');
});

// ─── Super Admin — moyens de paiement ─────────────────────────────────────────
Route::middleware(['auth', 'role:super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('payment-methods', [\App\Http\Controllers\Admin\AdminPaymentMethodController::class, 'index'])->name('payment-methods.index');
    Route::patch('payment-methods/{paymentMethod}/toggle', [\App\Http\Controllers\Admin\AdminPaymentMethodController::class, 'toggle'])->name('payment-methods.toggle');
    Route::patch('payment-methods/{paymentMethod}/toggle-boutique', [\App\Http\Controllers\Admin\AdminPaymentMethodController::class, 'toggleBoutique'])->name('payment-methods.toggle-boutique');
    Route::put('payment-methods/{paymentMethod}', [\App\Http\Controllers\Admin\AdminPaymentMethodController::class, 'update'])->name('payment-methods.update');
    Route::get('payment-transactions', [\App\Http\Controllers\Admin\AdminPaymentMethodController::class, 'transactions'])->name('payment-transactions.index');
    Route::get('payment-transactions/{paymentTransaction}', [\App\Http\Controllers\Admin\AdminPaymentMethodController::class, 'transactionShow'])->name('payment-transactions.show');
    Route::post('payment-transactions/{paymentTransaction}/refund', [\App\Http\Controllers\Admin\AdminPaymentMethodController::class, 'refund'])->name('payment-transactions.refund');

    // Types d'établissements
    Route::resource('etablissement-types', \App\Http\Controllers\Admin\AdminEtablissementTypeController::class)->except(['show']);
    Route::patch('etablissement-types/{etablissementType}/toggle', [\App\Http\Controllers\Admin\AdminEtablissementTypeController::class, 'toggle'])->name('etablissement-types.toggle');
});

require __DIR__.'/auth.php';

