<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\FicheRenseignement;
use Illuminate\Support\Collection;

/**
 * Comparateur de 2 à 4 fédérations d'une campagne N (comité d'arbitrage, DSHN) : classement et score par
 * rubrique, subvention (demandée, proposée, arbitrée, finale, N-1), exécution N-1 (fiche, prévu / réalisé,
 * justification), médailles N-1 et ressources (cofinancement, athlètes suivis dans le portail Talents).
 * Chaque ligne est mise en forme ici ; « mieux » indique le sens de la meilleure valeur (haut, bas ou aucun).
 */
final class ComparateurFederations
{
    public const MAXIMUM = 4;

    public static function pour(Campaign $campagne, Collection $allocations): array
    {
        $annee = (int) $campagne->annee_n1;
        $ids = $allocations->pluck('user_id');
        $budget = AnalyseBudgetaire::pour($annee, $ids);
        $lignesBudget = $budget['lignes']->keyBy(fn (array $l) => $l['federation']->id);
        $athletes = $budget['athletes']['lignes']->keyBy(fn (array $a) => $a['federation']->id);
        $grille = $campagne->grille();
        $scores = CampaignAllocation::where('campaign_id', $campagne->id)->pluck('score_total')->map(fn ($s) => (float) $s);
        $fiches = FicheRenseignement::where('annee', $annee - 1)->whereIn('statut', ['soumise', 'validee'])->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $justifieAvant = FederationActivity::where('year', $annee - 1)->where('status', 'valide')->whereIn('user_id', $ids)
            ->selectRaw('user_id, SUM(montant) as total')->groupBy('user_id')->pluck('total', 'user_id');

        $colonnes = $allocations->map(function (CampaignAllocation $a) use ($annee, $campagne, $grille, $scores, $fiches, $lignesBudget, $athletes, $justifieAvant) {
            $avant = EvolutionFederation::pour($a->federation, $annee, nombre: 2)['lignes']->firstWhere('annee', $annee - 1);
            $fiche = $fiches->get($a->user_id);
            $score = (float) $a->score_total > 0 ? (float) $a->score_total : null;
            $budget = $lignesBudget->get($a->user_id);
            $finalAvant = $avant['final'] ?? null;

            return [
                'federation' => $a->federation,
                'nom' => Statistiques::nomCourt($a->federation->federation_name),
                'categorie' => $score !== null && $a->categorie_ajustee && $a->categorie_ajustee !== 'NON_CLASSEE' ? $a->categorie_ajustee : null,
                'score' => $score,
                'rang' => $score !== null && $campagne->etape >= 5 ? $scores->filter(fn (float $s) => $s > $score)->count() + 1 : null,
                'rubriques' => $grille->sousTotauxParRubrique($a->criteres_scores ?? []),
                'demande' => $budget['demande'] ?? null,
                'propose' => $budget['propose'] ?? null,
                'arbitre' => $budget['arbitre'] ?? null,
                'final' => $budget['final'] ?? null,
                'final_avant' => $finalAvant,
                'realisation' => $avant['realisation'] ?? null,
                'execution' => $avant['execution'] ?? null,
                'delai' => $avant['delai'] ?? null,
                'part_justifiee' => $finalAvant > 0 ? (float) $justifieAvant->get($a->user_id, 0) / $finalAvant * 100 : null,
                'medailles' => $fiche ? collect(FicheRenseignement::NIVEAUX)->map(fn ($libelle, string $niveau) => (int) collect(array_keys(FicheRenseignement::METAUX))
                    ->sum(fn (string $metal) => (float) $fiche->valeur("performance.medailles.$niveau.$metal")))->all() : null,
                'points' => $fiche?->pointsMedailles(),
                'femmes' => $fiche && array_sum($fiche->medaillesParGenre()) > 0 ? $fiche->medaillesParGenre()['f'] / array_sum($fiche->medaillesParGenre()) * 100 : null,
                'cofinancement' => $fiche?->tauxAutofinancement(),
                'athletes' => $athletes->get($a->user_id)['athletes'] ?? 0,
            ];
        })->values();

        return ['annee' => $annee, 'colonnes' => $colonnes, 'sections' => self::sections($colonnes, $grille->rubriques(), $annee, $scores->count())];
    }

