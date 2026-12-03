<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\FederationActivity;
use App\Models\Report;
use App\Models\SessionDepot;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Bilan national d'une campagne (PDF de deux pages, même en-tête que le dossier complet) :
 * chiffres clés et faits marquants, répartition par catégorie, déroulement de la campagne,
 * puis justification et médailles par fédération, comparaison avec la campagne précédente
 * et points d'attention.
 */
final class BilanCampagne
{
    public static function donnees(Campaign $campagne, ?User $auteur = null): array
    {
        $annee = (int) $campagne->annee_n1;
        $analyse = AnalyseBudgetaire::pour($annee);
        $precedente = Campaign::where('annee_n1', '<', $annee)->orderByDesc('annee_n1')->first();
        $avant = $precedente ? AnalyseBudgetaire::pour((int) $precedente->annee_n1) : null;
        $seuil = FederationsASuivre::seuils()['suivi_part_justifiee'];
        $clos = $annee <= FederationsASuivre::dernierExerciceClos();
        $financees = $analyse['lignes']->filter(fn (array $l) => $l['final'] > 0)->values();
        $mesures = self::mesures($analyse, $annee);
        $mesuresAvant = $avant ? self::mesures($avant, (int) $precedente->annee_n1) : null;

        return [
            'campaign' => $campagne,
            'annee' => $annee,
            'anneePrecedente' => $precedente?->annee_n1,
            'analyse' => $analyse,
            'financees' => $financees,
            'provisoire' => $analyse['totaux']['final'] === null,
            'clos' => $clos,
            'seuil' => $seuil,
            'chiffres' => self::chiffres($analyse, $avant, $mesures, $mesuresAvant, $clos, $annee, $precedente?->annee_n1),
            'faits' => self::faits($analyse, $avant, $mesures, $mesuresAvant, $clos, $seuil, $precedente?->annee_n1),
            'categories' => self::categories($financees),
            'deroulement' => self::deroulement($campagne, $financees),
            'comparaison' => $avant ? self::comparaison($analyse, $avant, $mesures, $mesuresAvant) : [],
            'attention' => self::attention($financees, $clos, $seuil, $annee),
            // Analyses complémentaires (page 3) : parité, mouvements de catégorie, délais du circuit.
            'parite' => AnalyseParite::pour($annee),
            'mouvements' => MouvementsCategorie::pour($annee),
            'circuit' => AnalyseCircuit::pour($annee),
            'auteur' => $auteur,
        ];
    }

    /** Le bilan se propose une fois la répartition validée par le Ministre (étape 9) ou la campagne terminée. */
    public static function disponible(?Campaign $campagne): bool
    {
        return $campagne !== null && ($campagne->etape >= 9 || $campagne->statut === 'termine');
    }

    public static function nomFichier(Campaign $campagne): string
    {
        return 'bilan-campagne-'.$campagne->annee_n1.'.pdf';
    }

    /** Délai moyen d'examen par la DGF (jours) et nombre de programmes renvoyés pour correction. */
    private static function mesures(array $analyse, int $annee): array
    {
        $delais = FederationActivity::where('year', $annee)->where('status', 'valide')->whereNotNull('submitted_at')->whereNotNull('validated_at')
            ->get(['submitted_at', 'validated_at'])->map(fn (FederationActivity $a) => $a->submitted_at->diffInDays($a->validated_at));
        $programmes = Report::whereIn('type', ['programme_budgetise', 'programme_reamenage'])->where('year', $annee)->pluck('id');

        return [
            'delai' => $delais->isNotEmpty() ? (float) $delais->avg() : null,
            'renvoyes' => $programmes->isEmpty() ? 0 : ActivityLog::where('action', 'rejected')->where('subject_type', 'document')
                ->whereIn('subject_id', $programmes)->distinct()->count('subject_id'),
        ];
    }

