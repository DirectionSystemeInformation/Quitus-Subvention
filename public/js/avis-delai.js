/*
 * Avis du délai de justification affiché après la déclaration d'une activité sans pièce.
 * Se ferme avec le bouton « OK » ou par un clic sur le fond assombri autour de la fenêtre.
 */
(function () {
    'use strict';
    const fenetre = document.getElementById('avisDelai');
    if (!fenetre) return;
    const ok = document.getElementById('avisDelaiOk');

    function fermer() {
        fenetre.classList.remove('active');
        fenetre.hidden = true;
        document.body.style.overflow = '';
    }

    document.body.style.overflow = 'hidden';
    setTimeout(function () { ok.focus(); }, 50);

    fenetre.addEventListener('keydown', function (e) {
        // Le focus reste sur « OK » tant que la fenêtre est ouverte.
        if (e.key === 'Tab') {
            e.preventDefault();
            ok.focus();
        }
    });

    ok.addEventListener('click', fermer);
    fenetre.addEventListener('click', function (e) {
        if (e.target === fenetre) fermer();
    });
})();
