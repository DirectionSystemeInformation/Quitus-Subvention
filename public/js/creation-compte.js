/*
 * Formulaire « Créer un compte » (fédération) : vérification avant l'envoi.
 * Tant qu'un champ est à corriger, rien n'est envoyé ni enregistré. Chaque erreur s'affiche
 * sous son champ avec un message court qui dit comment corriger. Les mêmes règles sont
 * vérifiées de nouveau par le serveur (AuthController::register).
 */
(function () {
    'use strict';

    var form = document.getElementById('registerForm');
    if (!form) return;

    // Les bulles du navigateur sont remplacées par nos messages (sans JavaScript, elles restent actives).
    form.noValidate = true;

    var MAX_MO = 5;
    var champ = function (id) { return document.getElementById(id); };
    var champs = {
        federation: champ('registerFederation'),
        numero: champ('registerArrete'),
        date: champ('registerArreteDate'),
        fichier: champ('registerArreteFichier'),
        email: champ('registerEmail'),
        mdp: champ('registerPassword'),
        confirmation: champ('registerPasswordConfirmation')
    };
    var resume = champ('registerResume');
    var regles = champ('registerPasswordRegles');

    function reglesMotDePasse(valeur) {
        return {
            longueur: valeur.length >= 8,
            lettre: /\p{L}/u.test(valeur),
            chiffre: /\p{N}/u.test(valeur),
            special: /[\p{Z}\p{S}\p{P}]/u.test(valeur)
        };
    }

    function aujourdhui() {
        var d = new Date();
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }

    // Message à afficher pour un champ, ou '' s'il est correct.
    function verifier(el) {
        var v = (el.value || '').trim();
        switch (el) {
            case champs.federation:
                return v ? window.QuitusFormulaires.signeRefuse(el) : 'Indiquez le nom de votre fédération.';
            case champs.numero:
                return v ? window.QuitusFormulaires.signeRefuse(el) : 'Indiquez le numéro de l’arrêté, par exemple 2024-0123/MSJE/SG.';
            case champs.date:
                if (!v) return el.validity && el.validity.badInput ? 'Date incomplète : choisissez-la dans le calendrier.' : 'Indiquez la date de l’arrêté.';
                return v > aujourdhui() ? 'La date de l’arrêté ne peut pas être dans le futur.' : '';
            case champs.fichier: {
                var f = el.files && el.files[0];
                if (!f) return 'Joignez l’arrêté scanné en PDF.';
                if (!/\.pdf$/i.test(f.name) && f.type !== 'application/pdf') return 'Le fichier doit être un PDF.';
                if (f.size > MAX_MO * 1024 * 1024) {
                    var mo = (f.size / 1024 / 1024).toFixed(1).replace('.', ',');
                    return 'Le PDF fait ' + mo + ' Mo (5 Mo maximum) : réduisez-le, ou scannez-le en qualité plus basse.';
                }
                return '';
            }
            case champs.email:
                if (!v) return 'Indiquez votre adresse e-mail.';
                return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v) ? '' : 'Adresse incomplète : elle doit ressembler à nom@exemple.bf.';
            case champs.mdp: {
                if (!el.value) return 'Choisissez un mot de passe.';
                var r = reglesMotDePasse(el.value);
                var manque = [];
                if (!r.longueur) manque.push('8 caractères minimum');
                if (!r.lettre) manque.push('une lettre');
                if (!r.chiffre) manque.push('un chiffre');
                if (!r.special) manque.push('un caractère spécial');
                return manque.length ? 'Il manque : ' + manque.join(', ') + '.' : '';
            }
            case champs.confirmation:
                if (!el.value) return 'Saisissez de nouveau le mot de passe.';
                return el.value === champs.mdp.value ? '' : 'Les deux mots de passe ne sont pas identiques.';
        }
        return '';
    }

    function zoneErreur(el) {
        var groupe = el.closest('.form-group');
        var p = groupe.querySelector('.field-error');
        if (!p) {
            p = document.createElement('p');
            p.className = 'field-error';
            p.id = el.id + 'Error';
            groupe.appendChild(p);
        }
        return p;
    }

    function afficher(el, message) {
        var groupe = el.closest('.form-group');
        var p = groupe.querySelector('.field-error');
        var decrit = (el.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
        if (message) {
            p = zoneErreur(el);
            p.textContent = message;
            el.setAttribute('aria-invalid', 'true');
            el.classList.add('is-invalid');
            if (decrit.indexOf(p.id) === -1) decrit.push(p.id);
        } else {
            if (p) {
                decrit = decrit.filter(function (id) { return id !== p.id; });
                p.remove();
            }
            el.removeAttribute('aria-invalid');
            el.classList.remove('is-invalid');
        }
        if (decrit.length) el.setAttribute('aria-describedby', decrit.join(' '));
        else el.removeAttribute('aria-describedby');
        return !message;
    }

    function valider(el) { return afficher(el, verifier(el)); }

    function majRegles() {
        if (!regles) return;
        var r = reglesMotDePasse(champs.mdp.value);
        regles.querySelectorAll('li[data-regle]').forEach(function (li) {
            li.classList.toggle('ok', !!r[li.dataset.regle]);
        });
    }

    var liste = Object.keys(champs).map(function (k) { return champs[k]; }).filter(Boolean);

    liste.forEach(function (el) {
        // Vérifié en quittant le champ ; une fois signalé, le message se met à jour pendant la correction.
        el.addEventListener('blur', function (e) {
            // Clic sur « Créer le compte » : l'envoi vérifie tout (un message affiché ici décalerait le bouton).
            if (e.relatedTarget && e.relatedTarget.form === form && e.relatedTarget.type === 'submit') return;
            if (el.value || el.classList.contains('is-invalid')) valider(el);
        });
        el.addEventListener('change', function () { if (el.type === 'file' || el.type === 'date' || el.classList.contains('is-invalid')) valider(el); });
        el.addEventListener('input', function () {
            if (el.classList.contains('is-invalid')) valider(el);
            if (el === champs.mdp) {
                majRegles();
                if (champs.confirmation.classList.contains('is-invalid') || champs.confirmation.value) valider(champs.confirmation);
            }
        });
    });
    majRegles();

    form.addEventListener('submit', function (e) {
        // Le rappel du serveur portait sur l'envoi précédent : il laisse la place au nôtre.
        var rappel = document.querySelector('[data-rappel-serveur]');
        if (rappel) rappel.remove();

        var premier = null;
        var nb = 0;
        liste.forEach(function (el) {
            if (!valider(el)) {
                nb++;
                if (!premier) premier = el;
            }
        });
        if (!nb) {
            if (resume) resume.hidden = true;
            return;
        }
        e.preventDefault();
        if (resume) {
            resume.textContent = (nb === 1 ? 'Un champ est à corriger' : nb + ' champs sont à corriger') + ' : l’indication se trouve sous le champ concerné.';
            resume.hidden = false;
        }
        premier.focus();
        premier.scrollIntoView({ block: 'center', behavior: 'smooth' });
    });
})();
