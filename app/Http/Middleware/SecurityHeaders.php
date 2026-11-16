<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité ajoutés à toutes les réponses web.
 */
class SecurityHeaders
{
    /** Sources externes autorisées : bibliothèques (jsDelivr) et polices (Google Fonts). */
    private const CDN = 'https://cdn.jsdelivr.net';

    public function handle(Request $request, Closure $next): Response
    {
        // Jeton aléatoire propre à cette page, repris par @nonce sur chaque script intégré.
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $headers = [
            // Politique de sécurité du contenu (anti-XSS) : seuls les scripts de la plateforme, de jsDelivr et
            // ceux qui portent le jeton de la page s'exécutent. Un script injecté par un pirate est bloqué.
            'Content-Security-Policy' => implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}' ".self::CDN,
                "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com ".self::CDN,
                "font-src 'self' data: https://fonts.gstatic.com ".self::CDN,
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
        if (app()->isProduction() && $request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $nom => $valeur) {
            if (! $response->headers->has($nom)) {
                $response->headers->set($nom, $valeur);
            }
        }
        // Ne pas révéler la version de PHP (en-tête ajouté par PHP lui-même : expose_php).
        $response->headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
