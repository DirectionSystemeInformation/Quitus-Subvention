// Menu du compte (en-tête commun aux portails Quitus et Suivi des talents).
document.querySelectorAll('[data-usermenu]').forEach(function (menu) {
    var bouton = menu.querySelector('.platform-usermenu-toggle');
    var panneau = menu.querySelector('.platform-usermenu-panel');
    if (!bouton || !panneau) return;

    function basculer(ouvrir) {
        panneau.hidden = !ouvrir;
        bouton.setAttribute('aria-expanded', String(ouvrir));
        menu.classList.toggle('is-open', ouvrir);
    }

    bouton.addEventListener('click', function (e) {
        e.stopPropagation();
        basculer(panneau.hidden);
        if (!panneau.hidden) panneau.querySelector('a, button')?.focus();
    });
    document.addEventListener('click', function (e) {
        if (!menu.contains(e.target)) basculer(false);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !panneau.hidden) { basculer(false); bouton.focus(); }
    });
});
