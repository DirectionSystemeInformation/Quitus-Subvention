// Cloche des avis (en-tête Quitus) : ouverture du panneau, fermeture au clic extérieur et à Échap.
document.querySelectorAll('[data-avis]').forEach(function (cloche) {
    var bouton = cloche.querySelector('.platform-avis-toggle');
    var panneau = cloche.querySelector('.platform-avis-panel');
    if (!bouton || !panneau) return;

    function basculer(ouvrir) {
        panneau.hidden = !ouvrir;
        bouton.setAttribute('aria-expanded', String(ouvrir));
        cloche.classList.toggle('is-open', ouvrir);
    }

    bouton.addEventListener('click', function (e) {
        e.stopPropagation();
        basculer(panneau.hidden);
        if (!panneau.hidden) panneau.querySelector('a, button')?.focus();
    });
    document.addEventListener('click', function (e) {
        if (!cloche.contains(e.target)) basculer(false);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !panneau.hidden) { basculer(false); bouton.focus(); }
    });
});
