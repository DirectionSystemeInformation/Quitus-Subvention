<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CampaignAllocation;
use App\Models\Report;
use App\Support\ActivityCanvasStructure;
use App\Support\PeriodeSaisie;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ActivityFormController extends Controller
{
    private const TITLES = [
        'programme_budgetise' => "Programme d'activités budgétisé",
        'rapport_activite' => "Rapport d'activité",
        'programme_reamenage' => "Programme d'activités réaménagé",
    ];

    // Libellés courts, utilisés dans les onglets et le titre de la carte de
    // cette page (cohérents avec le tableau de bord fédération) - les noms
    // officiels longs (TITLES) restent réservés aux contextes administratifs
    // et documents formels (journal d'activité, PDF, écrans DSHN).
    private const SHORT_LABELS = [
        'programme_budgetise' => 'Programme budgétisé',
        'rapport_activite' => "Rapport d'activité",
        'programme_reamenage' => 'Programme réaménagé',
    ];

    public function index(Request $request)
    {
        $type = $request->query('type', 'rapport_activite');

        abort_unless(array_key_exists($type, self::TITLES), 404);

        $computedDefaultYear = in_array($type, ['programme_budgetise', 'programme_reamenage'], true) ? PeriodeSaisie::anneeProposee($type) : now()->year;

        $reports = Auth::user()->reports()
            ->where('type', $type)
            ->orderByDesc('year')
            ->get();

        $selectedYear = (int) $request->query('annee', $computedDefaultYear);
        $selectedReport = $reports->firstWhere('year', $selectedYear);

        $minYear = min($computedDefaultYear - 5, $reports->min('year') ?? $computedDefaultYear);
        $maxYear = max($computedDefaultYear + 2, $reports->max('year') ?? $computedDefaultYear);
        $availableYears = collect(range($maxYear, $minYear));

        // Année du rapport d'activité de la campagne en cours - sert de pivot
        // pour situer les 3 documents entre eux (le programme budgétisé et le
        // programme réaménagé de l'année N+1 se préparent aux côtés du
        // rapport d'activité de l'année N).
        $campaignYear = $type === 'rapport_activite' ? $selectedYear : $selectedYear - 1;
        $tabYears = [
            'rapport_activite' => $campaignYear,
            'programme_budgetise' => $campaignYear + 1,
            'programme_reamenage' => $campaignYear + 1,
        ];

        $tabReports = Auth::user()->reports()
            ->where(function ($query) use ($tabYears) {
                foreach ($tabYears as $tabType => $tabYear) {
                    $query->orWhere(fn ($q) => $q->where('type', $tabType)->where('year', $tabYear));
                }
            })
            ->get()
            ->keyBy('type');

        $reportStats = null;
        if ($selectedReport) {
            $reportStats = [
                'lines_count' => $selectedReport->budgetLines()->count(),
                'total_montant' => $selectedReport->budgetLines()->sum('montant'),
            ];
        }

        $workflowStep = null;
        if ($type === 'rapport_activite') {
            $workflowStep = match (true) {
                ! $selectedReport => 'activites',
                $selectedReport->status === 'valide' => 'dshn',
                default => 'rapport',
            };
        }

        return view('activity-form.index', [
            'type' => $type,
            'title' => self::TITLES[$type],
            'shortTitle' => self::SHORT_LABELS[$type],
            'shortLabels' => self::SHORT_LABELS,
            'selectedYear' => $selectedYear,
            'selectedReport' => $selectedReport,
            'availableYears' => $availableYears,
            'reports' => $reports,
            'tabYears' => $tabYears,
            'tabReports' => $tabReports,
            'reportStats' => $reportStats,
            'workflowStep' => $workflowStep,
            // Le rapport d'activité se remplit par les activités : seule la saisie des programmes est concernée.
            'saisieOuverte' => $type === 'rapport_activite' || PeriodeSaisie::estOuverte(Auth::user(), $type, $selectedYear),
        ]);
    }

    public function create(Request $request, string $type)
    {
        abort_unless(array_key_exists($type, self::TITLES), 404);

        $request->validate(['annee' => ['nullable', 'integer', 'min:2000', 'max:2100']]);
        // Après un échec de validation, l'année de ce formulaire (et non celle d'un autre).
        $year = (int) ($request->old('form_loaded') === '1' && $request->old('year')
            ? $request->old('year')
            : $request->query('annee', PeriodeSaisie::anneeProposee($type)));

        // Programmes : année N+1, ou une année rouverte par l'administration. La page
        // des documents explique alors que la saisie de cette année est close.
        if (! PeriodeSaisie::estOuverte(Auth::user(), $type, $year)) {
            return redirect()->route('documents.index', ['type' => $type, 'annee' => $year]);
        }

        $report = Auth::user()->reports()
            ->where('type', $type)
            ->where('year', $year)
            ->with('budgetLines')
            ->first();

        if ($report && $report->status === 'valide') {
            return redirect()->route('activity-form.show', $report)
                ->with('status', 'Ce document a déjà été validé et ne peut plus être modifié.');
        }

        $existingLines = collect();
        if ($report) {
            $existingLines = $report->budgetLines->keyBy(fn ($l) => $l->sous_axe_code.'|'.$l->numero_ligne);
        }

        // Le programme réaménagé ajuste le programme budgétisé à la subvention
        // accordée : on affiche ce montant et on propose de repartir du budgétisé.
        $subvention = null;
        $programmeBudgetise = null;
        $reprise = false;
        if ($type === 'programme_reamenage') {
            $subvention = $this->subventionAccordee((int) $year);

            $programmeBudgetise = Auth::user()->reports()
                ->where('type', 'programme_budgetise')
                ->where('year', $year)
                ->whereIn('status', ['soumis', 'valide'])
                ->with('budgetLines')
                ->first();

            if ($request->boolean('reprendre') && $programmeBudgetise && ! $request->old('form_loaded')) {
                $existingLines = $programmeBudgetise->budgetLines->keyBy(fn ($l) => $l->sous_axe_code.'|'.$l->numero_ligne);
                $reprise = true;
            }
        }

        return view('activity-form.create', [
            'type' => $type,
            'title' => self::TITLES[$type],
            'axes' => ActivityCanvasStructure::axes(),
            'year' => $year,
            'existingLines' => $existingLines,
            'report' => $report,
            'subvention' => $subvention,
            'anneesOuvertes' => PeriodeSaisie::anneesOuvertes(Auth::user(), $type),
            'ouvertures' => PeriodeSaisie::ouvertures(Auth::user(), $type),
            'programmeBudgetise' => $programmeBudgetise,
            'reprise' => $reprise,
        ]);
    }

    public function store(Request $request, string $type)
    {
        abort_unless(array_key_exists($type, self::TITLES), 404);

        // Contribution des partenaires : un montant en FCFA (espaces et séparateurs de milliers retirés).
        $saisies = $request->input('lignes');
        if (is_array($saisies)) {
            foreach ($saisies as $code => $rows) {
                foreach (is_array($rows) ? $rows : [] as $index => $ligne) {
                    if (is_array($ligne) && array_key_exists('contribution_partenaires', $ligne)) {
                        $saisies[$code][$index]['contribution_partenaires'] = \App\Support\Montant::normaliser($ligne['contribution_partenaires']);
                    }
                }
            }
            $request->merge(['lignes' => $saisies]);
        }

        // Les codes de sous-axe contiennent un point (« I.1 ») : chaque message ou libellé de ligne est aussi
        // déclaré avec un segment de plus, sans quoi Laravel retombe sur ses messages génériques.
        $sousAxePointe = fn (array $liste) => $liste + collect($liste)->filter(fn ($v, string $cle) => str_starts_with($cle, 'lignes.*.*.'))
            ->mapWithKeys(fn ($v, string $cle) => ['lignes.*.*.*.'.substr($cle, strlen('lignes.*.*.')) => $v])->all();

        $validator = Validator::make($request->all(), [
            'action' => ['required', 'in:draft,submit'],
            'confirm_submission' => ['exclude_unless:action,submit', 'accepted'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'lignes' => ['nullable', 'array'],
            'lignes.*' => ['array', 'max:100'],
            'lignes.*.*' => ['array:designation,montant,contribution_partenaires,date,date_fin,observations'],
            'lignes.*.*.designation' => ['nullable', 'string', 'max:255'],
            'lignes.*.*.montant' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'lignes.*.*.contribution_partenaires' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'lignes.*.*.date' => ['nullable', 'date_format:Y-m-d'],
            'lignes.*.*.date_fin' => ['nullable', 'date_format:Y-m-d'],
            'lignes.*.*.observations' => ['nullable', 'string', 'max:255'],
        ], $sousAxePointe([
            'action.required' => 'Choisissez « Enregistrer le brouillon » ou « Confirmer la soumission ».',
            'action.in' => 'L’action choisie est invalide. Rechargez le formulaire et réessayez.',
            'confirm_submission.accepted' => 'Vérifiez le récapitulatif puis cochez la confirmation avant de soumettre.',
            'year.*' => 'L’année doit être comprise entre 2000 et 2100.',
            'lignes.array' => 'Le format des activités est invalide.',
            'lignes.*.array' => 'Le format d’un sous-axe est invalide.',
            'lignes.*.max' => 'Un sous-axe peut contenir au maximum 100 activités.',
            'lignes.*.*.array' => 'Le format d’une activité est invalide.',
            'lignes.*.*.*.string' => ':attribute doit être un texte.',
            'lignes.*.*.*.max' => ':attribute dépasse la longueur ou le montant autorisé.',
            'lignes.*.*.montant.numeric' => ':attribute doit être un nombre en FCFA.',
            'lignes.*.*.montant.min' => ':attribute ne peut pas être négatif.',
            'lignes.*.*.montant.decimal' => ':attribute peut comporter au maximum deux décimales.',
            'lignes.*.*.contribution_partenaires.numeric' => ':attribute doit être un montant en FCFA, écrit en chiffres.',
            'lignes.*.*.contribution_partenaires.min' => ':attribute ne peut pas être négative.',
            'lignes.*.*.date.date_format' => ':attribute doit être une date valide.',
        ]));

        // Métadonnées du canevas en vigueur, indexées par code de sous-axe.
        $sousAxeIndex = collect(ActivityCanvasStructure::axes())
            ->flatMap(fn ($axe) => collect($axe['sous_axes'])->map(fn ($sousAxe) => [
                'code' => $sousAxe['code'],
                'canvas_sous_axe_id' => $sousAxe['id'],
                'axe' => $axe['code'],
                'axe_label' => $axe['label'],
                'sous_axe_label' => $sousAxe['label'],
            ]))
            ->keyBy('code');

        $validator->setAttributeNames($sousAxePointe([
            'lignes.*.*.designation' => 'La désignation de l’activité',
            'lignes.*.*.montant' => 'Le montant de l’activité',
            'lignes.*.*.contribution_partenaires' => 'La contribution des partenaires',
            'lignes.*.*.date' => 'Le début prévu de l’activité',
            'lignes.*.*.date_fin' => 'La fin prévue de l’activité',
            'lignes.*.*.observations' => 'Les observations',
        ]));
        $validator->after(function ($validator) use ($request, $sousAxeIndex) {
            $submittedLines = $request->input('lignes') ?? [];
            if (! is_array($submittedLines)) {
                return;
            }

            $filledCount = 0;
            foreach ($submittedLines as $code => $rows) {
                if (! $sousAxeIndex->has($code)) {
                    $validator->errors()->add('lignes', 'Le canevas a changé. Copiez vos activités avant de recharger le formulaire.');

                    continue;
                }
                if (! is_array($rows)) {
                    continue;
                }
                foreach ($rows as $index => $input) {
                    if (! ctype_digit((string) $index) || (int) $index < 1) {
                        $validator->errors()->add('lignes', 'Une ligne possède un numéro invalide. Rechargez le formulaire.');
                    }
                    if (! is_array($input) || ! $this->hasContent($input)) {
                        continue;
                    }
                    $filledCount++;
                    // Période prévue : la fin ne précède pas le début.
                    if (strtotime((string) ($input['date'] ?? '')) && strtotime((string) ($input['date_fin'] ?? '')) && $input['date_fin'] < $input['date']) {
                        $validator->errors()->add("lignes.$code.$index.date_fin", "Sous-axe $code, ligne $index : la fin prévue ne peut pas précéder le début.");
                    }
                    if ($request->input('action') === 'submit') {
                        if (! filled($input['designation'] ?? null)) {
                            $validator->errors()->add("lignes.$code.$index.designation", "Sous-axe $code, ligne $index : renseignez la désignation de l’activité.");
                        }
                        if (! filled($input['montant'] ?? null)) {
                            $validator->errors()->add("lignes.$code.$index.montant", "Sous-axe $code, ligne $index : renseignez le montant en FCFA (0 si aucun coût).");
                        }
                    }
                }
            }
            if ($request->input('action') === 'submit' && $filledCount === 0) {
                $validator->errors()->add('lignes', 'Ajoutez au moins une activité avec sa désignation et son montant avant de soumettre.');
            }
        });
        $validator->after(function ($validator) use ($request, $type) {
            if (filled($request->input('year')) && ! PeriodeSaisie::estOuverte(Auth::user(), $type, $request->input('year'))) {
                $validator->errors()->add('year', PeriodeSaisie::messageFerme($type, $request->input('year')));
            }
        });
        // Programme réaménagé : ses prévisions restent dans la subvention accordée.
        // Le brouillon peut dépasser (rien n'est perdu), la soumission non.
        $validator->after(function ($validator) use ($request, $type) {
            if ($type !== 'programme_reamenage' || $request->input('action') !== 'submit' || ! filled($request->input('year')) || $validator->errors()->isNotEmpty()) {
                return;
            }
            $annee = (int) $request->input('year');
            $subvention = $this->subventionAccordee($annee);
            if ($subvention === null) {
                $validator->errors()->add('lignes', "La subvention accordée pour {$annee} n’est pas encore arrêtée : le programme réaménagé pourra être soumis après la validation de la répartition.");

                return;
            }
            $total = collect($request->input('lignes') ?? [])
                ->flatten(1)
                ->filter(fn ($ligne) => is_array($ligne) && $this->hasContent($ligne))
                ->sum(fn ($ligne) => (float) ($ligne['montant'] ?? 0));
            if ($total > $subvention + 0.004) {
                $fcfa = fn ($montant) => number_format($montant, 0, ',', ' ').' FCFA';
                $validator->errors()->add('lignes', 'Le programme réaménagé ('.$fcfa($total).') dépasse la subvention accordée ('.$fcfa($subvention).') de '
                    .$fcfa($total - $subvention).' : réduisez vos prévisions pour rester dans le montant attribué.');
            }
        });
        $data = $validator->validate();

        $report = DB::transaction(function () use ($data, $type, $sousAxeIndex) {
            // Le verrou de la fédération sérialise également la création du premier brouillon.
            Auth::user()->newQuery()->whereKey(Auth::id())->lockForUpdate()->firstOrFail();
            $report = Auth::user()->reports()->where('type', $type)->where('year', $data['year'])->lockForUpdate()->first();
            if ($report && $report->status === 'valide') {
                return ['report' => $report, 'locked' => true];
            }
            if ($report && $report->status === 'soumis' && $data['action'] === 'draft') {
                throw ValidationException::withMessages(['action' => 'Ce programme est déjà soumis. Vérifiez le récapitulatif et soumettez vos modifications ; il ne peut plus redevenir un brouillon.']);
            }
            $report = Auth::user()->reports()->updateOrCreate(
                ['type' => $type, 'year' => $data['year']],
                ['status' => $data['action'] === 'draft' ? 'brouillon' : 'soumis', 'rejection_reason' => null]
            );
            $report->budgetLines()->delete();

            foreach ($data['lignes'] ?? [] as $sousAxeCode => $rows) {
                $meta = $sousAxeIndex->get($sousAxeCode);
                $numero = 1;
                foreach ($rows as $input) {
                    if (! $this->hasContent($input)) {
                        continue;
                    }
                    $report->budgetLines()->create([
                        'canvas_sous_axe_id' => $meta['canvas_sous_axe_id'],
                        'axe' => $meta['axe'],
                        'axe_label' => $meta['axe_label'],
                        'sous_axe_code' => $sousAxeCode,
                        'sous_axe_label' => $meta['sous_axe_label'],
                        'numero_ligne' => $numero++,
                        'designation' => $input['designation'] ?? null,
                        'montant' => $input['montant'] ?? null,
                        'contribution_partenaires' => $input['contribution_partenaires'] ?? null,
                        'date' => $input['date'] ?? null,
                        'date_fin' => $input['date_fin'] ?? null,
                        'observations' => $input['observations'] ?? null,
                    ]);
                }
            }

            return ['report' => $report, 'locked' => false];
        });

        if ($report['locked']) {
            return redirect()->route('activity-form.show', $report['report'])
                ->with('status', 'Ce document a déjà été validé et ne peut plus être modifié.');
        }

        $lignes = $report['report']->budgetLines()->count();
        ActivityLog::tracer($data['action'] === 'draft' ? 'updated' : 'created',
            ($data['action'] === 'draft' ? 'a enregistré en brouillon' : 'a soumis à la DSHN').' le '.mb_strtolower(self::TITLES[$type]).' '.$data['year']." ({$lignes} ligne".($lignes > 1 ? 's' : '').")",
            $report['report'], Auth::user()->federation_name);

        if ($data['action'] === 'draft') {
            return redirect()->route(str_replace('_', '-', $type).'.create', ['annee' => $data['year']])
                ->with('status', 'Brouillon enregistré. Vous pouvez reprendre votre saisie pour l’année '.$data['year'].'.');
        }

        \App\Support\Avis::documentTransmis($report['report']);

        return redirect()->route('dashboard', ['annee' => $data['year']])->with('status', self::TITLES[$type].' soumis avec succès à la DSHN.');
    }

    /** Subvention finale accordée à la fédération pour l'année du programme (null tant qu'elle n'est pas arrêtée). */
    private function subventionAccordee(int $annee): ?float
    {
        $montant = CampaignAllocation::where('user_id', Auth::id())
            ->whereHas('campaign', fn ($query) => $query->where('annee_n1', $annee))
            ->value('montant_final');

        return $montant !== null ? (float) $montant : null;
    }

    private function hasContent(array $input): bool
    {
        return collect($input)->contains(fn ($value) => filled($value));
    }

    /**
     * Regroupe les lignes d'un rapport par axe puis sous-axe, à partir des
     * données propres au rapport (snapshot au moment de la soumission),
     * indépendant de la version actuelle du canevas.
     */
    private function buildAxeGroups($budgetLines)
    {
        return $budgetLines
            ->sortBy('numero_ligne')
            ->groupBy('sous_axe_code')
            ->map(fn ($lines, $sousAxeCode) => [
                'axe' => $lines->first()->axe,
                'axe_label' => $lines->first()->axe_label,
                'sous_axe_code' => $sousAxeCode,
                'sous_axe_label' => $lines->first()->sous_axe_label,
                'lines' => $lines->values(),
            ])
            ->sortBy(fn ($group) => $group['axe'].'|'.$group['sous_axe_code'])
            ->groupBy('axe_label')
            ->map(function ($groups, $axeLabel) {
                $firstLine = $groups->first()['lines']->first();

                return [
                    'label' => $axeLabel,
                    'number' => $firstLine->axeNumber(),
                    'label_parts' => $firstLine->axeLabelParts(),
                    'sous_axes' => $groups->values(),
                ];
            })
            ->values();
    }

    public function show(Report $report)
    {
        abort_unless(array_key_exists($report->type, self::TITLES), 404);

        abort_unless(
            Auth::user()->id === $report->user_id || ($report->status !== 'brouillon' && Auth::user()->isDshn())
                || ($report->status === 'valide' && Auth::user()->isDgf()),
            403
        );

        $report->load('budgetLines', 'user', 'validator');

        $axeGroups = $this->buildAxeGroups($report->budgetLines);

        // Le nom du programme ministériel (ex. "Politique Nationale des
        // Sports") est identique pour tous les axes d'un même canevas - on
        // ne l'affiche donc qu'une seule fois, au-dessus des groupes.
        $programmeLabel = $axeGroups->first()['label_parts']['prefix'] ?? null;

        $linesCount = $report->budgetLines->count();
        $totalMontant = $report->budgetLines->sum('montant');
        $totalContribution = $report->budgetLines->sum(
            fn ($line) => is_numeric($line->contribution_partenaires) ? (float) $line->contribution_partenaires : 0
        );

        // One dossier combines last year's activity report and this year's programmes.
        $campaignYear = $report->type === 'rapport_activite' ? $report->year + 1 : $report->year;
        $relatedReports = Report::where('user_id', $report->user_id)->where('id', '!=', $report->id)
            ->where(function ($query) use ($campaignYear) {
                $query->where(fn ($q) => $q->where('type', 'rapport_activite')->where('year', $campaignYear - 1))
                    ->orWhere(fn ($q) => $q->whereIn('type', ['programme_budgetise', 'programme_reamenage'])->where('year', $campaignYear));
            })
            ->when(Auth::id() !== $report->user_id, fn ($query) => $query->where('status', '!=', 'brouillon'))
            ->orderBy('year')->orderBy('type')->get();

        return view('activity-form.show', [
            // Rapport d'activité : bilan prévu / réalisé face au programme réaménagé de l'année.
            'bilan' => $report->type === 'rapport_activite' ? \App\Support\BilanPrevuRealise::pour($report->user, (int) $report->year) : null,
            'type' => $report->type,
            'title' => self::TITLES[$report->type],
            'report' => $report,
            'axeGroups' => $axeGroups,
            'programmeLabel' => $programmeLabel,
            'linesCount' => $linesCount,
            'axesCount' => $axeGroups->count(),
            'totalMontant' => $totalMontant,
            'totalContribution' => $totalContribution,
            'campaignYear' => $campaignYear,
            'relatedReports' => $relatedReports,
        ]);
    }

    public function downloadPdf(Report $report)
    {
        abort_unless(array_key_exists($report->type, self::TITLES), 404);
        abort_unless($report->status === 'valide', 404);

        abort_unless(
            Auth::user()->id === $report->user_id || Auth::user()->isDshn() || Auth::user()->isDgf(),
            403
        );

        $report->load('budgetLines', 'user', 'validator');

        $axeGroups = $this->buildAxeGroups($report->budgetLines);

        $pdf = Pdf::loadView('pdf.rapport', [
            'title' => self::TITLES[$report->type],
            'report' => $report,
            'axeGroups' => $axeGroups,
            'programmeLabel' => $axeGroups->first()['label_parts']['prefix'] ?? null,
            'totalMontant' => $report->budgetLines->sum('montant'),
            'totalContribution' => $report->budgetLines->sum(
                fn ($line) => is_numeric($line->contribution_partenaires) ? (float) $line->contribution_partenaires : 0
            ),
        ]);

        ActivityLog::tracer('downloaded', 'a téléchargé le PDF du '.mb_strtolower(self::TITLES[$report->type])." {$report->year} de {$report->user->federation_name}", $report, $report->user->federation_name);

        return $pdf->download(Str::slug($report->type.' '.$report->user->federation_name).'-'.$report->year.'.pdf');
    }
}
