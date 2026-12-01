<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\Report;
use App\Models\User;
use App\Support\EligibiliteCampagne;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Campagne 2028 : le rapport d'activité 2027 n'est exigé que des fédérations
 * qui ont reçu un quitus 2027. Une nouvelle fédération (ou une fédération non
 * financée en 2027) entre avec son seul programme budgétisé.
 */
class EligibiliteCampagneTest extends TestCase
{
    private Campaign $campagne;

    private User $nouvelle;

    private User $financeeAvecRapport;

    private User $financeeSansRapport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2027, 3, 1));
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        (require database_path('migrations/2026_09_17_100000_create_ponderation_tables.php'))->up();
        if (! Schema::hasColumn('campaigns', 'grille_ponderation')) {
            (require database_path('migrations/2026_09_17_100001_add_grille_ponderation_to_campaigns_table.php'))->up();
        }

        $campagne2027 = Campaign::create(['annee_n1' => 2027, 'etape' => 12, 'statut' => 'termine']);
        $this->campagne = Campaign::create(['annee_n1' => 2028, 'etape' => 3, 'statut' => 'en_cours']);

        $this->nouvelle = $this->federation('Fédération Burkinabè de Golf', programme: true);
        $this->financeeAvecRapport = $this->federation('Fédération Burkinabè de Judo', programme: true, rapport: true);
        $this->financeeSansRapport = $this->federation('Fédération Burkinabè de Boxe', programme: true);
        foreach ([$this->financeeAvecRapport, $this->financeeSansRapport] as $federation) {
            CampaignAllocation::create(['campaign_id' => $campagne2027->id, 'user_id' => $federation->id, 'montant_final' => 500000, 'quitus_delivered_at' => now()->subMonths(6)]);
        }
        // Non retenues : programme absent, ou compte pas encore validé.
        $this->federation('Fédération Burkinabè de Lutte');
        $this->federation('Fédération Burkinabè de Rugby', programme: true, statut: 'pending');
    }

    private function federation(string $nom, bool $programme = false, bool $rapport = false, string $statut = 'active'): User
    {
        $federation = User::create(['name' => $nom, 'email' => uniqid().'@example.test', 'password' => 'Test-only-password', 'role' => 'federation', 'status' => $statut, 'federation_name' => $nom]);
        if ($programme) {
            Report::create(['user_id' => $federation->id, 'type' => 'programme_budgetise', 'year' => 2028, 'status' => 'valide']);
        }
        if ($rapport) {
            Report::create(['user_id' => $federation->id, 'type' => 'rapport_activite', 'year' => 2027, 'status' => 'valide']);
        }

        return $federation;
    }

    private function dshn(): User
    {
        return User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
    }

    public function test_le_rapport_n_est_exige_qu_apres_un_quitus(): void
    {
        $this->assertFalse(EligibiliteCampagne::rapportRequis($this->nouvelle, 2028));
        $this->assertTrue(EligibiliteCampagne::rapportRequis($this->financeeSansRapport, 2028));

        $this->assertSame(
            ['Fédération Burkinabè de Golf', 'Fédération Burkinabè de Judo'],
            EligibiliteCampagne::federationsRetenues(2028)->pluck('federation_name')->all()
        );
    }

    public function test_l_etape_3_annonce_qui_sera_retenu_et_qui_attend_son_rapport(): void
    {
        $this->actingAs($this->dshn())->get(route('campagnes.show', $this->campagne))
            ->assertOk()
            ->assertSee('<strong>2</strong> fédérations seront retenues, dont 1 sans rapport exigé (pas de quitus 2027).', false)
            ->assertSee("En attente de leur rapport d'activité 2027 validé : Fédération Burkinabè de Boxe. Elle ne sera pas retenue", false);
    }

    public function test_la_ponderation_retient_la_nouvelle_federation(): void
    {
        $this->actingAs($this->dshn())->post(route('campagnes.traitement', $this->campagne))->assertRedirect();

        $this->assertSame(4, $this->campagne->fresh()->etape);
        $this->assertEqualsCanonicalizing(
            [$this->nouvelle->id, $this->financeeAvecRapport->id],
            $this->campagne->allocations()->pluck('user_id')->all()
        );
    }

    public function test_le_tableau_de_bord_d_une_nouvelle_federation_ne_demande_pas_de_rapport(): void
    {
        $nouvelle = $this->federation('Fédération Burkinabè de Tir à l’arc');

        $this->actingAs($nouvelle)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Programme 2028 (pas de rapport 2027 à fournir)')
            ->assertSee('Votre programme budgétisé est à préparer')
            ->assertSee('Sans quitus 2027, aucun rapport d’activité ne vous est demandé', false)
            ->assertSee('Non requis')
            ->assertDontSee('Justifiez auprès de la DGF les activités de votre programme réaménagé 2027');
    }

    public function test_inscrite_apres_la_selection_elle_vise_la_campagne_suivante(): void
    {
        // Le 17/11/2027, la campagne 2028 a déjà passé l'étape 3 : la nouvelle fédération vise 2029.
        $this->travelTo(now()->setDate(2027, 11, 17));
        $this->campagne->update(['etape' => 11]);
        $nouvelle = $this->federation('Fédération Burkinabè de Tir à l’arc');

        // Par défaut, le dossier présente directement la campagne 2029.
        $this->actingAs($nouvelle)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Mon dossier : Campagne 2029')
            ->assertSee('Programme 2029 (pas de rapport 2028 à fournir)')
            ->assertSee('Sans quitus 2028, aucun rapport d’activité ne vous est demandé : votre programme budgétisé suffit pour entrer dans la campagne 2029.', false)
            ->assertSee('La saisie du programme 2029 ouvrira lors de la session de dépôt fixée par la DSHN.')
            ->assertDontSee(route('programme-budgetise.create', ['annee' => 2029]), false);

        // Campagne 2028 choisie dans le sélecteur : elle est close pour cette fédération.
        $this->get(route('dashboard', ['annee' => 2028]))
            ->assertOk()
            ->assertSee('La campagne 2028 a déjà retenu ses fédérations')
            ->assertSee('Votre fédération entrera dans la campagne 2029 avec son programme budgétisé 2029, sans rapport d’activité à fournir.', false);
    }

    public function test_le_tableau_de_bord_d_une_federation_financee_demande_ses_justifications(): void
    {
        $this->actingAs($this->financeeSansRapport)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Rapport 2027 et programme 2028')
            ->assertSee('Justifiez auprès de la DGF les activités de votre programme réaménagé 2027', false)
            ->assertDontSee('Non requis');
    }
}
