<?php

namespace App\Support;

use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\FicheRenseignement;
use App\Models\PonderationCritere;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Aide à la pondération : pour chaque critère, une note proposée à partir du dossier de
 * la fédération, avec le calcul qui la justifie. La DSHN garde la décision : la proposition
 * n'est jamais enregistrée comme note sans son action.
 *
 * Chaque critère de la grille porte une règle (ponderation_criteres.proposition), réglable
 * sur la page « Grille de pondération » : la source de la donnée et, selon la source, des
 * paliers (« 10 et plus → 4 points ») ou des points par niveau (« validé → 4 points »).
 *
 * Trois natures de proposition :
 * - calcul : donnée chiffrée du dossier (fiche de renseignement N-1, programme N, justifications) ;
 * - indice : donnée utile que la DSHN apprécie (avec ou sans note proposée) ;
 * - reprise : donnée stable, reprise de la note de la campagne précédente.
 */
final class PropositionPonderation
{
    /** Écart « important » entre la note et la proposition : plus d'un tiers des points du critère. */
    public const ECART = 1 / 3;

    /** Poids d'une médaille selon le niveau de la compétition. */
    public const POIDS_MEDAILLES = ['zonales' => 1, 'continentales' => 2, 'internationales' => 3, 'mondiales' => 4];

    public const NATURES = ['calcul' => 'Calculé', 'indice' => 'Indice', 'reprise' => 'Repris'];

    /**
     * Sources de données disponibles. mesure : « taux » (proportionnel : taux × barème),
     * « nombre » / « pourcentage » (paliers), « niveau » (points par niveau), « info »
     * (donnée affichée sans note), « reprise » (note de la campagne précédente).
     * paliers / niveaux : réglage par défaut, en fraction du barème du critère.
     */
    public const SOURCES = [
        'assemblee_generale' => ['nature' => 'calcul', 'mesure' => 'nombre', 'libelle' => 'Assemblées générales tenues (fiche N-1)', 'unite' => 'session', 'paliers' => [[1, 1]]],
        'taux_realisation' => ['nature' => 'calcul', 'mesure' => 'taux', 'libelle' => 'Taux de réalisation du programme (fiche N-1)'],
        'programme_budgetise' => ['nature' => 'calcul', 'mesure' => 'niveau', 'libelle' => 'Programme budgétisé N', 'niveaux' => [1 => ['Déposé', 0.5], 2 => ['Validé par la DSHN', 1]]],
        'cadres_formes' => ['nature' => 'calcul', 'mesure' => 'nombre', 'libelle' => 'Cadres formés (fiche N-1)', 'unite' => 'cadre', 'paliers' => [[1, 0.5], [5, 0.75], [10, 1]]],
        'competitions_hors_zone' => ['nature' => 'calcul', 'mesure' => 'nombre', 'libelle' => 'Compétitions continentales, internationales et mondiales (fiche N-1)', 'unite' => 'compétition', 'paliers' => [[1, 1 / 3], [2, 2 / 3], [4, 1]]],
        'points_medailles' => ['nature' => 'calcul', 'mesure' => 'nombre', 'libelle' => 'Médailles pondérées par niveau (fiche N-1)', 'unite' => 'point-médaille', 'paliers' => [[1, 0.25], [10, 0.5], [25, 0.75], [50, 1]]],
        'part_partenaires' => ['nature' => 'calcul', 'mesure' => 'pourcentage', 'libelle' => 'Part des partenaires dans le financement (fiche N-1)', 'paliers' => [[1, 0.2], [15, 0.6], [30, 1]]],
        'part_fonds_propres' => ['nature' => 'calcul', 'mesure' => 'pourcentage', 'libelle' => 'Part des fonds propres dans le financement (fiche N-1)', 'paliers' => [[1, 0.2], [10, 0.6], [20, 1]]],
        'justifications_delai' => ['nature' => 'calcul', 'mesure' => 'taux', 'libelle' => 'Justifications N-1 transmises dans le délai'],
        'arrete' => ['nature' => 'indice', 'mesure' => 'niveau', 'libelle' => 'Arrêté de validation renseigné sur le compte', 'niveaux' => [1 => ['Renseigné', 1]]],
        'part_femmes' => ['nature' => 'indice', 'mesure' => 'info', 'libelle' => 'Place des femmes (cadres formés, passages de grade)'],
        'activites_nationales' => ['nature' => 'indice', 'mesure' => 'info', 'libelle' => 'Activités nationales réalisées (fiche et rapport N-1)'],
        'reprise' => ['nature' => 'reprise', 'mesure' => 'reprise', 'libelle' => 'Note de la campagne précédente'],
    ];

