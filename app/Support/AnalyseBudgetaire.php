<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\FicheRenseignement;
use App\Models\Report;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Analyse budgétaire d'une campagne N (onglet « Budget et efficience » des statistiques, bilan de campagne).
 *
 * - Du demandé au justifié : montant demandé dans les programmes budgétisés N transmis, déduction faite de
 *   la contribution des partenaires ; montants proposé, arbitré et final ; activités N validées par la DGF.
 * - Efficience : subvention finale N rapportée aux médailles obtenues en N (fiches de renseignement N,
 *   transmises pour la campagne N+1), pondérées par niveau comme dans l'aide à la pondération.
 * - Cofinancement : part des partenaires et des fonds propres dans les ressources déclarées (fiches N).
 * - Par catégorie, concentration de l'enveloppe (part des 5 premières, écarts, médiane) et athlètes suivis
 *   dans le portail Talents (subvention par athlète).
 */
final class AnalyseBudgetaire
{
    /** Fiches prises en compte : transmises à la DSHN ou validées. */
    private const FICHES = ['soumise', 'validee'];

    public const VERT = '#007a3d';

    public const ORANGE = '#d97706';

    /**
     * @param  Collection<int, int>|null  $ids  fédérations retenues par les filtres (null : toutes)
     */
    public static function pour(int $annee, ?Collection $ids = null): array
    {
        $campagne = Campaign::where('annee_n1', $annee)->first();
        $allocations = $campagne ? $campagne->allocations()->with('federation')->get()->filter(fn (CampaignAllocation $a) => $a->federation) : collect();
        $federations = $allocations->pluck('user_id')->all();

        $programmes = Report::where('type', 'programme_budgetise')->where('year', $annee)->where('status', '!=', 'brouillon')
            ->whereIn('user_id', $federations)->with('budgetLines')->get()->keyBy('user_id');
        $justifie = FederationActivity::where('year', $annee)->where('status', 'valide')->whereIn('user_id', $federations)
            ->selectRaw('user_id, SUM(montant) as total')->groupBy('user_id')->pluck('total', 'user_id');
        $fiches = FicheRenseignement::where('annee', $annee)->whereIn('statut', self::FICHES)->whereIn('user_id', $federations)->get()->keyBy('user_id');

        $toutes = $allocations
            ->map(fn (CampaignAllocation $a) => self::ligne($a, $programmes->get($a->user_id), (float) $justifie->get($a->user_id, 0), $fiches->get($a->user_id)))
            ->sortByDesc(fn (array $l) => $l['final'] ?? $l['arbitre'] ?? $l['propose'] ?? $l['demande'] ?? 0)->values();
        $lignes = $ids ? $toutes->filter(fn (array $l) => $ids->contains($l['federation']->id))->values() : $toutes;
        $totaux = self::totaux($lignes);
        $financees = $lignes->filter(fn (array $l) => $l['final'] > 0);
        $fichesRetenues = $financees->pluck('fiche')->filter();
        $fichesAvant = FicheRenseignement::where('annee', $annee - 1)->whereIn('statut', self::FICHES)
            ->whereIn('user_id', $financees->map(fn (array $l) => $l['federation']->id))->get();
        $genre = $fichesRetenues->reduce(fn (array $t, FicheRenseignement $f) => ['f' => $t['f'] + $f->medaillesParGenre()['f'], 'g' => $t['g'] + $f->medaillesParGenre()['g']], ['f' => 0, 'g' => 0]);

        return [
            'annee' => $annee,
            'campagne' => $campagne,
            'lignes' => $lignes,
            'totaux' => $totaux,
            'etapes' => self::etapes($totaux),
            'indicateurs' => [
                // Couverture : seulement les fédérations dont la demande est connue (programme budgétisé transmis).
                'couverture' => $totaux['demande'] > 0 && $totaux['final_avec_demande'] !== null ? $totaux['final_avec_demande'] / $totaux['demande'] * 100 : null,
                'ecart_arbitrage' => $totaux['propose'] > 0 && $totaux['arbitre'] !== null ? ($totaux['arbitre'] - $totaux['propose']) / $totaux['propose'] * 100 : null,
                'part_justifiee' => $totaux['final'] > 0 ? $totaux['justifie'] / $totaux['final'] * 100 : null,
            ],
            'efficience' => self::efficience($financees->values(), self::coutMoyen($toutes)),
            'medailles' => [
                'total' => $fichesRetenues->sum(fn (FicheRenseignement $f) => $f->totalMedailles()),
                'hors_zone' => $fichesRetenues->sum(fn (FicheRenseignement $f) => $f->medaillesHorsZone()),
                'part_femmes' => $genre['f'] + $genre['g'] > 0 ? $genre['f'] / ($genre['f'] + $genre['g']) * 100 : null,
            ],
            'cofinancement' => ['part' => self::cofinancement($fichesRetenues), 'avant' => self::cofinancement($fichesAvant)],
            'fiches' => ['recues' => $fichesRetenues->count(), 'attendues' => $financees->count()],
            'categories' => self::categories($lignes),
            'concentration' => self::concentration($financees->values()) + self::concentrationAvant($annee, $ids),
            'athletes' => self::athletes($lignes),
        ];
    }

