<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\FicheRenseignement;
use App\Models\Report;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Modèles de statistiques (lecture seule) :
 * - DGF : programmes validés, quitus, justifications et exécution financière ;
 * - DSHN : campagne, répartition, documents, fiches de renseignement ;
 * - administration : comptes, connexions et activité de la plateforme.
 */
final class Statistiques
{
    public const COULEURS_CATEGORIES = ['A' => '#007a3d', 'B' => '#d4a900', 'C' => '#1d5aa6', 'D' => '#c8191c'];

    /** « 61,3 » : une décimale, virgule française. */
    public static function decimal(float $valeur): string
    {
        return number_format(round($valeur, 1), fmod(round($valeur, 1), 1.0) == 0.0 ? 0 : 1, ',', ' ');
    }

    /** « Judo », « Athlétisme » : nom court d'une fédération pour les graphiques. */
    public static function nomCourt(string $nom): string
    {
        $court = preg_replace('/^F[ée]d[ée]ration\s+burkinab[èe]\s+(de la |de l’|de l\'|du |des |de |d’|d\')?/iu', '', $nom);

        return \Illuminate\Support\Str::limit(\Illuminate\Support\Str::ucfirst($court), 18);
    }

    /** Années de campagne et de programme connues, la plus récente d'abord (au moins l'année N+1). */
    public static function annees(): array
    {
        return Campaign::pluck('annee_n1')
            ->merge(Report::whereIn('type', ['programme_budgetise', 'programme_reamenage'])->distinct()->pluck('year'))
            ->push((int) now()->year + 1, (int) now()->year)
            ->map(fn ($annee) => (int) $annee)->unique()->sortDesc()->values()->all();
    }

    /** Année par défaut : dernière campagne créée, sinon l'année N+1. */
    public static function anneeParDefaut(): int
    {
        return (int) (Campaign::max('annee_n1') ?? now()->year + 1);
    }

    /**
     * Une ligne par fédération ayant, pour l'année, un programme validé ou une
     * allocation : programmes, subvention, quitus et avancement des justifications.
     */
    public static function federationsAvecProgrammes(int $annee): Collection
    {
        $campagne = Campaign::where('annee_n1', $annee)->first();
        $allocations = $campagne ? $campagne->allocations()->get()->keyBy('user_id') : collect();
        $programmes = Report::whereIn('type', ['programme_budgetise', 'programme_reamenage'])->where('year', $annee)->where('status', 'valide')
            ->withSum('budgetLines', 'montant')->withCount(['budgetLines' => fn ($q) => $q->where(fn ($l) => $l->whereNotNull('designation')->orWhere('montant', '>', 0))])
            ->get()->groupBy('user_id');

        $ids = $allocations->keys()->merge($programmes->keys())->unique();

        return User::whereIn('id', $ids)->where('role', 'federation')->orderBy('federation_name')->get()
            ->map(function (User $federation) use ($programmes, $allocations, $annee) {
                $siens = $programmes->get($federation->id, collect());
                $reamenage = $siens->firstWhere('type', 'programme_reamenage');
                $justifications = $reamenage
                    ? FederationActivity::whereIn('programme_line_id', $reamenage->budgetLines()->pluck('id'))->get()
                    : collect();

                return [
                    'federation' => $federation,
                    'budgetise' => $siens->firstWhere('type', 'programme_budgetise'),
                    'reamenage' => $reamenage,
                    'allocation' => $allocations->get($federation->id),
                    'activites' => (int) ($reamenage?->budget_lines_count ?? 0),
                    'transmises' => $justifications->whereIn('status', ['soumis', 'valide', 'rejete'])->count(),
                    'validees' => $justifications->where('status', 'valide')->count(),
                    'montant_prevu' => (float) ($reamenage?->budget_lines_sum_montant ?? 0),
                    'montant_valide' => (float) $justifications->where('status', 'valide')->sum('montant'),
                    'annee' => $annee,
                ];
            });
    }

    public const CATEGORIES = ['A' => 'Catégorie A', 'B' => 'Catégorie B', 'C' => 'Catégorie C', 'D' => 'Catégorie D'];

    /** Présentations d'une page de statistiques. */
    public const VUES = ['ensemble' => 'Vue d’ensemble', 'graphiques' => 'Graphiques', 'tableaux' => 'Tableaux'];

    /** Pages d'une campagne (synthèse nationale) : en plus, budget, activités, parité et classement. */
    public const VUES_CAMPAGNE = self::VUES + ['budget' => 'Budget et efficience', 'activites' => 'Activités par axe', 'parite' => 'Parité et classement'];

    /** Page de la DSHN : en plus, les délais du circuit. */
    public const VUES_DSHN = self::VUES_CAMPAGNE + ['circuit' => 'Délais du circuit'];

    /** Page de la DGF : en plus, les délais d'examen des justifications. */
    public const VUES_DGF = self::VUES + ['circuit' => 'Délais d’examen'];

    /** Sous-titre d'un onglet d'analyse d'une page de campagne (null : celui de la page). */
    public static function descriptionVue(string $vue, int $annee): ?string
    {
        return match ($vue) {
            'budget' => 'Subvention '.$annee.' : du montant demandé au montant justifié, concentration de l’enveloppe, puis efficience au regard des médailles obtenues en '.$annee.'.',
            'activites' => 'Exercice '.$annee.' : activités prévues et réalisées par axe et sous-axe du canevas, au niveau national et international.',
            'parite' => 'Part des femmes dans les médailles, les cadres formés et les passages de grade ; mouvements de catégorie d’une campagne à l’autre.',
            'circuit' => 'Durée des étapes de la campagne '.$annee.', délais d’examen des documents et des justifications, renvois et dépôts de dernière minute.',
            default => null,
        };
    }

    /** Indicateurs pour lesquels une baisse est une bonne nouvelle (couleur inversée). */
    private const MOINS_EST_MIEUX = ['rejet', 'compléter', 'corriger', 'échec', 'après le délai', 'délai moyen', 'à examiner', 'à valider'];

    /** Valeur numérique d'un indicateur affiché : 12 ; « 61,3 % » ; « 126,6 M FCFA » ; « 3 / 16 » (3) ; « - » (null). */
    public static function nombre(mixed $valeur): ?float
    {
        if (is_int($valeur) || is_float($valeur)) {
            return (float) $valeur;
        }
        if (! is_string($valeur) || ! preg_match('/^\s*(-?\d[\d\s\x{202F}\x{00A0}]*(?:,\d+)?)\s*(M|k)?/u', $valeur, $m)) {
            return null;
        }
        $n = (float) str_replace([' ', "\u{202F}", "\u{00A0}", ','], ['', '', '', '.'], $m[1]);

        return $n * match ($m[2] ?? '') { 'M' => 1_000_000, 'k' => 1_000, default => 1 };
    }

