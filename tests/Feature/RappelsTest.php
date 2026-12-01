<?php

namespace Tests\Feature;

use App\Models\BudgetLine;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\Report;
use App\Models\SessionDepot;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Rappels du matin (commande « avis:rappels ») : délais de justification
 * (7 jours avant, puis la veille) et sessions de dépôt (ouverture, 7 jours
 * avant et veille de la clôture). Chaque rappel ne part qu'une fois.
 */
class RappelsTest extends TestCase
{
    private User $judo;

    /** Prévue du 01/12 au 05/12/2026 : à venir. */
    private BudgetLine $tournoi;

    /** Prévue du 20/08 au 25/08/2026 : fin prévue + 30 jours dépassée au 30/09. */
    private BudgetLine $stage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 9, 30)->setTime(7, 0));
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        (require database_path('migrations/2026_09_30_100000_add_delai_justification_to_budget_lines_table.php'))->up();
        Schema::table('federation_activities', function (Blueprint $table) {
            foreach (['date_debut', 'date_fin'] as $colonne) {
                if (! Schema::hasColumn('federation_activities', $colonne)) {
                    $table->date($colonne)->nullable();
                }
            }
            if (! Schema::hasColumn('federation_activities', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable();
            }
        });
        $this->judo = User::create(['name' => 'Judo', 'federation_name' => 'Fédération Burkinabè de Judo', 'email' => 'judo@example.test',
            'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);
    }

    /** Programme réaménagé 2026 validé, quitus délivré, délai de 30 jours. */
    private function programme(): void
    {
        $campagne = Campaign::create(['annee_n1' => 2026, 'etape' => 12, 'statut' => 'en_cours']);
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $this->judo->id, 'montant_final' => 500000, 'quitus_delivered_at' => now(), 'delai_justification_jours' => 30]);
        $programme = Report::create(['user_id' => $this->judo->id, 'type' => 'programme_reamenage', 'year' => 2026, 'status' => 'valide']);
        $ligne = fn (string $designation, string $debut, string $fin) => $programme->budgetLines()->create(['axe' => 'II', 'axe_label' => 'AXE-2', 'sous_axe_code' => 'II.3',
            'sous_axe_label' => 'Activités régionales', 'numero_ligne' => 1, 'designation' => $designation, 'montant' => 200000, 'date' => $debut, 'date_fin' => $fin]);
        $this->tournoi = $ligne('Tournoi régional', '2026-12-01', '2026-12-05');
        $this->stage = $ligne('Stage des arbitres', '2026-08-20', '2026-08-25');
    }

    private function brouillon(BudgetLine $ligne, string $fin, array $attributs = []): FederationActivity
    {
        return FederationActivity::create($attributs + ['user_id' => $this->judo->id, 'programme_line_id' => $ligne->id, 'year' => 2026, 'status' => 'brouillon',
            'designation' => $ligne->designation, 'axe' => 'II', 'axe_label' => 'AXE-2', 'sous_axe_code' => 'II.3', 'sous_axe_label' => 'Activités régionales',
            'montant' => 150000, 'date_debut' => $fin, 'date_fin' => $fin]);
    }

    private function avis(): array
    {
        return $this->judo->fresh()->notifications->map(fn ($n) => $n->data)->all();
    }

    private function rappels(): void
    {
        $this->artisan('avis:rappels')->assertSuccessful();
    }

    public function test_les_pieces_attendues_sont_rappelees_a_7_jours_puis_la_veille(): void
    {
        $this->programme();
        // Fin réelle déclarée le 07/09 : pièces à déposer au plus tard le 07/10, soit dans 7 jours.
        $activite = $this->brouillon($this->tournoi, '2026-09-07');
        // Le stage, jamais justifié, a dépassé sa fin prévue + 30 jours : rappel unique.

        $this->rappels();
        $avis = collect($this->avis())->keyBy('titre');
        $this->assertSame(['Activités à justifier', 'Pièces justificatives attendues'], $avis->keys()->sort()->values()->all());
        $echeance = $avis['Pièces justificatives attendues'];
        $this->assertSame('Une activité attend encore ses pièces justificatives : le délai de dépôt expire dans 7 jours, le 07/10/2026.', $echeance['message']);
        $this->assertSame(['« Tournoi régional » : au plus tard le 07/10/2026'], $echeance['details']);
        $this->assertSame(route('activities.show', $activite), $echeance['url']);
        $this->assertSame('info', $echeance['ton']);
        $this->assertSame(['« Stage des arbitres » (2026), prévue 20/08/2026 – 25/08/2026'], $avis['Activités à justifier']['details']);

        // Relancée le même jour ou le lendemain : rien de nouveau.
        $this->rappels();
        $this->travel(1)->days();
        $this->rappels();
        $this->assertCount(2, $this->avis());

        // La veille de l'échéance : second rappel, en alerte.
        $this->travelTo(now()->setDate(2026, 10, 6));
        $this->rappels();
        $this->rappels();
        $avis = $this->avis();
        $this->assertCount(3, $avis);
        $this->assertSame('Une activité attend encore ses pièces justificatives : le délai de dépôt expire demain, le 07/10/2026.', $avis[0]['message']);
        $this->assertSame('alerte', $avis[0]['ton']);
    }

    public function test_une_justification_transmise_ou_une_echeance_lointaine_ne_donne_pas_de_rappel(): void
    {
        $this->programme();
        // Transmise : plus de délai à rappeler.
        $this->brouillon($this->stage, '2026-09-07', ['status' => 'soumis', 'submitted_at' => now(), 'first_submitted_at' => now()]);
        // Échéance dans 25 jours (fin le 25/09).
        $this->brouillon($this->tournoi, '2026-09-25');

        $this->rappels();
        $this->assertSame([], $this->avis());

        // Premier rappel à 7 jours (le jour où l'échéance du 25/10 n'est plus qu'à 7 jours).
        $this->travelTo(now()->setDate(2026, 10, 18));
        $this->rappels();
        $this->assertSame(['« Tournoi régional » : au plus tard le 25/10/2026'], $this->avis()[0]['details']);
    }

    public function test_les_sessions_de_depot_sont_rappelees_a_l_ouverture_et_avant_la_cloture(): void
    {
        $boxe = User::create(['name' => 'Boxe', 'federation_name' => 'Fédération Burkinabè de Boxe', 'email' => 'boxe@example.test',
            'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);
        Report::create(['user_id' => $boxe->id, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'soumis']);
        SessionDepot::create(['type' => 'programme_budgetise', 'annee' => 2027, 'ouvre_le' => '2026-10-05', 'ferme_le' => '2026-10-20']);

        // Avant l'ouverture : rien.
        $this->rappels();
        $this->assertSame([], $this->avis());

        // Jour d'ouverture : la fédération qui n'a rien transmis est prévenue, pas la boxe.
        $this->travelTo(now()->setDate(2026, 10, 5));
        $this->rappels();
        $this->rappels();
        [$ouverture] = $this->avis();
        $this->assertSame('Session de dépôt ouverte : programme budgétisé 2027', $ouverture['titre']);
        $this->assertSame([], $boxe->fresh()->notifications->all());

        // 7 jours avant la clôture, puis la veille.
        $this->travelTo(now()->setDate(2026, 10, 13));
        $this->rappels();
        $this->assertSame('Votre programme budgétisé 2027 n’est pas encore transmis : la session de dépôt ferme dans 7 jours, le 20/10/2026.', $this->avis()[0]['message']);
        $this->travelTo(now()->setDate(2026, 10, 19));
        $this->rappels();
        $this->rappels();
        $avis = $this->avis();
        $this->assertCount(3, $avis);
        $this->assertSame('La session de dépôt ferme demain', $avis[0]['titre']);
        $this->assertSame('alerte', $avis[0]['ton']);

        // Une fois le programme transmis, plus de rappel.
        $this->travelTo(now()->setDate(2026, 10, 20));
        Report::create(['user_id' => $this->judo->id, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'soumis']);
        $this->rappels();
        $this->assertCount(3, $this->avis());
    }

    public function test_la_simulation_compte_sans_envoyer(): void
    {
        $this->programme();
        $this->brouillon($this->tournoi, '2026-09-07');

        $this->artisan('avis:rappels', ['--simuler' => true])
            ->expectsOutput('Simulation : 2 rappel(s) de justification, 0 rappel(s) de session.')
            ->assertSuccessful();
        $this->assertSame([], $this->avis());
    }
}
