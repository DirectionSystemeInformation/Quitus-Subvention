/*
 * Pagination des tableaux côté navigateur, 10 lignes par page :
 * - automatique pour tout tableau de plus de 10 lignes (sauf tableau placé dans un formulaire
 *   de saisie, ou marqué data-pagination="non") ; <table data-pagination="N"> impose N lignes par page ;
 * - affiche N lignes par page, avec « 1–5 sur 12 », Précédent / numéros / Suivant ;
 * - les lignes masquées restent dans la page (les champs d'un formulaire sont envoyés) ;
 * - s'ouvre sur la page qui contient un champ en erreur ;
 * - se recalcule si les lignes sont réordonnées (tri d'un tableau).
 */
(function () {
    'use strict';

    function paginer(table) {
        const taille = parseInt(table.dataset.pagination, 10) || 10;
        const corps = table.tBodies[0];
        if (!corps) return;
        const conteneur = table.closest('.table-responsive, .al-table-wrap') || table;
        const nav = document.createElement('nav');
        nav.className = 'tableau-pagination';
        nav.setAttribute('aria-label', 'Pagination du tableau');
        conteneur.insertAdjacentElement('afterend', nav);
        let page = 1;

        const lignes = () => Array.from(corps.rows);

        function rendre() {
            const toutes = lignes();
            const pages = Math.max(1, Math.ceil(toutes.length / taille));
            page = Math.min(Math.max(1, page), pages);
            toutes.forEach((ligne, i) => ligne.classList.toggle('is-page-cachee', Math.floor(i / taille) + 1 !== page));

            nav.hidden = toutes.length <= taille;
            nav.textContent = '';
            if (nav.hidden) return;

            const debut = (page - 1) * taille + 1;
            const resume = document.createElement('p');
            resume.className = 'tableau-pagination-resume';
            resume.textContent = debut + '–' + Math.min(page * taille, toutes.length) + ' sur ' + toutes.length;
            nav.appendChild(resume);

            const boutons = document.createElement('div');
            boutons.className = 'tableau-pagination-pages';
            const bouton = (libelle, cible, options = {}) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'tableau-pagination-bouton' + (options.actif ? ' is-active' : '');
                b.textContent = libelle;
                if (options.titre) b.setAttribute('aria-label', options.titre);
                if (options.actif) b.setAttribute('aria-current', 'page');
                b.disabled = !!options.desactive;
                b.addEventListener('click', () => { page = cible; rendre(); table.scrollIntoView({ block: 'nearest' }); });
                boutons.appendChild(b);
            };
            bouton('‹', page - 1, { titre: 'Page précédente', desactive: page === 1 });
            for (let p = 1; p <= pages; p++) {
                // Pages éloignées condensées : 1 … 4 5 6 … 12
                if (pages > 7 && p !== 1 && p !== pages && Math.abs(p - page) > 1) {
                    if (!boutons.lastChild || boutons.lastChild.className !== 'tableau-pagination-ellipse') {
                        const e = document.createElement('span');
                        e.className = 'tableau-pagination-ellipse';
                        e.textContent = '…';
                        boutons.appendChild(e);
                    }
                    continue;
                }
                bouton(String(p), p, { titre: 'Page ' + p, actif: p === page });
            }
            bouton('›', page + 1, { titre: 'Page suivante', desactive: page === pages });
            nav.appendChild(boutons);
        }

        // Un champ en erreur ouvre sa page.
        const erreur = corps.querySelector('.is-invalid, [aria-invalid="true"], .field-error');
        if (erreur) page = Math.floor(lignes().indexOf(erreur.closest('tr')) / taille) + 1;

        new MutationObserver(rendre).observe(corps, { childList: true });
        rendre();
    }

    document.querySelectorAll('table').forEach(function (table) {
        const choix = table.dataset.pagination;
        if (choix === 'non' || table.closest('[data-pagination="non"]') || table.dataset.paginee) return;
        const corps = table.tBodies[0];
        // Automatique : tableaux de plus de 10 lignes, sauf ceux d'un formulaire de saisie
        // (programme, pondération, fiche...) où toutes les lignes se remplissent ensemble.
        if (choix === undefined && (!corps || corps.rows.length <= 10 || table.closest('form'))) return;
        table.dataset.paginee = '1';
        paginer(table);
    });
})();
