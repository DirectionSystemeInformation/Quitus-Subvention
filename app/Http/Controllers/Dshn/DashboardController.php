<?php

namespace App\Http\Controllers\Dshn;

use App\Http\Controllers\Controller;
use App\Models\FederationActivity;
use App\Models\Report;
use App\Models\User;
use App\Support\ExportStatistiques;
use App\Support\FederationsASuivre;
use App\Support\TableauDeBord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index()
    {
        $isAdmin = Auth::user()->isAdmin();

        $stats = [
            'pending_federations' => User::where('role', 'federation')->where('status', 'pending')->count(),
            'active_federations' => User::where('role', 'federation')->where('status', 'active')->count(),
            'reports_soumis' => Report::where('status', 'soumis')->count(),
            'reports_valide' => Report::where('status', 'valide')->count(),
            'reports_rejete' => Report::where('status', 'rejete')->count(),
        ];

        if ($isAdmin) {
            $stats['activities_soumis'] = FederationActivity::where('status', 'soumis')->count();
            $stats['activities_valide'] = FederationActivity::where('status', 'valide')->count();
            $stats['activities_rejete'] = FederationActivity::where('status', 'rejete')->count();
        }

        $reportsTotal = $stats['reports_soumis'] + $stats['reports_valide'] + $stats['reports_rejete'];
        $activitiesTotal = $isAdmin
            ? $stats['activities_soumis'] + $stats['activities_valide'] + $stats['activities_rejete']
            : 0;

        // Everything currently waiting on a DSHN/admin decision, merged into one
        // queue and sorted oldest-first so the agent tackles the longest-waiting
        // items first regardless of type.
        $actionItems = collect();

        User::where('role', 'federation')->where('status', 'pending')->oldest()->take(10)->get()
            ->each(function ($federation) use ($actionItems) {
                $actionItems->push([
                    'type' => 'Fédération',
                    'federation' => $federation->federation_name,
                    'since' => $federation->created_at,
                    'status' => 'pending',
                    'url' => role_route('federations.show', $federation),
                ]);
            });

        Report::with('user')->where('status', 'soumis')->oldest('updated_at')->take(10)->get()
            ->each(function ($report) use ($actionItems) {
                $actionItems->push([
                    'type' => $report->typeLabel(),
                    'federation' => $report->user->federation_name,
                    'since' => $report->updated_at,
                    'status' => 'soumis',
                    'url' => route('activity-form.show', $report),
                ]);
            });

        if ($isAdmin) {
            FederationActivity::with('user')->where('status', 'soumis')->oldest('submitted_at')->take(10)->get()
                ->each(function ($activity) use ($actionItems) {
                    $actionItems->push([
                        'type' => 'Activité',
                        'federation' => $activity->user->federation_name,
                        'since' => $activity->submitted_at ?? $activity->created_at,
                        'status' => 'soumis',
                        'url' => route('dgf.activities.show', $activity),
                    ]);
                });
        }

        $actionItems = $actionItems->sortBy('since')->take(8)->values();

        $tdb = TableauDeBord::pourAgent(Auth::user());

        // Fédérations à suivre : recalculé à chaque ouverture ; une erreur de calcul ne bloque pas le tableau de bord.
        $aSuivre = rescue(fn () => FederationsASuivre::liste(), collect());
        // Super administrateur : alerte quand les sauvegardes de la nuit ne se font pas (échec, retard, jamais faites).
        // L'administrateur métier ne la voit pas : les sauvegardes relèvent des techniciens.
        $sauvegarde = Auth::user()->isSuperAdmin() ? rescue(fn () => \App\Support\Sauvegarde::etat(), null, false) : null;

        return view('dshn.dashboard', compact('stats', 'reportsTotal', 'activitiesTotal', 'actionItems', 'isAdmin', 'tdb', 'aSuivre', 'sauvegarde'));
    }

    /** Fédérations à suivre en Excel ou PDF : une ligne par fédération avec ses raisons, puis une ligne par raison. */
    public function exportSuivi(Request $request)
    {
        $format = $request->query('format') === 'pdf' ? 'pdf' : 'xlsx';
        $liste = FederationsASuivre::liste();
        $seuils = FederationsASuivre::seuils();
        $elevees = $liste->where('priorite', 'elevee')->count();
        $niveau = fn (array $l) => $l['priorite'] === 'elevee' ? 'Priorité élevée' : 'À surveiller';
        $raisons = fn (array $l, bool $fort) => collect($l['signaux'])->where('fort', $fort)->pluck('texte')->implode(' ; ');

        return ExportStatistiques::telecharger($format, 'Fédérations à suivre', 'Situation au '.now()->format('d/m/Y').' · calculée à l’export', [
            'indicateurs' => [
                ['Fédérations à suivre', $liste->count()],
                ['Priorité élevée (retard ou manquement constaté)', $elevees],
                ['À surveiller (tendance ou échéance proche)', $liste->count() - $elevees],
                ['Seuil : subvention peu justifiée', 'moins de '.$seuils['suivi_part_justifiee'].' % sur le dernier exercice clos'],
                ['Seuil : renvois répétés', $seuils['suivi_renvois'].' renvois ou plus'],
                ['Seuil : score en baisse', $seuils['suivi_baisse_score'].' points ou plus'],
                ['Seuil : échéance proche', $seuils['suivi_jours_echeance'].' jours ou moins'],
            ],
            'tableaux' => array_values(array_filter([
                ['titre' => 'Fédérations à suivre', 'colonnes' => ['Fédération', 'Catégorie', 'Priorité', 'Retards et manquements', 'Tendances et échéances'],
                    'lignes' => $liste->map(fn (array $l) => [$l['federation']->federation_name, $l['categorie'] ?? '', $niveau($l), $raisons($l, true), $raisons($l, false)])->all()],
                ['titre' => 'Raisons, une par ligne', 'colonnes' => ['Fédération', 'Priorité', 'Raison', 'Nature'],
                    'lignes' => $liste->flatMap(fn (array $l) => collect($l['signaux'])->map(fn (array $s) => [$l['federation']->federation_name, $niveau($l), $s['texte'],
                        $s['fort'] ? 'Retard ou manquement' : 'Tendance ou échéance']))->values()->all()],
            ], fn (array $t) => $t['lignes'] !== [])),
        ], 'federations-a-suivre-'.now()->format('Y-m-d'));
    }
}
