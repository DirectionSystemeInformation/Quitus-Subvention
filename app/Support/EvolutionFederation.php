<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\FicheRenseignement;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Évolution d'une fédération d'une campagne à l'autre (comité d'arbitrage, DSHN, fédération) :
 * score, catégorie et rang ; subvention proposée, arbitrée et finale ; puis, pour l'exercice
 * financé par la campagne N, taux de réalisation (fiche de renseignement N), exécution financière
 * (prévu / réalisé N), quitus et part des justifications transmises dans le délai.
 */
final class EvolutionFederation
{
    public const NOMBRE = 4;

    /**
     * @return array{lignes: Collection<int, array>, synthese: ?string, avec_score: bool}
     */
    public static function pour(User $federation, int $jusqua, bool $avecScore = true, int $nombre = self::NOMBRE): array
    {
        $campagnes = Campaign::where('annee_n1', '<=', $jusqua)->orderByDesc('annee_n1')->take($nombre)->get()->sortBy('annee_n1')->values();
        $allocations = CampaignAllocation::where('user_id', $federation->id)->whereIn('campaign_id', $campagnes->pluck('id'))->get()->keyBy('campaign_id');

        $lignes = $campagnes->map(fn (Campaign $campagne) => self::ligne($federation, $campagne, $allocations->get($campagne->id)));

        return ['lignes' => $lignes, 'synthese' => self::synthese($lignes, $avecScore), 'avec_score' => $avecScore];
    }

    /**
     * Score et subvention finale de chaque fédération à la campagne précédente (colonnes de l'arbitrage).
     *
     * @return array{annee: ?int, parFederation: Collection<int, CampaignAllocation>}
     */
    public static function precedente(Campaign $campagne): array
    {
        $precedente = Campaign::where('annee_n1', '<', $campagne->annee_n1)->orderByDesc('annee_n1')->first();

        return [
            'annee' => $precedente?->annee_n1,
            'parFederation' => $precedente ? $precedente->allocations()->get()->keyBy('user_id') : collect(),
        ];
    }

    private static function ligne(User $federation, Campaign $campagne, ?CampaignAllocation $allocation): array
    {
        $annee = (int) $campagne->annee_n1;
        $ligne = [
            'annee' => $annee, 'en_cours' => $campagne->statut !== 'termine', 'retenue' => (bool) $allocation,
            'score' => null, 'categorie' => null, 'rang' => null, 'effectif' => 0,
            'propose' => null, 'arbitre' => null, 'final' => null,
            'realisation' => null, 'execution' => null, 'quitus' => null, 'delai' => null,
        ];
        if (! $allocation) {
            return $ligne;
        }

        $scores = CampaignAllocation::where('campaign_id', $campagne->id)->pluck('score_total')->map(fn ($s) => (float) $s);
        $score = $allocation->score_total !== null && (float) $allocation->score_total > 0 ? (float) $allocation->score_total : null;
        $ligne['score'] = $score;
        $ligne['categorie'] = $score !== null && $allocation->categorie_ajustee && $allocation->categorie_ajustee !== 'NON_CLASSEE' ? $allocation->categorie_ajustee : null;
        // Rang : seulement une fois la pondération validée (étape 5 et suivantes).
        $ligne['rang'] = $score !== null && $campagne->etape >= 5 ? $scores->filter(fn ($s) => $s > $score)->count() + 1 : null;
        $ligne['effectif'] = $scores->count();
        foreach (['propose' => 'montant_propose', 'arbitre' => 'montant_arbitre', 'final' => 'montant_final'] as $cle => $colonne) {
            $ligne[$cle] = $allocation->{$colonne} !== null ? (float) $allocation->{$colonne} : null;
        }
        $ligne['quitus'] = $allocation->quitus_delivered_at;

        // Exercice financé par la campagne : fiche N, prévu / réalisé N, justifications N.
        $fiche = FicheRenseignement::where('user_id', $federation->id)->where('annee', $annee)->where('statut', '!=', 'brouillon')->first();
        $ligne['realisation'] = $fiche?->tauxRealisation();
        $ligne['execution'] = BilanPrevuRealise::pour($federation, $annee)?->tauxExecution();
        if ($allocation->quitus_delivered_at) {
            $jours = Delais::joursPour($allocation);
            $activites = FederationActivity::where('user_id', $federation->id)->where('year', $annee)->where('status', '!=', 'brouillon')->get()
                ->filter(fn (FederationActivity $a) => ($a->first_submitted_at ?? $a->submitted_at) && $a->date_fin);
            if ($activites->isNotEmpty()) {
                $dansLeDelai = $activites->filter(fn (FederationActivity $a) => ! ($a->first_submitted_at ?? $a->submitted_at)->copy()->startOfDay()
                    ->gt(Delais::limite($a->date_fin, $jours)))->count();
                $ligne['delai'] = round($dansLeDelai / $activites->count() * 100);
            }
        }

        return $ligne;
    }

