/*
 * Comparateur de fédérations : au plus quatre cases cochées ; les autres se grisent une fois la limite atteinte.
 * Sans JavaScript, le serveur refuse simplement une sélection de plus de quatre fédérations.
 */
(function () {
    'use strict';

    const MAXIMUM = 4;
    const formulaire = document.querySelector('[data-comparer]');
    if (!formulaire) return;
    const cases = Array.from(formulaire.querySelectorAll('input[type="checkbox"]'));
    const compte = formulaire.querySelector('[data-comparer-compte]');

    function actualiser() {
        const cochees = cases.filter(c => c.checked).length;
        cases.forEach(c => { c.disabled = !c.checked && cochees >= MAXIMUM; });
        if (compte) compte.textContent = '(' + cochees + ' sur ' + MAXIMUM + ')';
    }

    formulaire.addEventListener('change', actualiser);
    actualiser();
})();
