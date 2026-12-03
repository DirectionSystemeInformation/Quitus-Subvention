<?php

namespace App\Http\Controllers\Dshn;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Parametre;
use App\Models\SessionDepot;
use App\Support\Delais;
use App\Support\FederationsASuivre;
use App\Support\PeriodeSaisie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * « Délais et sessions » (DSHN, administration) :
 * - délai de dépôt des pièces justificatives, en jours après la fin de l'activité ;
 * - sessions de dépôt des programmes budgétisés et réaménagés (ouverture, clôture) par année.
 */
class DelaisController extends Controller
{
    public function index()
    {
        return view('dshn.delais', [
            'jours' => Delais::justificationJours(),
            'sessions' => SessionDepot::whereIn('type', PeriodeSaisie::PAR_SESSION)->orderByDesc('annee')->orderBy('type')->get(),
            'anneeSuggeree' => PeriodeSaisie::anneeDeDroit(PeriodeSaisie::PROGRAMME_BUDGETISE),
            'types' => \Illuminate\Support\Arr::only(PeriodeSaisie::LIBELLES, PeriodeSaisie::PAR_SESSION),
            'seuils' => FederationsASuivre::seuils(),
        ]);
    }

    /** Seuils des « Fédérations à suivre » du tableau de bord. */
    public function updateSuivi(Request $request)
    {
        $data = $request->validate(
            collect(FederationsASuivre::SEUILS)->mapWithKeys(fn (array $s, string $cle) => ['seuils.'.$cle => ['required', 'integer', 'min:'.$s['min'], 'max:'.$s['max']]])->all(),
            [],
            collect(FederationsASuivre::SEUILS)->mapWithKeys(fn (array $s, string $cle) => ['seuils.'.$cle => 'seuil « '.mb_strtolower($s['libelle']).' »'])->all(),
        );
        $avant = FederationsASuivre::seuils();
        $modifications = [];
        $premiere = null;
        foreach (FederationsASuivre::SEUILS as $cle => $seuil) {
            $valeur = (int) $data['seuils'][$cle];
            if ($valeur !== $avant[$cle]) {
                Parametre::definir($cle, (string) $valeur);
                $modifications[$seuil['libelle'].' ('.$seuil['unite'].')'] = ['avant' => $avant[$cle], 'apres' => $valeur];
                $premiere ??= $cle;
            }
        }
        if ($modifications) {
            $resume = collect($modifications)->map(fn (array $m, string $libelle) => mb_strtolower($libelle).' : '.$m['avant'].' → '.$m['apres'])->implode(' ; ');
            ActivityLog::record('updated', 'a modifié les seuils du suivi des fédérations ('.$resume.')', null, 'Délais',
                sujet: Parametre::find($premiere), details: ['modifications' => $modifications]);
        }

        return redirect()->to(role_route('delais.index').'#suiviSeuilsTitre')
            ->with('status', $modifications ? 'Seuils du suivi des fédérations enregistrés.' : 'Seuils inchangés.');
    }

    public function updateJustification(Request $request)
    {
        $data = $request->validate(['jours' => ['required', 'integer', 'min:1', 'max:365']], [], ['jours' => 'délai']);
        $avant = Delais::justificationJours();
        Parametre::definir(Delais::JUSTIFICATION_JOURS, (string) $data['jours']);

        if ($avant !== (int) $data['jours']) {
            ActivityLog::record('updated', "a fixé le délai de dépôt des pièces justificatives à {$data['jours']} jours après la fin de l'activité (avant : {$avant} jours)", null, 'Délais', sujet: \App\Models\Parametre::find(Delais::JUSTIFICATION_JOURS),
                details: ['modifications' => ['Délai de justification (jours)' => ['avant' => $avant, 'apres' => (int) $data['jours']]]]);
        }

        return redirect()->to(role_route('delais.index'))
            ->with('status', 'Délai enregistré : '.Delais::libelle((int) $data['jours']).'. Il s’applique aux quitus délivrés à partir de maintenant.');
    }

    public function storeSession(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', \Illuminate\Validation\Rule::in(PeriodeSaisie::PAR_SESSION)],
            'annee' => ['required', 'integer', 'between:2000,2100'],
            'ouvre_le' => ['required', 'date'],
            'ferme_le' => ['required', 'date', 'after_or_equal:ouvre_le'],
        ], [
            'ferme_le.after_or_equal' => 'La clôture ne peut pas précéder l’ouverture.',
        ], [
            'type' => 'programme',
            'annee' => 'année du programme',
            'ouvre_le' => 'date d’ouverture',
            'ferme_le' => 'date de clôture',
        ]);

        $session = SessionDepot::updateOrCreate(
            ['type' => $data['type'], 'annee' => $data['annee']],
            ['ouvre_le' => $data['ouvre_le'], 'ferme_le' => $data['ferme_le'], 'created_by' => Auth::id()]
        );
        $programme = mb_strtolower(PeriodeSaisie::LIBELLES[$session->type]);

        ActivityLog::record('updated', "a fixé la session de dépôt du {$programme} {$session->annee} du {$session->ouvre_le->format('d/m/Y')} au {$session->ferme_le->format('d/m/Y')}", $session->id, 'Délais', sujet: $session);
        \App\Support\Avis::sessionFixee($session);

        return redirect()->to(role_route('delais.index'))
            ->with('status', "Session de dépôt du {$programme} {$session->annee} : du {$session->ouvre_le->format('d/m/Y')} au {$session->ferme_le->format('d/m/Y')}.");
    }

    public function destroySession(SessionDepot $session)
    {
        $session->delete();
        $programme = mb_strtolower(PeriodeSaisie::LIBELLES[$session->type] ?? 'programme');
        ActivityLog::record('deleted', "a supprimé la session de dépôt du {$programme} {$session->annee}", $session->id, 'Délais', sujet: $session);

        return redirect()->to(role_route('delais.index'))
            ->with('status', "Session supprimée : la saisie du {$programme} {$session->annee} est fermée.");
    }
}
