<?php

namespace App\Support;

use App\Models\SessionDepot;
use Carbon\CarbonInterface;

/**
 * Calendrier de dépôt affiché sur la page d'accueil : sessions des programmes budgétisé
 * et réaménagé (page « Délais et sessions » de la DSHN) et délai des pièces justificatives.
 * Se met à jour seul : aucune saisie propre à l'accueil.
 */
final class CalendrierDepot
{
    /**
     * @return array<int, array{titre: string, etat: string, puce: string, texte: string, detail: ?string, progression: ?int}>
     */
    public static function accueil(): array
    {
        $jours = Delais::justificationJours();

        return [
            self::session(PeriodeSaisie::PROGRAMME_BUDGETISE),
            self::session(PeriodeSaisie::PROGRAMME_REAMENAGE),
            [
                'titre' => 'Pièces justificatives', 'etat' => 'regle', 'puce' => 'Règle permanente',
                'texte' => $jours.' jour'.($jours > 1 ? 's' : '').' après la fin de chaque activité',
                'detail' => 'Déposées depuis votre espace, vérifiées par la DGF', 'progression' => null,
            ],
        ];
    }

    /** Session ouverte ou à venir la plus proche ; à défaut, la dernière close. */
    private static function session(string $type): array
    {
        $libelle = PeriodeSaisie::LIBELLES[$type];
        $session = SessionDepot::where('type', $type)->whereDate('ferme_le', '>=', today())->orderBy('ouvre_le')->first()
            ?? SessionDepot::where('type', $type)->orderByDesc('ferme_le')->first();

        if (! $session) {
            return ['titre' => $libelle, 'etat' => 'annonce', 'puce' => 'À annoncer', 'texte' => 'Dates fixées prochainement par la DSHN', 'detail' => null, 'progression' => null];
        }

        $titre = $libelle.' '.$session->annee;
        if ($session->estOuverte()) {
            $restants = (int) today()->diffInDays($session->ferme_le);
            $duree = max(1, (int) $session->ouvre_le->diffInDays($session->ferme_le));

            return [
                'titre' => $titre, 'etat' => 'ouvert', 'puce' => 'Ouvert', 'texte' => 'Jusqu’au '.self::date($session->ferme_le),
                'detail' => $restants === 0 ? 'Dernier jour aujourd’hui' : $restants.' jour'.($restants > 1 ? 's' : '').' restant'.($restants > 1 ? 's' : ''),
                'progression' => (int) round(min(1, (int) $session->ouvre_le->diffInDays(today()) / $duree) * 100),
            ];
        }
        if ($session->estAVenir()) {
            return ['titre' => $titre, 'etat' => 'a-venir', 'puce' => 'À venir', 'texte' => 'Ouvre le '.self::date($session->ouvre_le),
                'detail' => 'Jusqu’au '.self::date($session->ferme_le), 'progression' => null];
        }

        return ['titre' => $titre, 'etat' => 'ferme', 'puce' => 'Fermé', 'texte' => 'Clos depuis le '.self::date($session->ferme_le),
            'detail' => 'Prochaine session annoncée par la DSHN', 'progression' => null];
    }

    /** « 31 décembre 2026 », « 1er décembre 2026 » */
    public static function date(CarbonInterface $date): string
    {
        return ($date->day === 1 ? '1er' : $date->day).' '.$date->locale('fr')->translatedFormat('F Y');
    }
}
