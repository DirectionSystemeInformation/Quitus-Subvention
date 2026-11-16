<?php

namespace App\Http\Middleware;

use App\Support\JournalSecurite;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zones d'administration accessibles uniquement depuis les adresses autorisées
 * (config securite.admin_ips, variable ADMIN_IPS). Sans liste définie : aucune restriction.
 */
class RestreindreIpAdministration
{
    public function handle(Request $request, Closure $next): Response
    {
        $autorisees = config('securite.admin_ips', []);

        if ($autorisees && ! IpUtils::checkIp((string) $request->ip(), $autorisees)) {
            JournalSecurite::enregistrer('ip_non_autorisee', 'critique', 'Accès à la zone d’administration depuis une adresse non autorisée ('.$request->ip().')', $request->user());
            abort(403, 'Accès à l’administration impossible depuis ce réseau.');
        }

        return $next($request);
    }
}
