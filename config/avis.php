<?php

return [
    /*
     * Les avis s'affichent toujours dans la plateforme (cloche de l'en-tête).
     * Mettre AVIS_PAR_COURRIEL=true pour les envoyer aussi par courriel, une fois
     * l'envoi configuré (MAIL_MAILER, MAIL_HOST…).
     */
    'courriel' => (bool) env('AVIS_PAR_COURRIEL', false),

    /* Rappels automatiques (commande « avis:rappels », chaque matin) : jours avant l'échéance. */
    'rappels_jours' => [7, 1],

    /* Les avis lus sont effacés après ce nombre de jours. */
    'conservation_jours' => 180,
];
