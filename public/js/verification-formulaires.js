/*
 * Vérification de tous les formulaires avant l'envoi (Quitus, Suivi des talents, pages de connexion).
 *
 * Tant qu'un champ est à corriger, rien n'est envoyé ni enregistré : chaque erreur s'affiche sous son
 * champ avec un message court qui dit comment corriger, la page se place sur le premier champ concerné.
 * Le serveur vérifie de nouveau tout, avec les mêmes messages (lang/fr/validation.php).
 *
 * Ne sont pas concernés :
 *  - les formulaires de recherche et de filtre (méthode GET) ;
 *  - ceux qui ont déjà leur propre vérification (attribut novalidate, classe js-validate, création de compte) ;
 *  - un bouton « formnovalidate » (ex. « Enregistrer le brouillon ») : il enregistre sans contrôle ;
 *  - un formulaire marqué data-sans-verification.
 */
(function () {
    'use strict';

    var MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    function dateLisible(iso) {
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso || '');
        return m ? (parseInt(m[3], 10) + ' ' + MOIS[parseInt(m[2], 10) - 1] + ' ' + m[1]) : iso;
    }

    function nombreLisible(n) {
        var x = parseFloat(n);
        return isNaN(x) ? n : x.toLocaleString('fr-FR');
    }

    // Champ à paliers (montant arrondi au millier, note au demi-point) : les valeurs acceptées les plus proches.
    function valeursProches(el, pas) {
        var base = parseFloat(el.min !== '' ? el.min : el.defaultValue) || 0;
        var bas = base + Math.floor((parseFloat(el.value) - base) / pas) * pas;
        var haut = bas + pas;
        var choix = nombreLisible(bas) + (el.max !== '' && haut > parseFloat(el.max) ? '' : ' ou ' + nombreLisible(haut));
        return 'Saisissez ' + choix + ' : les valeurs vont de ' + nombreLisible(pas) + ' en ' + nombreLisible(pas) + '.';
    }

    function estCandidat(form) {
        if (form.dataset.verifPrete) return true;    // déjà pris en charge (novalidate posé par ce script)
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return false;
        if (form.hasAttribute('novalidate') || form.classList.contains('js-validate')) return false;
        if (form.id === 'registerForm' || form.hasAttribute('data-sans-verification')) return false;
        return true;
    }

    function estVisible(el) {
        var cible = el.tomselect ? el.tomselect.wrapper : el;
        return !!(cible.offsetWidth || cible.offsetHeight || cible.getClientRects().length);
    }

    function ouvrirDetails(el) {
        for (var p = el.parentElement; p; p = p.parentElement) {
            if (p.tagName === 'DETAILS') p.open = true;
        }
    }

    function reglesMotDePasse(v) {
        var manque = [];
        if (v.length < 8) manque.push('8 caractères minimum');
        if (!/\p{L}/u.test(v)) manque.push('une lettre');
        if (!/\p{N}/u.test(v)) manque.push('un chiffre');
        if (!/[\p{Z}\p{S}\p{P}]/u.test(v)) manque.push('un caractère spécial');
        return manque;
    }

    function fichierAccepte(fichier, accept) {
        if (!accept) return true;
        var nom = fichier.name.toLowerCase();
        return accept.split(',').some(function (a) {
            a = a.trim().toLowerCase();
            if (!a) return false;
            if (a.charAt(0) === '.') return nom.slice(-a.length) === a;
            if (a.slice(-2) === '/*') return (fichier.type || '').indexOf(a.slice(0, -1)) === 0;
            return fichier.type === a;
        });
    }

    function formatsLisibles(accept) {
        return accept.split(',').map(function (a) {
            a = a.trim();
            if (a.charAt(0) === '.') return a.slice(1).toUpperCase();
            if (a === 'application/pdf') return 'PDF';
            if (a === 'image/*') return 'image';
            return '';
        }).filter(function (a, i, t) { return a && t.indexOf(a) === i; }).join(', ');
    }

    // Dénomination, numéro d'arrêté : nomme le signe à enlever, d'après la liste donnée par le serveur.
    function signeRefuse(el) {
        var texte = el.value.trim();
        if (!el.dataset.signesAcceptes || !texte) return '';
        var signe = (texte.match(new RegExp('[^' + el.dataset.signesAcceptes + ']', 'u')) || [''])[0];
        if (/\p{C}/u.test(signe)) return 'Un caractère invisible s’est glissé dans ce champ : effacez tout, puis retapez le texte.';
        if (signe) return 'Le signe « ' + signe + ' » n’est pas accepté : enlevez-le ou remplacez-le.';
        return /^[\p{L}\p{N}]/u.test(texte) ? '' : 'Commencez par une lettre ou un chiffre.';
    }
    window.QuitusFormulaires = { signeRefuse: signeRefuse };    // repris par creation-compte.js

    // Message pour un champ, ou '' s'il est correct.
    function message(el, form) {
        var v = el.validity;
        var type = (el.type || '').toLowerCase();
        var valeur = el.value || '';

        if (v.valueMissing) {
            if (type === 'checkbox') return 'Cochez cette case pour continuer.';
            if (type === 'radio') return 'Choisissez une des options.';
            if (type === 'file') return 'Choisissez un fichier.';
            if (el.tagName === 'SELECT') return 'Choisissez une option dans la liste.';
            return 'Ce champ est à remplir.';
        }
        if (v.badInput) {
            if (type === 'number') return 'Saisissez un nombre (chiffres uniquement).';
            if (/date|time|month|week/.test(type)) return 'Date incomplète : choisissez-la dans le calendrier.';
            return 'Valeur non reconnue : vérifiez la saisie.';
        }
        if (v.typeMismatch) {
            if (type === 'email') return 'Adresse incomplète : elle doit ressembler à nom@exemple.bf.';
            if (type === 'url') return 'Adresse web incomplète : elle doit commencer par https://.';
            return 'Format non reconnu : vérifiez la saisie.';
        }
        if (v.rangeUnderflow) {
            return /date/.test(type) ? 'Choisissez une date à partir du ' + dateLisible(el.min) + '.'
                : 'Saisissez une valeur d’au moins ' + nombreLisible(el.min) + '.';
        }
        if (v.rangeOverflow) {
            return /date/.test(type) ? 'Choisissez une date jusqu’au ' + dateLisible(el.max) + ' au plus tard.'
                : 'Saisissez une valeur de ' + nombreLisible(el.max) + ' au maximum.';
        }
        if (v.stepMismatch) {
            var pas = el.getAttribute('step') || '1';
            if (parseFloat(pas) === 1) return 'Saisissez un nombre entier, sans virgule.';
            if (/^0?\.0*1$/.test(pas)) return 'Trop de chiffres après la virgule : ' + pas.split('.')[1].length + ' au maximum.';
            return valeursProches(el, parseFloat(pas));
        }
        if (v.tooShort) return 'Au moins ' + el.minLength + ' caractères (actuellement ' + valeur.length + ').';
        if (v.tooLong) return el.maxLength + ' caractères au maximum : raccourcissez le texte.';
        if (v.patternMismatch) return el.dataset.messageFormat || el.title || 'Format non reconnu : vérifiez la saisie.';

        if (type === 'email' && valeur && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(valeur.trim())) {
            return 'Adresse incomplète : elle doit ressembler à nom@exemple.bf.';
        }
        if (type === 'file' && el.files && el.files.length) {
            var maxMo = parseFloat(el.dataset.maxMo || '') || (parseFloat(el.dataset.maxKo || '') / 1024) || 0;
            for (var i = 0; i < el.files.length; i++) {
                var f = el.files[i];
                if (!fichierAccepte(f, el.getAttribute('accept'))) {
                    var formats = formatsLisibles(el.getAttribute('accept'));
                    return '« ' + f.name + ' » : format non accepté' + (formats ? ', choisissez un fichier ' + formats : '') + '.';
                }
                if (maxMo && f.size > maxMo * 1024 * 1024) {
                    return '« ' + f.name + ' » fait ' + (f.size / 1048576).toFixed(1).replace('.', ',') + ' Mo (' + String(maxMo).replace('.', ',') + ' Mo maximum) : réduisez-le.';
                }
            }
        }
        if (type === 'password' && el.name && /_confirmation$/.test(el.name)) {
            var original = form.elements[el.name.replace(/_confirmation$/, '')];
            if (original && (valeur || original.value) && valeur !== original.value) return 'Les deux saisies ne sont pas identiques.';
        }
        if (type === 'password' && el.getAttribute('autocomplete') === 'new-password' && !/_confirmation$/.test(el.name || '') && valeur) {
            var manque = reglesMotDePasse(valeur);
            if (manque.length) return 'Il manque : ' + manque.join(', ') + '.';
        }
        return signeRefuse(el);
    }

    function styleBootstrap(el) {
        return el.classList.contains('form-control') || el.classList.contains('form-select') || el.classList.contains('form-check-input');
    }

    function ancre(el) {
        if (el.tomselect) return el.tomselect.wrapper;
        if (el.type === 'checkbox' || el.type === 'radio') return el.closest('.form-check, label') || el;
        return el.closest('.form-input-wrapper, .input-group, .input-money') || el;
    }

    // Retire les messages déjà affichés pour ce champ (les nôtres, et ceux renvoyés par le serveur).
    function effacer(el) {
        var ids = (el.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
        var restants = ids.filter(function (id) {
            var n = document.getElementById(id);
            if (n && (n.classList.contains('field-error') || n.classList.contains('invalid-feedback'))) { n.remove(); return false; }
            return true;
        });
        var suivant = ancre(el).nextElementSibling;
        while (suivant && (suivant.hasAttribute('data-verif') || suivant.classList.contains('invalid-feedback') || suivant.classList.contains('server-field-error'))) {
            var s = suivant; suivant = suivant.nextElementSibling; s.remove();
        }
        if (restants.length) el.setAttribute('aria-describedby', restants.join(' ')); else el.removeAttribute('aria-describedby');
        el.classList.remove('is-invalid');
        el.removeAttribute('aria-invalid');
    }

    var compteur = 0;
    function afficher(el, texte) {
        effacer(el);
        if (!texte) return;
        var p = document.createElement(styleBootstrap(el) ? 'div' : 'p');
        p.className = styleBootstrap(el) ? 'invalid-feedback d-block' : 'field-error';
        p.id = 'verif-' + (++compteur);
        p.setAttribute('data-verif', '');
        p.textContent = texte;
        ancre(el).insertAdjacentElement('afterend', p);
        el.classList.add('is-invalid');
        el.setAttribute('aria-invalid', 'true');
        el.setAttribute('aria-describedby', ((el.getAttribute('aria-describedby') || '') + ' ' + p.id).trim());
    }

    function champsDe(form) {
        var vus = {};
        return Array.prototype.filter.call(form.elements, function (el) {
            if (!el.willValidate || el.disabled || /^(submit|button|reset|hidden|image)$/.test(el.type)) return false;
            if (el.type === 'radio') { if (vus[el.name]) return false; vus[el.name] = true; }
            return true;
        });
    }

    function inchange(el) {
        if (el.type === 'file') return false;
        if (el.type === 'checkbox' || el.type === 'radio') return el.checked === el.defaultChecked;
        if (el.tagName === 'SELECT') {
            return Array.prototype.every.call(el.options, function (o) { return o.selected === o.defaultSelected; });
        }
        return el.value === el.defaultValue;
    }

    function verifierChamp(el, form) {
        var texte = message(el, form);
        // Erreur signalée par le serveur (ex. « adresse déjà utilisée ») : elle reste tant que le champ n'a pas changé.
        if (!texte && el.classList.contains('is-invalid') && !el.dataset.verifErreur && inchange(el)) return true;
        afficher(el, texte);
        if (texte) el.dataset.verifErreur = '1'; else delete el.dataset.verifErreur;
        return !texte;
    }

    function bandeau(form, nb) {
        var b = form.querySelector(':scope > [data-verif-resume]');
        if (!nb) { if (b) b.remove(); return; }
        if (!b) {
            b = document.createElement('div');
            b.setAttribute('data-verif-resume', '');
            b.setAttribute('role', 'alert');
            b.className = document.body.classList.contains('auth-page') ? 'auth-feedback auth-feedback-error'
                : (document.querySelector('.platform-app') ? 'notice notice-error' : 'alert alert-danger');
            form.insertBefore(b, form.firstElementChild);
        }
        b.textContent = (nb === 1 ? 'Un champ est à corriger' : nb + ' champs sont à corriger') + ' : l’indication se trouve sous le champ concerné.';
    }

    function preparer(form) {
        if (form.dataset.verifPrete) return;
        form.dataset.verifPrete = '1';
        form.noValidate = true;   // nos messages remplacent les bulles du navigateur

        form.addEventListener('input', function (e) {
            var el = e.target;
            if (el.classList && el.classList.contains('is-invalid')) verifierChamp(el, form);
            if (el.type === 'password' && el.name && form.elements[el.name + '_confirmation']) {
                var conf = form.elements[el.name + '_confirmation'];
                if (conf.classList.contains('is-invalid')) verifierChamp(conf, form);
            }
        });
        form.addEventListener('change', function (e) {
            var el = e.target;
            if (el.willValidate && (el.type === 'file' || el.classList.contains('is-invalid'))) verifierChamp(el, form);
        });
        form.addEventListener('focusout', function (e) {
            var el = e.target;
            // En cliquant sur un bouton d'envoi : on laisse l'envoi vérifier (un message affiché ici
            // décalerait le bouton et le clic serait perdu).
            var vers = e.relatedTarget;
            if (vers && vers.form === form && (vers.type === 'submit' || vers.type === 'image')) return;
            if (el.willValidate && el.value && !inchange(el) && !/^(submit|button|checkbox|radio|file)$/.test(el.type)) verifierChamp(el, form);
        });
    }

    // Phase de capture : la vérification passe avant les autres actions (fenêtre de confirmation, etc.).
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!(form instanceof HTMLFormElement) || !estCandidat(form)) return;
        preparer(form);
        if (e.submitter && e.submitter.formNoValidate) return;

        var premier = null;
        var nb = 0;
        champsDe(form).forEach(function (el) {
            if (!estVisible(el)) ouvrirDetails(el);
            if (!estVisible(el)) return;      // champ masqué (onglet fermé…) : le serveur le vérifiera
            if (!verifierChamp(el, form)) {
                nb++;
                if (!premier) premier = el;
            }
        });

        if (!nb) { bandeau(form, 0); return; }
        e.preventDefault();
        e.stopImmediatePropagation();
        if (champsDe(form).length > 3) bandeau(form, nb);
        var cible = premier.tomselect ? premier.tomselect : premier;
        cible.focus();
        (premier.tomselect ? premier.tomselect.wrapper : premier).scrollIntoView({ block: 'center', behavior: 'smooth' });
    }, true);

    // Prépare dès l'ouverture de la page les formulaires concernés (messages dès la sortie d'un champ).
    function init() {
        Array.prototype.forEach.call(document.forms, function (form) { if (estCandidat(form)) preparer(form); });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
