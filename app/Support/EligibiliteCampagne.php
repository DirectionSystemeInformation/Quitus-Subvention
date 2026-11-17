<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Fédérations retenues pour une campagne N (pondération) : compte actif et
 * programme budgétisé N validé, plus le rapport d'activité N-1 validé si la
 * fédération a reçu un quitus N-1.
 *
 * Le rapport d'activité est constitué des activités du programme réaménagé
 * justifiées après le quitus (voir ProgrammeAJustifier). Une fédération sans
 * quitus N-1 (nouvelle, ou non financée l'année précédente) n'a donc rien à
 * justifier : elle entre dans la campagne avec son seul programme budgétisé.
 */
final class EligibiliteCampagne
{
    public static function rapportRequis(User $federation, int $anneeCampagne): bool
    {
        return $federation->campaignAllocations()
            ->whereNotNull('quitus_delivered_at')
            ->whereHas('campaign', fn ($query) => $query->where('annee_n1', $anneeCampagne - 1))
            ->exists();
    }

    /** @return Collection<int, User> */
    public static function federationsRetenues(int $anneeCampagne): Collection
    {
        return self::avecProgrammeValide($anneeCampagne)
            ->where(fn ($query) => $query
                ->whereHas('reports', self::rapportValide($anneeCampagne))
                ->orWhereDoesntHave('campaignAllocations', self::quitusPrecedent($anneeCampagne)))
            ->orderBy('federation_name')
            ->get();
    }

    /**
     * Aperçu avant la pondération : fédérations retenues, celles entrant sans
     * rapport (pas de quitus N-1) et celles qui attendent encore leur rapport validé.
     *
     * @return array{retenues: Collection<int, User>, sans_rapport: int, rapport_attendu: Collection<int, User>}
     */
    public static function apercu(int $anneeCampagne): array
    {
        $retenues = self::federationsRetenues($anneeCampagne);
        $avecRapport = self::avecProgrammeValide($anneeCampagne)->whereHas('reports', self::rapportValide($anneeCampagne))->pluck('id');

        return [
            'retenues' => $retenues,
            'sans_rapport' => $retenues->whereNotIn('id', $avecRapport)->count(),
            'rapport_attendu' => self::avecProgrammeValide($anneeCampagne)
                ->whereDoesntHave('reports', self::rapportValide($anneeCampagne))
                ->whereHas('campaignAllocations', self::quitusPrecedent($anneeCampagne))
                ->orderBy('federation_name')
                ->get(),
        ];
    }

    private static function avecProgrammeValide(int $anneeCampagne)
    {
        return User::where('role', 'federation')
            ->where('status', 'active')
            ->whereHas('reports', fn ($query) => $query->where('type', 'programme_budgetise')->where('year', $anneeCampagne)->where('status', 'valide'));
    }

    private static function rapportValide(int $anneeCampagne): \Closure
    {
        return fn ($query) => $query->where('type', 'rapport_activite')->where('year', $anneeCampagne - 1)->where('status', 'valide');
    }

    private static function quitusPrecedent(int $anneeCampagne): \Closure
    {
        return fn ($query) => $query->whereNotNull('quitus_delivered_at')
            ->whereHas('campaign', fn ($campagne) => $campagne->where('annee_n1', $anneeCampagne - 1));
    }
}
