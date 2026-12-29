/**
 * Bundle Alpine LOCAL pour les pages publiques (boutique, vitrine, avis…).
 *
 * Pourquoi un bundle dédié ?
 * - Les pages publiques chargeaient Alpine depuis un CDN externe (unpkg / jsDelivr).
 *   En cas de lenteur, de blocage ou de panne du CDN, Alpine ne démarrait jamais :
 *   la page restait masquée par `x-cloak` → « aucun produit ne s'affiche ».
 * - On ne réutilise pas `app.js` car celui-ci embarque Quill + la caisse (lourds et
 *   inutiles pour une boutique publique).
 *
 * Ne pas importer ce fichier dans le dashboard/admin : Livewire y fournit déjà Alpine.
 */
import Alpine from 'alpinejs';
import AlpineCollapse from '@alpinejs/collapse';
import { toast } from './toast.js';
import { enregistrerBoutique } from './boutique.js';

window.Alpine = Alpine;

// Toasts publics (même rendu que dans le tableau de bord) : window.boutiqueToast(...)
window.boutiqueToast = toast;

// Directive x-collapse utilisée sur plusieurs pages (blocs repliables).
Alpine.plugin(AlpineCollapse);

// Panier de la boutique : store partagé par toutes les pages publiques.
// La configuration est posée par le layout (`window.boutiqueConfig`).
enregistrerBoutique(window.boutiqueConfig || {});

Alpine.start();
