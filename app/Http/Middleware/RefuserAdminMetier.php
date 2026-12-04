<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Actions techniques retirées à l'administrateur métier (« admin ») : export du journal d'activité,
 * rapport d'audit. Elles restent ouvertes aux autres profils qui les avaient (DSHN) et au super
 * administrateur.
 */
class RefuserAdminMetier
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->isAdminMetier(), 403);

        return $next($request);
    }
}
