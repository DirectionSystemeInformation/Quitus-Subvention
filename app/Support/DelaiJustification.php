<?php

namespace App\Support;

use App\Models\FederationActivity;
use App\Models\Parametre;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Délai de soumission des pièces justificatives d'une activité réalisée.
 *
 * Point de départ : la déclaration de l'activité (ou son rejet par la DGF, qui ouvre un nouveau
 * délai pour corriger). Durée : réglée par la DSHN, 1 mois par défaut.
 * Une activité soumise avec au moins une pièce, ou validée, est justifiée : le délai ne la concerne plus.
 */
final class DelaiJustification
{
    public const CLE = 'delai_justification_mois';

    public const DEFAUT_MOIS = 1;

    public const MAX_MOIS = 12;

    /** Seuil (en jours) à partir duquel l'échéance est signalée comme proche. */
    public const ALERTE_JOURS = 7;

    public static function mois(): int
    {
        return max(1, min(self::MAX_MOIS, (int) Parametre::valeur(self::CLE, self::DEFAUT_MOIS)));
    }

    public static function libelleDuree(?int $mois = null): string
    {
        $mois ??= self::mois();

        return $mois === 1 ? '1 mois' : "{$mois} mois";
    }

    public static function depart(FederationActivity $activite): Carbon
    {
        return ($activite->delai_depuis ?? $activite->created_at ?? now())->copy();
    }

    public static function echeance(FederationActivity $activite): Carbon
    {
        return self::depart($activite)->addMonthsNoOverflow(self::mois())->endOfDay();
    }

    public static function estJustifiee(FederationActivity $activite): bool
    {
        if ($activite->status === 'valide') {
            return true;
        }

        $aDesPieces = $activite->relationLoaded('documents')
            ? $activite->documents->isNotEmpty()
            : ($activite->documents_count ?? $activite->documents()->count()) > 0;

        return $activite->status === 'soumis' && $aDesPieces;
    }

    public static function estDepasse(FederationActivity $activite): bool
    {
        return ! self::estJustifiee($activite) && now()->greaterThan(self::echeance($activite));
    }

    /**
     * Résumé pour l'affichage : ['etat' => justifiee|depasse|proche|en_cours, 'echeance' => Carbon, 'jours' => int].
     */
    public static function etat(FederationActivity $activite): array
    {
        $echeance = self::echeance($activite);
        $jours = (int) now()->startOfDay()->diffInDays($echeance->copy()->startOfDay(), false);

        $etat = match (true) {
            self::estJustifiee($activite) => 'justifiee',
            now()->greaterThan($echeance) => 'depasse',
            $jours <= self::ALERTE_JOURS => 'proche',
            default => 'en_cours',
        };

        return ['etat' => $etat, 'echeance' => $echeance, 'jours' => $jours];
    }

    /**
     * Activités d'une fédération (toutes années) dont l'échéance approche ou est dépassée,
     * de la plus urgente à la moins urgente. Chaque élément : ['activite' => ..., 'delai' => etat()].
     *
     * @return array{proches: Collection, depasses: Collection}
     */
    public static function alertesFederation(User $federation): array
    {
        $suivi = FederationActivity::where('user_id', $federation->id)
            ->whereIn('status', ['brouillon', 'rejete', 'soumis'])->withCount('documents')->get()
            ->map(fn ($a) => ['activite' => $a, 'delai' => self::etat($a)])
            ->sortBy(fn ($s) => $s['delai']['echeance'])->values();

        return [
            'proches' => $suivi->where('delai.etat', 'proche')->values(),
            'depasses' => $suivi->where('delai.etat', 'depasse')->values(),
        ];
    }

    public static function messageDepasse(FederationActivity $activite): string
    {
        return 'Le délai de '.self::libelleDuree().' pour fournir les pièces justificatives de cette activité a expiré le '
            .self::echeance($activite)->format('d/m/Y').'. Contactez la DSHN si une régularisation est nécessaire.';
    }
}
