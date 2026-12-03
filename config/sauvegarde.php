<?php

/*
 * Sauvegardes automatiques de la plateforme (voir App\Support\Sauvegarde et docs/sauvegardes.md).
 */
return [

    // Dossier des sauvegardes. De préférence sur un autre disque que la plateforme, ou copié ailleurs
    // chaque jour : une sauvegarde sur le même disque ne protège pas d'une panne de ce disque.
    'dossier' => env('SAUVEGARDE_DOSSIER') ?: storage_path('app/sauvegardes'),

    // Durée de conservation, en jours, des copies de la base et des pièces retirées de la plateforme.
    // Les 7 copies de la base les plus récentes sont gardées quelle que soit leur ancienneté.
    'jours' => (int) env('SAUVEGARDE_JOURS', 30),

    // Heure de la sauvegarde quotidienne (heure du serveur).
    'heure' => env('SAUVEGARDE_HEURE', '02:00'),

    // Connexion à sauvegarder (vide : la connexion par défaut).
    'connexion' => env('SAUVEGARDE_CONNEXION') ?: null,

    // Dossiers des pièces déposées, copiés à l'identique dans « fichiers/ ».
    'fichiers' => [
        storage_path('app/private'),
        storage_path('app/public'),
    ],

    // Tables dont seule la structure est sauvegardée : données temporaires, sans valeur après une restauration
    // (et des tâches en file d'attente rejouées après une restauration feraient des envois en double).
    'structure_seule' => ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches'],

];
