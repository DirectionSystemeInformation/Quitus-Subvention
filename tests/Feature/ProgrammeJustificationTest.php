<?php

namespace Tests\Feature;

use App\Models\BudgetLine;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\OuvertureSaisie;
use App\Models\Parametre;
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
 * réalisé libre (écart visible par la DGF), période de réalisation déclarée.
 * Les pièces se déposent au plus tard N jours après la fin réelle déclarée
 * (N figé sur le quitus) ; après, seule la DSHN (ou l'administration) peut rouvrir.
 */
class ProgrammeJustificationTest extends TestCase
{
    private User $federation;

    /** Prévu du 01/12 au 05/12/2026 : à venir. */
    private BudgetLine $tournoi;

    /** Prévu du 20/08 au 25/08/2026 : terminé. */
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

    /** Programme réaménagé validé de l'année, avec ou sans quitus délivré (délai figé à 30 jours). */
    private function programme(User $federation, int $annee, bool $quitusDelivre): array
    {
        $campagne = Campaign::firstOrCreate(['annee_n1' => $annee], ['etape' => 12, 'statut' => 'en_cours']);
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $federation->id, 'montant_final' => 500000,
            'quitus_delivered_at' => $quitusDelivre ? now() : null, 'delai_justification_jours' => $quitusDelivre ? 30 : null]);
        $programme = Report::create(['user_id' => $federation->id, 'type' => 'programme_reamenage', 'year' => $annee, 'status' => 'valide']);
        $ligne = fn (string $designation, int $montant, string $debut, string $fin) => $programme->budgetLines()->create([
            'axe' => 'II', 'axe_label' => 'Politique Nationale des Sports AXE-2 : Élite', 'sous_axe_code' => 'II.3', 'sous_axe_label' => 'Activités régionales',
            'numero_ligne' => 1, 'designation' => $designation, 'montant' => $montant, 'date' => $debut, 'date_fin' => $fin,
        ]);

        return [$ligne('Tournoi régional', 300000, $annee.'-12-01', $annee.'-12-05'), $ligne('Stage des arbitres', 200000, $annee.'-08-20', $annee.'-08-25')];
    }

    private function justification(BudgetLine $ligne, string $status, array $attributs = []): FederationActivity
    {
        return FederationActivity::create($attributs + [
            'user_id' => $this->federation->id, 'programme_line_id' => $ligne->id, 'year' => 2026, 'status' => $status,
            'designation' => $ligne->designation, 'axe' => 'II', 'axe_label' => 'Politique Nationale des Sports AXE-2 : Élite',
            'sous_axe_code' => 'II.3', 'sous_axe_label' => 'Activités régionales', 'montant' => 100000,
        ]);
    }

    /** Transmission d'une justification terminée le $fin. */
    private function transmettre(BudgetLine $ligne, string $debut, string $fin, string $montant = '210 000'): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('activities.store'), ['programme_line_id' => $ligne->id, 'intent' => 'submit', 'montant' => $montant, 'date_debut' => $debut, 'date_fin' => $fin]);
    }

    public function test_la_liste_presente_le_programme_avec_les_periodes_et_le_delai(): void
    {
        $this->actingAs($this->federation)->get(route('activities.index'))
            ->assertOk()
            ->assertSee('Programme réaménagé 2026 à justifier')
            ->assertSee('pièces à déposer 30 jours après la fin de l’activité', false)
            ->assertSeeInOrder(['Tournoi régional', '300 000 FCFA', '01/12/2026 – 05/12/2026', '30 j après la fin', 'À justifier', 'Justifier'])
            // Fin prévue + délai passés sans justification : simple alerte, la justification reste possible.
            ->assertSeeInOrder(['Stage des arbitres', '20/08/2026 – 25/08/2026', 'Fin prévue dépassée', 'À justifier', 'Justifier'])
            ->assertSee(route('activities.create', ['ligne' => $this->stage->id]), false);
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
            ->assertOk()->assertSee('Tournoi régional')->assertSee('Prévu au programme : 300 000 FCFA')
            ->assertSee('01/12/2026 – 05/12/2026')->assertSee('30 jours après la fin de l’activité', false);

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

    public function test_transmettre_exige_le_montant_et_la_periode_de_realisation(): void
    {
        $this->actingAs($this->federation)
            ->post(route('activities.store'), ['programme_line_id' => $this->stage->id, 'intent' => 'submit'])
            ->assertSessionHasErrors(['montant', 'date_debut', 'date_fin']);

        // Une activité pas encore terminée ne se transmet pas.
        $this->transmettre($this->stage, '2026-09-28', '2026-10-02')
            ->assertSessionHasErrors(['date_fin' => 'L’activité doit être terminée pour être transmise : la date de fin ne peut pas être dans le futur.']);
        $this->assertSame(0, FederationActivity::count());

        // Terminée le 15/09 : dans le délai (jusqu'au 15/10).
        $this->transmettre($this->stage, '2026-09-12', '2026-09-15')->assertSessionHasNoErrors();
        $this->assertSame('soumis', FederationActivity::firstOrFail()->status);
    }

    public function test_apres_le_delai_le_depot_est_ferme(): void
    {
        // Terminée le 25/08 : délai de 30 jours expiré le 24/09.
        $this->actingAs($this->federation);
        $this->transmettre($this->stage, '2026-08-20', '2026-08-25')
            ->assertSessionHasErrors(['date_fin' => 'Le délai de dépôt des justificatifs (30 jours après la fin de l’activité) a expiré le 24/09/2026 : seule la DSHN peut rouvrir le dépôt.']);
        $this->assertSame(0, FederationActivity::count());

        // Un brouillon déjà enregistré avec cette fin ne part plus et ne se modifie plus.
        $brouillon = $this->justification($this->stage, 'brouillon', ['date_debut' => '2026-08-20', 'date_fin' => '2026-08-25']);
        $this->get(route('activities.show', $brouillon))->assertOk()->assertSee('Délai de dépôt dépassé')->assertDontSee('Soumettre à la DGF');
        $this->get(route('activities.edit', $brouillon))->assertRedirect(route('activities.show', $brouillon));
        $this->post(route('activities.submit', $brouillon))->assertSessionHasErrors('ligne');
        $this->assertSame('brouillon', $brouillon->fresh()->status);
        $this->get(route('activities.index'))->assertOk()->assertSee('1 activité ne peut plus être justifiée')->assertSee('Dépôt fermé');
    }

    public function test_le_delai_fige_sur_le_quitus_ne_change_pas_avec_le_parametre(): void
    {
        // La DSHN passe le délai à 10 jours : le quitus délivré garde ses 30 jours.
        Parametre::definir('delai_justification_jours', '10');
        $this->actingAs($this->federation);
        $this->transmettre($this->stage, '2026-09-01', '2026-09-05')->assertSessionHasNoErrors();
    }

    public function test_la_dshn_rouvre_le_depot_apres_le_delai(): void
    {
        $brouillon = $this->justification($this->stage, 'brouillon', ['date_debut' => '2026-08-20', 'date_fin' => '2026-08-25']);
        $brouillon->documents()->create(['file_path' => 'activites/test.pdf', 'original_filename' => 'facture.pdf']);
        $dshn = $this->agent('dshn');
        $this->actingAs($dshn)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('dshn.federations.show', $this->federation))
            ->assertOk()->assertSee('Justification des activités')->assertSee('1 activité n’a pas été transmise avant le délai.', false)
            ->assertSee('Rouvrir le dépôt du programme 2026');

        $this->post(route('dshn.ouvertures.store', $this->federation), ['type' => 'activites', 'year' => 2026, 'expires_on' => '2026-10-15', 'motif' => 'Pièces reçues tardivement'])
            ->assertRedirect(route('dshn.federations.show', $this->federation).'#justification');
        $this->assertDatabaseHas('ouvertures_saisie', ['user_id' => $this->federation->id, 'type' => 'activites', 'year' => 2026, 'granted_by' => $dshn->id]);

        $this->actingAs($this->federation)->get(route('activities.index'))
            ->assertOk()->assertSee('Dépôt rouvert par la DSHN jusqu’au 15/10/2026', false);
        $this->get(route('activities.edit', $brouillon))->assertOk()->assertSee('la DGF verra que la justification a été transmise après le délai');
        $this->put(route('activities.update', $brouillon), ['intent' => 'submit', 'montant' => '210 000', 'date_debut' => '2026-08-20', 'date_fin' => '2026-08-25'])
            ->assertSessionHasNoErrors();
        $this->assertSame('soumis', $brouillon->fresh()->status);

        $this->actingAs($this->agent('dgf'))->get(route('dgf.activities.show', $brouillon))->assertOk()->assertSee('transmise après le délai');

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
        // Terminée le 25/08, transmise le 20/09 (délai au 24/09), rejetée par la DGF après le délai.
        $activite = $this->justification($this->stage, 'rejete', ['date_debut' => '2026-08-20', 'date_fin' => '2026-08-25',
            'first_submitted_at' => '2026-09-20 10:00:00', 'submitted_at' => '2026-09-20 10:00:00', 'rejection_reason' => 'Facture illisible']);

        $this->actingAs($this->federation)->get(route('activities.edit', $activite))->assertOk();
        $this->put(route('activities.update', $activite), ['intent' => 'submit', 'montant' => '190 000', 'date_debut' => '2026-08-20', 'date_fin' => '2026-08-25'])
            ->assertSessionHas('status', 'Activité soumise pour vérification.');

        $activite->refresh();
        $this->assertSame('soumis', $activite->status);
        $this->assertSame('2026-09-20', $activite->first_submitted_at->toDateString());

        $this->actingAs($this->agent('dgf'))->get(route('dgf.activities.show', $activite))
            ->assertOk()->assertSee('transmise dans le délai')->assertDontSee('transmise après le délai');
    }

    public function test_une_justification_rejetee_se_corrige_sans_quitter_le_programme(): void
    {
        $activite = $this->justification($this->tournoi, 'rejete', ['rejection_reason' => 'Montant à revoir']);

        $this->actingAs($this->federation)->get(route('activities.edit', $activite))
            ->assertOk()->assertSee('Prévu au programme : 300 000 FCFA')->assertSee('value="100000.00"', false);

        $this->put(route('activities.update', $activite), ['intent' => 'submit', 'montant' => '280 000', 'date_debut' => '2026-09-20', 'date_fin' => '2026-09-22',
            'designation' => 'Autre intitulé', 'programme_line_id' => $this->stage->id])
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
        // Terminée le 25/08 (délai au 24/09), transmise le 30/09 : après le délai.
        $activite = $this->justification($this->stage, 'soumis', ['montant' => 250000, 'date_debut' => '2026-08-21', 'date_fin' => '2026-08-25',
            'submitted_at' => now(), 'first_submitted_at' => now()]);

        $this->actingAs($this->agent('dgf'))->get(route('dgf.activities.show', $activite))
            ->assertOk()
            ->assertSee('Prévu au programme réaménagé 2026')
            ->assertSeeInOrder(['Montant prévu', '200 000 FCFA', 'Montant réalisé', '250 000 FCFA', 'Écart', '+50 000 FCFA', '+25 %',
                'Période prévue', '20/08/2026 – 25/08/2026', 'Période de réalisation', '21/08/2026 – 25/08/2026', 'Dépôt des pièces', 'au plus tard le 24/09/2026'])
            ->assertSee('transmise après le délai');
    }
}