    private const NIVEAUX_LIBELLES = ['zonales' => ['zonale', 'zonales'], 'continentales' => ['continentale', 'continentales'],
        'internationales' => ['internationale', 'internationales'], 'mondiales' => ['mondiale', 'mondiales']];

    private ?FicheRenseignement $fiche;

    private ?Report $rapport;

    private ?Report $programme;

    private ?Collection $precedentes = null;

    private function __construct(private User $federation, private int $annee)
    {
        // Dossier : fiche et rapport de l'exercice N-1, programme budgétisé de l'année N.
        $fiche = FicheRenseignement::where('user_id', $federation->id)->where('annee', $annee - 1)->first();
        $this->fiche = $fiche?->statut === 'brouillon' ? null : $fiche;
        $document = fn (string $type, int $an) => Report::where('user_id', $federation->id)->where('type', $type)
            ->where('year', $an)->where('status', '!=', 'brouillon')->first();
        $this->rapport = $document('rapport_activite', $annee - 1);
        $this->programme = $document('programme_budgetise', $annee);
    }

    /**
     * Propositions pour une fédération retenue dans une campagne.
     *
     * @param  array<int, array{slug: string, label: string, max: float}>  $criteres  critères de la grille de la campagne
     * @return array{criteres: array<string, array>, total: float, nombre: int, provisoire: bool, fiche: ?FicheRenseignement, annee: int, natures: array<string, int>}
     */
    public static function pour(CampaignAllocation $allocation, array $criteres): array
    {
        $allocation->loadMissing('campaign', 'federation');
        $calcul = new self($allocation->federation, (int) $allocation->campaign->annee_n1);
        $regles = self::regles();

        $resultats = [];
        foreach ($criteres as $critere) {
            $regle = self::regleComplete($regles[$critere['slug']] ?? null, (float) $critere['max']);
            $resultats[$critere['slug']] = $regle ? $calcul->proposer($critere, $regle) : null;
        }
        $avecNote = collect($resultats)->filter(fn ($p) => $p && $p['note'] !== null);

        return [
            'criteres' => $resultats,
            'total' => (float) $avecNote->sum('note'),
            'nombre' => $avecNote->count(),
            'provisoire' => collect($resultats)->contains(fn ($p) => $p && $p['provisoire']),
            'fiche' => $calcul->fiche,
            'annee' => $calcul->annee - 1,
            'natures' => collect($resultats)->filter()->countBy('nature')->all(),
        ];
    }

    /** Règles paramétrées sur la grille en vigueur, par slug de critère. */
    public static function regles(): array
    {
        return PonderationCritere::query()->get(['slug', 'proposition'])->pluck('proposition', 'slug')->all();
    }

    /**
     * Règle complétée des réglages par défaut de sa source (paliers ou points par niveau,
     * en fraction du barème du critère) ; null quand aucune proposition n'est prévue.
     */
    public static function regleComplete(?array $regle, float $max): ?array
    {
        $source = self::SOURCES[$regle['source'] ?? ''] ?? null;
        if (! $source) {
            return null;
        }
        $regle = ['source' => $regle['source']] + $regle;
        if (in_array($source['mesure'], ['nombre', 'pourcentage'], true) && empty($regle['paliers'])) {
            $regle['paliers'] = array_map(fn ($p) => [$p[0], self::arrondir($p[1] * $max, $max)], $source['paliers']);
        }
        if ($source['mesure'] === 'niveau') {
            foreach ($source['niveaux'] as $niveau => [, $fraction]) {
                if (! isset($regle['niveaux'][$niveau]) || $regle['niveaux'][$niveau] === '') {
                    $regle['niveaux'][$niveau] = self::arrondir($fraction * $max, $max);
                }
            }
        }

        return $regle;
    }

