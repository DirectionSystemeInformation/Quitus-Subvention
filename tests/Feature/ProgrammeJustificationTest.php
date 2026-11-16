<?php

namespace Tests\Feature;

use App\Models\BudgetLine;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\OuvertureSaisie;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Les activités à justifier auprès de la DGF sont celles du programme réaménagé
 * validé, dès la délivrance du quitus : une justification par activité, montant
 * réalisé libre (écart visible par la DGF). Le dépôt ferme au délai fixé sur le
 * quitus ; après, seule la DSHN (ou l'administration) peut le rouvrir.
 */
class ProgrammeJustificationTest extends TestCase
{
    private User $federation;

    /** Délai au 15/12/2026 : dépôt ouvert. */
    private BudgetLine $tournoi;

    /** Délai au 01/09/2026 : dépassé au 30/09/2026. */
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

    private function agent(string $role): User
    {
        return User::create(['name' => 'Agent '.$role, 'email' => $role.'@example.test', 'password' => 'Test-only-password', 'role' => $role, 'status' => 'active']);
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

        return [$ligne('Tournoi régional', 300000, $annee.'-12-15'), $ligne('Stage des arbitres', 200000, $annee.'-09-01')];
    }

    private function justification(BudgetLine $ligne, string $status, array $attributs = []): FederationActivity
    {
        return FederationActivity::create($attributs + [
            'user_id' => $this->federation->id, 'programme_line_id' => $ligne->id, 'year' => 2026, 'status' => $status,
            'designation' => $ligne->designation, 'axe' => 'II', 'axe_label' => 'Politique Nationale des Sports AXE-2 : Élite',
            'sous_axe_code' => 'II.3', 'sous_axe_label' => 'Activités régionales', 'montant' => 100000,
        ]);
    }

    public function test_la_liste_presente_le_programme_a_justifier_avec_les_delais(): void
    {
        $this->actingAs($this->federation)->get(route('activities.index'))
            ->assertOk()
            ->assertSee('Programme réaménagé 2026 à justifier')
            ->assertSeeInOrder(['Tournoi régional', '300 000 FCFA', '15/12/2026', 'À justifier', 'Justifier'])
            ->assertSeeInOrder(['Stage des arbitres', '01/09/2026', 'Délai dépassé', 'Dépôt fermé', 'Réouverture DSHN requise'])
            ->assertSee(route('activities.create', ['ligne' => $this->tournoi->id]), false)
            ->assertDontSee(route('activities.create', ['ligne' => $this->stage->id]), false)
            ->assertSee('1 en retard')
            ->assertSee('1 activité ne peut plus être justifiée');
    }

    public function test_le_programme_se_justifie_des_le_quitus_sans_attendre_son_annee(): void
    {
        // Quitus 2027 délivré en 2026 : la justification n'attend pas le 1er janvier.
        [$ligne2027] = $this->programme($this->federation, 2027, true);

        $this->actingAs($this->federation)->get(route('activities.index'))
            ->assertOk()->assertSeeInOrder(['Programme réaménagé 2027 à justifier', 'Programme réaménagé 2026 à justifier']);
        $this->get(route('activities.create', ['ligne' => $ligne2027->id]))->assertOk()->assertSee('Exercice 2027');
        $this->post(route('activities.store'), ['programme_line_id' => $ligne2027->id, 'montant' => '1000'])->assertSessionHasNoErrors();
        $this->assertSame(2027, FederationActivity::firstOrFail()->year);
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

        $this->actingAs($sansQuitus)->get(route('activities.index'))->assertOk()->assertSee('Aucune activité à justifier pour le moment');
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
            ->post(route('activities.store'), ['programme_line_id' => $this->tournoi->id, 'intent' => 'submit'])
            ->assertSessionHasErrors('montant');
        $this->assertSame(0, FederationActivity::count());
    }

    public function test_apres_le_delai_le_depot_est_ferme(): void
    {
        $this->actingAs($this->federation)->get(route('activities.create', ['ligne' => $this->stage->id]))
            ->assertRedirect(route('activities.index'))
            ->assertSessionHasErrors(['ligne' => 'Le délai de justification de cette activité a expiré le 01/09/2026 : seule la DSHN peut rouvrir le dépôt.']);
        $this->post(route('activities.store'), ['programme_line_id' => $this->stage->id, 'intent' => 'submit', 'montant' => '1000'])
            ->assertSessionHasErrors('ligne');
        $this->assertSame(0, FederationActivity::count());

        // Un brouillon commencé mais non transmis avant le délai ne part plus.
        $brouillon = $this->justification($this->stage, 'brouillon');
        $this->get(route('activities.show', $brouillon))->assertOk()->assertSee('Délai de justification dépassé')->assertDontSee('Soumettre à la DGF');
        $this->get(route('activities.edit', $brouillon))->assertRedirect(route('activities.show', $brouillon));
        $this->post(route('activities.submit', $brouillon))->assertSessionHasErrors('ligne');
        $this->assertSame('brouillon', $brouillon->fresh()->status);
    }

    public function test_la_dshn_rouvre_le_depot_apres_le_delai(): void
    {
        $dshn = $this->agent('dshn');
        $this->actingAs($dshn)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('dshn.federations.show', $this->federation))
            ->assertOk()->assertSee('Justification des activités')->assertSee('1 activité n’a pas été transmise avant le délai.', false)
            ->assertSee('Rouvrir le dépôt du programme 2026');

        $this->post(route('dshn.ouvertures.store', $this->federation), ['type' => 'activites', 'year' => 2026, 'expires_on' => '2026-10-15', 'motif' => 'Pièces reçues tardivement'])
            ->assertRedirect(route('dshn.federations.show', $this->federation).'#justification');
        $this->assertDatabaseHas('ouvertures_saisie', ['user_id' => $this->federation->id, 'type' => 'activites', 'year' => 2026, 'granted_by' => $dshn->id]);

        $this->actingAs($this->federation)->get(route('activities.index'))
            ->assertOk()->assertSee('Dépôt rouvert par la DSHN jusqu’au 15/10/2026', false)->assertSee(route('activities.create', ['ligne' => $this->stage->id]), false);
        $this->get(route('activities.create', ['ligne' => $this->stage->id]))->assertOk()->assertSee('la DGF verra que la justification a été transmise après le délai');
        $this->post(route('activities.store'), ['programme_line_id' => $this->stage->id, 'intent' => 'submit', 'montant' => '210 000'])->assertSessionHasNoErrors();
        $this->assertSame('soumis', FederationActivity::firstOrFail()->status);

        // Passé la date limite de la réouverture, le dépôt se referme.
        $this->travelTo(now()->setDate(2026, 10, 16));
        $this->assertSame(0, OuvertureSaisie::active()->count());
    }

    public function test_la_dshn_ne_rouvre_que_ce_qui_existe(): void
    {
        $dshn = $this->agent('dshn');
        $this->actingAs($dshn)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('dshn.ouvertures.store', $this->federation), ['type' => 'activites', 'year' => 2025, 'motif' => 'Test'])
            ->assertSessionHasErrors('year');
        $this->actingAs($this->federation)->post(route('dshn.ouvertures.store', $this->federation), ['type' => 'activites', 'year' => 2026, 'motif' => 'Test'])
            ->assertForbidden();
        $this->assertSame(0, OuvertureSaisie::count());
    }

    public function test_une_justification_transmise_dans_le_delai_reste_corrigeable(): void
    {
        // Transmise le 20/08 (délai au 01/09), rejetée par la DGF après le délai.
        $activite = $this->justification($this->stage, 'rejete', ['first_submitted_at' => '2026-08-20 10:00:00', 'submitted_at' => '2026-08-20 10:00:00', 'rejection_reason' => 'Facture illisible']);

        $this->actingAs($this->federation)->get(route('activities.edit', $activite))->assertOk();
        $this->put(route('activities.update', $activite), ['intent' => 'submit', 'montant' => '190 000'])
            ->assertSessionHas('status', 'Activité soumise pour vérification.');

        $activite->refresh();
        $this->assertSame('soumis', $activite->status);
        $this->assertSame('2026-08-20', $activite->first_submitted_at->toDateString());

        $this->actingAs($this->agent('dgf'))->get(route('dgf.activities.show', $activite))
            ->assertOk()->assertSee('transmise dans le délai')->assertDontSee('transmise après le délai');
    }

    public function test_une_justification_rejetee_se_corrige_sans_quitter_le_programme(): void
    {
        $activite = $this->justification($this->tournoi, 'rejete', ['rejection_reason' => 'Montant à revoir']);

        $this->actingAs($this->federation)->get(route('activities.edit', $activite))
            ->assertOk()->assertSee('Prévu au programme : 300 000 FCFA')->assertSee('value="100000.00"', false);

        $this->put(route('activities.update', $activite), ['intent' => 'submit', 'montant' => '280 000', 'designation' => 'Autre intitulé', 'programme_line_id' => $this->stage->id])
            ->assertRedirect(route('activities.show', $activite))
            ->assertSessionHas('status', 'Activité soumise pour vérification.');

        $activite->refresh();
        $this->assertSame('soumis', $activite->status);
        $this->assertEquals(280000, (float) $activite->montant);
        $this->assertNotNull($activite->first_submitted_at);
        // L'activité reste rattachée à sa ligne du programme, avec son intitulé.
        $this->assertSame($this->tournoi->id, $activite->programme_line_id);
        $this->assertSame('Tournoi régional', $activite->designation);
    }

    public function test_la_dgf_voit_le_prevu_le_realise_et_le_retard(): void
    {
        $activite = $this->justification($this->stage, 'soumis', ['montant' => 250000, 'submitted_at' => now(), 'first_submitted_at' => now()]);

        $this->actingAs($this->agent('dgf'))->get(route('dgf.activities.show', $activite))
            ->assertOk()
            ->assertSee('Prévu au programme réaménagé 2026')
            ->assertSeeInOrder(['Montant prévu', '200 000 FCFA', 'Montant réalisé', '250 000 FCFA', 'Écart', '+50 000 FCFA', '+25 %'])
            ->assertSee('transmise après le délai');
    }
}
