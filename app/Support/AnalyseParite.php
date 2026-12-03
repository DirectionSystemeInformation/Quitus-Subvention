<?php

namespace App\Support;

use App\Models\FicheRenseignement;
use Illuminate\Support\Collection;

/**
 * Parité (onglet « Parité et classement ») : part des femmes dans les médailles remportées, les cadres
 * formés et les passages de grade, déclarés dans les fiches de renseignement, sur quatre années jusqu'à
 * l'exercice choisi ; détail par fédération pour la dernière année renseignée.
 */
final class AnalyseParite
{
    public const INDICATEURS = [
        'medailles' => ['libelle' => 'Médailles remportées par des femmes', 'unite' => ['médaille', 'médailles']],
        'formations' => ['libelle' => 'Femmes parmi les cadres formés', 'unite' => ['cadre formé', 'cadres formés']],
        'grades' => ['libelle' => 'Femmes parmi les passages de grade', 'unite' => ['passage de grade', 'passages de grade']],
    ];

    /** @param  Collection<int, int>|null  $ids  fédérations retenues par les filtres */
    public static function pour(int $annee, ?Collection $ids = null): array
    {
        $annees = range($annee - 3, $annee);
        $fiches = FicheRenseignement::with('federation')->whereIn('annee', $annees)->whereIn('statut', ['soumise', 'validee'])
            ->when($ids, fn ($q) => $q->whereIn('user_id', $ids))->get();
        $serie = collect($annees)->mapWithKeys(fn (int $a) => [$a => self::parts($fiches->where('annee', $a))]);
        $derniere = $serie->filter(fn (array $parts) => collect($parts)->contains(fn (array $p) => $p['total'] > 0))->keys()->last();

        return [
            'annees' => $annees,
            'serie' => $serie,
            'derniere' => $derniere,
            'precedente' => $derniere && $serie->has($derniere - 1) ? $serie[$derniere - 1] : null,
            'fiches' => $derniere ? $fiches->where('annee', $derniere)->count() : 0,
            'federations' => $derniere ? $fiches->where('annee', $derniere)->filter(fn (FicheRenseignement $f) => $f->federation)
                ->map(fn (FicheRenseignement $f) => ['federation' => $f->federation, 'nom' => Statistiques::nomCourt($f->federation->federation_name)] + self::parts(collect([$f])))
                ->filter(fn (array $l) => $l['medailles']['total'] + $l['formations']['total'] + $l['grades']['total'] > 0)
                ->sortBy('nom')->values() : collect(),
        ];
    }

    /** @return array<string, array{femmes: int, total: int, part: ?float}> */
    private static function parts(Collection $fiches): array
    {
        $compte = function (callable $femmes, callable $hommes) use ($fiches) {
            $f = (int) $fiches->sum($femmes);
            $total = $f + (int) $fiches->sum($hommes);

            return ['femmes' => $f, 'total' => $total, 'part' => $total > 0 ? $f / $total * 100 : null];
        };

        return [
            'medailles' => $compte(fn (FicheRenseignement $f) => $f->medaillesParGenre()['f'], fn (FicheRenseignement $f) => $f->medaillesParGenre()['g']),
            'formations' => $compte(fn (FicheRenseignement $f) => (int) $f->valeur('gouvernance.formations.femmes'), fn (FicheRenseignement $f) => (int) $f->valeur('gouvernance.formations.hommes')),
            'grades' => $compte(fn (FicheRenseignement $f) => (int) $f->valeur('gouvernance.passages_grade.femmes'), fn (FicheRenseignement $f) => (int) $f->valeur('gouvernance.passages_grade.hommes')),
        ];
    }
}