    /** Demandé, final et justifié par catégorie (lettre de la catégorie ajustée). */
    private static function categories(Collection $lignes): array
    {
        return $lignes->groupBy(fn (array $l) => $l['lettre'] ?? 'Non classée')->sortKeys()
            ->map(function (Collection $groupe, string $cle) {
                $t = self::totaux($groupe);

                return $t + [
                    'libelle' => $cle === 'Non classée' ? $cle : 'Catégorie '.$cle,
                    'couverture' => $t['demande'] > 0 && $t['final_avec_demande'] !== null ? $t['final_avec_demande'] / $t['demande'] * 100 : null,
                    'part_justifiee' => $t['final'] > 0 ? $t['justifie'] / $t['final'] * 100 : null,
                ];
            })->values()->all();
    }

    /** Concentration de l'enveloppe : part des 5 premières, plus grosse et plus petite subvention, médiane. */
    private static function concentration(Collection $financees): array
    {
        $tries = $financees->sortByDesc('final')->values();
        $total = (float) $tries->sum('final');
        if ($tries->isEmpty() || $total <= 0) {
            return ['nombre' => 0];
        }
        $finals = $tries->pluck('final')->sort()->values();
        $milieu = intdiv($finals->count(), 2);
        $plus = $tries->first();
        $moins = $tries->last();

        return [
            'nombre' => $tries->count(),
            'total' => $total,
            'premieres' => $tries->take(5)->map(fn (array $l) => ['nom' => $l['nom'], 'final' => $l['final'], 'part' => $l['final'] / $total * 100])->all(),
            'part_premieres' => (float) $tries->take(5)->sum('final') / $total * 100,
            'plus_grosse' => ['nom' => $plus['nom'], 'final' => $plus['final']],
            'plus_petite' => ['nom' => $moins['nom'], 'final' => $moins['final']],
            'rapport' => $moins['final'] > 0 ? $plus['final'] / $moins['final'] : null,
            'mediane' => $finals->count() % 2 ? $finals[$milieu] : ($finals[$milieu - 1] + $finals[$milieu]) / 2,
        ];
    }

    /** Part des 5 premières fédérations à la campagne précédente (mêmes filtres). */
    private static function concentrationAvant(int $annee, ?Collection $ids): array
    {
        $precedente = Campaign::where('annee_n1', '<', $annee)->orderByDesc('annee_n1')->first();
        $montants = $precedente ? $precedente->allocations()->where('montant_final', '>', 0)->when($ids, fn ($q) => $q->whereIn('user_id', $ids))
            ->pluck('montant_final')->map(fn ($m) => (float) $m)->sortDesc()->values() : collect();

        return ['annee_avant' => $precedente?->annee_n1, 'part_premieres_avant' => $montants->sum() > 0 ? $montants->take(5)->sum() / $montants->sum() * 100 : null];
    }

