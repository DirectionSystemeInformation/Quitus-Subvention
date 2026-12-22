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
use Illuminate\Support\Facades\Validator;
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
        Gate::before(fn (User $user) => $user->hasRole('Administrateur') ? true : null);

        // Politique de mot de passe, appliquée partout (inscription, profil, réinitialisation, comptes créés
        // par l'administration) : 8 caractères minimum, avec au moins une lettre, un chiffre et un caractère spécial.
        Password::defaults(fn () => Password::min(8)->letters()->numbers()->symbols());

        // Taille maximale d'un fichier lisible : « 5 Mo » plutôt que « 5120 Ko » (:max_mo dans les messages).
        Validator::replacer('max', function (string $message, string $attribute, string $rule, array $parameters) {
            $ko = (float) ($parameters[0] ?? 0);
            $taille = $ko >= 1024
                ? str_replace('.', ',', rtrim(rtrim(number_format($ko / 1024, 1, '.', ''), '0'), '.')).' Mo'
                : ((int) $ko).' Ko';

            return str_replace([':max_mo', ':max'], [$taille, $parameters[0] ?? ''], $message);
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
