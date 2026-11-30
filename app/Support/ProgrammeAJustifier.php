<?php

namespace App\Support;

use App\Models\BudgetLine;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\OuvertureSaisie;
use App\Models\Report;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Activités qu'une fédération doit justifier auprès de la DGF : celles de son
 * programme réaménagé validé, une fois le quitus délivré. Chacune se justifie
 * une seule fois.
 *
 * Le dépôt est ouvert dès la délivrance du quitus. Les pièces d'une activité
 * se déposent au plus tard N jours après sa fin réelle déclarée, N étant le
 * délai fixé par la DSHN et figé sur le quitus (voir Delais). Passé ce délai,
 * seule une réouverture accordée par la DSHN ou l'administration (ouverture
 * « activités » de l'année du programme) permet de transmettre. Une
 * justification transmise dans le délai reste corrigeable si la DGF la rejette après.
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

    /** Délai du quitus, en jours après la fin réelle de chaque activité. */
    public function jours(): int
    {
        return Delais::joursPour($this->allocation);
    }

    /** Délai applicable à une ligne de programme réaménagé (celui de son quitus). */
    public static function joursPourLigne(BudgetLine $ligne): int
    {
        $report = $ligne->report;
        $allocation = $report ? CampaignAllocation::where('user_id', $report->user_id)
            ->whereHas('campaign', fn ($query) => $query->where('annee_n1', $report->year))
            ->first() : null;

        return Delais::joursPour($allocation);
    }

    /** Date limite de dépôt : fin réelle déclarée + délai du quitus (null tant que la fin n'est pas déclarée). */
    public function limite(?FederationActivity $justification): ?CarbonInterface
    {
        return Delais::limite($justification?->date_fin, $this->jours());
    }

    public function delaiDepasse(BudgetLine $ligne): bool
    {
        $limite = $this->limite($ligne->justification);

        return $limite !== null && today()->gt($limite);
    }

    /** Première transmission au plus tard à la date limite (ou sans fin déclarée). */
    public function transmiseDansLeDelai(BudgetLine $ligne): bool
    {
        $justification = $ligne->justification;
        $premiere = $justification?->first_submitted_at ?? $justification?->submitted_at;
        if (! $premiere) {
            return false;
        }
        $limite = $this->limite($justification);

        return $limite === null || $premiere->copy()->startOfDay()->lte($limite);
    }

    /**
     * La fédération peut-elle compléter ou corriger la justification de cette ligne ?
     * Oui tant que le délai (fin réelle + N jours) court ; après, si la première
     * transmission était dans le délai (correction après rejet, ajout de pièces)
     * ou si la DSHN a rouvert le dépôt.
     */
    public function depotOuvert(BudgetLine $ligne): bool
    {
        return $this->reouverture !== null || $this->transmiseDansLeDelai($ligne) || ! $this->delaiDepasse($ligne);
    }

    /** Une activité terminée le $fin peut-elle encore être transmise aujourd'hui ? */
    public function finDansLeDelai(CarbonInterface $fin): bool
    {
        return $this->reouverture !== null || today()->lte(Delais::limite($fin, $this->jours()));
    }

    /** Message affiché quand le délai de dépôt est dépassé. */
    public function messageFerme(?CarbonInterface $fin): string
    {
        $limite = Delais::limite($fin, $this->jours());

        return 'Le délai de dépôt des justificatifs ('.Delais::libelle($this->jours()).')'
            .($limite ? ' a expiré le '.$limite->format('d/m/Y') : ' est dépassé').' : seule la DSHN peut rouvrir le dépôt.';
    }

    /** Fin prévue au programme dépassée de plus que le délai, sans transmission : alerte, pas un blocage. */
    public function finPrevueDepassee(BudgetLine $ligne): bool
    {
        if (in_array($ligne->justification?->status, ['soumis', 'valide'], true)) {
            return false;
        }
        $limite = Delais::limite($ligne->date_fin ?? $ligne->date, $this->jours());

        return $limite !== null && today()->gt($limite);
    }

    /**
     * État d'une ligne du programme pour l'affichage : code, libellé, ton, retard,
     * délai proche, date limite, dépôt ouvert, réouverture et fin prévue dépassée.
     * En retard : délai dépassé sans transmission, ou première transmission après le délai.
     */
    public function etat(BudgetLine $ligne): array
    {
        $justification = $ligne->justification;
        $limite = $this->limite($justification);
        $transmise = $justification?->first_submitted_at ?? $justification?->submitted_at;

        $retard = $transmise ? ! $this->transmiseDansLeDelai($ligne) : $this->delaiDepasse($ligne);
        $ouvert = $this->depotOuvert($ligne);
        $rouvert = $this->reouverture !== null && $this->delaiDepasse($ligne) && ! $this->transmiseDansLeDelai($ligne);
        $finPrevueDepassee = $this->finPrevueDepassee($ligne);

        [$code, $libelle, $ton] = match (true) {
            $justification?->status === 'valide' => ['valide', 'Validée', 'success'],
            $justification?->status === 'soumis' => ['soumis', 'Transmise à la DGF', 'info'],
            ! $ouvert => ['ferme', 'Dépôt fermé', 'danger'],
            $justification?->status === 'rejete' => ['rejete', 'À corriger', 'danger'],
            $justification?->status === 'brouillon' => ['brouillon', 'Brouillon', 'neutral'],
            default => ['a_justifier', 'À justifier', 'neutral'],
        };

        // Délai proche : 7 jours ou moins avant la limite, rien encore transmis.
        $proche = ! $retard && ! $transmise && $limite !== null && today()->diffInDays($limite, false) <= 7;
        $delai = $limite;

        return compact('code', 'libelle', 'ton', 'retard', 'proche', 'delai', 'ouvert', 'rouvert', 'finPrevueDepassee');
    }
}
