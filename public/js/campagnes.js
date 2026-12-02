/*
 * Page des campagnes : panneau « Nouvelle campagne ».
 * - les années proposées remplissent le champ d'un clic ;
 * - le panneau se ferme avec Échap ou par un clic à l'extérieur, et place le curseur dans le champ à l'ouverture.
 */
(function () {
    'use strict';

    const panneau = document.querySelector('[data-campagne-nouvelle]');
    if (!panneau) return;

    const champ = panneau.querySelector('input[name="annee_n1"]');
    const annees = Array.from(panneau.querySelectorAll('[data-annee]'));

    const marquer = () => annees.forEach(bouton => {
        bouton.setAttribute('aria-pressed', bouton.dataset.annee === champ.value ? 'true' : 'false');
    });

    annees.forEach(bouton => bouton.addEventListener('click', () => {
        champ.value = bouton.dataset.annee;
        champ.removeAttribute('aria-invalid');
        marquer();
        champ.focus();
    }));
    champ.addEventListener('input', marquer);

    panneau.addEventListener('toggle', () => {
        if (panneau.open) champ.focus();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && panneau.open) {
            panneau.open = false;
            panneau.querySelector('summary').focus();
        }
    });
    document.addEventListener('click', event => {
        if (panneau.open && !panneau.contains(event.target)) panneau.open = false;
    });
})();