    /** Six chiffres clés : [libellé, valeur, précision]. */
    private static function chiffres(array $a, ?array $avant, array $m, ?array $mAvant, bool $clos, int $annee, ?int $anneeAvant): array
    {
        $t = $a['totaux'];
        $ta = $avant['totaux'] ?? null;
        $vs = $anneeAvant ? ' par rapport à '.$anneeAvant : '';
        $partJustifiee = $a['indicateurs']['part_justifiee'];
        $partAvant = $avant['indicateurs']['part_justifiee'] ?? null;

        return [
            ['Enveloppe répartie', $t['final'] !== null ? TableauDeBord::fcfaCourt($t['final']) : '-',
                $t['final'] === null ? 'répartition pas encore validée' : ($ta['final'] ?? 0 ? self::variation($t['final'], $ta['final']).$vs : 'montants finaux')],
            ['Fédérations financées', (string) $t['financees'],
                $ta ? self::ecart($t['financees'] - $ta['financees'], '').$vs : 'subvention finale accordée'],
            ['Quitus délivrés', $t['financees'] ? $t['quitus'].' / '.$t['financees'] : '-',
                ! $t['financees'] ? 'aucune subvention finale' : ($t['quitus'] === $t['financees'] ? 'tous délivrés' : self::nombre($t['financees'] - $t['quitus'], 'en attente', 'en attente'))],
            ['Subvention justifiée', AnalyseBudgetaire::pct($partJustifiee),
                $partJustifiee === null ? 'pas encore de subvention finale' : (! $clos ? 'exercice en cours, au '.today()->format('d/m/Y')
                    : ($partAvant !== null ? self::ecart((int) round($partJustifiee - $partAvant), ' point', ' points').$vs : 'justifié et validé par la DGF'))],
            ['Médailles obtenues en '.$annee, $a['fiches']['recues'] ? (string) $a['medailles']['total'] : '-',
                $a['fiches']['recues'] ? 'dont '.$a['medailles']['hors_zone'].' continentales ou plus' : 'fiches de renseignement '.$annee.' attendues'],
            ['Cofinancement', AnalyseBudgetaire::pct($a['cofinancement']['part']),
                $a['cofinancement']['part'] !== null ? 'partenaires et fonds propres' : 'fiches de renseignement '.$annee.' attendues'],
        ];
    }

    /** Faits marquants rédigés à partir des chiffres (seulement ceux qui sont connus). */
    private static function faits(array $a, ?array $avant, array $m, ?array $mAvant, bool $clos, int $seuil, ?int $anneeAvant): array
    {
        $faits = [];
        $t = $a['totaux'];
        if ($t['demande'] > 0 && $a['indicateurs']['couverture'] !== null) {
            $qui = match (true) {
                $t['avec_demande'] === $t['federations'] => 'des fédérations retenues',
                $t['avec_demande'] === 1 => 'de la seule fédération dont le programme budgétisé est connu',
                default => 'des '.$t['avec_demande'].' fédérations dont le programme budgétisé est connu',
            };
            $faits[] = 'La demande '.$qui.' ('.TableauDeBord::fcfaCourt($t['demande']).') a été couverte à '.AnalyseBudgetaire::pct($a['indicateurs']['couverture']).'.';
        }
        if ($a['efficience']['plus_bas']->count() >= 2) {
            $faits[] = self::liste($a['efficience']['plus_bas']->pluck('nom')).' obtiennent le meilleur rapport entre subvention et médailles.';
        }
        $concentration = $a['concentration'];
        if ($concentration['nombre'] > 5) {
            $faits[] = 'Les 5 fédérations les mieux dotées reçoivent '.AnalyseBudgetaire::pct($concentration['part_premieres']).' de l’enveloppe'
                .($concentration['part_premieres_avant'] !== null ? ' ('.AnalyseBudgetaire::pct($concentration['part_premieres_avant']).' en '.$concentration['annee_avant'].')' : '').'.';
        }
        if ($a['athletes']['total'] > 0 && $a['athletes']['par_athlete'] !== null) {
            $faits[] = self::nombre($a['athletes']['total'], 'athlète suivi', 'athlètes suivis').' dans le portail Suivi des talents, soit '
                .TableauDeBord::fcfaCourt($a['athletes']['par_athlete']).' de subvention par athlète.';
        }
        $financees = $a['lignes']->filter(fn (array $l) => $l['final'] > 0);
        if ($clos && $financees->isNotEmpty()) {
            $sous = $financees->filter(fn (array $l) => $l['part_justifiee'] < $seuil);
            $faits[] = $sous->isEmpty()
                ? 'Toutes les fédérations financées ont justifié au moins '.$seuil.' % de leur subvention.'
                : ($sous->count() === 1 ? 'Une fédération a justifié moins de '.$seuil.' % de sa subvention : '
                    : $sous->count().' fédérations ont justifié moins de '.$seuil.' % de leur subvention : ').self::liste($sous->pluck('nom')).'.';
        } elseif ($a['indicateurs']['part_justifiee'] !== null) {
            $faits[] = 'Exercice en cours : '.AnalyseBudgetaire::pct($a['indicateurs']['part_justifiee']).' de la subvention justifiée et validée par la DGF au '.today()->format('d/m/Y').'.';
        }
        if ($a['medailles']['part_femmes'] !== null) {
            $avantFemmes = $avant['medailles']['part_femmes'] ?? null;
            $faits[] = 'Les femmes ont remporté '.AnalyseBudgetaire::pct($a['medailles']['part_femmes']).' des médailles'
                .($avantFemmes !== null ? ' ('.self::ecart((int) round($a['medailles']['part_femmes'] - $avantFemmes), ' point', ' points').' par rapport à '.$anneeAvant.')' : '').'.';
        }
        if ($m['delai'] !== null) {
            $faits[] = 'La DGF a examiné les justifications en '.self::jours($m['delai']).' en moyenne'.($mAvant['delai'] ?? null ? ' ('.self::jours($mAvant['delai']).' en '.$anneeAvant.')' : '').'.';
        }
        if ($a['cofinancement']['part'] !== null && $a['cofinancement']['avant'] !== null) {
            $faits[] = 'Partenaires et fonds propres représentent '.AnalyseBudgetaire::pct($a['cofinancement']['part']).' des ressources déclarées, contre '
                .AnalyseBudgetaire::pct($a['cofinancement']['avant']).' un an plus tôt.';
        }

        return $faits;
    }

