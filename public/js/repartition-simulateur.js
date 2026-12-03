/*
 * Étape 6 (répartition), simulateur : les montants proposés suivent le barème en cours de saisie (surcharges
 * manuelles comprises), avec le total et l'écart à l'enveloppe ; « Ajuster le barème à l'enveloppe » répartit
 * l'enveloppe en gardant les écarts entre paliers. Rien n'est enregistré : le formulaire reste à soumettre.
 */
(function () {
    'use strict';

    const panneau = document.querySelector('[data-simulateur]');
    const formulaire = panneau ? panneau.parentElement.querySelector('form[data-campaign-edit]') : null;
    if (!panneau || !formulaire) return;
    const enveloppe = panneau.querySelector('[data-simulateur-enveloppe]');
    const bouton = panneau.querySelector('[data-simulateur-ajuster]');
    const bilan = panneau.querySelector('[data-simulateur-bilan]');
    const baremes = Array.from(formulaire.querySelectorAll('input[name^="bareme["]'));
    const lignes = Array.from(formulaire.querySelectorAll('tr[data-categorie-ajustee]')).map(ligne => {
        const cellule = ligne.querySelector('[data-montant-propose]');
        return { palier: ligne.dataset.categorieAjustee, cellule, surcharge: ligne.querySelector('input[name^="overrides["]'), enregistre: cellule ? cellule.dataset.montantPropose : '' };
    });
    if (!enveloppe || !bouton || !bilan || baremes.length === 0) return;

    const nombre = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 });
    const lire = valeur => {
        const chiffres = String(valeur ?? '').replace(/[^\d]/g, '');
        return chiffres === '' ? null : parseInt(chiffres, 10);
    };
    const palierDe = champ => champ.name.slice('bareme['.length, -1);
    const fcfa = montant => nombre.format(montant) + ' FCFA';

    function bareme() {
        const valeurs = {};
        baremes.forEach(champ => { valeurs[palierDe(champ)] = lire(champ.value); });
        return valeurs;
    }

    function actualiser() {
        const valeurs = bareme();
        let total = 0;
        let financees = 0;
        lignes.forEach(ligne => {
            const surcharge = ligne.surcharge ? lire(ligne.surcharge.value) : null;
            const montant = surcharge !== null ? surcharge : (valeurs[ligne.palier] ?? 0);
            total += montant;
            if (montant > 0) financees++;
            if (ligne.cellule) {
                ligne.cellule.textContent = montant > 0 ? fcfa(montant) : '-';
                ligne.cellule.classList.toggle('is-simule', String(montant) !== String(ligne.enregistre || 0));
            }
        });
        const disponible = lire(enveloppe.value);
        let texte = 'Total réparti avec ce barème : ' + fcfa(total) + ' pour ' + financees + ' fédération' + (financees > 1 ? 's' : '') + '.';
        if (disponible) {
            const ecart = disponible - total;
            texte += ecart >= 0 ? ' Reste de l’enveloppe : ' + fcfa(ecart) + '.' : ' Dépassement de l’enveloppe : ' + fcfa(-ecart) + '.';
        }
        bilan.textContent = texte;
        bilan.classList.toggle('is-depassement', Boolean(disponible) && total > disponible);
    }

    bouton.addEventListener('click', () => {
        const disponibleTotal = lire(enveloppe.value);
        if (!disponibleTotal) {
            bilan.textContent = 'Indiquez d’abord l’enveloppe à répartir.';
            enveloppe.focus();
            return;
        }
        // Poids de chaque palier : le barème saisi, ou, sans barème, 1 pour le palier le plus bas, 2 pour le suivant…
        const sansBareme = baremes.every(champ => !lire(champ.value));
        const poids = {};
        baremes.forEach((champ, rang) => { poids[palierDe(champ)] = sansBareme ? rang + 1 : (lire(champ.value) || 0); });
        let surcharges = 0;
        const effectifs = {};
        lignes.forEach(ligne => {
            const surcharge = ligne.surcharge ? lire(ligne.surcharge.value) : null;
            if (surcharge !== null) surcharges += surcharge;
            else effectifs[ligne.palier] = (effectifs[ligne.palier] || 0) + 1;
        });
        const diviseur = Object.keys(poids).reduce((somme, palier) => somme + poids[palier] * (effectifs[palier] || 0), 0);
        const disponible = disponibleTotal - surcharges;
        if (diviseur <= 0 || disponible <= 0) {
            bilan.textContent = disponible <= 0 ? 'Les surcharges manuelles dépassent déjà l’enveloppe.' : 'Aucune fédération à répartir selon le barème.';
            return;
        }
        const coefficient = disponible / diviseur;
        baremes.forEach(champ => {
            champ.value = Math.floor(poids[palierDe(champ)] * coefficient / 1000) * 1000;
            champ.dispatchEvent(new Event('input', { bubbles: true }));
        });
        actualiser();
    });

    enveloppe.addEventListener('input', actualiser);
    enveloppe.addEventListener('change', () => {
        const montant = lire(enveloppe.value);
        enveloppe.value = montant ? nombre.format(montant) : '';
    });
    formulaire.addEventListener('input', actualiser);
    panneau.hidden = false;
    actualiser();
})();
