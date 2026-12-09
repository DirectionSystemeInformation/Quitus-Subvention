<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un compte connecté avec un mot de passe connu publiquement (anciens mots de passe par défaut publiés
 * dans le dépôt) ou trop faible pour la règle actuelle doit le changer avant de continuer.
 * Seules la page de profil, la confirmation de mot de passe et la déconnexion restent accessibles.
 */
class ExigerChangementMotDePasse
{
    /** Clé de session posée à la connexion (voir AuthController). */
    public const CLE = 'securite.mot_de_passe_a_changer';

    // Avec la correction d'une demande de compte rejetée : seul écran ouvert à ces comptes (EnsureCompteActif).
    private const AUTORISEES = ['profile.edit', 'profile.update', 'profile.password', 'logout', 'mot-de-passe.confirmer',
        'demande-compte.edit', 'demande-compte.update', 'demande-compte.arrete'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && $request->session()->get(self::CLE) && ! $request->routeIs(...self::AUTORISEES)) {
            return redirect()->route('profile.edit')->with('status', $request->user()->mot_de_passe_a_changer
                ? 'Vous vous êtes connecté avec un mot de passe temporaire : choisissez votre propre mot de passe avant de continuer.'
                : 'Par sécurité, choisissez un nouveau mot de passe avant de continuer : celui que vous utilisez est connu publiquement ou ne respecte plus les règles de la plateforme.');
        }

        return $next($request);
    }
}
