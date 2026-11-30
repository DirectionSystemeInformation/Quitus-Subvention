<?php

namespace App\Support;

use App\Models\OuvertureSaisie;
use App\Models\SessionDepot;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Années pour lesquelles une fédération peut saisir.
 *
 * Programmes budgétisé et réaménagé : de droit l'année N+1 ; toute autre année
 * n'est ouverte que par une ouverture exceptionnelle de l'administration.
 * Programme budgétisé : si la DSHN a fixé une session de dépôt pour une année
 * (voir Delais), c'est elle qui ouvre et ferme la saisie de cette année.
 *
 * Justification des activités : le dépôt suit le quitus (voir ProgrammeAJustifier),
 * ouvert jusqu'au délai fixé pour chaque activité. Une ouverture « activités »
 * de l'année Y, accordée par la DSHN ou l'administration, rouvre le dépôt du
 * programme réaménagé Y après ce délai. Les activités déclarées avant cette
 * règle suivent encore l'année en cours.
 */
final class PeriodeSaisie
{
    public const ACTIVITES = 'activites';

    public const PROGRAMME_BUDGETISE = 'programme_budgetise';

    public const PROGRAMME_REAMENAGE = 'programme_reamenage';

    public const LIBELLES = [
        self::ACTIVITES => 'Justification des activités',
        self::PROGRAMME_BUDGETISE => 'Programme budgétisé',
        self::PROGRAMME_REAMENAGE => 'Programme réaménagé',
    ];

    public static function anneeDeDroit(string $type): int
    {
        return $type === self::ACTIVITES ? (int) now()->year : (int) now()->year + 1;
    }

    /** Ouvertures exceptionnelles en cours pour cette fédération et ce type. */
    public static function ouvertures(User $federation, string $type): Collection
    {
        return OuvertureSaisie::active()
            ->where('user_id', $federation->id)
            ->where('type', $type)
            ->orderByDesc('year')
            ->get();
    }

    /**
     * Ouverte sans ouverture exceptionnelle : pendant sa session de dépôt si la DSHN
     * en a fixé une (programme budgétisé), sinon l'année de droit.
     */
    public static function ouverteDeDroit(string $type, int $year): bool
    {
        $session = $type === self::PROGRAMME_BUDGETISE ? Delais::sessionProgramme($year) : null;

        return $session ? $session->estOuverte() : $year === self::anneeDeDroit($type);
    }

    /** @return Collection<int, int> années ouvertes, la plus récente d'abord */
    public static function anneesOuvertes(User $federation, string $type): Collection
    {
        $ouvertures = self::ouvertures($federation, $type)->pluck('year')->map(fn ($year) => (int) $year);
        $sessions = $type === self::PROGRAMME_BUDGETISE
            ? SessionDepot::where('type', $type)->whereDate('ouvre_le', '<=', today())->whereDate('ferme_le', '>=', today())->pluck('annee')
            : collect();

        return collect([self::anneeDeDroit($type)])
            ->merge($sessions)
            ->map(fn ($year) => (int) $year)
            ->filter(fn (int $year) => self::ouverteDeDroit($type, $year))
            ->merge($ouvertures)
            ->unique()
            ->sortDesc()
            ->values();
    }

    public static function estOuverte(User $federation, string $type, int|string|null $year): bool
    {
        return $year !== null && self::anneesOuvertes($federation, $type)->contains((int) $year);
    }

    public static function messageFerme(string $type, int|string $year): string
    {
        $session = $type === self::PROGRAMME_BUDGETISE ? Delais::sessionProgramme((int) $year) : null;
        if ($session) {
            return 'La session de dépôt du programme budgétisé '.$year.' '.$session->etat()
                .'. En dehors de la session, contactez l’administration pour une ouverture exceptionnelle.';
        }

        return 'La saisie « '.self::LIBELLES[$type].' » '.$year.' est close : seule l’année '
            .self::anneeDeDroit($type).' est ouverte. Contactez l’administration pour une ouverture exceptionnelle.';
    }
}
