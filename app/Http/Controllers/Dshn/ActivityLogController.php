<?php

namespace App\Http\Controllers\Dshn;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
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
    ];

    public const PROFILS = [
        'federation' => 'Fédérations',
        'dshn' => 'DSHN',
        'dgf' => 'DGF',
        'dg' => 'Direction générale',
        'comite_arbitrage' => 'Comité d’arbitrage',
        'ministre' => 'Cabinet du ministre',
        'admin' => 'Administration',
    ];

    public function index(Request $request)
    {
        $filtres = $this->filtres($request);
        $requete = $this->requete($filtres);

        $compteurs = (clone $requete)->reorder()->selectRaw('action, COUNT(*) as total')->groupBy('action')->pluck('total', 'action');
        $logs = $requete->with('causer')->paginate(50)->withQueryString();
        $parJour = $logs->getCollection()->groupBy(fn (ActivityLog $log) => $log->created_at->toDateString());

        return view('dshn.activity-log', [
            'logs' => $logs,
            'parJour' => $parJour,
            'filtres' => $filtres,
            'compteurs' => $compteurs,
            'actions' => self::ACTIONS,
            'profils' => self::PROFILS,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filtres = $this->filtres($request);
        $requete = $this->requete($filtres)->with('causer');
        $nom = 'journal-activite-'.$filtres['du']->format('Y-m-d').'-au-'.$filtres['au']->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($requete) {
            $sortie = fopen('php://output', 'w');
            fwrite($sortie, "\u{FEFF}"); // BOM : accents corrects dans Excel
            fputcsv($sortie, ['Date', 'Heure', 'Acteur', 'Profil', 'Action', 'Description', 'Concerne'], ';');
            $requete->chunk(500, function ($logs) use ($sortie) {
                foreach ($logs as $log) {
                    fputcsv($sortie, [
                        $log->created_at->format('d/m/Y'),
                        $log->created_at->format('H:i'),
                        $log->causer_name ?? 'Système',
                        $log->causer ? PlatformNavigation::roleLabel($log->causer) : '',
                        self::ACTIONS[$log->action] ?? $log->action,
                        $log->description,
                        $log->subject_name,
                    ], ';');
                }
            });
            fclose($sortie);
        }, $nom, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Filtres validés ; période par défaut : les 30 derniers jours. */
    private function filtres(Request $request): array
    {
        $data = $request->validate([
            'du' => ['nullable', 'date'],
            'au' => ['nullable', 'date'],
            'periode' => ['nullable', 'in:jour,7,30,90,tout'],
            'profil' => ['nullable', 'in:'.implode(',', array_keys(self::PROFILS)).',systeme'],
            'action' => ['nullable', 'in:'.implode(',', array_keys(self::ACTIONS))],
            'q' => ['nullable', 'string', 'max:150'],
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

        return ['du' => $du, 'au' => $au, 'periode' => $periode, 'profil' => $data['profil'] ?? null, 'action' => $data['action'] ?? null, 'q' => trim((string) ($data['q'] ?? ''))];
    }

    private function requete(array $filtres)
    {
        return ActivityLog::query()
            ->whereBetween('created_at', [$filtres['du']->copy()->startOfDay(), $filtres['au']->copy()->endOfDay()])
            ->when($filtres['action'], fn ($q, $action) => $q->where('action', $action))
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
