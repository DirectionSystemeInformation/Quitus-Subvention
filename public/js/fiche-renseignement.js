/*
 * Fiche de renseignement : totaux et taux calculés pendant la saisie.
 * - data-somme="a b c" : somme des champs data-k listés (data-fcfa : en FCFA) ;
 * - data-taux="a b / c d" : (somme a, b) / (somme c, d), en pourcentage.
 */
(function () {
    'use strict';
    const form = document.querySelector('[data-fiche]');
    if (!form) return;

    const valeur = cle => {
        const champ = form.querySelector('[data-k="' + cle + '"]');
        return champ ? Number(String(champ.value).replace(/\D/g, '')) || 0 : 0;
    };
    const somme = liste => liste.trim().split(/\s+/).filter(Boolean).reduce((total, cle) => total + valeur(cle), 0);
    const nombre = n => n.toLocaleString('fr-FR', { maximumFractionDigits: 1 });

    function maj() {
        form.querySelectorAll('[data-somme]').forEach(sortie => {
            const total = somme(sortie.dataset.somme);
            sortie.textContent = sortie.hasAttribute('data-fcfa') ? nombre(total) + ' FCFA' : nombre(total);
        });
        form.querySelectorAll('[data-taux]').forEach(sortie => {
            const [haut, bas] = sortie.dataset.taux.split('/');
            const denominateur = somme(bas);
            sortie.textContent = denominateur > 0 ? nombre(Math.round(somme(haut) / denominateur * 1000) / 10) + ' %' : '-';
        });
    }

    form.addEventListener('input', maj);
    form.addEventListener('change', maj);
    maj();
})();
