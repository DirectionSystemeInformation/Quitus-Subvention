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

    /** Statistiques de la DGF pour l'exercice $annee. */
    public static function dgf(int $annee): array
    {
        $activites = FederationActivity::where('year', $annee)->get();
        $validees = $activites->where('status', 'valide');
        $federations = self::federationsAvecProgrammes($annee);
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

        $aExaminer = FederationActivity::where('status', 'soumis')->has('documents')->count();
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
            'dernieres' => FederationActivity::with('user')->whereNotNull('submitted_at')->where('status', '!=', 'brouillon')->latest('submitted_at')->take(8)->get(),
        ];
    }

    /** Statistiques de la DSHN pour la campagne $annee. */
    public static function dshn(int $annee): array
    {
        $campagne = Campaign::where('annee_n1', $annee)->first();
        $allocations = $campagne ? $campagne->allocations()->with('federation')->orderByDesc('score_total')->get() : collect();
        $programmes = Report::where('type', 'programme_budgetise')->where('year', $annee)->where('status', '!=', 'brouillon')->get();
        $fiches = FicheRenseignement::where('annee', $annee - 1)->whereIn('statut', ['soumise', 'validee'])->get();

        $categorie = fn (CampaignAllocation $a) => $a->score_total > 0 && $a->categorie && $a->categorie !== 'NON_CLASSEE' ? $a->categorie : 'Non classée';
        $parCategorie = $allocations->groupBy($categorie)->sortKeys();
        $montant = fn (CampaignAllocation $a) => (float) ($a->montant_final ?? $a->montant_arbitre ?? $a->montant_propose ?? 0);

        $evolution = Campaign::orderBy('annee_n1')->get()->mapWithKeys(fn (Campaign $c) => [
            (string) $c->annee_n1 => (float) $c->allocations()->sum('montant_final'),
        ]);
        $tauxFiches = $fiches->map->tauxRealisation()->filter(fn ($t) => $t !== null);

        return [
            'campagne' => $campagne,
            'kpis' => [
                ['Fédérations actives', User::where('role', 'federation')->where('status', 'active')->count(), 'bi-people', 'green', role_route('federations.index', ['statut' => 'active'])],
                ['Programmes budgétisés '.$annee, $programmes->where('status', 'valide')->count().' validés / '.$programmes->count(), 'bi-file-earmark-text', 'gold', role_route('reports.index', ['type' => 'programme_budgetise', 'annee' => $annee])],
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

    /** Statistiques de la plateforme (administration). */
    public static function plateforme(): array
    {
        $roles = ['federation' => 'Fédérations', 'dshn' => 'DSHN', 'dgf' => 'DGF', 'dg' => 'DG', 'comite_arbitrage' => 'Comité', 'ministre' => 'Ministre', 'admin' => 'Administration', 'talents' => 'Suivi des talents'];
        $parRole = User::selectRaw('role, COUNT(*) as total')->groupBy('role')->pluck('total', 'role');
        $statuts = User::where('role', 'federation')->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $debut = today()->subDays(29);
        $connexions = SecurityEvent::where('type', 'connexion_reussie')->where('created_at', '>=', $debut)->get(['created_at'])
            ->countBy(fn ($e) => $e->created_at->format('Y-m-d'));
        $jours = collect(range(0, 29))->map(fn ($i) => $debut->copy()->addDays($i));

        $moisJournal = collect(range(11, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i));
        $journal = ActivityLog::where('created_at', '>=', $moisJournal->first())->get(['created_at'])->countBy(fn ($l) => $l->created_at->format('Y-m'));

        return [
            'kpis' => [
                ['Comptes', User::count(), 'bi-people', 'green', route('admin.users.index')],
                ['Fédérations actives', (int) $statuts->get('active', 0), 'bi-building-check', 'green', route('admin.federations.index', ['statut' => 'active'])],
                ['Comptes à valider', (int) $statuts->get('pending', 0), 'bi-person-plus', 'gold', route('admin.federations.index', ['statut' => 'pending'])],
                ['Connexions (30 j)', (int) $connexions->sum(), 'bi-box-arrow-in-right', 'blue', route('admin.securite.index')],
                ['Échecs de connexion (30 j)', SecurityEvent::whereIn('type', ['connexion_echouee', 'connexion_bloquee'])->where('created_at', '>=', $debut)->count(), 'bi-shield-exclamation', 'red', route('admin.securite.index')],
                ['Actions (30 j)', ActivityLog::where('created_at', '>=', $debut)->count(), 'bi-activity', 'violet', route('admin.activity-log.index')],
                ['Documents déposés', Report::where('status', '!=', 'brouillon')->count(), 'bi-file-earmark-text', 'gold', route('admin.reports.index')],
                ['Justifications transmises', FederationActivity::whereNotNull('submitted_at')->count(), 'bi-paperclip', 'blue', route('dgf.activities.index')],
            ],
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
