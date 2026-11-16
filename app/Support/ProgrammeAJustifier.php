<?php

namespace App\Support;

use App\Models\BudgetLine;
use App\Models\CampaignAllocation;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Activités qu'une fédération doit justifier auprès de la DGF : celles de son
 * programme réaménagé validé, une fois le quitus délivré. Chacune se justifie
 * une seule fois, avant le délai fixé sur le quitus.
 */
final class ProgrammeAJustifier
{
    private function __construct(
        public readonly int $annee,
        public readonly Report $programme,
        public readonly CampaignAllocation $allocation,
        /** @var Collection<int, BudgetLine> lignes avec leur justification chargée */
        public readonly Collection $lignes,
    ) {}

    /** Programme réaménagé validé de l'année, quitus délivré ; null sinon. */
    public static function pour(User $federation, int $annee): ?self
    {
        $allocation = CampaignAllocation::where('user_id', $federation->id)
            ->whereNotNull('quitus_delivered_at')
            ->whereHas('campaign', fn ($query) => $query->where('annee_n1', $annee))
            ->first();

        $programme = $allocation ? $federation->reports()
            ->where('type', 'programme_reamenage')
            ->where('year', $annee)
            ->where('status', 'valide')
            ->first() : null;

        if (! $programme) {
            return null;
        }

        // Les emplacements vides du canevas ne sont pas des activités (même règle que le quitus).
        $lignes = $programme->budgetLines()->with('justification')->orderBy('id')->get()
            ->filter(fn (BudgetLine $ligne) => filled($ligne->designation) || (float) $ligne->montant > 0)
            ->values();

        return new self($annee, $programme, $allocation, $lignes);
    }

    /** Programmes à justifier pour les années ouvertes à la saisie (année en cours, ouvertures exceptionnelles). */
    public static function ouverts(User $federation): Collection
    {
        return PeriodeSaisie::anneesOuvertes($federation, PeriodeSaisie::ACTIVITES)
            ->map(fn (int $annee) => self::pour($federation, $annee))
            ->filter()
            ->values();
    }

    /** Ligne que cette fédération peut justifier maintenant (programme ouvert, quitus délivré) ; null sinon. */
    public static function ligne(User $federation, int|string|null $ligneId): ?BudgetLine
    {
        if (! $ligneId) {
            return null;
        }

        foreach (self::ouverts($federation) as $programme) {
            if ($ligne = $programme->lignes->firstWhere('id', (int) $ligneId)) {
                return $ligne;
            }
        }

        return null;
    }

    public function nombreJustifiees(): int
    {
        return $this->lignes->filter(fn (BudgetLine $ligne) => $ligne->justification?->status === 'valide')->count();
    }

    /**
     * État d'une ligne du programme pour l'affichage : code, libellé, ton et retard.
     * En retard : délai dépassé sans transmission, ou transmise après le délai.
     */
    public static function etat(BudgetLine $ligne): array
    {
        $justification = $ligne->justification;
        $delai = $ligne->delai_justification;
        $transmiseLe = $justification?->submitted_at;

        $retard = $delai && (
            ($transmiseLe && $transmiseLe->copy()->startOfDay()->gt($delai))
            || (! $transmiseLe && today()->gt($delai))
        );

        [$code, $libelle, $ton] = match ($justification?->status) {
            null => ['a_justifier', 'À justifier', 'neutral'],
            'brouillon' => ['brouillon', 'Brouillon', 'neutral'],
            'soumis' => ['soumis', 'Transmise à la DGF', 'info'],
            'rejete' => ['rejete', 'À corriger', 'danger'],
            'valide' => ['valide', 'Validée', 'success'],
            default => ['a_justifier', 'À justifier', 'neutral'],
        };

        // Délai proche : moins de 15 jours et rien encore transmis.
        $proche = ! $retard && ! $transmiseLe && $delai && today()->diffInDays($delai, false) <= 15;

        return compact('code', 'libelle', 'ton', 'retard', 'proche', 'delai');
    }
}
