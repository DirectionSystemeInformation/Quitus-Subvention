<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\FederationActivity;
use App\Models\Report;
use App\Models\SessionDepot;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Délais du circuit d'une campagne N (onglet « Délais du circuit ») :
 * - durée de chaque étape (historique des étapes, à défaut le journal) ;
 * - examen des documents par la DSHN (rapports d'activité N-1, programmes N) : délai entre la transmission
 *   et la décision, renvois pour correction (allers-retours) et lignes les plus signalées ;
 * - examen des justifications N par la DGF : délai, renvois ;
 * - dépôts de dernière minute pendant les sessions de dépôt des programmes N.
 */
final class AnalyseCircuit
{
    public const DOCUMENTS = [
        'rapport_activite' => 'Rapports d’activité',
        'programme_budgetise' => 'Programmes budgétisés',
        'programme_reamenage' => 'Programmes réaménagés',
    ];

    /** @param  Collection<int, int>|null  $ids  fédérations retenues par les filtres (les étapes restent celles de la campagne) */
    public static function pour(int $annee, ?Collection $ids = null): array
    {
        $campagne = Campaign::where('annee_n1', $annee)->first();
        $documents = Report::where('status', '!=', 'brouillon')->when($ids, fn ($q) => $q->whereIn('user_id', $ids))
            ->where(fn ($q) => $q->where(fn ($r) => $r->where('type', 'rapport_activite')->where('year', $annee - 1))
                ->orWhere(fn ($p) => $p->whereIn('type', ['programme_budgetise', 'programme_reamenage'])->where('year', $annee)))
            ->get(['id', 'type', 'year', 'status', 'updated_at']);
        $parcours = self::parcours($documents);

        return [
            'annee' => $annee,
            'campagne' => $campagne,
            'etapes' => $campagne ? self::etapes($campagne) : collect(),
            'documents' => collect(self::DOCUMENTS)->map(fn (string $libelle, string $type) => ['libelle' => $libelle]
                + self::examen($documents->where('type', $type), $parcours))->filter(fn (array $d) => $d['transmis'] > 0)->all(),
            'lignes_signalees' => self::lignesSignalees($parcours),
            'justifications' => self::justifications($annee, $ids),
            'depots' => self::depots($annee, $documents, $parcours),
        ];
    }

    /** Durée de chaque étape (plusieurs passages cumulés), dans l'ordre du circuit. */
    private static function etapes(Campaign $campagne): Collection
    {
        $passages = HistoriqueEtapes::pour($campagne);
        if ($passages->isEmpty()) {
            return collect();
        }
        $debut = $passages->first()['debut'];
        $fin = $passages->last()['fin'] ?? now();
        $total = max(1.0, $debut->diffInMinutes($fin) / 1440);

        return $passages->groupBy('etape')->map(fn (Collection $p, int $etape) => [
            'etape' => $etape,
            'libelle' => Campaign::labelForEtape($etape),
            'passages' => $p->count(),
            'jours' => (float) $p->sum('jours'),
            'en_cours' => $p->contains(fn (array $x) => $x['fin'] === null),
            'debut' => $p->first()['debut'],
            // Un segment par passage, placé sur la durée totale de la campagne.
            'segments' => $p->map(fn (array $x) => [
                'decalage' => $debut->diffInMinutes($x['debut']) / 1440 / $total * 100,
                'largeur' => $x['jours'] / $total * 100,
            ])->values()->all(),
            'source' => $p->first()['source'],
        ])->sortBy('etape')->values()->map(fn (array $e) => $e + ['total' => $total]);
    }

    /**
     * Événements de chaque document dans le journal : transmissions (« a soumis à la DSHN ») et décisions.
     *
     * @return Collection<int, Collection<int, array{type: string, le: CarbonInterface, details: ?array}>>
     */
    private static function parcours(Collection $documents): Collection
    {
        if ($documents->isEmpty()) {
            return collect();
        }

        return ActivityLog::where('subject_type', 'document')->whereIn('subject_id', $documents->pluck('id'))
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('action', 'created')->where('description', 'like', 'a soumis à la DSHN%'))
                ->orWhereIn('action', ['validated', 'rejected']))
            ->orderBy('created_at')->orderBy('id')->get(['subject_id', 'action', 'created_at', 'details'])
            ->groupBy('subject_id')
            ->map(fn (Collection $evenements) => $evenements->map(fn (ActivityLog $e) => [
                'type' => match ($e->action) { 'created' => 'transmission', 'validated' => 'validation', default => 'renvoi' },
                'le' => $e->created_at, 'details' => $e->details,
            ])->values());
    }

    /** Délais d'examen (transmission → décision), renvois et attente, pour un type de document. */
    private static function examen(Collection $documents, Collection $parcours): array
    {
        $delais = collect();
        $renvois = collect();
        foreach ($documents as $document) {
            $transmis = null;
            $nombre = 0;
            foreach ($parcours->get($document->id, collect()) as $e) {
                if ($e['type'] === 'transmission') {
                    $transmis ??= $e['le'];
                } elseif ($transmis) {
                    $delais->push($transmis->diffInMinutes($e['le']) / 1440);
                    $transmis = null;
                }
                $nombre += $e['type'] === 'renvoi' ? 1 : 0;
            }
            $renvois->push($nombre);
        }
        $enAttente = $documents->where('status', 'soumis');

        return [
            'transmis' => $documents->count(),
            'delai_moyen' => $delais->isNotEmpty() ? (float) $delais->avg() : null,
            'delai_max' => $delais->isNotEmpty() ? (float) $delais->max() : null,
            'renvoyes' => $renvois->filter()->count(),
            'part_renvoyes' => $documents->count() ? $renvois->filter()->count() / $documents->count() * 100 : null,
            'renvois_max' => (int) $renvois->max(),
            'allers_retours' => $renvois->filter()->isNotEmpty() ? (float) $renvois->filter()->avg() : null,
            'en_attente' => $enAttente->count(),
            'attente_max' => $enAttente->isNotEmpty() ? (int) $enAttente->max(fn (Report $r) => $r->updated_at?->diffInDays(now())) : null,
        ];
    }

    /** Sous-axes dont les lignes ont été le plus souvent signalées lors des renvois (détail du journal). */
    private static function lignesSignalees(Collection $parcours): array
    {
        $compte = [];
        foreach ($parcours->flatten(1) as $e) {
            foreach (array_keys($e['type'] === 'renvoi' ? ($e['details']['corrections'] ?? []) : []) as $ligne) {
                $sousAxe = trim(explode(' n° ', (string) $ligne)[0]) ?: 'Sous-axe non précisé';
                $compte[$sousAxe] = ($compte[$sousAxe] ?? 0) + 1;
            }
        }
        arsort($compte);

        return array_slice($compte, 0, 5, true);
    }

    /** Examen des justifications N par la DGF : délai de validation, renvois, attente. */
    public static function justifications(int $annee, ?Collection $ids = null): array
    {
        $activites = FederationActivity::where('year', $annee)->where('status', '!=', 'brouillon')->when($ids, fn ($q) => $q->whereIn('user_id', $ids))->get(['id', 'status', 'submitted_at', 'validated_at']);
        $delais = $activites->where('status', 'valide')->filter(fn ($a) => $a->submitted_at && $a->validated_at)
            ->map(fn ($a) => $a->submitted_at->diffInMinutes($a->validated_at) / 1440);
        $renvois = $activites->isEmpty() ? collect() : ActivityLog::where('action', 'rejected')->where('subject_type', 'activite')
            ->whereIn('subject_id', $activites->pluck('id'))->selectRaw('subject_id, COUNT(*) as total')->groupBy('subject_id')->pluck('total', 'subject_id');
        $enAttente = $activites->where('status', 'soumis')->filter(fn ($a) => $a->submitted_at);

        return [
            'transmises' => $activites->count(),
            'validees' => $activites->where('status', 'valide')->count(),
            'delai_moyen' => $delais->isNotEmpty() ? (float) $delais->avg() : null,
            'delai_max' => $delais->isNotEmpty() ? (float) $delais->max() : null,
            'renvoyees' => $renvois->count(),
            'part_renvoyees' => $activites->count() ? $renvois->count() / $activites->count() * 100 : null,
            'plusieurs_renvois' => $renvois->filter(fn ($n) => $n >= 2)->count(),
            'en_attente' => $enAttente->count(),
            'attente_moyenne' => $enAttente->isNotEmpty() ? (float) $enAttente->avg(fn ($a) => $a->submitted_at->diffInMinutes(now()) / 1440) : null,
        ];
    }

    /** Premières transmissions de chaque programme N, jour par jour, pendant sa session de dépôt. */
    private static function depots(int $annee, Collection $documents, Collection $parcours): array
    {
        $resultat = [];
        foreach ([PeriodeSaisie::PROGRAMME_BUDGETISE, PeriodeSaisie::PROGRAMME_REAMENAGE] as $type) {
            $session = SessionDepot::where('type', $type)->where('annee', $annee)->first();
            if (! $session) {
                continue;
            }
            $premieres = $documents->where('type', $type)
                ->map(fn (Report $r) => $parcours->get($r->id, collect())->firstWhere('type', 'transmission')['le'] ?? null)->filter()->values();
            if ($premieres->isEmpty()) {
                continue;
            }
            $parJour = [];
            for ($jour = $session->ouvre_le->copy(); $jour->lte($session->ferme_le); $jour->addDay()) {
                $parJour[$jour->format('Y-m-d')] = 0;
            }
            $apres = 0;
            foreach ($premieres as $le) {
                $cle = $le->format('Y-m-d');
                if (array_key_exists($cle, $parJour)) {
                    $parJour[$cle]++;
                } elseif ($le->gt($session->ferme_le->copy()->endOfDay())) {
                    $apres++;
                }
            }
            $jours = collect($parJour);
            $dernierJour = (int) $jours->last();
            $troisDerniers = (int) $jours->slice(-3)->sum();
            $resultat[$type] = [
                'libelle' => PeriodeSaisie::LIBELLES[$type].' '.$annee,
                'session' => $session,
                'nombre' => $premieres->count(),
                'jours' => $jours,
                'dernier_jour' => $dernierJour,
                'part_dernier_jour' => $dernierJour / $premieres->count() * 100,
                'part_trois_derniers' => $troisDerniers / $premieres->count() * 100,
                'apres' => $apres,
            ];
        }

        return $resultat;
    }

    /** « 4,5 jours », « moins d’un jour » */
    public static function duree(?float $jours): string
    {
        if ($jours === null) {
            return '-';
        }
        if ($jours < 1) {
            return 'moins d’un jour';
        }

        return EvolutionFederation::nb($jours).' jour'.($jours >= 2 ? 's' : '');
    }
}
