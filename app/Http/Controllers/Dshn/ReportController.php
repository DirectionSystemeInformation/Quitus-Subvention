<?php

namespace App\Http\Controllers\Dshn;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Report;
use App\Support\Avis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class ReportController extends Controller
{
    /**
     * Rubriques du menu : les rapports d'activité d'un côté, les programmes
     * (budgétisé et réaménagé) de l'autre.
     */
    public const SECTIONS = [
        'rapports' => [
            'route' => 'reports.index',
            'types' => ['rapport_activite'],
            'titre' => 'Rapports d’activité',
            'description' => 'Retrouvez les rapports d’activité transmis par les fédérations, examinez leur contenu et suivez les décisions.',
        ],
        'programmes' => [
            'route' => 'programmes.index',
            'types' => ['programme_budgetise', 'programme_reamenage'],
            'titre' => 'Programmes budgétisés',
            'description' => 'Retrouvez les programmes d’activités budgétisés et réaménagés transmis par les fédérations, examinez leur contenu et suivez les décisions.',
        ],
    ];

    /** Rubrique d'un type de document (« rapports » ou « programmes »). */
    public static function sectionDuType(string $type): string
    {
        return $type === 'rapport_activite' ? 'rapports' : 'programmes';
    }

    public function index(Request $request, string $section = 'rapports')
    {
        $rubrique = self::SECTIONS[$section];
        // Ancien lien commun (« ?type=… ») : on rejoint la rubrique du type demandé.
        $typeDemande = $request->query('type');
        if (is_string($typeDemande) && isset(Report::TYPES[$typeDemande]) && ! in_array($typeDemande, $rubrique['types'], true)) {
            return redirect(role_route(self::SECTIONS[self::sectionDuType($typeDemande)]['route'], $request->query()));
        }

        $filters = $request->validate([
            'statut' => ['nullable', 'in:tous,soumis,valide,rejete'],
            'type' => ['nullable', 'in:'.implode(',', $rubrique['types'])],
            'annee' => ['nullable', 'integer', 'between:2000,2100'],
            'q' => ['nullable', 'string', 'max:150'],
        ]);
        $status = $filters['statut'] ?? 'soumis';
        $query = Report::whereIn('status', ['soumis', 'valide', 'rejete'])
            ->whereIn('type', $rubrique['types'])
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['annee'] ?? null, fn ($q, $year) => $q->where('year', $year))
            ->when($filters['q'] ?? null, fn ($q, $search) => $q->whereHas('user', fn ($users) => $users->where('federation_name', 'like', '%'.$search.'%')));
        $statusCounts = (clone $query)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $counts = ['total' => $statusCounts->sum(), 'soumis' => $statusCounts->get('soumis', 0), 'valide' => $statusCounts->get('valide', 0), 'rejete' => $statusCounts->get('rejete', 0)];
        $reports = $query->with('user')->when($status !== 'tous', fn ($q) => $q->where('status', $status))
            ->orderByRaw("CASE status WHEN 'soumis' THEN 0 ELSE 1 END")
            ->orderBy('updated_at')->orderBy('id')->paginate(10)->withQueryString();
        // Filtre par type seulement quand la rubrique en regroupe plusieurs (budgétisé / réaménagé).
        $documentTypes = count($rubrique['types']) > 1
            ? collect($rubrique['types'])->mapWithKeys(fn ($type) => [$type => Report::TYPES[$type]])
            : collect();
        $years = Report::whereIn('status', ['soumis', 'valide', 'rejete'])->whereIn('type', $rubrique['types'])->distinct()->orderByDesc('year')->pluck('year');

        return view('dshn.reports', compact('reports', 'documentTypes', 'years', 'counts', 'status', 'section', 'rubrique'));
    }

    public function download(Report $report)
    {
        abort_if($report->status === 'brouillon', 403);
        abort_unless($report->file_path, 404);

        abort_unless(Storage::disk('local')->exists($report->file_path), 404, 'Le fichier demandé est introuvable.');

        ActivityLog::tracer('downloaded', "a téléchargé la pièce jointe du {$report->typeLabel()} ({$report->year}) de {$report->user?->federation_name}", $report, $report->user?->federation_name);

        return Storage::disk('local')->download($report->file_path, $report->original_filename);
    }

    public function validate_(Report $report)
    {
        abort_if($report->status === 'brouillon', 403);
        $report->update([
            'status' => 'valide',
            'rejection_reason' => null,
            'validated_by' => Auth::id(),
            'validated_at' => now(),
        ]);

        ActivityLog::record(
            'validated',
            "a validé le {$report->typeLabel()} ({$report->year}) de {$report->user->federation_name}",
            $report->id,
            $report->user->federation_name,
            sujet: $report
        );

        Avis::documentDecide($report);

        return back()->with('status', $report->typeLabel().' ('.$report->year.') validé.');
    }

    public function reject(Request $request, Report $report)
    {
        abort_if($report->status === 'brouillon', 403);
        abort_unless($report->status === 'soumis', 404);
        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ]);

        $report->update(['status' => 'rejete', 'rejection_reason' => $data['rejection_reason']]);

        ActivityLog::record(
            'rejected',
            "a rejeté le {$report->typeLabel()} ({$report->year}) de {$report->user->federation_name} (motif : {$data['rejection_reason']})",
            $report->id,
            $report->user->federation_name,
            sujet: $report
        );

        Avis::documentDecide($report);

        return back()->with('status', $report->typeLabel().' ('.$report->year.') rejeté.');
    }
}
