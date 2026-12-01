/* Onglets du « Dossier de la fédération » sur la page de pondération :
   fiche de renseignement, rapport d'activité et programme budgétisé. */
(() => {
    document.querySelectorAll('[data-dossier]').forEach(dossier => {
        const onglets = Array.from(dossier.querySelectorAll('[role="tab"]'));
        const panneau = onglet => document.getElementById(onglet.getAttribute('aria-controls'));

        const choisir = (onglet, focus = false) => {
            onglets.forEach(item => {
                const actif = item === onglet;
                item.setAttribute('aria-selected', String(actif));
                item.tabIndex = actif ? 0 : -1;
                panneau(item).hidden = !actif;
            });
            panneau(onglet).scrollTop = 0;
            if (focus) onglet.focus();
        };

        onglets.forEach((onglet, index) => {
            onglet.addEventListener('click', () => choisir(onglet));
            onglet.addEventListener('keydown', event => {
                const cible = {
                    ArrowRight: onglets[(index + 1) % onglets.length],
                    ArrowLeft: onglets[(index - 1 + onglets.length) % onglets.length],
                    Home: onglets[0],
                    End: onglets[onglets.length - 1],
                }[event.key];
                if (!cible) return;
                event.preventDefault();
                choisir(cible, true);
            });
        });
    });
})();
