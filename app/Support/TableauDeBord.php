<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Données des tableaux de bord Quitus (indicateurs, graphiques, listes), sur le
 * modèle du tableau de bord du portail « Suivi des talents ».
 *
 * Lecture seule : aucune règle métier ici, seulement des agrégats pour l'affichage.
 */
final class TableauDeBord
{
    public const MOIS = ['Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'];

    /** Tableau de bord des agents DSHN et de l'administration. */
    public static function pourAgent(User $user): array
    {
        $annee = (int) now()->year;
        $isAdmin = $user->isAdmin();

        $documents = Report::whereIn('status', ['soumis', 'valide', 'rejete'])
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $rapportsSoumis = Report::where('status', 'soumis')->where('type', 'rapport_activite')->count();
        $activites = FederationActivity::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $enCours = Campaign::where('statut', 'en_cours')->orderBy('annee_n1')->withCount('allocations')->get();
        $campagneQuitus = $enCours->first(fn ($c) => $c->etape >= 11);
        $campagnePilotee = $enCours->last();

        $kpis = [
            ['Fédérations actives', User::where('role', 'federation')->where('status', 'active')->count(), 'bi-people', 'green', role_route('federations.index', ['statut' => 'active'])],
            ['Comptes à valider', User::where('role', 'federation')->where('status', 'pending')->count(), 'bi-person-plus', 'red', role_route('federations.index', ['statut' => 'pending'])],
            ['Rapports à examiner', $rapportsSoumis, 'bi-file-earmark-text', 'gold', role_route('reports.index')],
            ['Programmes à examiner', (int) $documents->get('soumis', 0) - $rapportsSoumis, 'bi-journal-text', 'green', role_route('programmes.index')],
            ['Activités en contrôle DGF', (int) $activites->get('soumis', 0), 'bi-hourglass-split', 'blue', $isAdmin ? route('dgf.activities.index') : null],
            ['Activités validées en '.$annee, self::fcfaCourt((float) FederationActivity::where('status', 'valide')->where('year', $annee)->sum('montant')), 'bi-cash-coin', 'violet', null],
            [$campagnePilotee ? 'Campagne '.$campagnePilotee->annee_n1 : 'Aucune campagne en cours', $campagnePilotee ? 'Étape '.$campagnePilotee->etape.'/12' : '-', 'bi-flag', 'gold', $campagnePilotee ? route('campagnes.show', $campagnePilotee) : route('campagnes.index')],
            [$campagneQuitus ? 'Quitus délivrés '.$campagneQuitus->annee_n1 : 'Quitus délivrés', $campagneQuitus ? $campagneQuitus->allocations()->whereNotNull('quitus_delivered_at')->count().' / '.$campagneQuitus->allocations_count : '-', 'bi-award', 'red', $campagneQuitus ? route('campagnes.show', $campagneQuitus) : route('campagnes.index')],
        ];

        // Activités validées par la DGF, mois par mois, sur l'année en cours.
        $parMois = FederationActivity::where('status', 'valide')->whereYear('validated_at', $annee)->get(['validated_at'])
            ->countBy(fn ($a) => (int) $a->validated_at->format('n'));

        // Répartition par catégorie : dernière campagne dont les catégories sont calculées.
        $campagneCategories = Campaign::where('etape', '>=', 5)->orderByDesc('annee_n1')->first()
            ?? Campaign::orderByDesc('annee_n1')->first();
        $categories = $campagneCategories
            ? $campagneCategories->allocations()->pluck('categorie')->countBy()->sortKeys()
            : collect();

        return [
            'kpis' => $kpis,
            'documents' => [
                'labels' => ['À examiner', 'Validés', 'Rejetés'],
                'valeurs' => [(int) $documents->get('soumis', 0), (int) $documents->get('valide', 0), (int) $documents->get('rejete', 0)],
            ],
            'mois' => ['labels' => self::MOIS, 'valeurs' => array_map(fn ($m) => (int) $parMois->get($m, 0), range(1, 12)), 'annee' => $annee],
            'categories' => [
                'campagne' => $campagneCategories?->annee_n1,
                'labels' => $categories->keys()->map(fn ($c) => $c === 'NON_CLASSEE' ? 'Non classée' : 'Catégorie '.$c)->values()->all(),
                'valeurs' => $categories->values()->all(),
                'couleurs' => $categories->keys()->map(fn ($c) => ['A' => '#007a3d', 'B' => '#d4a900', 'C' => '#1d5aa6', 'D' => '#c8191c'][$c] ?? '#88968f')->values()->all(),
            ],
            'campagnes' => Campaign::orderByDesc('annee_n1')->withCount('allocations')->take(3)->get()->map(fn (Campaign $c) => [
                'campagne' => $c,
                // 100 % seulement une fois terminée : l'étape 12 (délivrance des quitus) peut durer.
                'progression' => $c->statut === 'termine' ? 100 : (int) round(min(95, ($c->etape - 2) / 10 * 100)),
                'montant' => (float) $c->allocations()->sum('montant_final'),
                'quitus' => $c->allocations()->whereNotNull('quitus_delivered_at')->count(),
            ]),
            'journal' => ActivityLog::latest()->take(7)->get(),
            'journalUrl' => role_route('activity-log.index'),
        ];
    }