    /** Subvention finale par catégorie : [libellé, montant, fédérations, largeur %]. */
    private static function categories(Collection $financees): array
    {
        $groupes = $financees->groupBy(fn (array $l) => $l['lettre'] ? 'Catégorie '.$l['lettre'] : 'Non classée')->sortKeys()
            ->map(fn (Collection $g, string $libelle) => ['libelle' => $libelle, 'montant' => (float) $g->sum('final'), 'nombre' => $g->count()]);
        $max = max(1.0, (float) $groupes->max('montant'));

        return $groupes->map(fn (array $g) => $g + ['largeur' => round($g['montant'] / $max * 100, 1)])->values()->all();
    }

    /** Étapes datées de la campagne : [étape, période, résultat]. */
    private static function deroulement(Campaign $c, Collection $financees): array
    {
        $annee = (int) $c->annee_n1;
        $session = fn (string $type) => SessionDepot::where('type', $type)->where('annee', $annee)->first();
        $transmis = fn (string $type) => Report::where('type', $type)->where('year', $annee)->where('status', '!=', 'brouillon')->count();
        $periode = fn (CarbonInterface $debut, CarbonInterface $fin) => 'du '.CalendrierDepot::date($debut).' au '.CalendrierDepot::date($fin);
        $etapes = [];

        if ($s = $session(PeriodeSaisie::PROGRAMME_BUDGETISE)) {
            $etapes[] = ['Dépôt des programmes budgétisés', $periode($s->ouvre_le, $s->ferme_le), self::nombre($transmis('programme_budgetise'), 'programme transmis', 'programmes transmis')];
        }
        if ($c->dg_decided_at) {
            $etapes[] = ['Pré-validation par le DG', CalendrierDepot::date($c->dg_decided_at), $c->dg_decision === 'valide' ? 'répartition pré-validée' : 'répartition renvoyée à la DSHN'];
        }
        if ($c->ministre_decided_at) {
            $etapes[] = ['Validation par le Ministre', CalendrierDepot::date($c->ministre_decided_at),
                $c->ministre_decision === 'valide' && $financees->isNotEmpty() ? TableauDeBord::fcfaCourt((float) $financees->sum('final')).' répartis' : 'répartition renvoyée'];
        }
        if ($c->session_arbitrage_date) {
            $etapes[] = ['Session d’arbitrage avec les fédérations', CalendrierDepot::date($c->session_arbitrage_date), $c->session_arbitrage_organized_at ? 'tenue' : 'prévue'];
        }
        if ($s = $session(PeriodeSaisie::PROGRAMME_REAMENAGE)) {
            $etapes[] = ['Dépôt des programmes réaménagés', $periode($s->ouvre_le, $s->ferme_le), self::nombre($transmis('programme_reamenage'), 'programme transmis', 'programmes transmis')];
        }
        $quitus = $financees->pluck('quitus')->filter()->sort()->values();
        if ($quitus->isNotEmpty()) {
            $etapes[] = ['Délivrance des quitus', $quitus->first()->isSameDay($quitus->last()) ? CalendrierDepot::date($quitus->first()) : $periode($quitus->first(), $quitus->last()),
                self::nombre($quitus->count(), 'quitus délivré', 'quitus délivrés')];
        }

        return $etapes;
    }