    /**
     * Évolution de chaque indicateur par rapport à la période précédente (mêmes positions) :
     * [index => ['texte' => '+12 %', 'sens' => 'hausse|baisse|stable', 'favorable' => bool|null, 'avant' => valeur]].
     */
    public static function evolutions(array $kpis, array $precedents): array
    {
        $evolutions = [];
        foreach ($kpis as $i => $kpi) {
            $actuel = self::nombre($kpi[1]);
            $avant = isset($precedents[$i]) ? self::nombre($precedents[$i][1]) : null;
            if ($actuel === null || $avant === null) {
                continue;
            }
            $sens = $actuel <=> $avant;
            $texte = match (true) {
                $sens === 0 => '=',
                $avant == 0.0 => 'nouveau',
                default => ($sens > 0 ? '+' : '−').self::decimal(abs(($actuel - $avant) / $avant * 100)).' %',
            };
            $moinsEstMieux = collect(self::MOINS_EST_MIEUX)->contains(fn ($mot) => str_contains(mb_strtolower($kpi[0]), $mot));
            $evolutions[$i] = [
                'texte' => $texte,
                'sens' => [1 => 'hausse', 0 => 'stable', -1 => 'baisse'][$sens],
                'favorable' => $sens === 0 ? null : ($moinsEstMieux ? $sens < 0 : $sens > 0),
                'avant' => $precedents[$i][1],
            ];
        }

        return $evolutions;
    }

