<?php

namespace App\Http\Middleware;

use App\Services\Talents\AccesTalents;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Coupe immédiatement la session d'un compte mis en attente ou désactivé pendant qu'il était
 * connecté (le statut est relu en base à chaque requête).
 *
 * Exception : une fédération dont la demande de compte est rejetée reste connectée, mais seulement
 * pour corriger et renvoyer sa demande ; toute autre page la ramène à cet écran.
 */
class EnsureCompteActif
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->demandeACorriger()) {
            // Plus aucun rôle sur le portail « Suivi des talents » tant que la demande n'est pas validée.
            if ($user->roles->isNotEmpty()) {
                AccesTalents::synchroniser($user);
            }
            if ($request->routeIs(...\App\Http\Controllers\Auth\DemandeCompteController::ROUTES)) {
                return $next($request);
            }
            if ($request->expectsJson()) {
                abort(403, 'Votre demande de compte est à corriger.');
            }

            return redirect()->route('demande-compte.edit');
        }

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