    /** « En progression. Score passé de 48 à 64 points (C1 → B1), subvention finale de 13,0 M à 18,5 M FCFA (+42 %)… » */
    private static function synthese(Collection $lignes, bool $avecScore): ?string
    {
        $retenues = $lignes->where('retenue', true);
        if ($retenues->isEmpty()) {
            return $lignes->isEmpty() ? null : 'Fédération non retenue lors de ces campagnes.';
        }
        if ($retenues->count() === 1) {
            return 'Première campagne de la fédération sur la plateforme.';
        }

        $parties = [];
        $tendances = [];
        $scores = $retenues->filter(fn ($l) => $l['score'] !== null)->values();
        if ($avecScore && $scores->count() >= 2) {
            [$premier, $dernier] = [$scores->first(), $scores->last()];
            $categories = $premier['categorie'] && $dernier['categorie'] && $premier['categorie'] !== $dernier['categorie'] ? ' (catégorie '.$premier['categorie'].' → '.$dernier['categorie'].')' : '';
            $parties[] = 'score passé de '.self::nb($premier['score']).' à '.self::nb($dernier['score']).' points en '.self::duree($premier, $dernier).$categories;
            $tendances[] = $dernier['score'] <=> $premier['score'];
        }
        $finals = $retenues->filter(fn ($l) => $l['final'] !== null)->values();
        if ($finals->count() >= 2) {
            [$premier, $dernier] = [$finals->first(), $finals->last()];
            $variation = $premier['final'] > 0 ? ' ('.($dernier['final'] >= $premier['final'] ? '+' : '−').self::nb(abs($dernier['final'] - $premier['final']) / $premier['final'] * 100, 0).' %)' : '';
            $parties[] = 'subvention finale de '.self::montant($premier['final']).' à '.TableauDeBord::fcfaCourt($dernier['final']).$variation;
            $tendances[] = $dernier['final'] <=> $premier['final'];
        }
        $executions = $retenues->filter(fn ($l) => $l['execution'] !== null)->values();
        if ($executions->count() >= 2) {
            $parties[] = 'exécution financière de '.self::nb($executions->first()['execution'], 0).' % à '.self::nb($executions->last()['execution'], 0).' %';
            $tendances[] = $executions->last()['execution'] <=> $executions->first()['execution'];
        }
        $delai = $retenues->filter(fn ($l) => $l['delai'] !== null)->last();
        if (! $parties) {
            return $delai ? 'Justifications transmises dans le délai : '.self::nb($delai['delai'], 0).' % en '.$delai['annee'].'.' : null;
        }

        $titre = match (true) {
            collect($tendances)->every(fn ($t) => $t > 0) => 'En progression.',
            collect($tendances)->every(fn ($t) => $t < 0) => 'En recul.',
            collect($tendances)->every(fn ($t) => $t === 0) => 'Stable.',
            default => 'Évolution contrastée.',
        };

        return $titre.' '.ucfirst(implode(', ', $parties)).'.'
            .($delai ? ' Justifications transmises dans le délai : '.self::nb($delai['delai'], 0).' % en '.$delai['annee'].'.' : '');
    }

    private static function duree(array $premier, array $dernier): string
    {
        $ans = $dernier['annee'] - $premier['annee'];

        return $ans === 1 ? 'un an' : ($ans === 2 ? 'deux ans' : ($ans === 3 ? 'trois ans' : $ans.' ans'));
    }

    /** « 13,0 M » (sans l'unité, répétée à la fin de la phrase) */
    private static function montant(float $montant): string
    {
        return str_replace(' FCFA', '', TableauDeBord::fcfaCourt($montant));
    }

    /** « 64 », « 71,4 », « 50 » : zéros inutiles retirés de la seule partie décimale. */
    public static function nb(float $n, int $decimales = 1): string
    {
        $texte = number_format($n, $decimales, ',', ' ');

        return $decimales > 0 ? rtrim(rtrim($texte, '0'), ',') : $texte;
    }

    /**
     * Courbe en SVG (sans script : s'affiche aussi dans un panneau chargé à la demande).
     *
     * @param  array<int, float|null>  $valeurs  indexées par année
     */
    public static function courbe(array $valeurs, string $couleur): ?string
    {
        $points = collect($valeurs)->filter(fn ($v) => $v !== null);
        if ($points->count() < 2) {
            return null;
        }
        [$lo, $hi] = [$points->min(), $points->max()];
        $n = $points->count();
        $coords = $points->values()->map(fn ($v, $i) => [10 + $i * (280 / max(1, $n - 1)), 64 - ($hi > $lo ? ($v - $lo) / ($hi - $lo) : .5) * 48]);
        $ligne = $coords->map(fn ($c) => round($c[0], 1).','.round($c[1], 1))->implode(' ');
        $aire = '10,72 '.$ligne.' '.round($coords->last()[0], 1).',72';
        $cercles = $coords->map(fn ($c) => '<circle cx="'.round($c[0], 1).'" cy="'.round($c[1], 1).'" r="3.5" fill="'.$couleur.'"/>')->implode('');

        return '<svg viewBox="0 0 300 76" aria-hidden="true" class="evolution-svg"><polygon points="'.$aire.'" fill="'.$couleur.'" opacity=".12"/>'
            .'<polyline points="'.$ligne.'" fill="none" stroke="'.$couleur.'" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>'.$cercles.'</svg>';
    }
}