    /**
     * Fédérations retenues par les filtres (fédération, catégorie de la campagne $annee) ;
     * null quand aucun filtre n'est actif (toutes les fédérations).
     */
    public static function federationsFiltrees(int $annee, array $filtres): ?Collection
    {
        if (empty($filtres['federation']) && empty($filtres['categorie'])) {
            return null;
        }

        return User::where('role', 'federation')
            ->when($filtres['federation'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($filtres['categorie'] ?? null, fn ($q, $categorie) => $q->whereIn('id', CampaignAllocation::where('categorie', $categorie)
                ->whereHas('campaign', fn ($c) => $c->where('annee_n1', $annee))->select('user_id')))
            ->pluck('id');
    }

    /** Libellé des filtres actifs (en-tête des exports). */
    public static function libelleFiltres(array $filtres): string
    {
        return collect([
            ! empty($filtres['federation']) ? User::find($filtres['federation'])?->federation_name : null,
            ! empty($filtres['categorie']) ? (self::CATEGORIES[$filtres['categorie']] ?? null) : null,
        ])->filter()->implode(' · ') ?: 'Toutes les fédérations';
    }

    /** Statistiques de la DGF pour l'exercice $annee. */
    public static function dgf(int $annee, array $filtres = []): array
    {
        $ids = self::federationsFiltrees($annee, $filtres);
        $activites = FederationActivity::where('year', $annee)->when($ids, fn ($q) => $q->whereIn('user_id', $ids))->get();
        $validees = $activites->where('status', 'valide');
        $federations = self::federationsAvecProgrammes($annee)->when($ids, fn ($c) => $c->filter(fn ($l) => $ids->contains($l['federation']->id))->values());
        $avecQuitus = $federations->filter(fn ($l) => $l['allocation']?->quitus_delivered_at && $l['reamenage']);

        $montantPrevu = (float) $avecQuitus->sum('montant_prevu');
        $montantValide = (float) $validees->sum('montant');
        $delais = $validees->filter(fn ($a) => $a->submitted_at && $a->validated_at)
            ->map(fn ($a) => $a->submitted_at->diffInDays($a->validated_at));

        // Transmises après le délai : première transmission après fin réelle + délai du quitus.
        $joursParFederation = $federations->mapWithKeys(fn ($l) => [$l['federation']->id => Delais::joursPour($l['allocation'])]);
        $horsDelai = $activites->filter(function (FederationActivity $a) use ($joursParFederation) {
            $premiere = $a->first_submitted_at ?? $a->submitted_at;
            $limite = Delais::limite($a->date_fin, $joursParFederation->get($a->user_id, Delais::justificationJours()));

            return $premiere && $limite && $premiere->copy()->startOfDay()->gt($limite);
        })->count();

        $aExaminer = FederationActivity::where('status', 'soumis')->has('documents')->when($ids, fn ($q) => $q->whereIn('user_id', $ids))->count();
        $parMois = $validees->filter(fn ($a) => $a->validated_at)->countBy(fn ($a) => (int) $a->validated_at->format('n'));
        $parAxe = $validees->groupBy(fn ($a) => $a->axe ? 'Axe '.$a->axe : 'Sans axe')->map(fn ($g) => (float) $g->sum('montant'))->sortKeys();

        return [
            'kpis' => [
                ['Justifications à examiner', $aExaminer, 'bi-hourglass-split', 'gold', route('dgf.activities.index')],
                ['Validées en '.$annee, $validees->count(), 'bi-patch-check', 'green', route('dgf.activities.index', ['statut' => 'valide', 'annee' => $annee])],
                ['Rejetées (à corriger)', $activites->where('status', 'rejete')->count(), 'bi-arrow-counterclockwise', 'red', route('dgf.activities.index', ['statut' => 'rejete', 'annee' => $annee])],
                ['Délai moyen d’examen', $delais->isNotEmpty() ? self::decimal($delais->avg()).' j' : '-', 'bi-stopwatch', 'blue', null],
                ['Quitus délivrés', $avecQuitus->count().' / '.$federations->filter(fn ($l) => $l['allocation'])->count(), 'bi-award', 'violet', route('dgf.federations.index', ['annee' => $annee])],
                ['Montant prévu (quitus)', TableauDeBord::fcfaCourt($montantPrevu), 'bi-journal-text', 'gold', null],
                ['Montant justifié validé', TableauDeBord::fcfaCourt($montantValide), 'bi-cash-coin', 'green', null],
                ['Exécution financière', $montantPrevu > 0 ? self::decimal($montantValide / $montantPrevu * 100).' %' : '-', 'bi-graph-up', 'blue', null],
            ],
            'hors_delai' => $horsDelai,
            'statuts' => [
                'labels' => ['À examiner', 'Validées', 'Rejetées', 'Brouillons'],
                'valeurs' => [$activites->where('status', 'soumis')->count(), $validees->count(), $activites->where('status', 'rejete')->count(), $activites->where('status', 'brouillon')->count()],
            ],
            'mois' => ['labels' => TableauDeBord::MOIS, 'valeurs' => array_map(fn ($m) => (int) $parMois->get($m, 0), range(1, 12))],
            'axes' => ['labels' => $parAxe->keys()->all(), 'valeurs' => $parAxe->values()->all()],
            'federations' => $federations,
            'dernieres' => FederationActivity::with('user')->whereNotNull('submitted_at')->where('status', '!=', 'brouillon')
                ->when($ids, fn ($q) => $q->whereIn('user_id', $ids))->latest('submitted_at')->take(8)->get(),
            'delai_moyen' => $delais->isNotEmpty() ? (float) $delais->avg() : null,
            'montant_prevu' => $montantPrevu,
            'montant_valide' => $montantValide,
        ];
    }

    /** Statistiques de la DSHN pour la campagne $annee. */
    public static function dshn(int $annee, array $filtres = []): array
    {
        $ids = self::federationsFiltrees($annee, $filtres);
        $campagne = Campaign::where('annee_n1', $annee)->first();
        $allocations = $campagne ? $campagne->allocations()->with('federation')->when($ids, fn ($q) => $q->whereIn('user_id', $ids))->orderByDesc('score_total')->get() : collect();
        $programmes = Report::where('type', 'programme_budgetise')->where('year', $annee)->where('status', '!=', 'brouillon')->when($ids, fn ($q) => $q->whereIn('user_id', $ids))->get();
        $fiches = FicheRenseignement::where('annee', $annee - 1)->whereIn('statut', ['soumise', 'validee'])->when($ids, fn ($q) => $q->whereIn('user_id', $ids))->get();

        $categorie = fn (CampaignAllocation $a) => $a->score_total > 0 && $a->categorie && $a->categorie !== 'NON_CLASSEE' ? $a->categorie : 'Non classée';
        $parCategorie = $allocations->groupBy($categorie)->sortKeys();
        $montant = fn (CampaignAllocation $a) => (float) ($a->montant_final ?? $a->montant_arbitre ?? $a->montant_propose ?? 0);

        $evolution = Campaign::orderBy('annee_n1')->get()->mapWithKeys(fn (Campaign $c) => [
            (string) $c->annee_n1 => (float) $c->allocations()->when($ids, fn ($q) => $q->whereIn('user_id', $ids))->sum('montant_final'),
        ]);
        $tauxFiches = $fiches->map->tauxRealisation()->filter(fn ($t) => $t !== null);

        return [
            'campagne' => $campagne,
            'kpis' => [
                ['Fédérations actives', User::where('role', 'federation')->where('status', 'active')->when($ids, fn ($q) => $q->whereIn('id', $ids))->count(), 'bi-people', 'green', role_route('federations.index', ['statut' => 'active'])],
                ['Programmes budgétisés '.$annee, $programmes->where('status', 'valide')->count().' validés / '.$programmes->count(), 'bi-file-earmark-text', 'gold', role_route('programmes.index', ['type' => 'programme_budgetise', 'annee' => $annee])],
                ['Fédérations retenues', $allocations->count(), 'bi-check2-square', 'blue', $campagne ? route('campagnes.show', $campagne) : null],
                ['Subvention répartie', TableauDeBord::fcfaCourt((float) $allocations->sum($montant)), 'bi-cash-coin', 'violet', null],
                ['Quitus délivrés', $allocations->whereNotNull('quitus_delivered_at')->count().' / '.$allocations->count(), 'bi-award', 'red', null],
                ['Fiches '.($annee - 1).' reçues', $fiches->count(), 'bi-clipboard-data', 'gold', role_route('fiches.index', ['annee' => $annee - 1])],
                ['Taux de réalisation moyen', $tauxFiches->isNotEmpty() ? self::decimal($tauxFiches->avg()).' %' : '-', 'bi-graph-up', 'green', null],
                ['Médailles '.($annee - 1), $fiches->sum(fn ($f) => $f->totalMedailles()), 'bi-trophy', 'blue', null],
            ],
            'categories' => [
                'labels' => $parCategorie->keys()->map(fn ($c) => $c === 'Non classée' ? $c : 'Catégorie '.$c)->values()->all(),
                'valeurs' => $parCategorie->map->count()->values()->all(),
                'couleurs' => $parCategorie->keys()->map(fn ($c) => self::COULEURS_CATEGORIES[$c] ?? '#88968f')->values()->all(),
            ],
            'montants_categories' => [
                'labels' => $parCategorie->keys()->map(fn ($c) => $c === 'Non classée' ? $c : 'Catégorie '.$c)->values()->all(),
                'valeurs' => $parCategorie->map(fn ($g) => (float) $g->sum($montant))->values()->all(),
                'couleurs' => $parCategorie->keys()->map(fn ($c) => self::COULEURS_CATEGORIES[$c] ?? '#88968f')->values()->all(),
            ],
            'programmes' => [
                'labels' => ['Validés', 'À examiner', 'Rejetés'],
                'valeurs' => [$programmes->where('status', 'valide')->count(), $programmes->where('status', 'soumis')->count(), $programmes->where('status', 'rejete')->count()],
            ],
            'evolution' => ['labels' => $evolution->keys()->all(), 'valeurs' => $evolution->values()->all()],
            'classement' => $allocations,
            'montant' => $montant,
            'fiches' => $fiches->load('federation')->sortByDesc(fn ($f) => $f->tauxRealisation() ?? -1)->values(),
        ];
    }

    /**
     * Synthèse nationale (DG, comité d'arbitrage, cabinet du ministre), en lecture seule :
     * répartition de la campagne et exécution financière des programmes.
     */
    public static function nationales(int $annee, array $filtres = []): array
    {
        $dshn = self::dshn($annee, $filtres);
        $dgf = self::dgf($annee, $filtres);
        $sansLien = fn (array $kpis) => array_map(fn ($k) => [$k[0], $k[1], $k[2], $k[3], null], $kpis);

        return array_merge($dshn, [
            'kpis' => $sansLien(array_merge(array_slice($dshn['kpis'], 1, 4), [
                ['Montant prévu (quitus)', TableauDeBord::fcfaCourt($dgf['montant_prevu']), 'bi-journal-text', 'gold', null],
                ['Montant justifié validé', TableauDeBord::fcfaCourt($dgf['montant_valide']), 'bi-cash-coin', 'green', null],
                ['Exécution financière', $dgf['montant_prevu'] > 0 ? self::decimal($dgf['montant_valide'] / $dgf['montant_prevu'] * 100).' %' : '-', 'bi-graph-up', 'blue', null],
                $dshn['kpis'][7],
            ])),
            'statuts' => $dgf['statuts'],
            'axes' => $dgf['axes'],
            'execution' => $dgf['federations']->filter(fn ($l) => $l['reamenage'])->values(),
        ]);
    }

    /** Statistiques d'une fédération (ses seules données) pour l'exercice $annee. */
    public static function federation(User $federation, int $annee): array
    {
        $activites = FederationActivity::where('user_id', $federation->id)->where('year', $annee)->withCount('documents')->get();
        $validees = $activites->where('status', 'valide');
        $allocations = CampaignAllocation::with('campaign')->where('user_id', $federation->id)->get()->sortBy(fn ($a) => $a->campaign?->annee_n1)->values();
        $allocation = $allocations->first(fn ($a) => (int) $a->campaign?->annee_n1 === $annee);
        $reamenage = Report::where('user_id', $federation->id)->where('type', 'programme_reamenage')->where('year', $annee)->where('status', 'valide')->withSum('budgetLines', 'montant')->first();
        $prevu = (float) ($reamenage?->budget_lines_sum_montant ?? 0);
        $valide = (float) $validees->sum('montant');
        $delais = $validees->filter(fn ($a) => $a->submitted_at && $a->validated_at)->map(fn ($a) => $a->submitted_at->diffInDays($a->validated_at));
        $jours = Delais::joursPour($allocation);
        $horsDelai = $activites->filter(function (FederationActivity $a) use ($jours) {
            $premiere = $a->first_submitted_at ?? $a->submitted_at;
            $limite = Delais::limite($a->date_fin, $jours);

            return $premiere && $limite && $premiere->copy()->startOfDay()->gt($limite);
        })->count();
        $parAxe = $validees->groupBy(fn ($a) => $a->axe ? 'Axe '.$a->axe : 'Sans axe')->map(fn ($g) => (float) $g->sum('montant'))->sortKeys();
        $parMois = $validees->filter(fn ($a) => $a->validated_at)->countBy(fn ($a) => (int) $a->validated_at->format('n'));
        $subventions = $allocations->filter(fn ($a) => $a->montant_final !== null);

        return [
            'kpis' => [
                ['Activités déclarées '.$annee, $activites->count(), 'bi-list-check', 'blue', route('activities.index', ['annee' => $annee])],
                ['Activités validées', $validees->count(), 'bi-patch-check', 'green', route('activities.index', ['annee' => $annee, 'statut' => 'valide'])],
                ['À compléter ou corriger', $activites->whereIn('status', ['brouillon', 'rejete'])->count(), 'bi-pencil-square', 'red', route('activities.index', ['annee' => $annee, 'statut' => 'a_faire'])],
                ['Montant justifié validé', TableauDeBord::fcfaCourt($valide), 'bi-cash-coin', 'green', null],
                ['Exécution du programme', $prevu > 0 ? self::decimal($valide / $prevu * 100).' %' : '-', 'bi-graph-up', 'blue', null],
                ['Subvention '.$annee, $allocation?->montant_final !== null ? TableauDeBord::fcfaCourt((float) $allocation->montant_final) : '-', 'bi-bank', 'gold', null],
                ['Délai moyen de validation', $delais->isNotEmpty() ? self::decimal($delais->avg()).' j' : '-', 'bi-stopwatch', 'violet', null],
                ['Transmises après le délai', $horsDelai, 'bi-clock-history', $horsDelai ? 'red' : 'green', null],
            ],
            'statuts' => [
                'labels' => ['Validées', 'En contrôle DGF', 'Brouillons', 'À corriger'],
                'valeurs' => [$validees->count(), $activites->where('status', 'soumis')->count(), $activites->where('status', 'brouillon')->count(), $activites->where('status', 'rejete')->count()],
            ],
            'axes' => ['labels' => $parAxe->keys()->all(), 'valeurs' => $parAxe->values()->all()],
            'mois' => ['labels' => TableauDeBord::MOIS, 'valeurs' => array_map(fn ($m) => (int) $parMois->get($m, 0), range(1, 12))],
            'subventions' => [
                'labels' => $subventions->map(fn ($a) => (string) $a->campaign?->annee_n1)->values()->all(),
                'valeurs' => $subventions->map(fn ($a) => (float) $a->montant_final)->values()->all(),
            ],
            'campagnes' => $allocations,
            'activites' => $activites->sortBy('designation')->values(),
            'montant_prevu' => $prevu,
            'montant_valide' => $valide,
        ];
    }

    /**
     * Données d'une page de statistiques mises à plat pour l'export (Excel ou PDF) :
     * chiffres clés, puis un tableau par graphique et par liste détaillée.
     *
     * @return array{indicateurs: array<int, array{0: string, 1: string}>, tableaux: array<int, array{titre: string, colonnes: array, lignes: array}>}
     */
    public static function pourExport(string $page, array $stats, int $annee = 0, ?array $evolutions = null, ?int $comparaison = null): array
    {
        $montant = fn ($v) => (float) $v;
        $serie = fn (string $titre, array $d, string $colonne) => ['titre' => $titre, 'colonnes' => ['Libellé', $colonne],
            'lignes' => array_map(fn ($l, $v) => [(string) $l, $v], $d['labels'] ?? [], $d['valeurs'] ?? [])];
        $tableaux = [];

        if (in_array($page, ['dshn', 'nationales'], true)) {
            $tableaux[] = $serie('Fédérations par catégorie', $stats['categories'], 'Fédérations');
            $tableaux[] = $serie('Subvention par catégorie (FCFA)', $stats['montants_categories'], 'Montant');
            $tableaux[] = $serie('Subvention répartie par campagne (FCFA)', $stats['evolution'], 'Montant');
            $tableaux[] = $serie('Programmes budgétisés '.$annee, $stats['programmes'], 'Programmes');
            $tableaux[] = ['titre' => 'Classement de la campagne '.$annee, 'colonnes' => ['Rang', 'Fédération', 'Score', 'Catégorie', 'Sous-catégorie', 'Subvention (FCFA)', 'Quitus délivré le'],
                'lignes' => $stats['classement']->values()->map(fn ($a, $i) => [$i + 1, $a->federation?->federation_name, (float) $a->score_total,
                    $a->score_total > 0 && $a->categorie && $a->categorie !== 'NON_CLASSEE' ? $a->categorie : 'Non classée',
                    $a->score_total > 0 && $a->categorie_ajustee !== 'NON_CLASSEE' ? $a->categorie_ajustee : '',
                    $montant(($stats['montant'])($a)), $a->quitus_delivered_at?->format('d/m/Y') ?? ''])->all()];
            $tableaux[] = ['titre' => 'Bilan d’exécution '.($annee - 1).' (fiches de renseignement)', 'colonnes' => ['Fédération', 'Statut', 'Taux de réalisation (%)', 'Médailles'],
                'lignes' => $stats['fiches']->map(fn ($f) => [$f->federation?->federation_name, $f->statut, $f->tauxRealisation(), $f->totalMedailles()])->all()];
        }
        if (in_array($page, ['dgf', 'nationales'], true)) {
            $tableaux[] = $serie('Justifications par état', $stats['statuts'], 'Activités');
            $tableaux[] = $serie('Montant validé par axe (FCFA)', $stats['axes'], 'Montant');
            $lignes = $page === 'dgf' ? $stats['federations']->filter(fn ($l) => $l['reamenage']) : $stats['execution'];
            $tableaux[] = ['titre' => 'Exécution par fédération', 'colonnes' => ['Fédération', 'Activités du programme', 'Transmises', 'Validées', 'Prévu (FCFA)', 'Justifié validé (FCFA)', 'Exécution (%)', 'Quitus délivré le'],
                'lignes' => $lignes->values()->map(fn ($l) => [$l['federation']->federation_name, $l['activites'], $l['transmises'], $l['validees'], $l['montant_prevu'], $l['montant_valide'],
                    $l['montant_prevu'] > 0 ? round($l['montant_valide'] / $l['montant_prevu'] * 100, 1) : null, $l['allocation']?->quitus_delivered_at?->format('d/m/Y') ?? ''])->all()];
        }
        if ($page === 'dgf') {
            $tableaux[] = $serie('Validations par mois', $stats['mois'], 'Activités validées');
        }
        if ($page === 'plateforme') {
            $tableaux[] = $serie('Comptes par profil', $stats['roles'], 'Comptes');
            $tableaux[] = $serie('Comptes fédération par statut', $stats['statuts'], 'Comptes');
            $tableaux[] = $serie('Connexions réussies par jour (30 jours)', $stats['connexions'], 'Connexions');
            $tableaux[] = $serie('Actions enregistrées par mois', $stats['journal'], 'Actions');
        }
        if ($page === 'federation') {
            $tableaux[] = $serie('Activités par état', $stats['statuts'], 'Activités');
            $tableaux[] = $serie('Montant validé par axe (FCFA)', $stats['axes'], 'Montant');
            $tableaux[] = $serie('Validations par mois', $stats['mois'], 'Activités validées');
            $tableaux[] = ['titre' => 'Subventions par campagne', 'colonnes' => ['Campagne', 'Catégorie', 'Subvention (FCFA)', 'Quitus délivré le'],
                'lignes' => $stats['campagnes']->map(fn ($a) => [(string) $a->campaign?->annee_n1, $a->categorie && $a->categorie !== 'NON_CLASSEE' ? $a->categorie : '', $a->montant_final !== null ? (float) $a->montant_final : null, $a->quitus_delivered_at?->format('d/m/Y') ?? ''])->all()];
            $tableaux[] = ['titre' => 'Activités '.$annee, 'colonnes' => ['Activité', 'Axe', 'État', 'Montant (FCFA)', 'Pièces', 'Transmise le', 'Validée le'],
                'lignes' => $stats['activites']->map(fn ($a) => [$a->designation, $a->axe,
                    ['brouillon' => 'Brouillon', 'soumis' => 'En contrôle DGF', 'valide' => 'Validée', 'rejete' => 'À corriger'][$a->status] ?? $a->status, (float) $a->montant, $a->documents_count,
                    $a->submitted_at?->format('d/m/Y') ?? '', $a->validated_at?->format('d/m/Y') ?? ''])->all()];
        }

        // Onglets d'analyse calculés (vue « Tableaux », export de tous les onglets) : leurs chiffres clés, puis leurs tableaux.
        foreach (self::analysesExport($stats, $annee) as $bloc) {
            $tableaux[] = ['titre' => 'Synthèse '.mb_strtolower($bloc['titre']), 'colonnes' => ['Indicateur', 'Valeur'], 'lignes' => $bloc['indicateurs']];
            array_push($tableaux, ...$bloc['tableaux']);
        }

        return [
            'indicateurs' => self::indicateursAvecEvolution($stats['kpis'], $evolutions),
            'tableaux' => array_values(array_filter($tableaux, fn ($t) => $t['lignes'] !== [])),
            'comparaison' => $evolutions ? $comparaison : null,
        ];
    }

    /** Chiffres clés de la page ; avec les évolutions, deux colonnes de plus : valeur de l'année précédente et évolution. */
    private static function indicateursAvecEvolution(array $kpis, ?array $evolutions): array
    {
        return array_map(function (array $k, int $i) use ($evolutions) {
            $valeur = is_int($k[1]) || is_float($k[1]) ? $k[1] : (string) $k[1];
            if (! $evolutions) {
                return [$k[0], $valeur];
            }
            $evolution = $evolutions[$i] ?? null;

            return [$k[0], $valeur, $evolution ? (is_int($evolution['avant']) || is_float($evolution['avant']) ? $evolution['avant'] : (string) $evolution['avant']) : '-',
                $evolution ? str_replace('−', '-', $evolution['texte']) : '-'];
        }, $kpis, array_keys($kpis));
    }

    /** Onglets d'analyse exportables seuls (« cet onglet »). */
    public const ONGLETS_ANALYSE = ['budget', 'activites', 'parite', 'circuit'];

    /** Export d'un seul onglet d'analyse : ses chiffres clés en synthèse, puis ses tableaux. */
    public static function exportOnglet(string $onglet, array $stats, int $annee): array
    {
        $bloc = self::analysesExport($stats, $annee)[$onglet] ?? ['indicateurs' => [], 'tableaux' => []];

        return ['indicateurs' => $bloc['indicateurs'], 'tableaux' => array_values(array_filter($bloc['tableaux'], fn ($t) => $t['lignes'] !== [])), 'comparaison' => null];
    }

    /** Chiffres clés et tableaux de chaque analyse présente dans $stats, par onglet. */
    private static function analysesExport(array $stats, int $annee): array
    {
        $blocs = [];
        if (isset($stats['budget'])) {
            $blocs['budget'] = ['titre' => 'Budget et efficience'] + self::exportBudget($stats['budget'], $annee);
        }
        if (isset($stats['analyse_axes'])) {
            $blocs['activites'] = ['titre' => 'Activités par axe'] + self::exportActivites($stats['analyse_axes'], $annee);
        }
        if (isset($stats['parite'])) {
            $blocs['parite'] = ['titre' => 'Parité et classement'] + self::exportParite($stats['parite'], $stats['mouvements'] ?? null);
        }
        if (isset($stats['circuit'])) {
            $blocs['circuit'] = ['titre' => isset($stats['circuit']['etapes']) ? 'Délais du circuit' : 'Délais d’examen'] + self::exportCircuit($stats['circuit'], $annee);
        }

        return $blocs;
    }

    private static function exportBudget(array $b, int $annee): array
    {
        $fcfa = fn (?float $v) => $v !== null ? TableauDeBord::fcfaCourt($v) : '-';
        $pct = fn (?float $v) => AnalyseBudgetaire::pct($v);
        $arrondi = fn (?float $v) => $v !== null ? round($v, 1) : null;
        [$t, $i, $c, $e, $a] = [$b['totaux'], $b['indicateurs'], $b['concentration'], $b['efficience'], $b['athletes']];
        $ecart = $i['ecart_arbitrage'];
        $indicateurs = [
            ['Fédérations retenues', $t['federations']],
            ['Demandé (programmes budgétisés)', $fcfa($t['demande'])],
            ['Proposé', $fcfa($t['propose'])],
            ['Arbitré', $fcfa($t['arbitre'])],
            ['Final', $fcfa($t['final'])],
            ['Justifié et validé par la DGF', $fcfa($t['justifie'])],
            ['Demande couverte (final / demandé)', $pct($i['couverture'])],
            ['Écart d’arbitrage (arbitré / proposé)', $ecart === null ? '-' : (abs($ecart) < 0.5 ? '0 %' : ($ecart > 0 ? '+' : '-').number_format(abs($ecart), 0, ',', ' ').' %')],
            ['Subvention justifiée (justifié / final)', $pct($i['part_justifiee'])],
        ];
        if ($c['nombre'] > 5) {
            $indicateurs[] = ['Part des 5 fédérations les mieux dotées', $pct($c['part_premieres']).($c['part_premieres_avant'] !== null ? ' ('.$pct($c['part_premieres_avant']).' en '.$c['annee_avant'].')' : '')];
        }
        if ($c['nombre'] > 1) {
            $indicateurs[] = ['Plus grosse / plus petite subvention', ($c['rapport'] !== null ? '× '.EvolutionFederation::nb($c['rapport']).' : ' : '')
                .$c['plus_grosse']['nom'].' '.$fcfa($c['plus_grosse']['final']).', '.$c['plus_petite']['nom'].' '.$fcfa($c['plus_petite']['final'])];
            $indicateurs[] = ['Subvention médiane', $fcfa($c['mediane'])];
        }
        array_push($indicateurs,
            ['Coût moyen national par point-médaille', $fcfa($e['moyenne'])],
            ['Médailles obtenues en '.$annee, $b['fiches']['recues'] ? $b['medailles']['total'].' (dont '.$b['medailles']['hors_zone'].' continentales ou plus)' : '-'],
            ['Part des femmes dans les médailles', $pct($b['medailles']['part_femmes'])],
            ['Cofinancement (partenaires et fonds propres)', $pct($b['cofinancement']['part']).($b['cofinancement']['avant'] !== null ? ' ('.$pct($b['cofinancement']['avant']).' en '.($annee - 1).')' : '')],
            ['Fiches de renseignement '.$annee.' reçues', $b['fiches']['recues'].' / '.$b['fiches']['attendues']],
            ['Athlètes suivis (portail Talents)', $a['total'].' (dont '.$a['haut_potentiel'].' à haut potentiel)'],
            ['Subvention par athlète', $fcfa($a['par_athlete'])],
        );

        return ['indicateurs' => $indicateurs, 'tableaux' => [
            ['onglet' => 'Budget par fédération', 'titre' => 'Demandé, accordé, justifié par fédération (campagne '.$annee.')',
                'colonnes' => ['Fédération', 'Catégorie', 'Demandé (FCFA)', 'Proposé (FCFA)', 'Arbitré (FCFA)', 'Final (FCFA)', 'Justifié validé (FCFA)', 'Couverture (%)', 'Part justifiée (%)'],
                'lignes' => $b['lignes']->map(fn (array $l) => [$l['federation']->federation_name, $l['categorie'] ?? '', $l['demande'], $l['propose'], $l['arbitre'], $l['final'],
                    $l['final'] !== null ? $l['justifie'] : null, $arrondi($l['couverture']), $arrondi($l['part_justifiee'])])->all()],
            ['onglet' => 'Budget par catégorie', 'titre' => 'Demandé, accordé, justifié par catégorie (campagne '.$annee.')',
                'colonnes' => ['Catégorie', 'Fédérations', 'Demandé (FCFA)', 'Final (FCFA)', 'Justifié validé (FCFA)', 'Couverture (%)', 'Part justifiée (%)'],
                'lignes' => array_map(fn (array $c) => [$c['libelle'], $c['federations'], $c['demande'], $c['final'], $c['final'] !== null ? $c['justifie'] : null,
                    $arrondi($c['couverture']), $arrondi($c['part_justifiee'])], $b['categories'])],
            ['onglet' => 'Concentration', 'titre' => 'Concentration : les fédérations les mieux dotées (campagne '.$annee.')', 'colonnes' => ['Rang', 'Fédération', 'Subvention finale (FCFA)', 'Part de l’enveloppe (%)'],
                'lignes' => array_map(fn (array $p, int $rang) => [$rang + 1, $p['nom'], $p['final'], round($p['part'], 1)], $c['premieres'] ?? [], array_keys($c['premieres'] ?? []))],
            ['onglet' => 'Efficience', 'titre' => 'Efficience : subvention '.$annee.' et médailles '.$annee.' (fiches de renseignement)',
                'colonnes' => ['Fédération', 'Subvention finale (FCFA)', 'Médailles', 'Points-médailles', 'Coût par point-médaille (FCFA)'],
                'lignes' => $e['points']->sortBy(fn (array $l) => $l['cout_point'] ?? INF)->values()
                    ->map(fn (array $l) => [$l['federation']->federation_name, $l['final'], $l['medailles'], $l['points'], $l['cout_point'] !== null ? round($l['cout_point']) : null])->all()],
            ['onglet' => 'Athlètes et subvention', 'titre' => 'Athlètes suivis (portail Talents) et subvention par athlète',
                'colonnes' => ['Fédération', 'Athlètes', 'Haut potentiel', 'Subvention finale (FCFA)', 'Subvention par athlète (FCFA)'],
                'lignes' => $a['lignes']->filter(fn (array $x) => $x['athletes'] > 0)->values()
                    ->map(fn (array $x) => [$x['federation']->federation_name, $x['athletes'], $x['haut_potentiel'], $x['final'], $x['par_athlete'] !== null ? round($x['par_athlete']) : null])->all()],
        ]];
    }

    private static function exportActivites(array $a, int $annee): array
    {
        $fcfa = fn (?float $v) => TableauDeBord::fcfaCourt((float) $v);
        $pct = fn (?float $v) => AnalyseBudgetaire::pct($v);
        $taux = fn (?float $v) => $v !== null ? round($v, 1) : null;
        $f = $a['fiches'];
        $indicateurs = [
            ['Programmes réaménagés '.$annee.' validés', $a['programmes']],
            ['Prévu', $fcfa($a['total']['prevu']).' ('.$a['total']['prevues'].' activités)'],
            ['Réalisé et validé par la DGF', $fcfa($a['total']['realise']).' ('.$a['total']['realisees'].' activités)'],
            ['Taux de réalisation (en montant)', $pct($a['total']['taux'])],
        ];
        foreach ($a['portees'] as $p) {
            $indicateurs[] = [$p['libelle'], $fcfa($p['realise']).' sur '.$fcfa($p['prevu']).' prévus ('.$pct($p['taux']).')'];
        }
        array_push($indicateurs,
            ['Fiches de renseignement '.$annee.' transmises', $f['nombre']],
            ['Activités nationales réalisées (fiches)', $f['national']['realisees'].' sur '.$f['national']['programmees'].' ('.$pct($f['national']['taux']).')'],
            ['Activités internationales réalisées (fiches)', $f['international']['realisees'].' sur '.$f['international']['programmees'].' ('.$pct($f['international']['taux']).')'],
            ['Activités réalisées hors programme (fiches)', $f['hors_programme']],
        );

        return ['indicateurs' => $indicateurs, 'tableaux' => [
            ['onglet' => 'Axes et sous-axes', 'titre' => 'Prévu et réalisé par axe et sous-axe (exercice '.$annee.')',
                'colonnes' => ['Axe', 'Sous-axe', 'Prévu (FCFA)', 'Activités prévues', 'Réalisé validé (FCFA)', 'Activités réalisées', 'Taux de réalisation (%)'],
                'lignes' => $a['axes']->flatMap(fn (array $axe) => $axe['sous_axes']->map(fn (array $s) => [$axe['libelle'], trim(($s['code'] ?? '').' '.$s['libelle']),
                    $s['prevu'], $s['prevues'], $s['realise'], $s['realisees'], $taux($s['taux'])]))->values()->all()],
            ['onglet' => 'National et international', 'titre' => 'Prévu et réalisé par portée (exercice '.$annee.')',
                'colonnes' => ['Portée', 'Prévu (FCFA)', 'Activités prévues', 'Réalisé validé (FCFA)', 'Activités réalisées', 'Taux de réalisation (%)'],
                'lignes' => array_values(array_map(fn (array $p) => [$p['libelle'], $p['prevu'], $p['prevues'], $p['realise'], $p['realisees'], $taux($p['taux'])], $a['portees']))],
            ['onglet' => 'Activités des fiches', 'titre' => 'Activités nationales et internationales (fiches de renseignement '.$annee.')',
                'colonnes' => ['Portée', 'Programmées', 'Réalisées', 'Taux de réalisation (%)'],
                'lignes' => $f['nombre'] ? [['Nationales', $f['national']['programmees'], $f['national']['realisees'], $taux($f['national']['taux'])],
                    ['Internationales', $f['international']['programmees'], $f['international']['realisees'], $taux($f['international']['taux'])]] : []],
        ]];
    }

    private static function exportParite(array $p, ?array $m): array
    {
        $pct = fn (?float $v) => AnalyseBudgetaire::pct($v);
        $indicateurs = [];
        $tableaux = [];
        if ($derniere = $p['derniere']) {
            foreach (AnalyseParite::INDICATEURS as $cle => $indicateur) {
                $actuel = $p['serie'][$derniere][$cle];
                $avant = $p['precedente'][$cle]['part'] ?? null;
                $indicateurs[] = [$indicateur['libelle'].' ('.$derniere.')', $actuel['total'] > 0 ? $pct($actuel['part']).' ('.$actuel['femmes'].' sur '.$actuel['total'].')'
                    .($avant !== null && $actuel['part'] !== null ? ' ; '.($actuel['part'] - $avant >= 0 ? '+' : '-').abs((int) round($actuel['part'] - $avant)).' points par rapport à '.($derniere - 1) : '') : 'non déclaré'];
            }
            $tableaux[] = ['onglet' => 'Parité par année', 'titre' => 'Parité : part des femmes par année (fiches de renseignement)',
                'colonnes' => ['Année', 'Médailles (%)', 'Cadres formés (%)', 'Passages de grade (%)'],
                'lignes' => $p['serie']->map(fn (array $x, int $an) => [(string) $an, $x['medailles']['part'] !== null ? round($x['medailles']['part'], 1) : null,
                    $x['formations']['part'] !== null ? round($x['formations']['part'], 1) : null, $x['grades']['part'] !== null ? round($x['grades']['part'], 1) : null])->values()->all()];
            $tableaux[] = ['onglet' => 'Parité par fédération', 'titre' => 'Parité par fédération en '.$derniere,
                'colonnes' => ['Fédération', 'Médailles (femmes / total)', 'Médailles (%)', 'Cadres formés (femmes / total)', 'Cadres formés (%)', 'Passages de grade (femmes / total)', 'Passages de grade (%)'],
                'lignes' => $p['federations']->map(fn (array $l) => [$l['federation']->federation_name,
                    ...collect(['medailles', 'formations', 'grades'])->flatMap(fn ($cle) => [$l[$cle]['total'] > 0 ? $l[$cle]['femmes'].' / '.$l[$cle]['total'] : '-',
                        $l[$cle]['part'] !== null ? round($l[$cle]['part'], 1) : null])->all()])->all()];
        }
        if (($m['etat'] ?? null) === 'pret') {
            [$de, $vers] = [$m['precedente']->annee_n1, $m['courante']->annee_n1];
            $c = $m['comptes'];
            array_push($indicateurs,
                ['Montent de catégorie ('.$de.' → '.$vers.')', $c['montee']], ['Progressent dans leur catégorie', $c['progres']],
                ['Descendent de catégorie', $c['descente']], ['Reculent dans leur catégorie', $c['recul']], ['Gardent le même rang', $c['stable']],
                ['Entrent dans le classement', $c['entree']], ['Sortent du classement', $c['sortie']],
            );
            $libelles = ['montee' => 'Monte de catégorie', 'descente' => 'Descend de catégorie', 'progres' => 'Progresse dans sa catégorie', 'recul' => 'Recule dans sa catégorie',
                'stable' => 'Même catégorie', 'entree' => 'Entre dans le classement', 'sortie' => 'Sort du classement'];
            $tableaux[] = ['onglet' => 'Mouvements de catégorie', 'titre' => 'Mouvements de catégorie ('.$de.' → '.$vers.')',
                'colonnes' => ['Fédération', 'Catégorie '.$de, 'Score '.$de, 'Catégorie '.$vers, 'Score '.$vers, 'Évolution'],
                'lignes' => $m['lignes']->map(fn (array $l) => [$l['federation']->federation_name, $l['avant'] ?? '', $l['score_avant'], $l['maintenant'] ?? '', $l['score'], $libelles[$l['sens']]])->all()];
            $tableaux[] = ['onglet' => 'Passages de catégorie', 'titre' => 'Passages d’une catégorie à l’autre ('.$de.' en ligne, '.$vers.' en colonne)',
                'colonnes' => ['Catégorie '.$de, ...array_map(fn ($l) => $l === '-' ? 'Hors classement' : 'Catégorie '.$l, array_keys(reset($m['matrice']) ?: []))],
                'lignes' => array_map(fn ($ligne, $cle) => [$cle === '-' ? 'Hors classement' : 'Catégorie '.$cle, ...array_values($ligne)], $m['matrice'], array_keys($m['matrice']))];
        }

        return ['indicateurs' => $indicateurs, 'tableaux' => $tableaux];
    }

    private static function exportCircuit(array $c, int $annee): array
    {
        $jours = fn (?float $v) => $v !== null ? round($v, 1) : null;
        $j = $c['justifications'];
        $indicateurs = [];
        $tableaux = [];
        if (isset($c['etapes'])) {
            if ($c['etapes']->isNotEmpty()) {
                $indicateurs[] = ['Durée de la campagne '.$annee.($c['etapes']->contains('en_cours', true) ? ' (à ce jour)' : ''), AnalyseCircuit::duree($c['etapes']->first()['total'])];
                $indicateurs[] = ['Étapes reprises (plusieurs passages)', $c['etapes']->filter(fn (array $e) => $e['passages'] > 1)->count()];
            }
            $tableaux[] = ['onglet' => 'Durée des étapes', 'titre' => 'Durée des étapes de la campagne '.$annee, 'colonnes' => ['Étape', 'Passages', 'Durée (jours)', 'En cours'],
                'lignes' => $c['etapes']->map(fn (array $e) => [$e['etape'].'. '.$e['libelle'], $e['passages'], round($e['jours'], 1), $e['en_cours'] ? 'oui' : ''])->all()];
            $tableaux[] = ['onglet' => 'Examen des documents', 'titre' => 'Examen des documents par la DSHN (campagne '.$annee.')',
                'colonnes' => ['Document', 'Transmis', 'Délai moyen d’examen (jours)', 'Plus long (jours)', 'Renvoyés au moins une fois', 'Renvoyés (%)', 'Allers-retours moyens', 'En attente'],
                'lignes' => collect($c['documents'])->map(fn (array $d, string $type) => [$d['libelle'].' '.($type === 'rapport_activite' ? $annee - 1 : $annee), $d['transmis'], $jours($d['delai_moyen']),
                    $jours($d['delai_max']), $d['renvoyes'], $d['part_renvoyes'] !== null ? round($d['part_renvoyes'], 1) : null, $d['allers_retours'] !== null ? round($d['allers_retours'], 1) : null, $d['en_attente']])->values()->all()];
            $tableaux[] = ['onglet' => 'Sous-axes signalés', 'titre' => 'Sous-axes les plus souvent signalés lors des renvois', 'colonnes' => ['Sous-axe', 'Lignes signalées'],
                'lignes' => array_map(fn ($sousAxe, $n) => [$sousAxe, $n], array_keys($c['lignes_signalees']), $c['lignes_signalees'])];
            foreach ($c['depots'] as $d) {
                $indicateurs[] = [$d['libelle'].' : transmis le dernier jour', AnalyseBudgetaire::pct($d['part_dernier_jour']).' ('.AnalyseBudgetaire::pct($d['part_trois_derniers']).' les trois derniers jours)'];
                $tableaux[] = ['onglet' => 'Dépôts '.mb_strtolower($d['libelle']), 'titre' => 'Premières transmissions par jour : '.$d['libelle'], 'colonnes' => ['Jour', 'Programmes transmis'],
                    'lignes' => $d['jours']->map(fn ($n, $jour) => [\Illuminate\Support\Carbon::parse($jour)->format('d/m/Y'), $n])->values()->all()];
            }
        }
        array_push($indicateurs,
            ['Justifications '.$annee.' transmises à la DGF', $j['transmises']],
            ['Justifications validées', $j['validees']],
            ['Délai moyen de validation par la DGF', AnalyseCircuit::duree($j['delai_moyen'])],
            ['Délai de validation le plus long', AnalyseCircuit::duree($j['delai_max'])],
            ['Justifications renvoyées au moins une fois', $j['renvoyees'].' ('.AnalyseBudgetaire::pct($j['part_renvoyees']).')'],
            ['Justifications renvoyées plusieurs fois', $j['plusieurs_renvois']],
            ['Justifications en attente d’examen', $j['en_attente'].($j['attente_moyenne'] !== null ? ' (depuis '.AnalyseCircuit::duree($j['attente_moyenne']).' en moyenne)' : '')],
        );

        return ['indicateurs' => $indicateurs, 'tableaux' => $tableaux];
    }

    /** Statistiques de la plateforme (super administrateur). */
    public static function plateforme(): array
    {
        $roles = ['federation' => 'Fédérations', 'dshn' => 'DSHN', 'dgf' => 'DGF', 'dg' => 'DG', 'comite_arbitrage' => 'Comité', 'ministre' => 'Ministre',
            'admin' => 'Administration', 'superadmin' => 'Super administrateur', 'talents' => 'Suivi des talents'];
        $parRole = User::selectRaw('role, COUNT(*) as total')->groupBy('role')->pluck('total', 'role');
        $statuts = User::where('role', 'federation')->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $debut = today()->subDays(29);
        $connexions = SecurityEvent::where('type', 'connexion_reussie')->where('created_at', '>=', $debut)->get(['created_at'])
            ->countBy(fn ($e) => $e->created_at->format('Y-m-d'));
        $jours = collect(range(0, 29))->map(fn ($i) => $debut->copy()->addDays($i));

        $moisJournal = collect(range(11, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i));
        $journal = ActivityLog::where('created_at', '>=', $moisJournal->first())->get(['created_at'])->countBy(fn ($l) => $l->created_at->format('Y-m'));

        $kpis = [
            ['Comptes', User::count(), 'bi-people', 'green', route('admin.users.index')],
            ['Fédérations actives', (int) $statuts->get('active', 0), 'bi-building-check', 'green', route('admin.federations.index', ['statut' => 'active'])],
            ['Comptes à valider', (int) $statuts->get('pending', 0), 'bi-person-plus', 'gold', route('admin.federations.index', ['statut' => 'pending'])],
            ['Connexions (30 j)', (int) $connexions->sum(), 'bi-box-arrow-in-right', 'blue', route('admin.securite.index')],
            ['Échecs de connexion (30 j)', SecurityEvent::whereIn('type', ['connexion_echouee', 'connexion_bloquee'])->where('created_at', '>=', $debut)->count(), 'bi-shield-exclamation', 'red', route('admin.securite.index')],
            ['Actions (30 j)', ActivityLog::where('created_at', '>=', $debut)->count(), 'bi-activity', 'violet', route('admin.activity-log.index')],
            ['Documents déposés', Report::where('status', '!=', 'brouillon')->count(), 'bi-file-earmark-text', 'gold', null],
            ['Justifications transmises', FederationActivity::whereNotNull('submitted_at')->count(), 'bi-paperclip', 'blue', route('dgf.activities.index')],
        ];

        return [
            'kpis' => $kpis,
            'roles' => [
                'labels' => collect($roles)->filter(fn ($l, $r) => $parRole->has($r))->values()->all(),
                'valeurs' => collect($roles)->keys()->filter(fn ($r) => $parRole->has($r))->map(fn ($r) => (int) $parRole->get($r))->values()->all(),
            ],
            'statuts' => [
                'labels' => ['Actives', 'En attente', 'Rejetées'],
                'valeurs' => [(int) $statuts->get('active', 0), (int) $statuts->get('pending', 0), (int) $statuts->get('rejected', 0)],
            ],
            'connexions' => [
                'labels' => $jours->map(fn ($j) => $j->format('d/m'))->all(),
                'valeurs' => $jours->map(fn ($j) => (int) $connexions->get($j->format('Y-m-d'), 0))->all(),
            ],
            'journal' => [
                'labels' => $moisJournal->map(fn ($m) => TableauDeBord::MOIS[$m->month - 1].' '.$m->format('y'))->all(),
                'valeurs' => $moisJournal->map(fn ($m) => (int) $journal->get($m->format('Y-m'), 0))->all(),
            ],
            'securite' => SecurityEvent::latest()->take(8)->get(),
        ];
    }
}