    /**
     * Athlètes suivis dans le portail Talents (profil validé), relié à Quitus par le compte de la fédération,
     * et subvention finale par athlète.
     */
    private static function athletes(Collection $lignes): array
    {
        $parFederation = DB::table('talents')->join('talent_federations', 'talent_federations.id', '=', 'talents.federation_id')
            ->whereNull('talents.deleted_at')->where('talents.statut_profil', 'Validé')
            ->whereIn('talent_federations.user_id', $lignes->map(fn (array $l) => $l['federation']->id))
            ->groupBy('talent_federations.user_id')
            ->selectRaw('talent_federations.user_id as federation, COUNT(*) as total, SUM(CASE WHEN talents.haut_potentiel = 1 THEN 1 ELSE 0 END) as haut_potentiel')
            ->get()->keyBy('federation');
        $parLigne = $lignes->map(function (array $l) use ($parFederation) {
            $compte = $parFederation->get($l['federation']->id);
            $athletes = (int) ($compte->total ?? 0);

            return ['federation' => $l['federation'], 'nom' => $l['nom'], 'final' => $l['final'], 'athletes' => $athletes,
                'haut_potentiel' => (int) ($compte->haut_potentiel ?? 0), 'par_athlete' => $l['final'] > 0 && $athletes > 0 ? $l['final'] / $athletes : null];
        })->sortByDesc('athletes')->values();
        $avecAthletes = $parLigne->filter(fn (array $a) => $a['athletes'] > 0 && $a['final'] > 0);

        return [
            'lignes' => $parLigne,
            'total' => (int) $parLigne->sum('athletes'),
            'haut_potentiel' => (int) $parLigne->sum('haut_potentiel'),
            'federations' => $parLigne->filter(fn (array $a) => $a['athletes'] > 0)->count(),
            'par_athlete' => $avecAthletes->sum('athletes') > 0 ? (float) $avecAthletes->sum('final') / $avecAthletes->sum('athletes') : null,
        ];
    }

    private static function ligne(CampaignAllocation $a, ?Report $programme, float $justifie, ?FicheRenseignement $fiche): array
    {
        $montant = fn (string $colonne) => $a->{$colonne} !== null ? (float) $a->{$colonne} : null;
        // Demandé : chaque activité, déduction faite de la contribution des partenaires (saisie en chiffres).
        $demande = $programme ? (float) $programme->budgetLines
            ->sum(fn ($ligne) => max(0, (float) $ligne->montant - (is_numeric($ligne->contribution_partenaires) ? (float) $ligne->contribution_partenaires : 0))) : null;
        $final = $montant('montant_final');
        $points = $fiche?->pointsMedailles();
        $classee = (float) $a->score_total > 0 && $a->categorie_ajustee && $a->categorie_ajustee !== 'NON_CLASSEE';

        return [
            'federation' => $a->federation,
            'nom' => Statistiques::nomCourt($a->federation->federation_name),
            'lettre' => $classee ? ($a->categorie && $a->categorie !== 'NON_CLASSEE' ? $a->categorie : mb_substr($a->categorie_ajustee, 0, 1)) : null,
            'categorie' => $classee ? $a->categorie_ajustee : null,
            'demande' => $demande,
            'propose' => $montant('montant_propose'),
            'arbitre' => $montant('montant_arbitre'),
            'final' => $final,
            'justifie' => $justifie,
            'couverture' => $demande > 0 && $final !== null ? $final / $demande * 100 : null,
            'part_justifiee' => $final > 0 ? $justifie / $final * 100 : null,
            'quitus' => $a->quitus_delivered_at,
            'fiche' => $fiche,
            'medailles' => $fiche?->totalMedailles(),
            'points' => $points,
            'cout_point' => $final > 0 && $points > 0 ? $final / $points : null,
        ];
    }

