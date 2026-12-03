/*
 * Tableau de bord DSHN, « Fédérations à suivre » : filtres par priorité et liste repliée à six lignes.
 * Sans JavaScript, toutes les fédérations restent affichées et les filtres sont masqués.
 */
(function () {
    'use strict';

    const VISIBLES = 6;
    const carte = document.querySelector('[data-suivi]');
    if (!carte) return;
    const filtres = carte.querySelector('[data-suivi-filtres]');
    const plus = carte.querySelector('[data-suivi-plus]');
    const lignes = Array.from(carte.querySelectorAll('.suivi-ligne'));
    if (!filtres || !plus || lignes.length === 0) return;

    let filtre = 'toutes';
    let tout = false;

    function appliquer() {
        const retenues = lignes.filter(ligne => filtre === 'toutes' || ligne.dataset.priorite === filtre);
        lignes.forEach(ligne => { ligne.hidden = true; });
        retenues.forEach((ligne, i) => { ligne.hidden = !tout && i >= VISIBLES; });
        const reste = retenues.length - VISIBLES;
        plus.hidden = tout || reste <= 0;
        plus.textContent = reste > 1 ? 'Afficher les ' + reste + ' autres fédérations' : 'Afficher l’autre fédération';
    }

    filtres.hidden = false;
    filtres.addEventListener('click', event => {
        const bouton = event.target.closest('[data-filtre]');
        if (!bouton || bouton.disabled) return;
        filtre = bouton.dataset.filtre;
        tout = false;
        filtres.querySelectorAll('[data-filtre]').forEach(b => b.setAttribute('aria-pressed', String(b === bouton)));
        appliquer();
    });
    plus.addEventListener('click', () => {
        const premiereCachee = lignes.find(ligne => ligne.hidden && (filtre === 'toutes' || ligne.dataset.priorite === filtre));
        tout = true;
        appliquer();
        if (premiereCachee) premiereCachee.querySelector('a')?.focus();
    });
    appliquer();
})();
