// Page de choix du portail : photos de fond en fondu (comme la page de connexion).
(function () {
    var fonds = document.querySelectorAll('.portails-fond');
    var actuel = 0;
    if (fonds.length < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    setInterval(function () {
        fonds[actuel].classList.remove('is-active');
        actuel = (actuel + 1) % fonds.length;
        fonds[actuel].classList.add('is-active');
    }, 7000);
})();
