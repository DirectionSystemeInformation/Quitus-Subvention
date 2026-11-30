<?php

namespace App\Http\Controllers\Dshn;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Parametre;
use App\Models\SessionDepot;
use App\Support\Delais;
use App\Support\PeriodeSaisie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * « Délais et sessions » (DSHN, administration) :
 * - délai de dépôt des pièces justificatives, en jours après la fin de l'activité ;
 * - sessions de dépôt des programmes budgétisés (ouverture, clôture) par année.
 */
class DelaisController extends Controller
{
    public function index()
    {
        return view('dshn.delais', [
            'jours' => Delais::justificationJours(),
            'sessions' => SessionDepot::where('type', PeriodeSaisie::PROGRAMME_BUDGETISE)->orderByDesc('annee')->get(),
            'anneeSuggeree' => PeriodeSaisie::anneeDeDroit(PeriodeSaisie::PROGRAMME_BUDGETISE),
        ]);
    }

    public function updateJustification(Request $request)
    {
        $data = $request->validate(['jours' => ['required', 'integer', 'min:1', 'max:365']], [], ['jours' => 'délai']);
        $avant = Delais::justificationJours();
        Parametre::definir(Delais::JUSTIFICATION_JOURS, (string) $data['jours']);

        if ($avant !== (int) $data['jours']) {
            ActivityLog::record('updated', "a fixé le délai de dépôt des pièces justificatives à {$data['jours']} jours après la fin de l'activité (avant : {$avant} jours)", null, 'Délais');
        }

        return redirect()->to(role_route('delais.index'))
            ->with('status', 'Délai enregistré : '.Delais::libelle((int) $data['jours']).'. Il s’applique aux quitus délivrés à partir de maintenant.');
    }

    public function storeSession(Request $request)
    {
        $data = $request->validate([
            'annee' => ['required', 'integer', 'between:2000,2100'],
            'ouvre_le' => ['required', 'date'],
            'ferme_le' => ['required', 'date', 'after_or_equal:ouvre_le'],
        ], [
            'ferme_le.after_or_equal' => 'La clôture ne peut pas précéder l’ouverture.',
        ], [
            'annee' => 'année du programme',
            'ouvre_le' => 'date d’ouverture',
            'ferme_le' => 'date de clôture',
        ]);

        $session = SessionDepot::updateOrCreate(
            ['type' => PeriodeSaisie::PROGRAMME_BUDGETISE, 'annee' => $data['annee']],
            ['ouvre_le' => $data['ouvre_le'], 'ferme_le' => $data['ferme_le'], 'created_by' => Auth::id()]
        );

        ActivityLog::record('updated', "a fixé la session de dépôt du programme budgétisé {$session->annee} du {$session->ouvre_le->format('d/m/Y')} au {$session->ferme_le->format('d/m/Y')}", $session->id, 'Délais');

        return redirect()->to(role_route('delais.index'))
            ->with('status', "Session de dépôt du programme budgétisé {$session->annee} : du {$session->ouvre_le->format('d/m/Y')} au {$session->ferme_le->format('d/m/Y')}.");
    }

    public function destroySession(SessionDepot $session)
    {
        $session->delete();
        ActivityLog::record('deleted', "a supprimé la session de dépôt du programme budgétisé {$session->annee}", $session->id, 'Délais');

        return redirect()->to(role_route('delais.index'))
            ->with('status', "Session {$session->annee} supprimée : la saisie de ce programme suit de nouveau la règle par défaut (année N+1).");
    }
}
