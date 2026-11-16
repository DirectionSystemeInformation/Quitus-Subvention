<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Actions sensibles (gestion des comptes et des droits) : le mot de passe doit avoir été
 * re-saisi depuis moins de 15 minutes. Une session volée ou un poste laissé ouvert ne suffit
 * donc pas pour créer un administrateur ou modifier des droits.
 */
class ConfirmerMotDePasse
{
    public function handle(Request $request, Closure $next): Response
    {
        $confirmeLe = (int) $request->session()->get('auth.password_confirmed_at', 0);

        if (time() - $confirmeLe > config('securite.confirmation_minutes', 15) * 60) {
            if ($request->expectsJson()) {
                abort(423, 'Confirmation du mot de passe requise.');
            }

            // Après confirmation : retour sur la page consultée (pour un envoi de formulaire, la page d'où il part).
            $request->session()->put('url.intended', $request->isMethod('GET') ? $request->fullUrl() : url()->previous());

            return redirect()->route('mot-de-passe.confirmer')
                ->with('status', $request->isMethod('GET') ? null : 'Par sécurité, confirmez votre mot de passe puis renouvelez votre action.');
        }

        return $next($request);
    }
}