    private static function totaux(Collection $lignes): array
    {
        $somme = fn (string $cle) => $lignes->contains(fn (array $l) => $l[$cle] !== null) ? (float) $lignes->sum(fn (array $l) => $l[$cle] ?? 0) : null;
        $avecDemande = $lignes->filter(fn (array $l) => $l['demande'] !== null);

        return [
            'federations' => $lignes->count(),
            'avec_demande' => $avecDemande->count(),
            'final_avec_demande' => $avecDemande->contains(fn (array $l) => $l['final'] !== null) ? (float) $avecDemande->sum(fn (array $l) => $l['final'] ?? 0) : null,
            'financees' => $lignes->filter(fn (array $l) => $l['final'] > 0)->count(),
            'quitus' => $lignes->filter(fn (array $l) => $l['final'] > 0 && $l['quitus'])->count(),
            'demande' => $somme('demande'),
            'propose' => $somme('propose'),
            'arbitre' => $somme('arbitre'),
            'final' => $somme('final'),
            'justifie' => $somme('final') !== null ? (float) $lignes->sum('justifie') : null,
        ];
    }

    /**
     * Étapes du demandé au justifié. La part est rapportée au montant demandé quand la demande de toutes
     * les fédérations est connue ; sinon les barres sont seulement proportionnelles entre elles.
     */
    private static function etapes(array $t): array
    {
        $complete = $t['federations'] > 0 && $t['avec_demande'] === $t['federations'];
        $etapes = [
            ['cle' => 'demande', 'libelle' => 'Demandé', 'source' => 'programmes budgétisés', 'attente' => 'aucun programme transmis'],
            ['cle' => 'propose', 'libelle' => 'Proposé', 'source' => 'selon la catégorie', 'attente' => 'à la répartition'],
            ['cle' => 'arbitre', 'libelle' => 'Arbitré', 'source' => 'comité d’arbitrage', 'attente' => 'à l’arbitrage'],
            ['cle' => 'final', 'libelle' => 'Final', 'source' => 'validé par le Ministre', 'attente' => 'à la validation du Ministre'],
            ['cle' => 'justifie', 'libelle' => 'Justifié', 'source' => 'activités validées par la DGF', 'attente' => 'après la validation du Ministre'],
        ];
        $reference = $complete && $t['demande'] > 0 ? $t['demande'] : max(1.0, ...array_map(fn ($e) => (float) ($t[$e['cle']] ?? 0), $etapes));

        return array_map(fn (array $e) => $e + [
            'montant' => $t[$e['cle']],
            'largeur' => $t[$e['cle']] !== null ? min(100, $t[$e['cle']] / $reference * 100) : null,
            'part' => $complete && $t['demande'] > 0 && $t[$e['cle']] !== null ? $t[$e['cle']] / $t['demande'] * 100 : null,
        ], $etapes);
    }

    /** Coût moyen national d'un point-médaille : subventions finales / points, fédérations ayant transmis leur fiche. */
    private static function coutMoyen(Collection $lignes): ?float
    {
        $avecFiche = $lignes->filter(fn (array $l) => $l['fiche'] && $l['final'] > 0);
        $points = (float) $avecFiche->sum('points');

        return $points > 0 ? (float) $avecFiche->sum('final') / $points : null;
    }

    private static function efficience(Collection $financees, ?float $moyenne): array
    {
        $avecFiche = $financees->filter(fn (array $l) => $l['fiche'])->values();
        $classees = $avecFiche->filter(fn (array $l) => $l['cout_point'] !== null)->sortBy('cout_point')->values();
        $nombre = min(3, intdiv($classees->count(), 2));

        return [
            'moyenne' => $moyenne,
            'points' => $avecFiche,
            'plus_bas' => $classees->take($nombre)->values(),
            'plus_eleves' => $classees->reverse()->take($nombre)->values(),
            'sans_medaille' => $avecFiche->filter(fn (array $l) => ! ($l['points'] > 0))->values(),
            'nuage' => self::nuage($avecFiche, $moyenne, $classees->take($nombre)->merge($classees->reverse()->take($nombre))),
        ];
    }

    /** Part des partenaires et des fonds propres dans les ressources déclarées par les fiches. */
    private static function cofinancement(Collection $fiches): ?float
    {
        $total = (float) $fiches->sum(fn (FicheRenseignement $f) => $f->montantTotal());
        $apports = (float) $fiches->sum(fn (FicheRenseignement $f) => (float) $f->valeur('financements.fonds_propres') + (float) $f->valeur('financements.apport_partenaires'));

        return $total > 0 ? $apports / $total * 100 : null;
    }

