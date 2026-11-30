<?php

namespace App\Support;

use App\Models\CampaignAllocation;
use App\Models\Parametre;
use App\Models\SessionDepot;
use Carbon\CarbonInterface;

/**
 * Délais paramétrés par la DSHN (page « Délais et sessions ») :
 * - dépôt des pièces justificatives : N jours après la fin réelle de l'activité,
 *   valeur figée sur chaque quitus au moment de sa délivrance ;
 * - session de dépôt du programme budgétisé d'une année (voir PeriodeSaisie).
 */
final class Delais
{
    public const JUSTIFICATION_JOURS = 'delai_justification_jours';

    public const JUSTIFICATION_JOURS_DEFAUT = 30;

    /** Délai en vigueur, appliqué aux quitus délivrés à partir de maintenant. */
    public static function justificationJours(): int
    {
        return max(0, (int) Parametre::valeur(self::JUSTIFICATION_JOURS, (string) self::JUSTIFICATION_JOURS_DEFAUT));
    }

    /** Délai d'un quitus : celui figé à sa délivrance, à défaut le délai en vigueur. */
    public static function joursPour(?CampaignAllocation $allocation): int
    {
        return $allocation?->delai_justification_jours ?? self::justificationJours();
    }

    /** Date limite de dépôt des justificatifs d'une activité terminée le $fin. */
    public static function limite(?CarbonInterface $fin, int $jours): ?CarbonInterface
    {
        return $fin?->copy()->startOfDay()->addDays($jours);
    }

    public static function sessionProgramme(int $annee): ?SessionDepot
    {
        return SessionDepot::where('type', PeriodeSaisie::PROGRAMME_BUDGETISE)->where('annee', $annee)->first();
    }

    /** « 30 jours après la fin de l'activité » */
    public static function libelle(int $jours): string
    {
        return $jours.' jour'.($jours > 1 ? 's' : '').' après la fin de l’activité';
    }
}
