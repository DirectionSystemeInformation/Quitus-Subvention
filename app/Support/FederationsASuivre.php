<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\Parametre;
use App\Models\Report;
use App\Models\SessionDepot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * « Fédérations à suivre » (tableau de bord de la DSHN), recalculé à chaque ouverture.
 *
 * Priorité élevée : un retard ou un manquement constaté (signal fort)
 * - justification en retard : délai dépassé (fin réelle, sinon fin prévue, + délai du quitus) sans transmission ;
 * - subvention peu justifiée : part de la subvention finale justifiée et validée, sur le dernier exercice clos ;
 * - document ou justification renvoyé plusieurs fois et pas encore validé.
 * À surveiller : une tendance ou une échéance
 * - justifications de l'exercice transmises après le délai ;
 * - score en baisse d'une campagne notée à la suivante ;
 * - activités à justifier avant une date limite proche ;
 * - programme non transmis (ou à corriger) alors que sa session de dépôt ferme bientôt.
 *
 * Les seuils se règlent dans « Délais et sessions ».
 */
final class FederationsASuivre
{
    public const SEUILS = [
        'suivi_part_justifiee' => ['libelle' => 'Subvention peu justifiée', 'unite' => '%', 'defaut' => 70, 'min' => 1, 'max' => 100,
            'aide' => 'Part de la subvention finale justifiée et validée par la DGF, sur le dernier exercice clos : en dessous, la fédération est signalée.'],
        'suivi_renvois' => ['libelle' => 'Renvois répétés', 'unite' => 'renvois', 'defaut' => 2, 'min' => 1, 'max' => 10,
            'aide' => 'Un même document ou une même justification renvoyé ce nombre de fois, et pas encore validé.'],
        'suivi_baisse_score' => ['libelle' => 'Score en baisse', 'unite' => 'points', 'defaut' => 5, 'min' => 1, 'max' => 50,
            'aide' => 'Points perdus d’une campagne notée à la suivante.'],
        'suivi_jours_echeance' => ['libelle' => 'Échéance proche', 'unite' => 'jours', 'defaut' => 15, 'min' => 1, 'max' => 90,
            'aide' => 'Avant une date limite de justification ou la clôture d’une session de dépôt des programmes.'],
    ];

    /** Noms courts des documents, comme ceux des sessions de dépôt. */
    private const DOCUMENTS = ['rapport_activite' => 'Rapport d’activité', 'programme_budgetise' => 'Programme budgétisé', 'programme_reamenage' => 'Programme réaménagé'];

    /** @return array<string, int> seuils en vigueur, bornés */
    public static function seuils(): array
    {
        return collect(self::SEUILS)
            ->map(fn (array $s, string $cle) => max($s['min'], min($s['max'], (int) Parametre::valeur($cle, (string) $s['defaut']))))
            ->all();
    }

