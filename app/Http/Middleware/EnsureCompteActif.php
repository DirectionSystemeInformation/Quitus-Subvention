<?php

namespace App\Http\Middleware;

use App\Services\Talents\AccesTalents;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Coupe immédiatement la session d'un compte rejeté, mis en attente ou désactivé
 * pendant qu'il était connecté (le statut est relu en base à chaque requête).
 */
class EnsureCompteActif
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isActive()) {
            // Retire aussi ses rôles du portail « Suivi des talents ».
            AccesTalents::synchroniser($user);
            \App\Support\JournalSecurite::enregistrer('compte_inactif_deconnecte', 'avertissement', "Session coupée : le compte de {$user->name} n'est plus actif ({$user->status})", $user);
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(401);
            }

            return redirect()->route('login')->withErrors([
                'identifiant' => "Votre compte n'est plus actif. Contactez l'administrateur de la plateforme.",
            ]);
        }

        return $next($request);
    }
}
