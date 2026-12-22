<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité ajoutés à toutes les réponses, pages d'erreur comprises (middleware global).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Jeton aléatoire propre à cette page, repris par @nonce sur chaque script intégré.
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $headers = [
            // Politique de sécurité du contenu (anti-XSS) : seuls les scripts et styles de la plateforme
            // (bibliothèques et polices hébergées sur le serveur) et ceux qui portent le jeton de la page
            // s'appliquent. Aucun style en ligne (attribut style="") : un style ou un script injecté est bloqué.
            'Content-Security-Policy' => implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}'",
                "style-src 'self' 'nonce-{$nonce}'",
                "font-src 'self' data:",
                "img-src 'self' data: blob:",
                "connect-src 'self'",
                "worker-src 'self' blob:",
                "frame-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'self'",
            ]),
            // Interdit l'affichage de la plateforme dans un cadre d'un autre site (détournement de clic).
            'X-Frame-Options' => 'SAMEORIGIN',
            // Le navigateur respecte le type déclaré des fichiers (pas d'exécution d'un PDF piégé en script).
            'X-Content-Type-Options' => 'nosniff',
            // L'adresse complète des pages n'est pas transmise aux sites externes (CDN, polices).
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            // Aucun accès à la caméra, au micro ou à la position.
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            // Les pages et fichiers de la plateforme ne peuvent pas être chargés par un autre site.
            'Cross-Origin-Resource-Policy' => 'same-origin',
            // Interdit aux anciens lecteurs (Flash, PDF) de lire des données d'un autre domaine.
            'X-Permitted-Cross-Domain-Policies' => 'none',
        ];

        // En production (HTTPS) : le navigateur refuse ensuite toute connexion non chiffrée pendant un an.
        // Désactivable (SECURITE_HSTS=false) quand nginx l'envoie déjà : un seul en-tête HSTS par réponse.
        if (config('securite.hsts') && app()->isProduction() && $request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        // Page d'erreur détaillée de Laravel (APP_DEBUG=true, poste d'un développeur, jamais en production) :
        // ses styles et ses scripts sont écrits dans la page, cette politique la rendrait illisible.
        if (config('app.debug') && $response->getStatusCode() === 500) {
            unset($headers['Content-Security-Policy']);
        }

        foreach ($headers as $nom => $valeur) {
            if (! $response->headers->has($nom)) {
                $response->headers->set($nom, $valeur);
            }
        }
        // Pages et fichiers de la plateforme : jamais conservés en cache (navigateur, proxy), car ils
        // contiennent des données de compte. Seules les réponses qui fixent elles-mêmes une durée
        // de cache (photo d'un athlète, par exemple) gardent la leur ; un fichier téléchargé, que Laravel
        // marque « public » sans durée (exports Excel des campagnes), n'est pas gardé non plus.
        if (! $response->headers->hasCacheControlDirective('max-age')
            && ! $response->headers->hasCacheControlDirective('s-maxage')) {
            $response->headers->set('Cache-Control', 'no-cache, no-store, must-revalidate, private');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        // Redirection : aucun contenu dans le corps (seule l'adresse de destination, dans l'en-tête Location).
        if ($response->isRedirection() && $response->headers->has('Location') && ! $response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse) {
            $response->setContent('');
        }

        // Ne pas révéler la version de PHP (en-tête ajouté par PHP lui-même : expose_php).
        $response->headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
