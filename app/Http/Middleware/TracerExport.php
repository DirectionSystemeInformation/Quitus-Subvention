<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Trace dans le journal d'activité chaque export réussi (route marquée « journal.export:Libellé ») :
 * qui a exporté quoi, avec quels filtres. Utilisé pour les exports de campagne, du journal et des statistiques.
 */
class TracerExport
{
    public function handle(Request $request, Closure $next, string $libelle = 'données'): Response
    {
        $reponse = $next($request);

        if ($reponse->isSuccessful()) {
            $sujet = collect($request->route()?->parameters() ?? [])->first(fn ($p) => $p instanceof Model);
            $precision = $sujet?->annee_n1 ? ' '.$sujet->annee_n1 : '';
            $format = strtoupper((string) $request->query('format', '')) ?: null;
            $filtres = collect($request->query())->except(['format', 'page'])->filter(fn ($v) => $v !== null && $v !== '')->all();

            ActivityLog::tracer('exported', 'a exporté : '.$libelle.$precision.($format ? " ({$format})" : ''), $sujet, null,
                array_filter(['filtres' => $filtres, 'format' => $format]));
        }

        return $reponse;
    }
}
