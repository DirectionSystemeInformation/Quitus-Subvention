<?php

namespace App\Http\Controllers\Dshn;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\FederationActivity;
use App\Support\DelaiJustification;
use Illuminate\Http\Request;

/** Réglages de la DSHN : délai de soumission des pièces justificatives. */
class ParametreController extends Controller
{
    public function index()
    {
        // Activités pas encore justifiées : nombre dont le délai est dépassé ou proche, avec le réglage actuel.
        $enAttente = FederationActivity::whereIn('status', ['brouillon', 'rejete', 'soumis'])->withCount('documents')->get()
            ->map(fn ($a) => DelaiJustification::etat($a)['etat'])->countBy();

        return view('dshn.parametres', [
            'mois' => DelaiJustification::mois(),
            'max' => DelaiJustification::MAX_MOIS,
            'depasses' => $enAttente->get('depasse', 0),
            'proches' => $enAttente->get('proche', 0),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'delai_justification_mois' => ['required', 'integer', 'min:1', 'max:'.DelaiJustification::MAX_MOIS],
        ], [], ['delai_justification_mois' => 'délai de justification']);

        $avant = DelaiJustification::mois();
        \App\Models\Parametre::definir(DelaiJustification::CLE, $data['delai_justification_mois']);

        if ($avant !== (int) $data['delai_justification_mois']) {
            ActivityLog::record('updated', 'a fixé le délai de soumission des pièces justificatives à '
                .DelaiJustification::libelleDuree((int) $data['delai_justification_mois']).' (au lieu de '.DelaiJustification::libelleDuree($avant).')');
        }

        return back()->with('status', 'Délai de soumission des pièces justificatives : '.DelaiJustification::libelleDuree((int) $data['delai_justification_mois']).'.');
    }
}
