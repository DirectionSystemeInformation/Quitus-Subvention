/*
 * Fiche de renseignement : calculs, rubriques, cohérence et aides de saisie.
 * - data-somme="a b c" : somme des champs data-k listés (data-fcfa : en FCFA) ;
 * - data-taux="a b / c d" : (somme a, b) / (somme c, d), en pourcentage ;
 * - [data-nav] : état de chaque rubrique (vide, en cours, complète) ;
 * - [data-alerte] : contrôles de cohérence, affichés sous la rubrique ;
 * - [data-reprendre] / [data-zeros] : reprise d'un repère, cases vides à 0.
 */
(function () {
    'use strict';
    const form = document.querySelector('[data-fiche]');
    if (!form) return;

    const champ = cle => form.querySelector('[data-k="' + cle + '"]');
    const rempli = cle => { const c = champ(cle); return !!c && String(c.value).trim() !== ''; };
    const valeur = cle => { const c = champ(cle); return c ? Number(String(c.value).replace(/\D/g, '')) || 0 : 0; };
    const somme = liste => liste.trim().split(/\s+/).filter(Boolean).reduce((total, cle) => total + valeur(cle), 0);
    const nombre = n => n.toLocaleString('fr-FR', { maximumFractionDigits: 1 });
    const fcfa = n => n.toLocaleString('fr-FR') + ' FCFA';
    const NIVEAUX = { zonales: 'zonales', continentales: 'continentales', internationales: 'internationales', mondiales: 'mondiales' };
    const METAUX = { or: 'Or', argent: 'Argent', bronze: 'Bronze' };
    const RUBRIQUES = { execution: 'execution.', financements: 'financements.', performance: 'performance.', gouvernance: 'gouvernance.' };

    function calculs() {
        document.querySelectorAll('[data-somme]').forEach(sortie => {
            const total = somme(sortie.dataset.somme);
            sortie.textContent = sortie.hasAttribute('data-fcfa') ? fcfa(total) : nombre(total);
        });
        document.querySelectorAll('[data-taux]').forEach(sortie => {
            const [haut, bas] = sortie.dataset.taux.split('/');
            const denominateur = somme(bas);
            sortie.textContent = denominateur > 0 ? nombre(Math.round(somme(haut) / denominateur * 1000) / 10) + ' %' : '-';
        });
    }

    function etatRubrique(cle) {
        let champs;
        if (cle === 'contraintes') {
            champs = Array.from(form.querySelectorAll('[data-t]'));
        } else {
            champs = Array.from(form.querySelectorAll('[data-k^="' + RUBRIQUES[cle] + '"]'));
        }
        const faits = champs.filter(c => String(c.value).trim() !== '').length;
        return faits === 0 ? 'vide' : (faits === champs.length ? 'complete' : 'partielle');
    }

    function rubriques() {
        let completes = 0;
        const liens = document.querySelectorAll('[data-nav]');
        liens.forEach(lien => {
            const etat = etatRubrique(lien.dataset.nav);
            lien.dataset.etat = etat;
            if (etat === 'complete') completes++;
            const texte = lien.querySelector('[data-nav-etat]');
            if (texte) texte.textContent = etat === 'complete' ? ' : complète' : (etat === 'partielle' ? ' : en cours' : ' : à remplir');
        });
        const progression = document.querySelector('[data-progression]');
        if (progression) progression.textContent = completes + ' / ' + liens.length + ' complètes';
    }

    // Une alerte = [ton, texte] ; « erreur » : la soumission sera refusée par le serveur.
    function alertes() {
        const parRubrique = { execution: [], financements: [], performance: [] };

        [['nat', 'Nationales'], ['inter', 'Internationales']].forEach(([portee, libelle]) => {
            if (!rempli('execution.programmees.' + portee)) return;
            const p = valeur('execution.programmees.' + portee);
            const r = valeur('execution.realisees.' + portee);
            const n = valeur('execution.non_realisees.' + portee);
            if (r > p) {
                parRubrique.execution.push(['erreur', libelle + ' : ' + r + ' activités réalisées pour ' + p + ' programmées.']);
            } else if (rempli('execution.realisees.' + portee) && rempli('execution.non_realisees.' + portee) && r + n !== p) {
                parRubrique.execution.push(['attention', libelle + ' : réalisées (' + r + ') + non réalisées (' + n + ') = ' + (r + n) + ', pour ' + p + ' programmées.']);
            }
        });

        const zone = document.querySelector('[data-alerte="financements"]');
        const plateforme = zone && zone.dataset.subventionPlateforme ? Number(zone.dataset.subventionPlateforme) : null;
        if (plateforme !== null && rempli('financements.subvention') && valeur('financements.subvention') !== plateforme) {
            parRubrique.financements.push(['info', 'La subvention saisie (' + fcfa(valeur('financements.subvention')) + ') diffère de celle accordée sur la plateforme (' + fcfa(plateforme) + ').']);
        }
        if (valeur('financements.apport_partenaires') > 0 && valeur('financements.nb_partenaires') === 0) {
            parRubrique.financements.push(['attention', 'Un apport des partenaires est saisi : indiquez le nombre de partenaires.']);
        }

        const ecarts = [];
        Object.entries(NIVEAUX).forEach(([niveau, libelleNiveau]) => {
            let medaillesNiveau = 0;
            Object.entries(METAUX).forEach(([metal, libelleMetal]) => {
                const m = 'performance.medailles.' + niveau + '.' + metal;
                const g = 'performance.medailles_genre.' + niveau + '.' + metal + '.g';
                const f = 'performance.medailles_genre.' + niveau + '.' + metal + '.f';
                medaillesNiveau += valeur(m);
                if (rempli(m) && (rempli(g) || rempli(f)) && valeur(g) + valeur(f) !== valeur(m)) {
                    ecarts.push(libelleMetal + ' ' + libelleNiveau + ' : ' + valeur(m) + ' médaille' + (valeur(m) > 1 ? 's' : '') + ', ' + (valeur(g) + valeur(f)) + ' médaillé' + (valeur(g) + valeur(f) > 1 ? 's' : ''));
                }
            });
            if (medaillesNiveau > 0 && rempli('performance.competitions.' + niveau) && valeur('performance.competitions.' + niveau) === 0) {
                parRubrique.performance.push(['attention', 'Des médailles ' + libelleNiveau + ' sont saisies, mais aucune compétition ' + libelleNiveau + '.']);
            }
        });
        if (ecarts.length) {
            parRubrique.performance.push(['info', 'À vérifier, le nombre de médaillés diffère du nombre de médailles (normal pour une épreuve par équipe ou un athlète plusieurs fois médaillé) : ' + ecarts.join(' ; ') + '.']);
        }

        Object.entries(parRubrique).forEach(([cle, liste]) => {
            const conteneur = document.querySelector('[data-alerte="' + cle + '"]');
            if (!conteneur) return;
            conteneur.textContent = '';
            liste.forEach(([ton, texte]) => {
                const p = document.createElement('p');
                p.className = 'fiche-alerte is-' + ton;
                p.textContent = texte;
                conteneur.appendChild(p);
            });
        });
    }

    function maj() {
        calculs();
        rubriques();
        alertes();
    }

    // Reprendre un repère de la plateforme (subvention accordée).
    form.addEventListener('click', event => {
        const reprendre = event.target.closest('[data-reprendre]');
        if (reprendre) {
            const cible = champ(reprendre.dataset.reprendre);
            if (cible) {
                cible.value = Number(reprendre.dataset.valeur).toLocaleString('fr-FR');
                cible.dispatchEvent(new Event('input', { bubbles: true }));
                cible.focus();
            }
            return;
        }
        const zeros = event.target.closest('[data-zeros]');
        if (zeros) {
            form.querySelectorAll('[data-k^="' + RUBRIQUES[zeros.dataset.zeros] + '"]').forEach(c => {
                if (String(c.value).trim() === '') {
                    c.value = '0';
                    c.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });
        }
    });

    // Modifications non enregistrées : on prévient avant de quitter la page.
    const instantane = () => Array.from(form.elements).map(e => e.name + '=' + e.value).join('&');
    const initial = instantane();
    let envoi = false;
    // Écouteur ajouté après celui de la confirmation : un envoi annulé reste « non envoyé ».
    form.addEventListener('submit', event => { if (!event.defaultPrevented) envoi = true; });
    window.addEventListener('beforeunload', event => {
        if (envoi || instantane() === initial) return;
        event.preventDefault();
        event.returnValue = '';
    });

    form.addEventListener('input', maj);
    form.addEventListener('change', maj);
    maj();
})();
