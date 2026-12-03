<?php

namespace App\Providers;

use App\Models\Report;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Tous les PDF passent par DocumentPdf : les caractères absents des polices standard (flèches,
        // signe moins…) sont remplacés au lieu de s'imprimer « ? ». « extend » s'applique aussi au service
        // différé du paquet dompdf, chargé seulement au premier PDF.
        $this->app->extend('dompdf.wrapper', fn (\Barryvdh\DomPDF\PDF $pdf, $app) => $pdf instanceof \App\Support\DocumentPdf
            ? $pdf
            : new \App\Support\DocumentPdf($pdf->getDomPDF(), $app['config'], $app['files'], $app['view']));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Portail « Suivi des talents » : le super administrateur passe toutes les permissions talents.
        Gate::before(fn (User $user) => $user->hasRole('Super administrateur') ? true : null);

        // Politique de mot de passe, appliquée partout (inscription, profil, réinitialisation, comptes créés
        // par l'administration) : 10 caractères minimum, majuscule, minuscule, chiffre et symbole.
        // En production, refus en plus des mots de passe connus des fuites publiques (service Have I Been
        // Pwned interrogé de façon anonyme : seuls les 5 premiers caractères de l'empreinte sont envoyés).
        Password::defaults(function () {
            $regle = Password::min(10)->letters()->mixedCase()->numbers()->symbols();

            return $this->app->isProduction() ? $regle->uncompromised() : $regle;
        });

        // En production : adresses en HTTPS, et jamais de mode débogage (il afficherait le code,
        // la configuration et des données en cas d'erreur), même si APP_DEBUG=true a été oublié.
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
            config(['app.debug' => false]);
        }

        // @nonce : jeton à usage unique des scripts intégrés aux pages, exigé par la politique de
        // sécurité du contenu (voir SecurityHeaders). Un script injecté sans ce jeton est bloqué.
        Blade::directive('nonce', fn () => '<?php echo \'nonce="\'.e(\Illuminate\Support\Facades\Vite::cspNonce()).\'"\'; ?>');

        // Limites anti-abus des formulaires publics (inscription, mot de passe oublié).
        RateLimiter::for('formulaires-publics', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        View::composer('layouts.dashboard', function ($view) {
            $user = auth()->user();

            // Cloche de l'en-tête : avis non lus et derniers avis.
            if ($user) {
                $view->with('avisNonLus', $user->unreadNotifications()->count());
                $view->with('avisRecents', $user->notifications()->limit(6)->get());
            }

            if ($user && $user->isDshn()) {
                $view->with('sidebarPendingFederations', User::where('role', 'federation')->where('status', 'pending')->count());
                $soumis = Report::where('status', 'soumis')->selectRaw("type = 'rapport_activite' as rapport, COUNT(*) as total")
                    ->groupBy('rapport')->pluck('total', 'rapport');
                $view->with('sidebarSoumisReports', (int) $soumis->get(1, 0));
                $view->with('sidebarSoumisProgrammes', (int) $soumis->get(0, 0));
            }
            if ($user && ($user->isDgf() || $user->isAdmin())) {
                $view->with('sidebarDgfAExaminer', \App\Models\FederationActivity::where('status', 'soumis')->has('documents')->count());
            }
        });
    }
}
