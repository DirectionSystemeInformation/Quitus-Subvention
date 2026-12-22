/*
 * Valeurs de mise en forme calculées par le serveur (largeur d'une barre, hauteur d'un graphique,
 * couleur d'un palier, photo de fond), sans attribut style="" dans les pages.
 *
 * La politique de sécurité du contenu (CSP) refuse les styles écrits dans les pages : un style injecté
 * ne s'applique donc pas. Les pages portent à la place des attributs data-… dédiés, que ce script
 * applique un par un, chacun à une seule propriété et après contrôle de la valeur :
 *   data-largeur="45"      largeur en %          data-gauche="12"      position gauche en %
 *   data-hauteur="60"      hauteur en %          data-hauteur-px="240" hauteur en pixels
 *   data-croissance="2.5"  part d'une ligne (flex-grow)
 *   data-encre / data-teinte / data-fond-couleur  couleurs (#rgb, #rrggbb, rgb(), rgba() ou var(--…))
 *   data-fond-image / data-diapo-image             photo de fond hébergée sur la plateforme
 */
(function () {
    'use strict';

    var COULEUR = /^(#[0-9a-f]{3,8}|rgba?\(\s*[\d.]+%?\s*,\s*[\d.]+%?\s*,\s*[\d.]+%?\s*(,\s*[\d.]+%?\s*)?\)|var\(--[a-z0-9-]+\))$/i;

    function nombre(valeur, min, max) {
        if (valeur === undefined || valeur === null || String(valeur).trim() === '') return null;
        var n = Number(String(valeur).replace(',', '.'));
        if (!isFinite(n)) return null;
        return Math.min(max, Math.max(min, n));
    }

    function couleur(valeur) {
        valeur = String(valeur || '').trim();
        return COULEUR.test(valeur) ? valeur : null;
    }

    // Seules les images servies par la plateforme elle-même sont acceptées.
    function image(valeur) {
        valeur = String(valeur || '').trim();
        if (!/^[A-Za-z0-9\-._~:\/%?=&]+$/.test(valeur)) return null;
        try {
            var url = new URL(valeur, window.location.href);
            if (url.origin !== window.location.origin) return null;
            return 'url("' + url.href + '")';
        } catch (e) {
            return null;
        }
    }

    var REGLES = [
        // Une largeur déjà calculée par la page (grille de pondération, d'après la saisie en cours) est gardée.
        ['largeur', function (el, v) { v = nombre(v, 0, 100); if (v !== null && !el.style.width) el.style.width = v + '%'; }],
        ['gauche', function (el, v) { v = nombre(v, 0, 100); if (v !== null) el.style.left = v + '%'; }],
        ['hauteur', function (el, v) { v = nombre(v, 0, 100); if (v !== null) el.style.height = v + '%'; }],
        ['hauteurPx', function (el, v) { v = nombre(v, 0, 2000); if (v !== null) el.style.height = v + 'px'; }],
        ['croissance', function (el, v) { v = nombre(v, 0, 100000); if (v !== null) el.style.flexGrow = String(v); }],
        ['encre', function (el, v) { v = couleur(v); if (v) el.style.setProperty('--ink', v); }],
        ['teinte', function (el, v) { v = couleur(v); if (v) el.style.setProperty('--tint', v); }],
        ['fondCouleur', function (el, v) { v = couleur(v); if (v) el.style.background = v; }],
        ['fondImage', function (el, v) { v = image(v); if (v) el.style.setProperty('--fond', v); }],
        ['diapoImage', function (el, v) { v = image(v); if (v) el.style.setProperty('--slide-image', v); }]
    ];

    var SELECTEUR = REGLES.map(function (r) {
        return '[data-' + r[0].replace(/[A-Z]/g, function (c) { return '-' + c.toLowerCase(); }) + ']';
    }).join(',');

    function appliquer(el) {
        REGLES.forEach(function (r) {
            if (el.dataset[r[0]] !== undefined) r[1](el, el.dataset[r[0]]);
        });
    }

    function parcourir(racine) {
        if (racine.nodeType !== 1) return;
        if (racine.matches(SELECTEUR)) appliquer(racine);
        Array.prototype.forEach.call(racine.querySelectorAll(SELECTEUR), appliquer);
    }

    function demarrer() {
        parcourir(document.documentElement);
        // Contenu ajouté après le chargement (onglets, fenêtres, listes rechargées).
        new MutationObserver(function (mutations) {
            mutations.forEach(function (m) {
                Array.prototype.forEach.call(m.addedNodes, parcourir);
            });
        }).observe(document.documentElement, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', demarrer);
    } else {
        demarrer();
    }
})();
