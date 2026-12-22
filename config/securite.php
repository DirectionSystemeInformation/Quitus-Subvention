<?php

return [
    /*
     * Adresses IP (ou plages CIDR) autorisées à accéder aux zones d'administration
     * (/admin et administration du suivi des talents). Vide = aucune restriction.
     * Exemple : ADMIN_IPS="196.28.245.0/24,41.138.100.12"
     */
    'admin_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('ADMIN_IPS', ''))))),

    /*
     * Durée (en minutes) pendant laquelle une confirmation du mot de passe reste valable
     * pour les actions sensibles (comptes, droits, ouvertures de saisie).
     */
    'confirmation_minutes' => (int) env('SECURITE_CONFIRMATION_MINUTES', 15),

    /*
     * En-tête HSTS (HTTPS obligatoire) envoyé par l'application en production.
     * Un seul composant doit l'envoyer (RFC 6797) : mettre false quand le serveur web
     * ou le proxy placé devant la plateforme (nginx) l'ajoute déjà, sinon il est en double.
     */
    'hsts' => (bool) env('SECURITE_HSTS', true),
];
