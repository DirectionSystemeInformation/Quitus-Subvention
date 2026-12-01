<?php

namespace App\Support;

use App\Models\OuvertureSaisie;
use App\Models\SessionDepot;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Années pour lesquelles une fédération peut saisir.
 *
 * Programmes budgétisé et réaménagé : chacun ne se saisit que pendant une session
 * de dépôt ouverte, fixée par la DSHN pour l'année du programme (voir Delais).
 * Sans session ouverte, la saisie est fermée, sauf ouverture exceptionnelle de
 * l'administration.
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

    /** Saisies ouvertes seulement pendant une session de dépôt. */
    public const PAR_SESSION = [self::PROGRAMME_BUDGETISE, self::PROGRAMME_REAMENAGE];

    public static function parSession(string $type): bool
    {
        return in_array($type, self::PAR_SESSION, true);
    }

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
     * Ouverte sans ouverture exceptionnelle : un programme seulement pendant sa
     * session de dépôt ; les autres saisies, l'année de droit.
     */
    public static function ouverteDeDroit(string $type, int $year): bool
    {
        if (self::parSession($type)) {
            return (bool) Delais::session($type, $year)?->estOuverte();
        }

        return $year === self::anneeDeDroit($type);
    }

    /** Session de dépôt ouverte aujourd'hui (la plus récente), sinon la prochaine à venir. */
    public static function sessionCourante(string $type = self::PROGRAMME_BUDGETISE): ?SessionDepot
    {
        return SessionDepot::where('type', $type)
            ->whereDate('ferme_le', '>=', today())
            ->orderByRaw('CASE WHEN ouvre_le <= ? THEN 0 ELSE 1 END', [today()->toDateString()])
            ->orderBy('ouvre_le')
            ->first();
    }

    /** Année proposée par défaut : celle de la session de dépôt en cours ou à venir, sinon l'année de droit. */
    public static function anneeProposee(string $type): int
    {
        if (self::parSession($type) && ($session = self::sessionCourante($type))) {
            return $session->annee;
        }

        return self::anneeDeDroit($type);
    }

    /** @return Collection<int, int> années ouvertes, la plus récente d'abord */
    public static function anneesOuvertes(User $federation, string $type): Collection
    {
        $ouvertures = self::ouvertures($federation, $type)->pluck('year')->map(fn ($year) => (int) $year);
        $sessions = self::parSession($type)
            ? SessionDepot::where('type', $type)->whereDate('ouvre_le', '<=', today())->whereDate('ferme_le', '>=', today())->pluck('annee')
            : collect([self::anneeDeDroit($type)]);

        return $sessions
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
        if (self::parSession($type)) {
            $libelle = mb_strtolower(self::LIBELLES[$type]);
            $session = Delais::session($type, (int) $year);

            return $session
                ? 'La session de dépôt du '.$libelle.' '.$year.' '.$session->etat().'. En dehors de la session, contactez l’administration pour une ouverture exceptionnelle.'
                : 'Aucune session de dépôt n’est ouverte pour le '.$libelle.' '.$year.' : la saisie ouvrira aux dates fixées par la DSHN.';
        }

        return 'La saisie « '.self::LIBELLES[$type].' » '.$year.' est close : seule l’année '
            .self::anneeDeDroit($type).' est ouverte. Contactez l’administration pour une ouverture exceptionnelle.';
    }
}
