<?php

namespace App\Http\Controllers;

use App\Support\Statistiques;
use Illuminate\Http\Request;

/**
 * Pages de statistiques : DGF (exécution des programmes), DSHN (campagne et
 * répartition), administration (plateforme).
 */
class StatistiquesController extends Controller
{
    public function dgf(Request $request)
    {
        $annee = $this->annee($request);

        return view('statistiques.dgf', ['annee' => $annee, 'annees' => Statistiques::annees(), 'stats' => Statistiques::dgf($annee)]);
    }

    public function dshn(Request $request)
    {
        $annee = $this->annee($request);

        return view('statistiques.dshn', ['annee' => $annee, 'annees' => Statistiques::annees(), 'stats' => Statistiques::dshn($annee)]);
    }

    public function plateforme()
    {
        return view('statistiques.plateforme', ['stats' => Statistiques::plateforme()]);
    }

    private function annee(Request $request): int
    {
        $annee = (int) $request->query('annee', Statistiques::anneeParDefaut());
        abort_unless($annee >= 2000 && $annee <= 2100, 404);

        return $annee;
    }
}
