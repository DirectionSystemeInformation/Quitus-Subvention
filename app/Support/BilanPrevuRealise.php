<?php

namespace App\Support;

use App\Models\BudgetLine;
use App\Models\FederationActivity;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Bilan prévu / réalisé d'une année : chaque activité du programme réaménagé
 * validé (le prévu, quitus délivré) face à sa justification (le réalisé), plus
 * les activités validées hors programme. Seul le réalisé validé par la DGF
 * entre dans les taux ; une justification en contrôle est signalée à part.
 */
final class BilanPrevuRealise
{
    /**
     * @param  Collection<int, array{ligne: BudgetLine, justification: ?FederationActivity, etat: array, prevu: float, realise: ?float, ecart: ?float, periode: ?string}>  $lignes
     * @param  Collection<int, FederationActivity>  $horsProgramme
     */
    private function __construct(
        public readonly int $annee,
        public readonly ProgrammeAJustifier $programme,
        public readonly Collection $lignes,
        public readonly Collection $horsProgramme,
        /** Total du programme budgétisé de l'année (demande initiale), s'il existe. */
        public readonly ?float $budgetiseInitial,
    ) {}

    public static function pour(User $federation, int $annee): ?self
    {
        $programme = ProgrammeAJustifier::pour($federation, $annee);
        if (! $programme) {
            return null;
        }

        $lignes = $programme->lignes->map(function (BudgetLine $ligne) use ($programme) {
            $justification = $ligne->justification;
            $prevu = (float) $ligne->montant;
            $realise = $justification?->status === 'valide' ? (float) $justification->montant : null;

            return [
                'ligne' => $ligne,
                'justification' => $justification,
                'etat' => $programme->etat($ligne),
                'prevu' => $prevu,
                'realise' => $realise,
                'ecart' => $realise !== null ? $realise - $prevu : null,
                'periode' => self::periode($justification),
            ];
        });

        $horsProgramme = FederationActivity::where('user_id', $federation->id)->where('year', $annee)
            ->where('status', 'valide')->whereNull('programme_line_id')->orderBy('date_debut')->get();

        $budgetise = $federation->reports()->where('type', 'programme_budgetise')->where('year', $annee)
            ->whereIn('status', ['soumis', 'valide'])->withSum('budgetLines', 'montant')->first();

        return new self($annee, $programme, $lignes, $horsProgramme, $budgetise ? (float) $budgetise->budget_lines_sum_montant : null);
    }

    /** Période réelle déclarée d'une justification (« 10/09/2026 – 12/09/2026 »). */
    private static function periode(?FederationActivity $activite): ?string
    {
        $debut = $activite?->date_debut;
        $fin = $activite?->date_fin;
        if (! $debut && ! $fin) {
            return null;
        }
        if (! $debut || ! $fin || $debut->isSameDay($fin)) {
            return ($debut ?? $fin)->format('d/m/Y');
        }

        return $debut->format('d/m/Y').' – '.$fin->format('d/m/Y');
    }

    public function nombrePrevues(): int
    {
        return $this->lignes->count();
    }

    public function nombreRealisees(): int
    {
        return $this->lignes->whereNotNull('realise')->count();
    }

    public function nombreEnControle(): int
    {
        return $this->lignes->filter(fn ($l) => $l['justification']?->status === 'soumis')->count();
    }

    public function nombreRestantes(): int
    {
        return $this->nombrePrevues() - $this->nombreRealisees() - $this->nombreEnControle();
    }

    public function prevu(): float
    {
        return (float) $this->lignes->sum('prevu');
    }

    /** Réalisé validé sur les activités du programme. */
    public function realise(): float
    {
        return (float) $this->lignes->sum(fn ($l) => $l['realise'] ?? 0);
    }

    /** Prévu des seules activités réalisées : base de l'écart. */
    public function prevuDesRealisees(): float
    {
        return (float) $this->lignes->whereNotNull('realise')->sum('prevu');
    }

    public function ecart(): float
    {
        return $this->realise() - $this->prevuDesRealisees();
    }

    public function horsProgrammeMontant(): float
    {
        return (float) $this->horsProgramme->sum('montant');
    }

    /** Activités réalisées (validées) / activités prévues, en %. */
    public function tauxRealisation(): ?float
    {
        return $this->nombrePrevues() > 0 ? round($this->nombreRealisees() / $this->nombrePrevues() * 100, 1) : null;
    }

    /** Réalisé validé / prévu au programme, en %. */
    public function tauxExecution(): ?float
    {
        return $this->prevu() > 0 ? round($this->realise() / $this->prevu() * 100, 1) : null;
    }
}