    /** Comparaison avec la campagne précédente : [indicateur, avant, maintenant, évolution]. */
    private static function comparaison(array $a, array $avant, array $m, array $mAvant): array
    {
        $t = $a['totaux'];
        $ta = $avant['totaux'];
        $fcfa = fn (?float $v) => $v !== null ? TableauDeBord::fcfaCourt($v) : '-';
        $partN = $a['indicateurs']['part_justifiee'];
        $partA = $avant['indicateurs']['part_justifiee'];
        $lignes = [
            ['Enveloppe répartie', $fcfa($ta['final']), $fcfa($t['final']), $ta['final'] > 0 && $t['final'] !== null ? self::variation($t['final'], $ta['final']) : '-'],
            ['Fédérations financées', (string) $ta['financees'], (string) $t['financees'], self::ecart($t['financees'] - $ta['financees'], '')],
            ['Subvention justifiée', AnalyseBudgetaire::pct($partA), AnalyseBudgetaire::pct($partN), $partN !== null && $partA !== null ? self::ecart((int) round($partN - $partA), ' point', ' points') : '-'],
            ['Médailles obtenues', $avant['fiches']['recues'] ? (string) $avant['medailles']['total'] : '-', $a['fiches']['recues'] ? (string) $a['medailles']['total'] : '-',
                $avant['fiches']['recues'] && $a['fiches']['recues'] && $avant['medailles']['total'] > 0 ? self::variation($a['medailles']['total'], $avant['medailles']['total']) : '-'],
            ['Délai moyen d’examen par la DGF', $mAvant['delai'] !== null ? self::jours($mAvant['delai']) : '-', $m['delai'] !== null ? self::jours($m['delai']) : '-',
                $m['delai'] !== null && $mAvant['delai'] !== null ? self::ecart((int) round($m['delai'] - $mAvant['delai']), ' jour', ' jours') : '-'],
            ['Programmes renvoyés pour correction', (string) $mAvant['renvoyes'], (string) $m['renvoyes'], self::ecart($m['renvoyes'] - $mAvant['renvoyes'], '')],
        ];

        return $lignes;
    }

    /** Fédérations financées sous le seuil de justification (exercice clos) ou avec des justifications en retard. */
    private static function attention(Collection $financees, bool $clos, int $seuil, int $annee): array
    {
        $etat = FederationsASuivre::etatJustifications([$annee], 0, $financees->map(fn (array $l) => $l['federation']->id));
        $points = [];
        foreach ($financees as $l) {
            $parties = [];
            if ($clos && $l['part_justifiee'] < $seuil) {
                $parties[] = AnalyseBudgetaire::pct($l['part_justifiee']).' de la subvention justifiée';
            }
            if ($retard = $etat[$l['federation']->id]['en_retard'] ?? 0) {
                $parties[] = FederationsASuivre::pluriel($retard, 'justification en retard', 'justifications en retard');
            }
            if ($parties) {
                $points[] = $l['nom'].' : '.implode(', ', $parties).'.';
            }
        }

        return $points;
    }

    /**
     * « +12 % », « -8 % », « stable ». Trait d'union plutôt que le signe moins typographique :
     * la police du PDF (Helvetica, jeu WinAnsi) n'a pas ce caractère.
     */
    private static function variation(float $maintenant, float $avant): string
    {
        $taux = ($maintenant - $avant) / $avant * 100;

        return abs($taux) < 0.5 ? 'stable' : ($taux > 0 ? '+' : '-').number_format(abs($taux), 0, ',', ' ').' %';
    }

    /** « +1 », « -3 points », « stable » */
    private static function ecart(int $ecart, string $singulier, string $pluriel = ''): string
    {
        if ($ecart === 0) {
            return 'stable';
        }

        return ($ecart > 0 ? '+' : '-').abs($ecart).(abs($ecart) > 1 ? ($pluriel ?: $singulier) : $singulier);
    }

    private static function nombre(int $n, string $singulier, string $pluriel): string
    {
        return FederationsASuivre::pluriel($n, $singulier, $pluriel);
    }

    private static function jours(float $jours): string
    {
        $n = (int) round($jours);

        return $n.' jour'.($n > 1 ? 's' : '');
    }

    /** « Boxe, Judo et Athlétisme » */
    private static function liste(Collection $noms): string
    {
        $noms = $noms->values();

        return $noms->count() <= 1 ? (string) $noms->first() : $noms->slice(0, -1)->implode(', ').' et '.$noms->last();
    }
}
