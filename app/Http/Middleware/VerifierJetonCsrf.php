<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

/**
 * Protection des formulaires (jeton CSRF), sans le cookie XSRF-TOKEN.
 *
 * Laravel dépose par défaut un cookie XSRF-TOKEN lisible par JavaScript (sans HttpOnly), destiné
 * aux bibliothèques qui le relisent (axios). La plateforme n'en utilise aucune : le jeton passe par
 * le champ caché _token des formulaires et la balise <meta name="csrf-token">. Le cookie n'est donc
 * plus envoyé ; la vérification du jeton reste identique.
 */
class VerifierJetonCsrf extends ValidateCsrfToken
{
    /** @var bool */
    protected $addHttpCookie = false;
}