    /** Note au demi-point, dans les limites du barème. */
    public static function arrondir(float $points, float $max): float
    {
        return max(0.0, min($max, round($points * 2) / 2));
    }

    /** La note s'écarte-t-elle nettement de la proposition (plus d'un tiers du barème) ? */
    public static function ecartImportant(mixed $note, mixed $proposition, float $max): bool
    {
        if ($note === null || $note === '' || $proposition === null || $max <= 0) {
            return false;
        }

        return abs((float) $note - (float) $proposition) > $max * self::ECART + 0.0001;
    }

    /**
     * Critères dont la note enregistrée s'écarte nettement de la proposition enregistrée.
     *
     * @param  array<string, float>  $maxParCritere
     * @return array<int, string>  slugs
     */
    public static function ecarts(CampaignAllocation $allocation, array $maxParCritere): array
    {
        $propositions = $allocation->criteres_propositions ?? [];

        return collect($maxParCritere)->keys()->filter(fn ($slug) => self::ecartImportant(
            $allocation->criteres_scores[$slug] ?? null, $propositions[$slug] ?? null, (float) $maxParCritere[$slug]))->values()->all();
    }

    /** Règle lisible, pour la page « Grille de pondération ». */
    public static function regleLisible(?array $regle, float $max): string
    {
        $regle = self::regleComplete($regle, $max);
        if (! $regle) {
            return 'Aucune proposition';
        }
        $source = self::SOURCES[$regle['source']];

        return match ($source['mesure']) {
            'taux' => 'Proportionnel : taux × '.self::nb($max),
            'nombre', 'pourcentage' => collect($regle['paliers'])->map(fn ($p) => self::seuil($p[0], $source).' → '.self::nb($p[1]))->implode(' · '),
            'niveau' => collect($source['niveaux'])->map(fn ($n, $niveau) => $n[0].' → '.self::nb($regle['niveaux'][$niveau]))->implode(' · '),
            'info' => 'Donnée affichée, sans note proposée',
            'reprise' => 'Note de la dernière campagne, à confirmer',
        };
    }

    /** « 10 et plus », « 15 % et plus » */
    public static function seuil(float $seuil, array $source): string
    {
        return self::nb($seuil).($source['mesure'] === 'pourcentage' ? ' %' : '').' et plus';
    }

