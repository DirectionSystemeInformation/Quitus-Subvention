<?php

namespace App\Support;

use App\Models\BudgetLine;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\OuvertureSaisie;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Activités qu'une fédération doit justifier auprès de la DGF : celles de son
 * programme réaménagé validé, une fois le quitus délivré. Chacune se justifie
 * une seule fois.
 *
 * Le dépôt est ouvert dès la délivrance du quitus et jusqu'au délai fixé pour
 * l'activité sur le quitus. Passé ce délai, seule une réouverture accordée
 * par la DSHN ou l'administration (ouverture « activités » de l'année du
 * programme) permet de déposer. Une justification transmise dans le délai
 * reste corrigeable si la DGF la rejette après.
 */
final class ProgrammeAJustifier
{
    private function __construct(
        public readonly int $annee,
        public readonly Report $programme,
        public readonly CampaignAllocation $allocation,
        /** @var Collection<int, BudgetLine> lignes avec leur justification chargée */
        public readonly Collection $lignes,
        /** Réouverture en cours après le délai, s'il y en a une. */
        public readonly ?OuvertureSaisie $reouverture,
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
            ->each(fn (BudgetLine $ligne) => $ligne->setRelation('report', $programme))
            ->values();

        $reouverture = PeriodeSaisie::ouvertures($federation, PeriodeSaisie::ACTIVITES)->firstWhere('year', $annee);

        return new self($annee, $programme, $allocation, $lignes, $reouverture);
    }

    /** Tous les programmes réaménagés dont le quitus est délivré, le plus récent d'abord. */
    public static function tous(User $federation): Collection
    {
        return CampaignAllocation::where('user_id', $federation->id)
            ->whereNotNull('quitus_delivered_at')
            ->with('campaign:id,annee_n1')
            ->get()
            ->pluck('campaign.annee_n1')
            ->filter()
            ->map(fn ($annee) => (int) $annee)
            ->unique()
            ->sortDesc()
            ->map(fn (int $annee) => self::pour($federation, $annee))
            ->filter()
            ->values();
    }

    /** Programmes à présenter à la fédération : ceux encore en cours, et celui de l'année. */
    public static function aJustifier(User $federation): Collection
    {
        return self::tous($federation)
            ->reject(fn (self $programme) => $programme->annee < now()->year && $programme->estTermine())
            ->values();
    }

    /**
     * Ligne d'un programme de cette fédération (quitus délivré), avec son programme.
     *
     * @return array{0: self, 1: BudgetLine}|null
     */
    public static function trouver(User $federation, int|string|null $ligneId): ?array
    {
        if (! $ligneId) {
            return null;
        }

        $ligne = BudgetLine::with('report')->find((int) $ligneId);
        if (! $ligne || ! $ligne->report || $ligne->report->user_id !== $federation->id) {
            return null;
        }

        $programme = self::pour($federation, (int) $ligne->report->year);
        $ligne = $programme?->lignes->firstWhere('id', $ligne->id);

        return $ligne ? [$programme, $ligne] : null;
    }

    public function nombreJustifiees(): int
    {
        return $this->lignes->filter(fn (BudgetLine $ligne) => $ligne->justification?->status === 'valide')->count();
    }

    public function estTermine(): bool
    {
        return $this->lignes->isNotEmpty() && $this->nombreJustifiees() === $this->lignes->count();
    }

    /** Le délai fixé sur le quitus pour cette activité est-il passé ? */
    public static function delaiDepasse(BudgetLine $ligne): bool
    {
        return $ligne->delai_justification !== null && today()->gt($ligne->delai_justification);
    }

    /** Justification transmise une première fois au plus tard le jour du délai. */
    public static function transmiseDansLeDelai(BudgetLine $ligne, ?FederationActivity $justification): bool
    {
        $premiere = $justification?->first_submitted_at ?? $justification?->submitted_at;

        return $premiere !== null && ($ligne->delai_justification === null || $premiere->copy()->startOfDay()->lte($ligne->delai_justification));
    }

    /**
     * La fédération peut-elle déposer, compléter ou corriger la justification de cette ligne ?
     * Oui jusqu'au délai ; après, si la première transmission était dans le délai
     * (correction après rejet, ajout de pièces) ou si le dépôt a été rouvert.
     */
    public function depotOuvert(BudgetLine $ligne): bool
    {
        return ! self::delaiDepasse($ligne)
            || self::transmiseDansLeDelai($ligne, $ligne->justification)
            || $this->reouverture !== null;
    }

    /** Message affiché quand le dépôt est fermé. */
    public static function messageFerme(BudgetLine $ligne): string
    {
        return 'Le délai de justification de cette activité a expiré le '.$ligne->delai_justification?->format('d/m/Y')
            .' : seule la DSHN peut rouvrir le dépôt.';
    }

    /**
     * État d'une ligne du programme pour l'affichage : code, libellé, ton, retard,
     * délai proche, dépôt ouvert et réouverture en cours.
     * En retard : délai dépassé sans transmission, ou première transmission après le délai.
     */
    public function etat(BudgetLine $ligne): array
    {
        $justification = $ligne->justification;
        $delai = $ligne->delai_justification;
        $transmise = $justification?->first_submitted_at ?? $justification?->submitted_at;

        $retard = $delai !== null && ($transmise ? ! self::transmiseDansLeDelai($ligne, $justification) : self::delaiDepasse($ligne));
        $ouvert = $this->depotOuvert($ligne);
        $rouvert = $ouvert && self::delaiDepasse($ligne) && ! self::transmiseDansLeDelai($ligne, $justification);

        [$code, $libelle, $ton] = match (true) {
            $justification?->status === 'valide' => ['valide', 'Validée', 'success'],
            $justification?->status === 'soumis' => ['soumis', 'Transmise à la DGF', 'info'],
            ! $ouvert => ['ferme', 'Dépôt fermé', 'danger'],
            $justification?->status === 'rejete' => ['rejete', 'À corriger', 'danger'],
            $justification?->status === 'brouillon' => ['brouillon', 'Brouillon', 'neutral'],
            default => ['a_justifier', 'À justifier', 'neutral'],
        };

        // Délai proche : 15 jours ou moins et rien encore transmis.
        $proche = ! $retard && ! $transmise && $delai !== null && today()->diffInDays($delai, false) <= 15;

        return compact('code', 'libelle', 'ton', 'retard', 'proche', 'delai', 'ouvert', 'rouvert');
    }
}