    /**
     * Fédérations actives présentant au moins un signal, priorité élevée d'abord.
     *
     * @return Collection<int, array{federation: User, categorie: ?string, priorite: string, forts: int, signaux: array<int, array{texte: string, fort: bool}>}>
     */
    public static function liste(): Collection
    {
        $federations = User::where('role', 'federation')->where('status', 'active')->get()->keyBy('id');
        if ($federations->isEmpty()) {
            return collect();
        }
        $ids = $federations->keys();
        $seuils = self::seuils();
        $an = (int) now()->year;
        $signaux = [];
        $ajouter = function (int $id, string $texte, bool $fort) use (&$signaux) {
            $signaux[$id][] = ['texte' => $texte, 'fort' => $fort];
        };

        foreach (self::etatJustifications([$an - 1, $an], $seuils['suivi_jours_echeance'], $ids) as $id => $e) {
            if ($e['en_retard']) {
                $ajouter($id, self::pluriel($e['en_retard'], 'justification en retard', 'justifications en retard'), true);
            }
            if ($n = $e['hors_delai'][$an] ?? 0) {
                $ajouter($id, self::pluriel($n, 'justification transmise hors délai', 'justifications transmises hors délai').' en '.$an, false);
            }
            if ($e['proches']) {
                $ajouter($id, self::pluriel($e['proches'], 'activité à justifier · échéance le ', 'activités à justifier · première échéance le ').$e['prochaine']->format('d/m/Y'), false);
            }
        }
        self::partJustifiee($ids, $seuils['suivi_part_justifiee'], $ajouter);
        self::renvois($ids, $seuils['suivi_renvois'], $an, $ajouter);
        self::scores($ids, $seuils['suivi_baisse_score'], $ajouter);
        self::depots($ids, $seuils['suivi_jours_echeance'], $ajouter);

        $categories = CampaignAllocation::with('campaign:id,annee_n1')->whereIn('user_id', array_keys($signaux))->where('score_total', '>', 0)
            ->whereNotNull('categorie_ajustee')->where('categorie_ajustee', '!=', 'NON_CLASSEE')->get()
            ->sortByDesc(fn (CampaignAllocation $a) => $a->campaign?->annee_n1)->unique('user_id')
            ->mapWithKeys(fn (CampaignAllocation $a) => [$a->user_id => $a->categorie_ajustee]);

        return collect($signaux)
            ->map(function (array $liste, int $id) use ($federations, $categories) {
                $forts = count(array_filter($liste, fn (array $s) => $s['fort']));
                usort($liste, fn (array $a, array $b) => $b['fort'] <=> $a['fort']);

                return ['federation' => $federations[$id], 'categorie' => $categories->get($id), 'priorite' => $forts ? 'elevee' : 'surveiller',
                    'forts' => $forts, 'signaux' => $liste];
            })
            ->sort(fn (array $a, array $b) => [$a['forts'] ? 0 : 1, -$a['forts'], -count($a['signaux']), $a['federation']->federation_name]
                <=> [$b['forts'] ? 0 : 1, -$b['forts'], -count($b['signaux']), $b['federation']->federation_name])
            ->values();
    }

    /**
     * Justifications des programmes réaménagés validés (quitus délivré) des années données, par fédération :
     * [user_id => ['en_retard' => n, 'hors_delai' => [année => n], 'proches' => n, 'prochaine' => ?date]].
     * En retard : délai dépassé (fin réelle déclarée, sinon fin prévue au programme) sans transmission ;
     * hors délai : première transmission après le délai ; proche : date limite dans $joursEcheance jours au plus.
     */
    public static function etatJustifications(array $annees, int $joursEcheance, ?Collection $ids = null): array
    {
        $allocations = CampaignAllocation::with('campaign:id,annee_n1')->whereNotNull('quitus_delivered_at')
            ->whereHas('campaign', fn ($q) => $q->whereIn('annee_n1', $annees))
            ->when($ids, fn ($q) => $q->whereIn('user_id', $ids))->get()
            ->keyBy(fn (CampaignAllocation $a) => $a->user_id.'|'.$a->campaign->annee_n1);
        if ($allocations->isEmpty()) {
            return [];
        }
        $programmes = Report::where('type', 'programme_reamenage')->where('status', 'valide')->whereIn('year', $annees)
            ->whereIn('user_id', $allocations->pluck('user_id')->unique())->with('budgetLines.justification')->get();

        $aujourdhui = today();
        $etat = [];
        foreach ($programmes as $programme) {
            $allocation = $allocations->get($programme->user_id.'|'.$programme->year);
            if (! $allocation) {
                continue;
            }
            $jours = Delais::joursPour($allocation);
            $e = $etat[$programme->user_id] ?? ['en_retard' => 0, 'hors_delai' => [], 'proches' => 0, 'prochaine' => null];
            foreach ($programme->budgetLines as $ligne) {
                // Les emplacements vides du canevas ne sont pas des activités.
                if (blank($ligne->designation) && (float) $ligne->montant <= 0) {
                    continue;
                }
                $justification = $ligne->justification;
                $premiere = $justification?->first_submitted_at ?? $justification?->submitted_at;
                if ($premiere) {
                    $limite = Delais::limite($justification->date_fin, $jours);
                    if ($limite && $premiere->copy()->startOfDay()->gt($limite)) {
                        $e['hors_delai'][(int) $programme->year] = ($e['hors_delai'][(int) $programme->year] ?? 0) + 1;
                    }

                    continue;
                }
                $limite = Delais::limite($justification?->date_fin ?? $ligne->date_fin ?? $ligne->date, $jours);
                if (! $limite) {
                    continue;
                }
                if ($aujourdhui->gt($limite)) {
                    $e['en_retard']++;
                } elseif ($aujourdhui->diffInDays($limite, false) <= $joursEcheance) {
                    $e['proches']++;
                    $e['prochaine'] = $e['prochaine'] && $e['prochaine']->lte($limite) ? $e['prochaine'] : $limite;
                }
            }
            $etat[$programme->user_id] = $e;
        }

        return $etat;
    }

