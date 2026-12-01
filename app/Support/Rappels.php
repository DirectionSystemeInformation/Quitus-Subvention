<?php

namespace App\Support;

use App\Models\BudgetLine;
use App\Models\CampaignAllocation;
use App\Models\RappelEnvoye;
use App\Models\SessionDepot;
use App\Models\User;
use App\Notifications\AvisPlateforme;
use Illuminate\Support\Collection;

/**
 * Rappels automatiques, lancés chaque matin (commande « avis:rappels ») :
 *
 * - justification : une activité dont la fin réelle est déclarée mais dont les
 *   pièces ne sont pas encore transmises reçoit un rappel 7 jours avant la date
 *   limite (fin réelle + délai du quitus), puis la veille ; une activité jamais
 *   justifiée dont la fin prévue + délai est dépassée reçoit un rappel unique ;
 * - session de dépôt : le jour de son ouverture, puis 7 jours avant et la veille
 *   de sa clôture, pour les fédérations qui n'ont pas encore transmis.
 *
 * Les rappels d'une même fédération sont regroupés en un avis ; chacun n'est
 * envoyé qu'une fois (table rappels_envoyes).
 */
final class Rappels
{
    /** @return array{justification: int, session: int} nombre d'avis envoyés */
    public static function envoyer(bool $simuler = false): array
    {
        return [
            'justification' => self::justifications($simuler),
            'session' => self::sessions($simuler),
        ];
    }

    /** Seuil atteint (7, puis 1 jour avant l'échéance) ; null si l'échéance est plus lointaine. */
    private static function seuil(int $jours): ?int
    {
        foreach (collect(config('avis.rappels_jours', [7, 1]))->sort()->values() as $seuil) {
            if ($jours <= $seuil) {
                return (int) $seuil;
            }
        }

        return null;
    }

    /** Clés à marquer : le seuil atteint et les seuils plus lointains (inutiles ensuite). */
    private static function cles(string $prefixe, int $seuil): array
    {
        return collect(config('avis.rappels_jours', [7, 1]))->filter(fn ($s) => $s >= $seuil)
            ->map(fn ($s) => $prefixe.':j'.$s)->values()->all();
    }

    // ---------------------------------------------------------------- Justifications

    private static function justifications(bool $simuler): int
    {
        $envoyes = 0;
        $federations = User::where('role', 'federation')->where('status', 'active')
            ->whereIn('id', CampaignAllocation::whereNotNull('quitus_delivered_at')->select('user_id'))
            ->get();

        foreach ($federations as $federation) {
            $echeances = collect();   // [ligne, limite, jours, cles]
            $nonJustifiees = collect(); // [ligne, cle]
            foreach (ProgrammeAJustifier::tous($federation) as $programme) {
                foreach ($programme->lignes as $ligne) {
                    $justification = $ligne->justification;
                    if ($justification?->first_submitted_at ?? $justification?->submitted_at) {
                        continue; // déjà transmise : plus de date limite à rappeler
                    }
                    $limite = $programme->limite($justification);
                    if ($limite) {
                        $jours = (int) today()->diffInDays($limite, false);
                        $seuil = $jours >= 0 ? self::seuil($jours) : null;
                        $prefixe = 'justif:'.$ligne->id.':'.$limite->format('Ymd');
                        if ($seuil !== null && ! RappelEnvoye::dejaEnvoye($prefixe.':j'.$seuil)) {
                            $echeances->push(['ligne' => $ligne, 'limite' => $limite, 'jours' => $jours, 'cles' => self::cles($prefixe, $seuil)]);
                        }
                    } elseif ($programme->finPrevueDepassee($ligne) && ! RappelEnvoye::dejaEnvoye('justif:'.$ligne->id.':fin-prevue')) {
                        $nonJustifiees->push(['ligne' => $ligne, 'cle' => 'justif:'.$ligne->id.':fin-prevue', 'annee' => $programme->annee]);
                    }
                }
            }

            if ($echeances->isNotEmpty()) {
                $envoyes += self::avisEcheances($federation, $echeances->sortBy('limite')->values(), $simuler);
            }
            if ($nonJustifiees->isNotEmpty()) {
                $envoyes += self::avisNonJustifiees($federation, $nonJustifiees, $simuler);
            }
        }

        return $envoyes;
    }

    private static function designation(BudgetLine $ligne): string
    {
        return $ligne->justification?->designation ?: ($ligne->designation ?: $ligne->sous_axe_label);
    }

