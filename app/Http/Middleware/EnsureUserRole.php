<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserRole
{
    /**
     * Handle an incoming request.
     *
     * Le super administrateur ouvre les mêmes écrans que l'administrateur (« admin ») : ses
     * modifications et ses exports y sont bloqués par App\Http\Middleware\ConsultationSuperAdmin.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (in_array('admin', $roles, true)) {
            $roles[] = 'superadmin';
        }

        if (! $request->user() || ! in_array($request->user()->role, $roles, true)) {
            abort(403);
        }

        return $next($request);
    }
}
