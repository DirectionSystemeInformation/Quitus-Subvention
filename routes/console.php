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
// Rappels aux fédérations : pièces justificatives attendues (7 jours avant l'échéance, puis la veille).
Illuminate\Support\Facades\Schedule::command('rappels:justification')->dailyAt('07:30')->withoutOverlapping();
