/* Pages d'accès : les photos de fond se succèdent en fondu (toutes les 6 secondes). */
(function () {
    'use strict';
    const fonds = document.querySelectorAll('.auth-fond');
    let actuel = 0;
    if (fonds.length > 1 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        setInterval(function () {
            fonds[actuel].classList.remove('is-active');
            actuel = (actuel + 1) % fonds.length;
            fonds[actuel].classList.add('is-active');
        }, 6000);
    }
})();
