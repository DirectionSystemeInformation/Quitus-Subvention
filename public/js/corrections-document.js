/*
 * Document d'une fédération, examen par la DSHN : « Signaler » une ligne ouvre la saisie
 * de la correction attendue (sous la ligne) et met à jour le compteur du formulaire de renvoi.
 */
(function () {
    'use strict';

    const formulaire = document.querySelector('[data-rejet]');
    const cases = Array.from(document.querySelectorAll('[data-correction-case]'));
    if (!formulaire || !cases.length) return;

    const compteur = formulaire.querySelector('[data-rejet-compte]');
    const bouton = formulaire.querySelector('button[type="submit"]');

    function actualiser() {
        const n = cases.filter(c => c.checked).length;
        if (compteur) compteur.textContent = n ? n + ' ligne' + (n > 1 ? 's' : '') + ' signalée' + (n > 1 ? 's' : '') : 'Aucune ligne signalée';
        if (bouton) bouton.textContent = n ? 'Renvoyer avec ' + n + ' ligne' + (n > 1 ? 's' : '') + ' à corriger' : 'Renvoyer à la fédération';
    }

    cases.forEach(caseLigne => caseLigne.addEventListener('change', () => {
        const saisie = document.getElementById(caseLigne.getAttribute('aria-controls'));
        const ligne = caseLigne.closest('[data-correction-ligne]');
        if (saisie) {
            saisie.hidden = !caseLigne.checked;
            const texte = saisie.querySelector('textarea');
            if (texte) {
                texte.required = caseLigne.checked;
                if (caseLigne.checked) texte.focus();
            }
        }
        if (ligne) ligne.classList.toggle('is-signalee', caseLigne.checked);
        actualiser();
    }));

    // Après un échec de validation, les lignes déjà cochées gardent leur saisie obligatoire.
    cases.forEach(caseLigne => {
        const saisie = document.getElementById(caseLigne.getAttribute('aria-controls'));
        const texte = saisie && saisie.querySelector('textarea');
        if (texte) texte.required = caseLigne.checked;
    });
    actualiser();
})();
