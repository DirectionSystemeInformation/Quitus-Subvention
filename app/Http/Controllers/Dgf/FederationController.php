<?php

namespace App\Http\Controllers\Dgf;

use App\Http\Controllers\Controller;
use App\Models\FederationActivity;
use App\Models\User;
use App\Support\ProgrammeAJustifier;
use App\Support\Statistiques;
use Illuminate\Http\Request;

/**
 * DGF : fédérations et leurs programmes validés (budgétisé, réaménagé), le
 * quitus délivré et l'avancement des justifications, pour un exercice.
 */
class FederationController extends Controller
{
    public function index(Request $request)
    {
        $annee = $this->annee($request);

        return view('dgf.federations.index', [
            'annee' => $annee,
            'annees' => Statistiques::annees(),
            'lignes' => Statistiques::federationsAvecProgrammes($annee),
        ]);
    }

    public function show(Request $request, User $federation)
    {
        abort_unless($federation->role === 'federation', 404);
        $annee = $this->annee($request);
        $ligne = Statistiques::federationsAvecProgrammes($annee)->first(fn ($l) => $l['federation']->id === $federation->id);
        $programme = ProgrammeAJustifier::pour($federation, $annee);

        // Activités du programme réaménagé, avec leur justification (quitus délivré ou non).
        $lignesProgramme = $programme?->lignes
            ?? ($ligne['reamenage'] ?? null)?->budgetLines()->with('justification')->orderBy('id')->get()
                ->filter(fn ($l) => filled($l->designation) || (float) $l->montant > 0)->values()
            ?? collect();

        return view('dgf.federations.show', [
            'federation' => $federation,
            'annee' => $annee,
            'annees' => Statistiques::annees(),
            'ligne' => $ligne,
            'programme' => $programme,
            'lignesProgramme' => $lignesProgramme,
            'horsProgramme' => FederationActivity::where('user_id', $federation->id)->where('year', $annee)->whereNull('programme_line_id')->count(),
        ]);
    }

    private function annee(Request $request): int
    {
        $annee = (int) $request->query('annee', Statistiques::anneeParDefaut());
        abort_unless($annee >= 2000 && $annee <= 2100, 404);

        return $annee;
    }
}