    private static function avisEcheances(User $federation, Collection $echeances, bool $simuler): int
    {
        $premiere = $echeances->first();
        $nombre = $echeances->count();
        $quand = Avis::quand($premiere['jours']).', le '.$premiere['limite']->format('d/m/Y');
        if (! $simuler) {
            Avis::envoyer($federation, new AvisPlateforme(
                'rappel',
                'Pièces justificatives attendues',
                $nombre === 1
                    ? 'Une activité attend encore ses pièces justificatives : le délai de dépôt expire '.$quand.'.'
                    : $nombre.' activités attendent encore leurs pièces justificatives : le premier délai expire '.$quand.'.',
                $nombre === 1 ? route('activities.show', $premiere['ligne']->justification) : route('activities.index'),
                $premiere['jours'] <= 1 ? 'alerte' : 'info',
                $echeances->map(fn ($e) => '« '.self::designation($e['ligne']).' » : au plus tard le '.$e['limite']->format('d/m/Y'))->all(),
            ));
            $echeances->each(fn ($e) => collect($e['cles'])->each(fn ($cle) => RappelEnvoye::marquer($cle, $federation->id)));
        }

        return 1;
    }

    private static function avisNonJustifiees(User $federation, Collection $lignes, bool $simuler): int
    {
        $nombre = $lignes->count();
        if (! $simuler) {
            Avis::envoyer($federation, new AvisPlateforme(
                'rappel',
                'Activités à justifier',
                $nombre === 1
                    ? 'La fin prévue d’une activité de votre programme réaménagé est dépassée et elle n’est pas encore justifiée.'
                    : 'La fin prévue de '.$nombre.' activités de votre programme réaménagé est dépassée et elles ne sont pas encore justifiées.',
                route('activities.index'),
                'alerte',
                $lignes->map(fn ($l) => '« '.self::designation($l['ligne']).' » ('.$l['annee'].'), prévue '.($l['ligne']->periode() ?? 'sans date'))->all(),
            ));
            $lignes->each(fn ($l) => RappelEnvoye::marquer($l['cle'], $federation->id));
        }

        return 1;
    }

    // ---------------------------------------------------------------- Sessions de dépôt

    private static function sessions(bool $simuler): int
    {
        $envoyes = 0;
        $sessions = SessionDepot::whereDate('ouvre_le', '<=', today())->whereDate('ferme_le', '>=', today())->get();
        foreach ($sessions as $session) {
            $libelle = Avis::libelle($session->type);
            $jours = (int) today()->diffInDays($session->ferme_le, false);
            $seuil = self::seuil($jours);
            $prefixeDates = 'session:'.$session->id.':'.$session->ouvre_le->format('Ymd').'-'.$session->ferme_le->format('Ymd');
            $url = route('documents.index', ['type' => $session->type, 'annee' => $session->annee]);

            foreach (Avis::federationsAttendues($session->type, $session->annee) as $federation) {
                $cleOuverture = Avis::cleOuverture($session, $federation);
                $prefixe = $prefixeDates.':cloture:'.$federation->id;
                $ouverture = ! RappelEnvoye::dejaEnvoye($cleOuverture);
                $cloture = $seuil !== null && ! RappelEnvoye::dejaEnvoye($prefixe.':j'.$seuil);
                if (! $ouverture && ! $cloture) {
                    continue;
                }

                $envoyes++;
                if ($simuler) {
                    continue;
                }
                Avis::envoyer($federation, new AvisPlateforme(
                    $ouverture ? 'session' : 'rappel',
                    $ouverture ? 'Session de dépôt ouverte : '.$libelle.' '.$session->annee : 'La session de dépôt ferme '.Avis::quand($jours),
                    $ouverture
                        ? "Vous pouvez saisir et transmettre votre {$libelle} {$session->annee} jusqu’au {$session->ferme_le->format('d/m/Y')}."
                        : "Votre {$libelle} {$session->annee} n’est pas encore transmis : la session de dépôt ferme ".Avis::quand($jours).", le {$session->ferme_le->format('d/m/Y')}.",
                    $url,
                    ! $ouverture && $jours <= 1 ? 'alerte' : 'info',
                ));
                RappelEnvoye::marquer($cleOuverture, $federation->id);
                if ($seuil !== null) {
                    collect(self::cles($prefixe, $seuil))->each(fn ($cle) => RappelEnvoye::marquer($cle, $federation->id));
                }
            }
        }

        return $envoyes;
    }
}
