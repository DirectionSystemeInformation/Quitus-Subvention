<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Purge quotidienne des événements de sécurité de plus d'un an (voir SecurityEvent::prunable).
// En production, une tâche planifiée du serveur doit lancer « php artisan schedule:run » chaque minute.
Illuminate\Support\Facades\Schedule::command('model:prune', ['--model' => [App\Models\SecurityEvent::class]])->daily();
// Suppression des jetons de réinitialisation de mot de passe expirés.
Illuminate\Support\Facades\Schedule::command('auth:clear-resets')->everyFifteenMinutes();

// Rappels du matin aux fédérations : délais de justification et sessions de dépôt (voir App\Support\Rappels).
Illuminate\Support\Facades\Schedule::command('avis:rappels')->dailyAt('07:00');
// Avis lus effacés après la durée de conservation ; traces de rappels de plus d'un an.
Illuminate\Support\Facades\Schedule::call(function () {
    Illuminate\Notifications\DatabaseNotification::whereNotNull('read_at')
        ->where('read_at', '<', now()->subDays((int) config('avis.conservation_jours', 180)))->delete();
    App\Models\RappelEnvoye::where('created_at', '<', now()->subYear())->delete();
})->name('avis:menage')->daily();
// Journal d'activité : au-delà de la durée de conservation (10 ans par défaut), archivage dans un
// fichier compressé par année (storage/app/private/archives/journal-activite) puis retrait de la base.
Illuminate\Support\Facades\Schedule::command('journal:archiver')->monthlyOn(1, '03:00')->withoutOverlapping();
// Sauvegarde de la nuit : base de données et pièces déposées (voir App\Support\Sauvegarde, docs/sauvegardes.md).
// En cas d'échec, les administrateurs reçoivent un avis ; l'état est visible dans Administration > Sauvegardes.
Illuminate\Support\Facades\Schedule::command('sauvegarde:lancer')->dailyAt((string) config('sauvegarde.heure', '02:00'));
