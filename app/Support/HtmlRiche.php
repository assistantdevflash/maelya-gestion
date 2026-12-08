<?php

namespace App\Support;

/**
 * Description longue d'un produit : saisie en éditeur riche (Quill) mais
 * stockée et affichée sans risque.
 *
 * Deux responsabilités :
 *  - `nettoyer()` : à l'enregistrement, ne garder que le balisage autorisé
 *    (pas de script, pas d'attribut d'événement, pas de lien javascript:) ;
 *  - `rendre()` : à l'affichage, produire du HTML sûr tout en conservant les
 *    descriptions historiques saisies en texte brut (retours à la ligne).
 */
class HtmlRiche
{
    /** Balises conservées dans une description produit. */
    private const BALISES = '<p><br><strong><b><em><i><u><s><ul><ol><li><h2><h3><h4><blockquote><a><span>';

    /** Chaînes vides (Quill laisse souvent `<p><br></p>`) → null. */
    public static function nettoyer(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        $propre = strip_tags($html, self::BALISES);

        // Attributs d'événement (onclick, onerror…) : supprimés quoi qu'il arrive.
        $propre = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $propre);

        // Liens javascript: neutralisés.
        $propre = preg_replace('/href\s*=\s*(["\'])\s*javascript:[^"\' ]*\1/i', 'href="#"', $propre);

        // Résidus techniques de Quill : puces stockées en <ol data-list="bullet">,
        // marqueurs `<span class="ql-ui">`, attributs de liste et d'édition.
        if (str_contains($propre, 'data-list="bullet"')) {
            $propre = preg_replace('#<ol(\s[^>]*)?>#i', '<ul>', $propre);
            $propre = preg_replace('#</ol>#i', '</ul>', $propre);
        }
        $propre = preg_replace('#<span class="ql-ui"[^>]*>\s*</span>#i', '', $propre);
        $propre = preg_replace('#\s(?:data-list|contenteditable|class)="[^"]*"#i', '', $propre);

        // Contenu vide : `<p><br></p>`, `<p></p>`, espaces…
        $texte = trim(str_replace(['<p><br></p>', '<p><br/></p>', '&nbsp;'], '', $propre));

        return $texte === '' ? null : trim($propre);
    }

    /** HTML prêt à afficher (jamais de double encodage). */
    public static function rendre(?string $html): string
    {
        $propre = self::nettoyer($html);

        if ($propre === null) {
            return '';
        }

        // Description historique en texte brut : on garde les retours à la ligne.
        if (preg_match('/<[a-z][^>]*>/i', $propre) !== 1) {
            return nl2br(e($propre));
        }

        return $propre;
    }

    /** Version texte, pour les métadonnées et les aperçus. */
    public static function texte(?string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', strip_tags((string) $html)) ?? '');
    }
}
