/*
 * Aide à la pondération (page de notation d'une fédération) :
 * - « Reprendre » recopie la note proposée par la plateforme dans le champ du critère ;
 * - « Reprendre les propositions des critères vides » remplit d'un coup les critères non notés ;
 * - pendant la saisie, chaque critère indique « ✓ Conforme » ou propose de reprendre la note,
 *   et un écart important (plus d'un tiers du barème) ouvre le commentaire facultatif.
 * Le total et la catégorie sont recalculés par campaign-workspace.js (événement « input »).
 */
(function () {
    'use strict';

    const form = document.getElementById('ponderationForm');
    if (!form) return;

    const ECART = 1 / 3;
    const lignes = Array.from(form.querySelectorAll('.score-criterion[data-proposition]'));
    const toutReprendre = document.querySelector('[data-prop-reprendre-tout]');
    const fr = n => String(Math.round(n * 10) / 10).replace('.', ',');

    const champ = ligne => ligne.querySelector('.critere-input');
    const proposition = ligne => parseFloat(ligne.dataset.proposition);
    const vide = ligne => champ(ligne).value.trim() === '';

    function actualiser(ligne) {
        const input = champ(ligne);
        const prop = proposition(ligne);
        const max = parseFloat(ligne.dataset.max) || 0;
        const valeur = parseFloat(input.value.replace(',', '.'));
        const saisie = !vide(ligne) && !Number.isNaN(valeur);
        const conforme = saisie && Math.abs(valeur - prop) < 0.001;
        const ecart = saisie && max > 0 && Math.abs(valeur - prop) > max * ECART + 0.0001;

        const ok = ligne.querySelector('[data-prop-ok]');
        const bouton = ligne.querySelector('[data-prop-reprendre]');
        if (ok) ok.hidden = !conforme;
        if (bouton) bouton.hidden = conforme;

        ligne.classList.toggle('has-ecart', ecart);
        const bloc = ligne.querySelector('[data-prop-ecart]');
        if (bloc) {
            bloc.hidden = !ecart;
            const valeurEcart = bloc.querySelector('[data-prop-ecart-valeur]');
            if (valeurEcart && saisie) valeurEcart.textContent = fr(Math.abs(valeur - prop));
        }
    }

    function compterVides() {
        if (!toutReprendre) return;
        const n = lignes.filter(vide).length;
        toutReprendre.disabled = n === 0;
        const s = n > 1 ? 's' : '';
        const libelle = toutReprendre.querySelector('[data-prop-vides-libelle]');
        if (libelle) libelle.textContent = n ? 'Reprendre les propositions des ' + n + ' critère' + s + ' vide' + s : 'Tous les critères proposés sont notés';
    }

    function reprendre(ligne) {
        const input = champ(ligne);
        input.value = String(proposition(ligne));
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }

    form.addEventListener('click', event => {
        const bouton = event.target.closest('[data-prop-reprendre]');
        if (!bouton) return;
        const ligne = bouton.closest('.score-criterion');
        reprendre(ligne);
        champ(ligne).focus();
    });

    form.addEventListener('input', event => {
        const ligne = event.target.closest('.score-criterion[data-proposition]');
        if (ligne && event.target.classList.contains('critere-input')) {
            actualiser(ligne);
            compterVides();
        }
    });

    if (toutReprendre) {
        toutReprendre.addEventListener('click', () => {
            lignes.filter(vide).forEach(reprendre);
            compterVides();
        });
    }

    lignes.forEach(actualiser);
    compterVides();
})();

/*
 * Grille de pondération, onglet « Propositions » : quand la source d'un critère change,
 * ses seuils affichés ne s'appliquent plus ; ceux par défaut de la nouvelle source le seront.
 */
(function () {
    'use strict';

    const form = document.querySelector('[data-prop-regles]');
    if (!form) return;

    form.addEventListener('change', event => {
        const select = event.target.closest('[data-prop-source]');
        if (!select) return;
        const ligne = select.closest('tr');
        const change = select.value !== select.dataset.initiale;
        const params = ligne.querySelector('[data-prop-params]');
        const message = ligne.querySelector('[data-prop-changement]');
        if (params) params.hidden = change;
        if (message) message.hidden = !change;
    });
})();