    /** 4,5 ; 12 ; 71,4 */
    public static function nb(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, ',', ' '), '0'), ',');
    }

    // ------------------------------------------------------------------ calcul

    /** @return array{source: string, nature: string, note: ?float, explication: string, provisoire: bool, annee: ?int} */
    private function proposer(array $critere, array $regle): array
    {
        $source = self::SOURCES[$regle['source']];
        $max = (float) $critere['max'];
        $donnee = $this->{'donnee'.Str::studly($regle['source'])}($critere['slug']);
        $proposition = ['source' => $regle['source'], 'nature' => $source['nature'], 'note' => null, 'explication' => $donnee['texte'],
            'provisoire' => ($donnee['fiche'] ?? false) && $this->fiche && $this->fiche->statut !== 'validee',
            'annee' => $donnee['annee'] ?? null];

        if (! array_key_exists('valeur', $donnee) || $donnee['valeur'] === null) {
            return $proposition;
        }
        $valeur = (float) $donnee['valeur'];

        switch ($source['mesure']) {
            case 'taux':
                $brut = $valeur / 100 * $max;
                $proposition['note'] = self::arrondir($brut, $max);
                if (empty($donnee['sans_calcul'])) {
                    $proposition['explication'] .= ' × '.self::nb($max).' = '.self::nb($brut);
                }
                break;
            case 'nombre':
            case 'pourcentage':
                $paliers = collect($regle['paliers'])->sortBy(fn ($p) => (float) $p[0])->values();
                $atteint = $paliers->last(fn ($p) => $valeur >= (float) $p[0]);
                $proposition['note'] = self::arrondir((float) ($atteint[1] ?? 0), $max);
                $proposition['explication'] .= $atteint
                    ? ' (palier « '.self::seuil((float) $atteint[0], $source).' »)'
                    : ($paliers->isNotEmpty() ? ' (sous le premier palier « '.self::seuil((float) $paliers->first()[0], $source).' »)' : '');
                break;
            case 'niveau':
                $proposition['note'] = self::arrondir((float) ($regle['niveaux'][(int) $valeur] ?? 0), $max);
                break;
            case 'reprise':
                $proposition['note'] = self::arrondir($valeur, $max);
                break;
        }

        return $proposition;
    }

    private function sansFiche(): array
    {
        return ['texte' => 'Fiche de renseignement '.($this->annee - 1).' non transmise : pas de proposition', 'fiche' => true];
    }

    private function nombre(string $chemin): float
    {
        return (float) ($this->fiche?->valeur($chemin) ?? 0);
    }

    private function pluriel(float $n, string $mot): string
    {
        return self::nb($n).' '.$mot.($n >= 2 ? 's' : '');
    }

    private function donneeAssembleeGenerale(): array
    {
        if (! $this->fiche) {
            return $this->sansFiche();
        }
        $sessions = $this->nombre('gouvernance.instances.assemblee_generale');

        return ['valeur' => $sessions, 'fiche' => true, 'texte' => $sessions > 0
            ? 'Assemblée générale tenue en '.($this->annee - 1).' ('.$this->pluriel($sessions, 'session').')'
            : 'Aucune assemblée générale déclarée en '.($this->annee - 1)];
    }

    private function donneeTauxRealisation(): array
    {
        if (! $this->fiche) {
            return $this->sansFiche();
        }
        $taux = $this->fiche->tauxRealisation();
        if ($taux === null) {
            return ['texte' => 'Aucune activité programmée déclarée dans la fiche '.($this->annee - 1), 'fiche' => true];
        }

        return ['valeur' => $taux, 'fiche' => true, 'texte' => 'Taux de réalisation '.($this->annee - 1).' : '.self::nb($taux).' % ('
            .self::nb($this->fiche->totalExecution('realisees')).' / '.self::nb($this->fiche->totalExecution('programmees')).' activités)'];
    }

    private function donneeProgrammeBudgetise(): array
    {
        $statut = $this->programme?->status;

        return match ($statut) {
            'valide' => ['valeur' => 2, 'texte' => 'Programme budgétisé '.$this->annee.' validé par la DSHN'],
            'soumis' => ['valeur' => 1, 'texte' => 'Programme budgétisé '.$this->annee.' déposé, en attente de validation'],
            'rejete' => ['valeur' => 1, 'texte' => 'Programme budgétisé '.$this->annee.' déposé, renvoyé pour correction'],
            default => ['valeur' => 0, 'texte' => 'Programme budgétisé '.$this->annee.' non déposé'],
        };
    }

    private function donneeCadresFormes(): array
    {
        if (! $this->fiche) {
            return $this->sansFiche();
        }
        $cadres = $this->nombre('gouvernance.formations.hommes') + $this->nombre('gouvernance.formations.femmes');

        return ['valeur' => $cadres, 'fiche' => true, 'texte' => $cadres > 0
            ? $this->pluriel($cadres, 'cadre').' formé'.($cadres >= 2 ? 's' : '').' en '.($this->annee - 1)
            : 'Aucun cadre formé déclaré en '.($this->annee - 1)];
    }

    private function donneeCompetitionsHorsZone(): array
    {
        if (! $this->fiche) {
            return $this->sansFiche();
        }
        $detail = collect(['continentales', 'internationales', 'mondiales'])
            ->mapWithKeys(fn ($niveau) => [$niveau => $this->nombre("performance.competitions.$niveau")])->filter();
        $total = (float) $detail->sum();

        return ['valeur' => $total, 'fiche' => true, 'texte' => $total > 0
            ? $this->pluriel($total, 'compétition').' hors zone en '.($this->annee - 1).' : '
                .$detail->map(fn ($n, $niveau) => self::nb($n).' '.self::NIVEAUX_LIBELLES[$niveau][$n >= 2 ? 1 : 0])->implode(', ')
            : 'Aucune compétition hors zone déclarée en '.($this->annee - 1)];
    }

    private function donneePointsMedailles(): array
    {
        if (! $this->fiche) {
            return $this->sansFiche();
        }
        $parNiveau = collect(self::POIDS_MEDAILLES)->mapWithKeys(fn ($poids, $niveau) => [$niveau => collect(FicheRenseignement::METAUX)->keys()
            ->sum(fn ($metal) => $this->nombre("performance.medailles.$niveau.$metal"))])->filter();
        $points = (float) $parNiveau->map(fn ($n, $niveau) => $n * self::POIDS_MEDAILLES[$niveau])->sum();

        return ['valeur' => $points, 'fiche' => true, 'texte' => $points > 0
            ? self::nb($points).($points >= 2 ? ' points-médailles' : ' point-médaille').' en '.($this->annee - 1).' : '
                .$parNiveau->map(fn ($n, $niveau) => self::nb($n).' '.self::NIVEAUX_LIBELLES[$niveau][$n >= 2 ? 1 : 0].' × '.self::POIDS_MEDAILLES[$niveau])->implode(', ')
            : 'Aucune médaille déclarée en '.($this->annee - 1)];
    }

    private function partFinancement(string $champ, string $libelle): array
    {
        if (! $this->fiche) {
            return $this->sansFiche();
        }
        $total = $this->fiche->montantTotal();
        if ($total <= 0) {
            return ['texte' => 'Aucun financement déclaré dans la fiche '.($this->annee - 1), 'fiche' => true];
        }
        $montant = $this->nombre("financements.$champ");
        $part = round($montant / $total * 100, 1);
        $partenaires = $champ === 'apport_partenaires' && $this->nombre('financements.nb_partenaires') > 0
            ? ', '.$this->pluriel($this->nombre('financements.nb_partenaires'), 'partenaire') : '';

        return ['valeur' => $part, 'fiche' => true, 'texte' => $libelle.' : '.self::nb($part).' % du financement '.($this->annee - 1)
            .' ('.TableauDeBord::fcfaCourt($montant).' sur '.TableauDeBord::fcfaCourt($total).$partenaires.')'];
    }

    private function donneePartPartenaires(): array
    {
        return $this->partFinancement('apport_partenaires', 'Apport des partenaires');
    }

    private function donneePartFondsPropres(): array
    {
        return $this->partFinancement('fonds_propres', 'Fonds propres');
    }

    private function donneeJustificationsDelai(): array
    {
        $exercice = $this->annee - 1;
        if (! $this->rapport) {
            return ['valeur' => 0, 'sans_calcul' => true, 'texte' => 'Rapport d’activité '.$exercice.' non transmis'];
        }
        $quitus = CampaignAllocation::where('user_id', $this->federation->id)
            ->whereHas('campaign', fn ($q) => $q->where('annee_n1', $exercice))->first();
        $jours = Delais::joursPour($quitus);
        $activites = FederationActivity::where('user_id', $this->federation->id)->where('year', $exercice)
            ->where('status', '!=', 'brouillon')->get()
            ->filter(fn (FederationActivity $a) => ($a->first_submitted_at ?? $a->submitted_at) && $a->date_fin);
        if ($activites->isEmpty()) {
            return ['texte' => 'Aucune justification '.$exercice.' transmise sur la plateforme'];
        }
        $dansLeDelai = $activites->filter(fn (FederationActivity $a) => ! ($a->first_submitted_at ?? $a->submitted_at)->copy()->startOfDay()
            ->gt(Delais::limite($a->date_fin, $jours)))->count();
        $taux = round($dansLeDelai / $activites->count() * 100, 1);

        return ['valeur' => $taux, 'texte' => 'Rapport '.$exercice.' transmis ; '.$dansLeDelai.' justification'.($dansLeDelai >= 2 ? 's' : '')
            .' sur '.$activites->count().' transmise'.($dansLeDelai >= 2 ? 's' : '').' dans le délai ('.self::nb($taux).' %)'];
    }

    private function donneeArrete(): array
    {
        $numero = $this->federation->arrete_numero;

        return $numero
            ? ['valeur' => 1, 'texte' => 'Arrêté n° '.$numero.($this->federation->arrete_date ? ' du '.$this->federation->arrete_date->format('d/m/Y') : '').' renseigné sur le compte : vérifiez les statuts']
            : ['valeur' => 0, 'texte' => 'Arrêté de validation non renseigné sur le compte'];
    }

    private function donneePartFemmes(): array
    {
        if (! $this->fiche) {
            return $this->sansFiche();
        }
        $parties = [];
        foreach (['formations' => 'des cadres formés', 'passages_grade' => 'des passages de grade'] as $groupe => $libelle) {
            $femmes = $this->nombre("gouvernance.$groupe.femmes");
            $total = $femmes + $this->nombre("gouvernance.$groupe.hommes");
            if ($total > 0) {
                $parties[] = self::nb(round($femmes / $total * 100)).' % '.$libelle.' ('.self::nb($femmes).' / '.self::nb($total).')';
            }
        }

        return ['fiche' => true, 'texte' => $parties ? 'Femmes : '.implode(' et ', $parties) : 'Aucun cadre formé ni passage de grade déclaré en '.($this->annee - 1)];
    }

    private function donneeActivitesNationales(): array
    {
        $exercice = $this->annee - 1;
        $parties = [];
        if ($this->fiche) {
            $nationales = $this->nombre('execution.realisees.nat') + $this->nombre('execution.hors_programme.nat');
            $parties[] = $this->pluriel($nationales, 'activité').' nationale'.($nationales >= 2 ? 's' : '').' réalisée'.($nationales >= 2 ? 's' : '').' (fiche '.$exercice.')';
        }
        $championnats = $this->rapport?->budgetLines()->where('designation', 'like', '%hampionnat%')->orderBy('numero_ligne')->limit(2)->pluck('designation') ?? collect();
        if ($championnats->isNotEmpty()) {
            $parties[] = 'dont '.$championnats->map(fn ($d) => '« '.$d.' »')->implode(' et ').' (rapport '.$exercice.')';
        }

        return ['fiche' => (bool) $this->fiche, 'texte' => $parties ? implode(', ', $parties) : 'Ni fiche ni rapport d’activité '.$exercice.' transmis'];
    }

    private function donneeReprise(string $slug): array
    {
        $this->precedentes ??= CampaignAllocation::with('campaign')->where('user_id', $this->federation->id)
            ->whereHas('campaign', fn ($q) => $q->where('annee_n1', '<', $this->annee))->get()
            ->sortByDesc(fn (CampaignAllocation $a) => $a->campaign->annee_n1)->values();
        $precedente = $this->precedentes->first(fn (CampaignAllocation $a) => ($a->criteres_scores[$slug] ?? null) !== null);

        return $precedente
            ? ['valeur' => (float) $precedente->criteres_scores[$slug], 'texte' => 'Note de la campagne '.$precedente->campaign->annee_n1.', à confirmer', 'annee' => $precedente->campaign->annee_n1]
            : ['texte' => 'Pas de note lors d’une campagne précédente'];
    }
}