    /** Tableau de bord d'une fédération, à côté du suivi de son dossier. */
    public static function pourFederation(User $federation, int $rapportYear, Collection $activites): array
    {
        $parStatut = $activites->countBy('status');
        $valides = $activites->where('status', 'valide');

        $allocations = CampaignAllocation::with('campaign')->where('user_id', $federation->id)->get()
            ->sortBy(fn ($a) => $a->campaign->annee_n1)->values();
        $derniere = $allocations->filter(fn ($a) => $a->montant_final !== null)->last();
        $talents = $federation->aAccesTalents() && $federation->federationTalents()
            ? \App\Models\Talents\Talent::where('federation_id', $federation->federationTalents()->id)->count()
            : null;

        $kpis = [
            ['Activités '.$rapportYear.' validées', $valides->count(), 'bi-check2-circle', 'green', route('activities.index', ['annee' => $rapportYear, 'statut' => 'valide'])],
            ['Montant validé '.$rapportYear, self::fcfaCourt((float) $valides->sum('montant')), 'bi-cash-coin', 'violet', null],
            ['En contrôle DGF', (int) $parStatut->get('soumis', 0), 'bi-hourglass-split', 'blue', route('activities.index', ['annee' => $rapportYear, 'statut' => 'en_examen'])],
            ['Activités à compléter', (int) $parStatut->get('brouillon', 0) + (int) $parStatut->get('rejete', 0), 'bi-pencil-square', 'red', route('activities.index', ['annee' => $rapportYear, 'statut' => 'a_faire'])],
            ['Documents validés', $federation->reports()->where('status', 'valide')->count(), 'bi-patch-check', 'green', route('documents.index')],
            [$derniere ? 'Subvention '.$derniere->campaign->annee_n1 : 'Subvention', $derniere ? self::fcfaCourt((float) $derniere->montant_final) : '-', 'bi-bank', 'gold', null],
            ['Quitus obtenus', $allocations->whereNotNull('quitus_delivered_at')->count(), 'bi-award', 'red', null],
            $talents !== null
                ? ['Talents suivis', $talents, 'bi-person-badge', 'blue', route('suivi.talents.index')]
                : ['Campagnes suivies', $allocations->count(), 'bi-flag', 'blue', null],
        ];

        $statuts = ['valide' => 'Validées', 'soumis' => 'En contrôle DGF', 'brouillon' => 'Brouillons', 'rejete' => 'À corriger'];
        $parAxe = $valides->groupBy('axe')->map(fn ($g) => (float) $g->sum('montant'))->sortKeys();

        return [
            'kpis' => $kpis,
            'statuts' => ['labels' => array_values($statuts), 'valeurs' => array_map(fn ($s) => (int) $parStatut->get($s, 0), array_keys($statuts))],
            'axes' => ['labels' => $parAxe->keys()->map(fn ($a) => 'Axe '.$a)->values()->all(), 'valeurs' => $parAxe->values()->all()],
            'subventions' => [
                'labels' => $allocations->filter(fn ($a) => $a->montant_final !== null)->map(fn ($a) => (string) $a->campaign->annee_n1)->values()->all(),
                'valeurs' => $allocations->filter(fn ($a) => $a->montant_final !== null)->map(fn ($a) => (float) $a->montant_final)->values()->all(),
            ],
        ];
    }

    /** 9 100 000 → « 9,1 M FCFA » ; 640 000 → « 640 k FCFA ». */
    public static function fcfaCourt(float $montant): string
    {
        return match (true) {
            $montant >= 1e9 => number_format($montant / 1e9, 1, ',', ' ').' Md FCFA',
            $montant >= 1e6 => number_format($montant / 1e6, 1, ',', ' ').' M FCFA',
            $montant >= 1e3 => number_format($montant / 1e3, 0, ',', ' ').' k FCFA',
            default => number_format($montant, 0, ',', ' ').' FCFA',
        };
    }

    /** Initiales d'un nom de fédération ou de personne, pour les pastilles. */
    public static function initiales(string $nom): string
    {
        $mots = preg_split('/\s+/u', trim(preg_replace("/^Fédération Burkinabè (de la |de l'|de |d'|des |du )?/u", '', $nom)));

        return mb_strtoupper(isset($mots[1]) ? mb_substr($mots[0], 0, 1).mb_substr($mots[1], 0, 1) : mb_substr($mots[0] ?? '', 0, 2));
    }

    public static function depuis(Carbon $date): string
    {
        return $date->locale('fr')->diffForHumans();
    }
}
