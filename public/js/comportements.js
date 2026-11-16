// Petits comportements déclarés par attributs data-*, à la place des gestionnaires en ligne
// (onclick=, onchange=...) que la politique de sécurité du contenu (CSP) interdit.
(function () {
    // <select data-envoi-auto> : envoie le formulaire dès que la valeur change.
    document.addEventListener('change', function (e) {
        var champ = e.target.closest('[data-envoi-auto]');
        if (champ && champ.form) {
            champ.form.requestSubmit ? champ.form.requestSubmit() : champ.form.submit();
        }
    });

    // <input type="checkbox" data-cocher-tout=".selecteur"> : coche ou décoche toutes les cases ciblées.
    document.addEventListener('click', function (e) {
        var maitre = e.target.closest('[data-cocher-tout]');
        if (maitre) {
            document.querySelectorAll(maitre.dataset.cocherTout).forEach(function (c) { c.checked = maitre.checked; });
        }
        if (e.target.closest('[data-imprimer]')) {
            window.print();
        }
    });

    // <body data-imprimer-auto> : ouvre la boîte d'impression au chargement.
    if (document.body && document.body.hasAttribute('data-imprimer-auto')) {
        window.addEventListener('load', function () { window.print(); });
    }
})();