    /** Dernier exercice dont tous les délais de justification sont passés (fin d'année + délai en vigueur). */
    public static function dernierExerciceClos(): int
    {
        $an = (int) now()->year;

        return today()->gt(Delais::limite(Carbon::create($an - 1, 12, 31), Delais::justificationJours())) ? $an - 1 : $an - 2;
    }

    private static function partJustifiee(Collection $ids, int $seuil, callable $ajouter): void
    {
        $exercice = self::dernierExerciceClos();
        $allocations = CampaignAllocation::whereIn('user_id', $ids)->whereNotNull('quitus_delivered_at')->where('montant_final', '>', 0)
            ->whereHas('campaign', fn ($q) => $q->where('annee_n1', $exercice))->get();
        if ($allocations->isEmpty()) {
            return;
        }
        $justifie = FederationActivity::where('year', $exercice)->where('status', 'valide')->whereIn('user_id', $allocations->pluck('user_id'))
            ->selectRaw('user_id, SUM(montant) as total')->groupBy('user_id')->pluck('total', 'user_id');
        foreach ($allocations as $allocation) {
            $part = (float) $justifie->get($allocation->user_id, 0) / (float) $allocation->montant_final * 100;
            if ($part < $seuil) {
                $ajouter($allocation->user_id, 'Subvention '.$exercice.' justifiée à '.AnalyseBudgetaire::pct($part), true);
            }
        }
    }

    /** Documents (exercice précédent et suivants) et justifications pas encore validés, renvoyés $seuil fois ou plus. */
    private static function renvois(Collection $ids, int $seuil, int $an, callable $ajouter): void
    {
        $documents = Report::whereIn('user_id', $ids)->where('status', '!=', 'valide')->where('year', '>=', $an - 1)->get(['id', 'user_id', 'type', 'year'])->keyBy('id');
        $activites = FederationActivity::whereIn('user_id', $ids)->where('status', '!=', 'valide')->where('year', '>=', $an - 1)->get(['id', 'user_id', 'designation', 'year'])->keyBy('id');
        if ($documents->isEmpty() && $activites->isEmpty()) {
            return;
        }
        $rejets = ActivityLog::where('action', 'rejected')
            ->where(fn ($q) => $q->where(fn ($d) => $d->where('subject_type', 'document')->whereIn('subject_id', $documents->keys()))
                ->orWhere(fn ($a) => $a->where('subject_type', 'activite')->whereIn('subject_id', $activites->keys())))
            ->selectRaw('subject_type, subject_id, COUNT(*) as total')->groupBy('subject_type', 'subject_id')->get();

        $parFederation = [];
        foreach ($rejets as $rejet) {
            $fois = (int) $rejet->total;
            $sujet = $rejet->subject_type === 'document' ? $documents->get($rejet->subject_id) : $activites->get($rejet->subject_id);
            if ($fois < $seuil || ! $sujet) {
                continue;
            }
            $parFederation[$sujet->user_id][] = $rejet->subject_type === 'document'
                ? (self::DOCUMENTS[$sujet->type] ?? $sujet->typeLabel()).' '.$sujet->year.' renvoyé '.$fois.' fois'
                : 'Justification « '.Str::limit($sujet->designation ?: 'sans désignation', 32, '…', preserveWords: true).' » renvoyée '.$fois.' fois';
        }
        foreach ($parFederation as $id => $textes) {
            if (count($textes) > 2) {
                $ajouter($id, count($textes).' documents ou justifications renvoyés '.$seuil.' fois ou plus', true);
            } else {
                foreach ($textes as $texte) {
                    $ajouter($id, $texte, true);
                }
            }
        }
    }