    /** Lignes du tableau, par section : [titre, lignes => [libelle, valeurs (texte), nombres (pour comparer), mieux, barres]]. */
    private static function sections(Collection $c, array $rubriques, int $annee, int $effectif): array
    {
        $fcfa = fn (?float $v) => $v !== null ? TableauDeBord::fcfaCourt($v) : '-';
        $pct = fn (?float $v) => AnalyseBudgetaire::pct($v);
        $nb = fn (?float $v) => $v !== null ? EvolutionFederation::nb($v) : '-';
        $ligne = fn (string $libelle, string $cle, callable $format, ?string $mieux = 'haut') => [
            'libelle' => $libelle, 'valeurs' => $c->map(fn (array $f) => $format($f[$cle]))->all(),
            'nombres' => $c->map(fn (array $f) => is_numeric($f[$cle]) ? (float) $f[$cle] : null)->all(), 'mieux' => $mieux,
        ];

        return [
            ['titre' => 'Classement '.$annee, 'lignes' => [
                $ligne('Score', 'score', fn ($v) => $v !== null ? $nb($v).' points' : 'non noté'),
                $ligne('Rang', 'rang', fn ($v) => $v ? ($v === 1 ? '1er' : $v.'e').' sur '.$effectif : '-', 'bas'),
                $ligne('Catégorie ajustée', 'categorie', fn ($v) => $v ?? '-', null),
            ]],
            ['titre' => 'Score par rubrique', 'lignes' => array_map(fn (array $r) => [
                'libelle' => $r['rubrique'],
                'valeurs' => $c->map(fn (array $f) => $nb($f['rubriques'][$r['rubrique']] ?? 0).' / '.$nb($r['rubrique_max']))->all(),
                'nombres' => $c->map(fn (array $f) => $f['score'] !== null ? (float) ($f['rubriques'][$r['rubrique']] ?? 0) : null)->all(),
                'barres' => $c->map(fn (array $f) => $r['rubrique_max'] > 0 ? min(100, ($f['rubriques'][$r['rubrique']] ?? 0) / $r['rubrique_max'] * 100) : 0)->all(),
                'mieux' => 'haut',
            ], $rubriques)],
            ['titre' => 'Subvention', 'lignes' => [
                $ligne('Demandé '.$annee, 'demande', $fcfa, null),
                $ligne('Proposé', 'propose', $fcfa, null),
                $ligne('Arbitré', 'arbitre', $fcfa, null),
                $ligne('Final '.$annee, 'final', $fcfa, null),
                $ligne('Final '.($annee - 1), 'final_avant', $fcfa, null),
            ]],
            ['titre' => 'Exécution '.($annee - 1), 'lignes' => [
                $ligne('Taux de réalisation (fiche)', 'realisation', $pct),
                $ligne('Exécution prévu / réalisé', 'execution', $pct),
                $ligne('Part de la subvention justifiée', 'part_justifiee', $pct),
                $ligne('Justifications dans le délai', 'delai', $pct),
            ]],
            ['titre' => 'Médailles '.($annee - 1), 'lignes' => [
                ...array_map(fn (string $niveau, string $libelle) => [
                    'libelle' => $libelle,
                    'valeurs' => $c->map(fn (array $f) => $f['medailles'] !== null ? (string) $f['medailles'][$niveau] : '-')->all(),
                    'nombres' => $c->map(fn (array $f) => $f['medailles'] !== null ? (float) $f['medailles'][$niveau] : null)->all(),
                    'mieux' => 'haut',
                ], array_keys(FicheRenseignement::NIVEAUX), FicheRenseignement::NIVEAUX),
                $ligne('Points-médailles', 'points', $nb),
                $ligne('Part des femmes', 'femmes', $pct, null),
            ]],
            ['titre' => 'Ressources', 'lignes' => [
                $ligne('Cofinancement (fiche '.($annee - 1).')', 'cofinancement', $pct),
                $ligne('Athlètes suivis (portail Talents)', 'athletes', fn ($v) => (string) $v),
            ]],
        ];
    }

    /** Colonne à mettre en avant pour une ligne : la meilleure valeur, s'il y en a une seule et au moins deux valeurs. */
    public static function meilleure(array $ligne): ?int
    {
        $nombres = array_filter($ligne['nombres'] ?? [], fn ($v) => $v !== null);
        if (! ($ligne['mieux'] ?? null) || count($nombres) < 2) {
            return null;
        }
        $cible = $ligne['mieux'] === 'bas' ? min($nombres) : max($nombres);
        $gagnants = array_keys($nombres, $cible);

        return count($gagnants) === 1 ? $gagnants[0] : null;
    }
}
