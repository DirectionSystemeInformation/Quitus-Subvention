<?php

namespace App\Http\Controllers\Dshn;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Parametre;
use App\Models\User;
use App\Support\ConservationJournal;
use App\Support\RapportAudit;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Support\PlatformNavigation;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Journal d'activité (DSHN, administration) : actions enregistrées sur la
 * plateforme, filtrées par période, profil de l'acteur, type d'action et
 * recherche ; regroupées par jour ; exportables au format CSV (Excel).
 */
class ActivityLogController extends Controller
{
    public const ACTIONS = [
        'created' => 'Création ou soumission',
        'validated' => 'Validation',
        'rejected' => 'Rejet ou correction',
        'updated' => 'Modification',
        'deleted' => 'Suppression',
        'downloaded' => 'Téléchargement',
        'exported' => 'Export',
    ];

    public const PROFILS = [
        'federation' => 'Fédérations',
        'dshn' => 'DSHN',
        'dgf' => 'DGF',
        'dg' => 'Direction générale',
        'comite_arbitrage' => 'Comité d’arbitrage',
        'ministre' => 'Cabinet du ministre',
        'admin' => 'Administration',
        'superadmin' => 'Super administrateur',
    ];

    public function index(Request $request)
    {
        $filtres = $this->filtres($request);
        $requete = $this->requete($filtres);

        $compteurs = (clone $requete)->reorder()->selectRaw('action, COUNT(*) as total')->groupBy('action')->pluck('total', 'action');
        $logs = $requete->with('causer', 'federation')->paginate(10)->withQueryString();
        $parJour = $logs->getCollection()->groupBy(fn (ActivityLog $log) => $log->created_at->toDateString());

        return view('dshn.activity-log', [
            'logs' => $logs,
            'parJour' => $parJour,
            'filtres' => $filtres,
            'compteurs' => $compteurs,
            'actions' => self::ACTIONS,
            'profils' => self::PROFILS,
            'types' => ActivityLog::TYPES,
            'vue' => $request->query('vue') === 'tableau' ? 'tableau' : 'chronologie',
            'conservation' => ['annees' => ConservationJournal::annees(), 'archives' => $request->user()->isSuperAdmin() ? ConservationJournal::archives() : []],
            'federations' => User::where('role', 'federation')->orderBy('federation_name')->pluck('federation_name', 'id'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filtres = $this->filtres($request);
        $requete = $this->requete($filtres)->with('causer', 'federation');
        $nom = 'journal-activite-'.$filtres['du']->format('Y-m-d').'-au-'.$filtres['au']->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($requete) {
            $sortie = fopen('php://output', 'w');
            fwrite($sortie, "\u{FEFF}"); // BOM : accents corrects dans Excel
            fputcsv($sortie, ['Date', 'Heure', 'Acteur', 'Profil', 'Action', 'Description', 'Concerne', 'Élément', 'Adresse IP', 'Modifications (avant → après)'], ';', escape: '');
            $requete->chunk(500, function ($logs) use ($sortie) {
                foreach ($logs as $log) {
                    fputcsv($sortie, [
                        $log->created_at->format('d/m/Y'),
                        $log->created_at->format('H:i'),
                        $log->causer_name ?? 'Système',
                        $log->causer ? PlatformNavigation::roleLabel($log->causer) : '',
                        self::ACTIONS[$log->action] ?? $log->action,
                        $log->description,
                        $log->federation?->federation_name ?? $log->subject_name,
                        $log->typeLibelle() ?? '',
                        $log->ip,
                        self::modificationsTexte($log),
                    ], ';', escape: '');
                }
            });
            fclose($sortie);
        }, $nom, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Rapport d'audit PDF de la période filtrée ; la synthèse de sécurité est réservée à l'administration. */
    public function rapport(Request $request)
    {
        $filtres = $this->filtres($request);
        $rapport = RapportAudit::construire($filtres['du'], $filtres['au'], $request->user()->isAdmin());

        return Pdf::loadView('pdf.rapport-audit', ['r' => $rapport])->setPaper('a4')
            ->download(RapportAudit::nomFichier($filtres['du'], $filtres['au']));
    }

    /** Durée de conservation du journal dans la base (administration). */
    public function conservation(Request $request)
    {
        $data = $request->validate([
            'annees' => ['required', 'integer', 'min:'.ConservationJournal::MIN_ANNEES, 'max:'.ConservationJournal::MAX_ANNEES],
        ], [], ['annees' => 'durée de conservation']);

        $avant = ConservationJournal::annees();
        Parametre::definir(ConservationJournal::CLE, (string) $data['annees']);
        if ($avant !== (int) $data['annees']) {
            ActivityLog::record('updated', "a fixé la conservation du journal d'activité à {$data['annees']} an(s) (avant : {$avant} an(s))", null, 'Journal',
                sujet: Parametre::find(ConservationJournal::CLE),
                details: ['modifications' => ['Conservation du journal (années)' => ['avant' => $avant, 'apres' => (int) $data['annees']]]]);
        }

        return back()->with('status', "Journal d'activité conservé {$data['annees']} an(s) dans la plateforme, puis archivé.");
    }

    /** « Montant : 100 000 → 150 000 ; Date de fin : 01/03 → 05/03 » */
    public static function modificationsTexte(ActivityLog $log): string
    {
        return collect($log->details['modifications'] ?? [])
            ->map(fn ($v, $champ) => $champ.' : '.ActivityLog::valeurLisible($champ, $v['avant'] ?? null).' → '.ActivityLog::valeurLisible($champ, $v['apres'] ?? null))
            ->implode(' ; ');
    }

    /** Filtres validés ; période par défaut : les 30 derniers jours. */
    private function filtres(Request $request): array
    {
        $profils = [...array_keys(self::PROFILS), 'systeme'];
        $actions = array_keys(self::ACTIONS);
        $types = array_keys(ActivityLog::TYPES);
        $data = $request->validate([
            'du' => ['nullable', 'date'],
            'au' => ['nullable', 'date'],
            'periode' => ['nullable', 'in:jour,7,30,90,tout'],
            'profil' => ['nullable', 'in:'.implode(',', $profils)],
            'action' => ['nullable', 'in:'.implode(',', $actions)],
            'q' => ['nullable', 'string', 'max:150'],
            'type' => ['nullable', 'in:'.implode(',', $types)],
            'federation' => ['nullable', 'integer'],
        ]);

        $periode = $data['periode'] ?? (isset($data['du']) || isset($data['au']) ? null : '30');
        [$du, $au] = match ($periode) {
            'jour' => [today(), today()],
            '7' => [today()->subDays(6), today()],
            '30' => [today()->subDays(29), today()],
            '90' => [today()->subDays(89), today()],
            'tout' => [Carbon::parse(ActivityLog::min('created_at') ?? today())->startOfDay(), today()],
            default => [isset($data['du']) ? Carbon::parse($data['du'])->startOfDay() : today()->subDays(29), isset($data['au']) ? Carbon::parse($data['au'])->startOfDay() : today()],
        };
        if ($du->gt($au)) {
            [$du, $au] = [$au, $du];
        }

        return ['du' => $du, 'au' => $au, 'periode' => $periode, 'profil' => $data['profil'] ?? null, 'action' => $data['action'] ?? null, 'q' => trim((string) ($data['q'] ?? '')),
            'type' => $data['type'] ?? null, 'federation' => isset($data['federation']) ? (int) $data['federation'] : null];
    }

    private function requete(array $filtres)
    {
        return ActivityLog::query()
            ->whereBetween('created_at', [$filtres['du']->copy()->startOfDay(), $filtres['au']->copy()->endOfDay()])
            ->when($filtres['action'], fn ($q, $action) => $q->where('action', $action))
            ->when($filtres['type'] ?? null, fn ($q, $type) => $q->where('subject_type', $type))
            ->when($filtres['federation'] ?? null, fn ($q, $id) => $q->where('federation_id', $id))
            ->when($filtres['profil'] === 'systeme', fn ($q) => $q->whereNull('causer_id'))
            ->when($filtres['profil'] && $filtres['profil'] !== 'systeme', fn ($q) => $q->whereHas('causer', fn ($u) => $u->where('role', $filtres['profil'])))
            ->when($filtres['q'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('description', 'like', '%'.$filtres['q'].'%')
                ->orWhere('causer_name', 'like', '%'.$filtres['q'].'%')
                ->orWhere('subject_name', 'like', '%'.$filtres['q'].'%')))
            ->latest()
            ->orderByDesc('id');
    }
}