    /** « 36,0 M », « 850 k » : montant court sans l'unité (colonnes en FCFA). */
    public static function court(?float $montant): string
    {
        return $montant === null ? '-' : str_replace(' FCFA', '', TableauDeBord::fcfaCourt($montant));
    }

    /** « 33 % » (arrondi à l'unité, vers le bas pour ne jamais franchir un seuil à l'affichage). */
    public static function pct(?float $taux): string
    {
        return $taux === null ? '-' : number_format(floor($taux + 1e-9), 0, ',', ' ').' %';
    }

    /**
     * Nuage subvention finale / points-médailles (SVG sans script). La droite marque le coût moyen national
     * d'un point-médaille : au-dessus, plus de médailles que la moyenne pour la même subvention. Les noms
     * s'affichent sans se chevaucher, coûts extrêmes d'abord ; chaque point garde une infobulle.
     */
    public static function nuage(Collection $points, ?float $moyenne, ?Collection $remarquables = null): ?string
    {
        if ($points->isEmpty()) {
            return null;
        }
        [$w, $h, $gauche, $droite, $haut, $bas] = [560, 320, 46, 16, 14, 40];
        [$pasX, $maxX] = self::echelle($points->max('final') / 1e6);
        [$pasY, $maxY] = self::echelle(max(1.0, (float) $points->max('points')));
        $X = fn (float $millions) => round($gauche + $millions / $maxX * ($w - $gauche - $droite), 1);
        $Y = fn (float $valeur) => round($h - $bas - $valeur / $maxY * ($h - $bas - $haut), 1);
        $occupe = [];
        $svg = ['<svg class="budget-nuage-svg" viewBox="0 0 '.$w.' '.$h.'" role="img" aria-label="Subvention finale et points-médailles de chaque fédération">'];

        if ($moyenne > 0) {
            $pente = 1e6 / $moyenne; // points-médailles par million de FCFA
            $finX = min($maxX, $maxY / $pente);
            $finY = $finX * $pente;
            $zone = $finY >= $maxY - 1e-9
                ? [[0, 0], [$finX, $maxY], [0, $maxY]]
                : [[0, 0], [$maxX, $finY], [$maxX, $maxY], [0, $maxY]];
            $svg[] = '<polygon points="'.collect($zone)->map(fn ($p) => $X($p[0]).','.$Y($p[1]))->implode(' ').'" fill="#eef8f2"/>';
        }
        for ($v = 0.0; $v <= $maxX + 1e-9; $v += $pasX) {
            $svg[] = '<line x1="'.$X($v).'" y1="'.$haut.'" x2="'.$X($v).'" y2="'.($h - $bas).'" stroke="#e6ece8"/>'
                .'<text x="'.$X($v).'" y="'.($h - $bas + 16).'" font-size="11" fill="#6b7871" text-anchor="middle">'.EvolutionFederation::nb($v).' M</text>';
        }
        for ($v = 0.0; $v <= $maxY + 1e-9; $v += $pasY) {
            $svg[] = '<line x1="'.$gauche.'" y1="'.$Y($v).'" x2="'.($w - $droite).'" y2="'.$Y($v).'" stroke="#e6ece8"/>'
                .'<text x="'.($gauche - 8).'" y="'.($Y($v) + 4).'" font-size="11" fill="#6b7871" text-anchor="end">'.EvolutionFederation::nb($v).'</text>';
        }
        if ($moyenne > 0) {
            $svg[] = '<line x1="'.$X(0).'" y1="'.$Y(0).'" x2="'.$X($finX).'" y2="'.$Y($finY).'" stroke="#5f6b65" stroke-width="1.5" stroke-dasharray="5 4"/>';
            $svg[] = '<text x="'.($gauche + 8).'" y="'.($haut + 16).'" font-size="11.5" fill="#00602f" font-weight="700">Moins cher que la moyenne</text>';
            $svg[] = '<text x="'.($w - $droite - 6).'" y="'.($h - $bas - 10).'" font-size="11.5" fill="#a15c00" font-weight="700" text-anchor="end">Plus cher que la moyenne</text>';
            $occupe[] = [$gauche + 6, $haut + 4, $gauche + 172, $haut + 20];
            $occupe[] = [$w - $droite - 166, $h - $bas - 22, $w - $droite - 4, $h - $bas - 6];
        }

        $positions = $points->map(fn (array $p) => ['ligne' => $p, 'x' => $X($p['final'] / 1e6), 'y' => $Y((float) $p['points'])]);
        foreach ($positions as $p) {
            $occupe[] = [$p['x'] - 7, $p['y'] - 7, $p['x'] + 7, $p['y'] + 7];
        }
        foreach ($positions as $p) {
            $l = $p['ligne'];
            $couleur = $l['cout_point'] !== null && $moyenne !== null && $l['cout_point'] <= $moyenne ? self::VERT : self::ORANGE;
            $infobulle = $l['federation']->federation_name.' : '.TableauDeBord::fcfaCourt($l['final']).', '.EvolutionFederation::nb((float) $l['points'])
                .((float) $l['points'] >= 2 ? ' points-médailles' : ' point-médaille').($l['cout_point'] ? ', '.TableauDeBord::fcfaCourt($l['cout_point']).' par point' : '');
            $svg[] = '<circle cx="'.$p['x'].'" cy="'.$p['y'].'" r="6.5" fill="'.$couleur.'" stroke="#fff" stroke-width="1.5"><title>'.e($infobulle).'</title></circle>';
        }

        // Noms : les coûts extrêmes d'abord, puis les autres, partout où ils tiennent sans chevaucher ;
        // les fédérations sans nom affiché restent identifiables au survol.
        $estRemarquable = fn ($p) => ($remarquables ?? collect())->contains(fn ($r) => $r['federation']->id === $p['ligne']['federation']->id);
        foreach ($positions->sortBy(fn ($p) => $estRemarquable($p) ? 0 : 1) as $p) {
            $nom = $p['ligne']['nom'];
            $largeur = mb_strlen($nom) * 6.6 + 2;
            $emplacements = [[10, 0, 'start'], [-10, 0, 'end'], [8, -13, 'start'], [-8, -13, 'end'], [8, 13, 'start'], [-8, 13, 'end']];
            foreach ($emplacements as [$dx, $dy, $ancre]) {
                $tx = $p['x'] + $dx;
                $ty = $p['y'] + $dy;
                $boite = $ancre === 'start' ? [$tx, $ty - 9, $tx + $largeur, $ty + 5] : [$tx - $largeur, $ty - 9, $tx, $ty + 5];
                $dedans = $boite[0] >= $gauche && $boite[2] <= $w - 2 && $boite[1] >= 0 && $boite[3] <= $h - $bas + 4;
                $libre = ! collect($occupe)->contains(fn ($o) => $boite[0] < $o[2] && $boite[2] > $o[0] && $boite[1] < $o[3] && $boite[3] > $o[1]);
                if ($dedans && $libre) {
                    $svg[] = '<text x="'.$tx.'" y="'.($ty + 4).'" font-size="11.5" fill="#10231a" font-weight="600" text-anchor="'.$ancre.'">'.e($nom).'</text>';
                    $occupe[] = $boite;
                    break;
                }
            }
        }

        $svg[] = '<text x="'.(($gauche + $w - $droite) / 2).'" y="'.($h - 4).'" font-size="11" fill="#5f6b65" text-anchor="middle">Subvention finale (millions de FCFA)</text>';
        $milieu = ($h - $bas + $haut) / 2;
        $svg[] = '<text x="12" y="'.$milieu.'" font-size="11" fill="#5f6b65" text-anchor="middle" transform="rotate(-90 12 '.$milieu.')">Points-médailles</text></svg>';

        return implode('', $svg);
    }

    /** Pas et maximum « ronds » d'un axe : environ cinq graduations. */
    private static function echelle(float $max): array
    {
        $brut = max($max, 1e-6) / 5;
        $puissance = 10 ** floor(log10($brut));
        $pas = collect([1, 2, 2.5, 5, 10])->map(fn ($m) => $m * $puissance)->first(fn ($p) => $p >= $brut);

        return [$pas, max($pas, ceil($max / $pas - 1e-9) * $pas)];
    }
}
