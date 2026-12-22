<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [__DIR__.'/../routes/web.php', __DIR__.'/../routes/talents.php'],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureUserRole::class,
            'portail.talents' => \App\Http\Middleware\EnsurePortailTalents::class,
            // Zones d'administration : adresse IP autorisée (si une liste est définie) et mot de passe
            // re-confirmé depuis moins de 15 minutes pour les actions sensibles (comptes, droits).
            'admin.ip' => \App\Http\Middleware\RestreindreIpAdministration::class,
            'mot-de-passe.confirme' => \App\Http\Middleware\ConfirmerMotDePasse::class,
            // Exports tracés dans le journal d'activité (qui a exporté quoi, avec quels filtres).
            'journal.export' => \App\Http\Middleware\TracerExport::class,
            // Actions techniques retirées à l'administrateur métier (export du journal, rapport d'audit).
            'refuser.admin.metier' => \App\Http\Middleware\RefuserAdminMetier::class,
        ]);

        // The framework default sends an already-authenticated user to the
        // "dashboard" route when they hit a guest-only page (e.g. /login) -
        // but that route is federation-only here, so anyone else (DSHN,
        // admin, DG...) would bounce straight into a 403. Send each role to
        // its own dashboard instead.
        $middleware->redirectUsersTo(fn () => route(portail_accueil(auth()->user())));

        // En-têtes de protection sur toutes les réponses, pages d'erreur (404, 405…) comprises. En premier :
        // l'envoi trop lourd (413) et la maintenance (503) sont refusés par les contrôles qui suivent.
        $middleware->prepend(\App\Http\Middleware\SecurityHeaders::class);

        // Jeton CSRF vérifié comme avant, sans le cookie XSRF-TOKEN lisible par JavaScript (inutilisé ici).
        $middleware->web(replace: [
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class => \App\Http\Middleware\VerifierJetonCsrf::class,
        ]);

        // Sécurité : compte désactivé déconnecté immédiatement.
        $middleware->web(append: [
            \App\Http\Middleware\EnsureCompteActif::class,
            \App\Http\Middleware\ExigerChangementMotDePasse::class,
            // Super administrateur : écrans métier en consultation seule (dépannage).
            \App\Http\Middleware\ConsultationSuperAdmin::class,
        ]);

        // Proxys de confiance (HTTPS terminé en amont) : lus dans config/trustedproxy.php (TRUSTED_PROXIES).
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response, \Throwable $e, $request) {
            // Surveillance : accès refusés, formulaires falsifiés ou expirés, excès de requêtes.
            $evenement = match ($response->getStatusCode()) {
                403 => ['acces_refuse', 'avertissement', 'Accès refusé à '.$request->path()],
                419 => ['jeton_csrf_invalide', 'avertissement', 'Formulaire expiré ou jeton CSRF invalide sur '.$request->path()],
                429 => ['limite_depassee', 'avertissement', 'Trop de requêtes sur '.$request->path()],
                default => null,
            };
            if ($evenement) {
                \App\Support\JournalSecurite::enregistrer(...$evenement, user: $request->user());
            }

            // Formulaire public envoyé trop souvent : retour au formulaire avec un message, comme pour
            // toute autre erreur de saisie (pas de page à part dont le contenu varierait d'un envoi à l'autre).
            if ($response->getStatusCode() === 429 && ! $request->expectsJson() && ! $request->isMethod('GET')) {
                // Attente réelle : une minute pour un formulaire public, jusqu'à une heure pour les sauvegardes.
                $minutes = max(1, (int) ceil((int) $response->headers->get('Retry-After') / 60));

                return redirect()->back()
                    ->withInput($request->except(['password', 'password_confirmation', 'current_password', '_token']))
                    ->withErrors(['trop_de_tentatives' => 'Trop d’envois en peu de temps : patientez '.($minutes === 1 ? 'une minute' : "{$minutes} minutes").', puis réessayez.']);
            }

            if ($response->getStatusCode() === 419 && ! $request->expectsJson()) {
                return redirect()->route('login')->with(
                    'status',
                    'Votre session a expiré. Veuillez réessayer.'
                );
            }

            return $response;
        });
    })->create();
