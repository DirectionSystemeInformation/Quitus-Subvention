<?php

namespace Tests\Feature;

use App\Models\BudgetLine;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Les activités à justifier auprès de la DGF sont celles du programme réaménagé
 * validé, une fois le quitus délivré : une justification par activité, montant
 * réalisé libre (écart visible par la DGF).
 */
class ProgrammeJustificationTest extends TestCase
{
    private User $federation;

    private BudgetLine $tournoi;

    private BudgetLine $stage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 9, 30));
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        (require database_path('migrations/2026_09_30_100000_add_delai_justification_to_budget_lines_table.php'))->up();
        // Le schéma de test simplifié précède la période et la date de soumission.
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

        $this->federation = $this->federation('Fédération Burkinabè de Judo');
        [$this->tournoi, $this->stage] = $this->programme($this->federation, 2026, true);
    }

    private function federation(string $nom): User
    {
        return User::create(['name' => $nom, 'email' => uniqid().'@example.test', 'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active', 'federation_name' => $nom]);
    }

    /** Programme réaménagé validé de l'année, avec ou sans quitus délivré. */
    private function programme(User $federation, int $annee, bool $quitusDelivre): array
    {
        $campagne = Campaign::firstOrCreate(['annee_n1' => $annee], ['etape' => 12, 'statut' => 'en_cours']);
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $federation->id, 'montant_final' => 500000, 'quitus_delivered_at' => $quitusDelivre ? now() : null]);
        $programme = Report::create(['user_id' => $federation->id, 'type' => 'programme_reamenage', 'year' => $annee, 'status' => 'valide']);
        $ligne = fn (string $designation, int $montant, string $delai) => $programme->budgetLines()->create([
            'axe' => 'II', 'axe_label' => 'Politique Nationale des Sports AXE-2 : Élite', 'sous_axe_code' => 'II.3', 'sous_axe_label' => 'Activités régionales',
            'numero_ligne' => 1, 'designation' => $designation, 'montant' => $montant, 'delai_justification' => $delai,
        ]);

        return [$ligne('Tournoi régional', 300000, '2026-12-15'), $ligne('Stage des arbitres', 200000, '2026-09-01')];
    }

    public function test_la_liste_presente_le_programme_a_justifier_avec_les_delais(): void
    {
        $this->actingAs($this->federation)->get(route('activities.index'))
            ->assertOk()
            ->assertSee('Programme réaménagé 2026 à justifier')
            ->assertSeeInOrder(['Tournoi régional', '300 000 FCFA', '15/12/2026', 'À justifier', 'Justifier'])
            ->assertSeeInOrder(['Stage des arbitres', '01/09/2026', 'Délai dépassé'])
            ->assertSee(route('activities.create', ['ligne' => $this->tournoi->id]), false)
            ->assertSee('1 en retard');
    }

    public function test_on_ne_justifie_qu_une_activite_du_programme(): void
    {
        $this->actingAs($this->federation);
        $this->get(route('activities.create'))->assertRedirect(route('activities.index'))->assertSessionHasErrors('ligne');

        // Ligne d'une autre fédération : refusée.
        [$autre] = $this->programme($this->federation('Fédération Burkinabè de Boxe'), 2026, true);
        $this->get(route('activities.create', ['ligne' => $autre->id]))->assertRedirect(route('activities.index'));
        $this->post(route('activities.store'), ['programme_line_id' => $autre->id, 'montant' => '1000'])->assertSessionHasErrors('ligne');
        $this->assertSame(0, FederationActivity::count());
    }

    public function test_la_justification_attend_le_quitus(): void
    {
        $sansQuitus = $this->federation('Fédération Burkinabè de Lutte');
        [$ligne] = $this->programme($sansQuitus, 2026, false);

        $this->actingAs($sansQuitus)->get(route('activities.index'))->assertOk()->assertSee('Aucune activité à justifier pour 2026');
        $this->post(route('activities.store'), ['programme_line_id' => $ligne->id, 'montant' => '1000'])->assertSessionHasErrors('ligne');
        $this->assertSame(0, FederationActivity::count());
    }

    public function test_la_justification_reprend_l_activite_du_programme_avec_un_montant_libre(): void
    {
        $this->actingAs($this->federation)->get(route('activities.create', ['ligne' => $this->tournoi->id]))
            ->assertOk()->assertSee('Tournoi régional')->assertSee('Prévu au programme : 300 000 FCFA');

        $this->post(route('activities.store'), ['programme_line_id' => $this->tournoi->id, 'montant' => '350 000', 'designation' => 'Autre intitulé'])
            ->assertSessionHasNoErrors();

        $activite = FederationActivity::firstOrFail();
        $this->assertSame($this->tournoi->id, $activite->programme_line_id);
        $this->assertSame('Tournoi régional', $activite->designation);
        $this->assertSame('II.3', $activite->sous_axe_code);
        $this->assertEquals(350000, (float) $activite->montant);
        $this->assertSame('brouillon', $activite->status);

        // Une seule justification par activité du programme.
        $this->post(route('activities.store'), ['programme_line_id' => $this->tournoi->id, 'montant' => '1000'])
            ->assertRedirect(route('activities.show', $activite));
        $this->assertSame(1, FederationActivity::count());
    }

    public function test_transmettre_exige_le_montant_realise(): void
    {
        $this->actingAs($this->federation)
            ->post(route('activities.store'), ['programme_line_id' => $this->stage->id, 'intent' => 'submit'])
            ->assertSessionHasErrors('montant');
        $this->assertSame(0, FederationActivity::count());
    }

    public function test_une_justification_rejetee_se_corrige_sans_quitter_le_programme(): void
    {
        $activite = FederationActivity::create([
            'user_id' => $this->federation->id, 'programme_line_id' => $this->tournoi->id, 'year' => 2026, 'status' => 'rejete',
            'designation' => 'Tournoi régional', 'axe' => 'II', 'axe_label' => 'Politique Nationale des Sports AXE-2 : Élite',
            'sous_axe_code' => 'II.3', 'sous_axe_label' => 'Activités régionales', 'montant' => 100000, 'rejection_reason' => 'Montant à revoir',
        ]);

        $this->actingAs($this->federation)->get(route('activities.edit', $activite))
            ->assertOk()->assertSee('Prévu au programme : 300 000 FCFA')->assertSee('value="100000.00"', false);

        $this->put(route('activities.update', $activite), ['intent' => 'submit', 'montant' => '280 000', 'designation' => 'Autre intitulé', 'programme_line_id' => $this->stage->id])
            ->assertRedirect(route('activities.show', $activite))
            ->assertSessionHas('status', 'Activité soumise pour vérification.');

        $activite->refresh();
        $this->assertSame('soumis', $activite->status);
        $this->assertEquals(280000, (float) $activite->montant);
        // L'activité reste rattachée à sa ligne du programme, avec son intitulé.
        $this->assertSame($this->tournoi->id, $activite->programme_line_id);
        $this->assertSame('Tournoi régional', $activite->designation);
    }

    public function test_la_dgf_voit_le_prevu_le_realise_et_le_retard(): void
    {
        $activite = FederationActivity::create([
            'user_id' => $this->federation->id, 'programme_line_id' => $this->stage->id, 'year' => 2026, 'status' => 'soumis',
            'designation' => 'Stage des arbitres', 'axe' => 'II', 'axe_label' => 'Politique Nationale des Sports AXE-2 : Élite',
            'sous_axe_code' => 'II.3', 'sous_axe_label' => 'Activités régionales', 'montant' => 250000, 'submitted_at' => now(),
        ]);
        $dgf = User::create(['name' => 'Agent DGF', 'email' => 'dgf@example.test', 'password' => 'Test-only-password', 'role' => 'dgf', 'status' => 'active']);

        $this->actingAs($dgf)->get(route('dgf.activities.show', $activite))
            ->assertOk()
            ->assertSee('Prévu au programme réaménagé 2026')
            ->assertSeeInOrder(['Montant prévu', '200 000 FCFA', 'Montant réalisé', '250 000 FCFA', 'Écart', '+50 000 FCFA', '+25 %'])
            ->assertSee('transmise après le délai');
    }
}
