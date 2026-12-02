/*
 * Campagne : « Historique » ouvre l'évolution d'une fédération dans un panneau, chargé à la demande.
 * Sans JavaScript (ou en cas d'échec), le lien mène à la page complète de l'historique.
 */
(function () {
    'use strict';

    const dialog = document.getElementById('evolutionDialog');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    const contenu = dialog.querySelector('[data-evolution-contenu]');
    let declencheur = null;

    async function ouvrir(lien) {
        declencheur = lien;
        contenu.innerHTML = '<p class="evolution-chargement" role="status">Chargement de l’historique…</p>';
        if (!dialog.open) dialog.showModal();
        try {
            const reponse = await fetch(lien.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (!reponse.ok) throw new Error(String(reponse.status));
            contenu.innerHTML = await reponse.text();
            const fermer = contenu.querySelector('[data-evolution-fermer]');
            if (fermer) fermer.focus();
        } catch (erreur) {
            contenu.innerHTML = '';
            const message = document.createElement('p');
            message.className = 'evolution-chargement';
            message.textContent = 'Impossible de charger l’historique. ';
            const page = document.createElement('a');
            page.href = lien.href;
            page.textContent = 'Ouvrir la page de l’historique';
            message.appendChild(page);
            contenu.appendChild(message);
        }
    }

    document.addEventListener('click', event => {
        const lien = event.target.closest('a[data-evolution]');
        if (lien && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
            event.preventDefault();
            ouvrir(lien);
            return;
        }
        if (event.target.closest('[data-evolution-fermer]') || event.target === dialog) {
            dialog.close();
        }
    });

    dialog.addEventListener('close', () => {
        if (declencheur) declencheur.focus();
    });
})();
