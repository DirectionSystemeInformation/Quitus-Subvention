<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\FicheRenseignement;
use App\Support\FicheSaisie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Fiche de renseignement côté fédération : évaluation annuelle d'exécution de
 * son programme d'activités, enregistrée en brouillon puis soumise à la DSHN.
 */
class FicheRenseignementController extends Controller
{
    public function index(Request $request)
    {
        $federation = Auth::user();
        $annees = FicheSaisie::annees($federation);
        $annee = (int) $request->query('annee', $annees[0]);
        abort_unless($annee >= 2000 && $annee <= now()->year, 404);

        $fiche = FicheRenseignement::firstOrNew(['user_id' => $federation->id, 'annee' => $annee]);

        return view('fiche.index', [
            'fiche' => $fiche,
            'annee' => $annee,
            'annees' => collect($annees)->push($annee)->unique()->sortDesc()->values(),
            'reperes' => FicheSaisie::reperes($federation, $annee),
            'modifiable' => ! $fiche->exists || $fiche->modifiableParFederation(),
        ]);
    }

    public function pdf(int $annee)
    {
        $fiche = FicheRenseignement::where('user_id', Auth::id())->where('annee', $annee)->firstOrFail();

        ActivityLog::tracer('downloaded', "a téléchargé sa fiche de renseignement {$fiche->annee}", $fiche, Auth::user()->federation_name);

        return FicheSaisie::pdf($fiche);
    }

    public function save(Request $request, int $annee)
    {
        $federation = Auth::user();
        abort_unless($annee >= 2000 && $annee <= now()->year, 404);

        $fiche = FicheRenseignement::firstOrNew(['user_id' => $federation->id, 'annee' => $annee]);
        if ($fiche->exists && ! $fiche->modifiableParFederation()) {
            return redirect()->route('fiche.index', ['annee' => $annee])
                ->withErrors(['fiche' => 'Cette fiche est '.mb_strtolower($fiche->libelleStatut()).' : seule la DSHN peut encore la modifier.']);
        }

        $soumission = $request->input('intent') === 'submit';
        $fiche->fill([
            'donnees' => FicheSaisie::valider($request, $soumission),
            'updated_by' => $federation->id,
        ]);
        if ($soumission) {
            $fiche->fill(['statut' => 'soumise', 'submitted_at' => now(), 'motif_correction' => null]);
        } elseif (! $fiche->exists) {
            $fiche->statut = 'brouillon';
        }
        $fiche->save();

        if ($soumission) {
            ActivityLog::record('created', "a soumis sa fiche de renseignement {$annee}", $federation->id, $federation->federation_name, sujet: $fiche);
            \App\Support\Avis::ficheTransmise($fiche);
        }

        return redirect()->route('fiche.index', ['annee' => $annee])
            ->with('status', $soumission ? "Fiche de renseignement {$annee} soumise à la DSHN." : 'Fiche enregistrée.');
    }
}
