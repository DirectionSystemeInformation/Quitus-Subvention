<?php

namespace App\Support;

use App\Models\BudgetLine;
use App\Models\FederationActivity;
use App\Models\FicheRenseignement;
use App\Models\Report;
use Illuminate\Support\Collection;

/**
 * Activités par axe (onglet « Activités par axe ») pour l'exercice N financé par la campagne N :
 * - prévu : activités des programmes réaménagés N validés ; réalisé : activités N validées par la DGF ;
 *   par axe et sous-axe du canevas, en montant et en nombre ;
 * - portée : compétitions et activités nationales (axe I, championnat national de l'axe II), compétitions
 *   internationales (autres sous-axes de l'axe II) et cadre d'évolution (axe III) ;
 * - fiches de renseignement N : activités nationales et internationales programmées et réalisées.
 */
final class AnalyseActivites
{
    public const PORTEES = [
        'national' => 'Compétitions et activités nationales',
        'international' => 'Compétitions internationales',
        'cadre' => 'Cadre d’évolution (infrastructures, équipements, fonctionnement, formations)',
    ];

    /** @param  Collection<int, int>|null  $ids  fédérations retenues par les filtres */
    public static function pour(int $annee, ?Collection $ids = null): array
    {
        $programmes = Report::where('type', 'programme_reamenage')->where('year', $annee)->where('status', 'valide')
            ->when($ids, fn ($q) => $q->whereIn('user_id', $ids))->get(['id', 'user_id']);
        $prevues = BudgetLine::whereIn('report_id', $programmes->pluck('id'))->get()
            ->filter(fn (BudgetLine $l) => filled($l->designation) || (float) $l->montant > 0);
        // Réalisé : activités validées des seules fédérations dont le programme réaménagé est validé (le prévu en face).
        $realisees = FederationActivity::where('year', $annee)->where('status', 'valide')->whereIn('user_id', $programmes->pluck('user_id'))
            ->with('programmeLine')->get();

        $cle = fn ($axe, $sousAxe) => ($axe ?: '?').'|'.($sousAxe ?: '');
        $groupes = [];
        foreach ($prevues as $l) {
            $k = $cle($l->axe, $l->sous_axe_code);
            $groupes[$k] ??= self::groupe($l->axe, $l->axe_label, $l->sous_axe_code, $l->sous_axe_label);
            $groupes[$k]['prevu'] += (float) $l->montant;
            $groupes[$k]['prevues']++;
        }
        foreach ($realisees as $a) {
            // L'activité garde son axe ; à défaut, celui de sa ligne de programme.
            $ligne = $a->programmeLine;
            [$axe, $axeLabel, $code, $label] = $a->axe
                ? [$a->axe, $a->axe_label, $a->sous_axe_code, $a->sous_axe_label]
                : [$ligne?->axe, $ligne?->axe_label, $ligne?->sous_axe_code, $ligne?->sous_axe_label];
            $k = $cle($axe, $code);
            $groupes[$k] ??= self::groupe($axe, $axeLabel, $code, $label);
            $groupes[$k]['realise'] += (float) $a->montant;
            $groupes[$k]['realisees']++;
        }

        $sousAxes = collect($groupes)->map(fn (array $g) => $g + ['taux' => $g['prevu'] > 0 ? $g['realise'] / $g['prevu'] * 100 : null])
            ->sortBy(fn (array $g) => [self::ordreAxe($g['axe']), self::ordreSousAxe($g['code'])])->values();
        $axes = $sousAxes->groupBy('axe')->map(fn (Collection $g, $axe) => [
            'axe' => $axe, 'libelle' => $g->first()['axe_libelle'], 'sous_axes' => $g->values(),
        ] + self::somme($g))->values();
        $portees = collect(self::PORTEES)->map(fn (string $libelle, string $portee) => ['libelle' => $libelle]
            + self::somme($sousAxes->where('portee', $portee)))->all();
        $fiches = FicheRenseignement::where('annee', $annee)->whereIn('statut', ['soumise', 'validee'])->when($ids, fn ($q) => $q->whereIn('user_id', $ids))->get();

        return [
            'annee' => $annee,
            'programmes' => $programmes->count(),
            'axes' => $axes,
            'total' => self::somme($sousAxes),
            'portees' => $portees,
            'fiches' => [
                'nombre' => $fiches->count(),
                'national' => self::execution($fiches, 'nat'),
                'international' => self::execution($fiches, 'inter'),
                'hors_programme' => (int) $fiches->sum(fn (FicheRenseignement $f) => $f->totalExecution('hors_programme')),
            ],
        ];
    }

    private static function groupe(?string $axe, ?string $axeLabel, ?string $code, ?string $label): array
    {
        return [
            'axe' => $axe ?: '?', 'axe_libelle' => self::libelleAxe($axe, $axeLabel), 'code' => $code, 'libelle' => $label ?: 'Sous-axe non précisé',
            'portee' => self::portee($axe, $code), 'prevu' => 0.0, 'prevues' => 0, 'realise' => 0.0, 'realisees' => 0,
        ];
    }

    /** « Axe I · Masse et relève sportive » (sans le nom du programme ministériel). */
    public static function libelleAxe(?string $axe, ?string $label): string
    {
        $titre = $label && str_contains($label, ':') ? trim(mb_substr($label, mb_strpos($label, ':') + 1)) : null;

        return $axe ? 'Axe '.$axe.($titre ? ' · '.$titre : '') : 'Axe non précisé';
    }

    /** Axe I et championnat national (II.1) : national ; autres sous-axes de l'axe II : international ; axe III : cadre. */
    public static function portee(?string $axe, ?string $code): string
    {
        return match (true) {
            $axe === 'II' && $code !== 'II.1' => 'international',
            $axe === 'III' => 'cadre',
            default => 'national',
        };
    }

    private static function somme(Collection $groupes): array
    {
        $prevu = (float) $groupes->sum('prevu');
        $realise = (float) $groupes->sum('realise');

        return ['prevu' => $prevu, 'prevues' => (int) $groupes->sum('prevues'), 'realise' => $realise, 'realisees' => (int) $groupes->sum('realisees'),
            'taux' => $prevu > 0 ? $realise / $prevu * 100 : null];
    }

    /** Activités programmées et réalisées (nationales « nat » ou internationales « inter ») déclarées dans les fiches. */
    private static function execution(Collection $fiches, string $portee): array
    {
        $programmees = (int) $fiches->sum(fn (FicheRenseignement $f) => (float) $f->valeur("execution.programmees.$portee"));
        $realisees = (int) $fiches->sum(fn (FicheRenseignement $f) => (float) $f->valeur("execution.realisees.$portee"));

        return ['programmees' => $programmees, 'realisees' => $realisees, 'taux' => $programmees > 0 ? $realisees / $programmees * 100 : null];
    }

    private static function ordreAxe(?string $axe): int
    {
        return ['I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5][$axe] ?? 9;
    }

    private static function ordreSousAxe(?string $code): int
    {
        return $code && preg_match('/\.(\d+)$/', $code, $m) ? (int) $m[1] : 99;
    }
}