    /** Score de la dernière campagne notée (pondération validée) comparé à la précédente. */
    private static function scores(Collection $ids, int $seuil, callable $ajouter): void
    {
        $campagnes = Campaign::where(fn ($q) => $q->where('etape', '>=', 5)->orWhere('statut', 'termine'))->orderByDesc('annee_n1')->take(2)->get();
        if ($campagnes->count() < 2) {
            return;
        }
        [$recente, $precedente] = [$campagnes[0], $campagnes[1]];
        $parFederation = CampaignAllocation::whereIn('campaign_id', [$recente->id, $precedente->id])->whereIn('user_id', $ids)->where('score_total', '>', 0)->get()->groupBy('user_id');
        $valide = fn (?string $c) => $c && $c !== 'NON_CLASSEE';
        foreach ($parFederation as $id => $allocations) {
            $nouvelle = $allocations->firstWhere('campaign_id', $recente->id);
            $ancienne = $allocations->firstWhere('campaign_id', $precedente->id);
            if (! $nouvelle || ! $ancienne) {
                continue;
            }
            $baisse = (float) $ancienne->score_total - (float) $nouvelle->score_total;
            if ($baisse >= $seuil) {
                $categories = $valide($ancienne->categorie_ajustee) && $valide($nouvelle->categorie_ajustee) && $ancienne->categorie_ajustee !== $nouvelle->categorie_ajustee
                    ? ' ('.$ancienne->categorie_ajustee.' → '.$nouvelle->categorie_ajustee.')' : '';
                $ajouter((int) $id, 'Score '.$recente->annee_n1.' : −'.EvolutionFederation::nb($baisse).' points'.$categories, false);
            }
        }
    }

    /** Programme non transmis (ou à corriger) alors que sa session de dépôt ferme dans $jours jours au plus. */
    private static function depots(Collection $ids, int $jours, callable $ajouter): void
    {
        $sessions = SessionDepot::whereIn('type', PeriodeSaisie::PAR_SESSION)->whereDate('ouvre_le', '<=', today())->whereDate('ferme_le', '>=', today())->get()
            ->filter(fn (SessionDepot $s) => today()->diffInDays($s->ferme_le, false) <= $jours);
        foreach ($sessions as $session) {
            // Budgétisé : toutes les fédérations actives ; réaménagé : celles qui ont obtenu une subvention.
            $attendues = $session->type === PeriodeSaisie::PROGRAMME_BUDGETISE ? $ids
                : CampaignAllocation::where('montant_final', '>', 0)->whereHas('campaign', fn ($q) => $q->where('annee_n1', $session->annee))->whereIn('user_id', $ids)->pluck('user_id');
            $statuts = Report::where('type', $session->type)->where('year', $session->annee)->whereIn('user_id', $attendues)->pluck('status', 'user_id');
            foreach ($attendues as $id) {
                $statut = $statuts->get($id);
                if (in_array($statut, ['soumis', 'valide'], true)) {
                    continue;
                }
                $ajouter((int) $id, PeriodeSaisie::LIBELLES[$session->type].' '.$session->annee.($statut === 'rejete' ? ' à corriger' : ' non transmis')
                    .' · clôture le '.$session->ferme_le->format('d/m/Y'), false);
            }
        }
    }

    public static function pluriel(int $n, string $singulier, string $pluriel): string
    {
        return $n.' '.($n > 1 ? $pluriel : $singulier);
    }
}
