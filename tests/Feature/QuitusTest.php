<?php

namespace Tests\Feature;

use App\Models\BudgetLine;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\Parametre;
use App\Models\Report;
use App\Models\User;
use App\Support\Quitus;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Quitus sur le modèle officiel : activités du programme réaménagé validé
 * avec leur période prévue ; le délai de justification (N jours après la fin
 * de chaque activité, réglé par la DSHN) est figé sur le quitus à sa délivrance.
 */
class QuitusTest extends TestCase
{
    private Campaign $campaign;

    private User $federation;

    private User $dshn;

    /** @var array<int, BudgetLine> */
    private array $lignes;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        (require database_path('migrations/2026_09_30_100000_add_delai_justification_to_budget_lines_table.php'))->up();

        $this->dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
        $this->federation = User::create(['name' => 'Président', 'email' => 'fede@example.test', 'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active', 'federation_name' => 'Fédération Burkinabè de Judo']);

        $this->campaign = Campaign::create(['annee_n1' => 2027, 'etape' => 11, 'statut' => 'en_cours']);
        CampaignAllocation::create(['campaign_id' => $this->campaign->id, 'user_id' => $this->federation->id, 'montant_final' => 140000]);

        $programme = Report::create(['user_id' => $this->federation->id, 'type' => 'programme_reamenage', 'year' => 2027, 'status' => 'valide']);
        $ligne = fn (string $designation, int $montant, ?string $debut, ?string $fin) => $programme->budgetLines()->create([
            'axe' => 'I', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions', 'numero_ligne' => 1,
            'designation' => $designation, 'montant' => $montant, 'date' => $debut, 'date_fin' => $fin,
        ]);
        $this->lignes = [$ligne('Championnat national', 100000, '2027-03-10', '2027-03-14'), $ligne('Stage des arbitres', 40000, null, null)];
        // Emplacement vide du canevas : ignoré par le quitus.
        $programme->budgetLines()->create(['axe' => 'I', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions', 'numero_ligne' => 2]);
    }

    private function url(string $nom): string
    {
        return route('campagnes.quitus.'.$nom, [$this->campaign, $this->federation]);
    }

    public function test_la_preparation_liste_les_activites_et_le_delai_en_vigueur(): void
    {
        Parametre::definir('delai_justification_jours', '45');

        $this->actingAs($this->dshn)->get($this->url('prepare'))
            ->assertOk()
            ->assertSee('Championnat national')
            ->assertSee('Stage des arbitres')
            ->assertSee('10/03/2027 – 14/03/2027')
            ->assertSee('45 jours après la fin de l’activité', false)
            ->assertSee('45 j après la fin')
            ->assertDontSee('name="delais[', false);

        $this->actingAs($this->federation)->get($this->url('prepare'))->assertForbidden();
    }

    public function test_la_delivrance_fige_le_delai_sur_le_quitus(): void
    {
        Parametre::definir('delai_justification_jours', '45');

        $this->actingAs($this->dshn)->post($this->url('deliver'))->assertRedirect($this->url('prepare'));

        $allocation = CampaignAllocation::first();
        $this->assertNotNull($allocation->quitus_delivered_at);
        $this->assertSame('QUITUS-2027-'.str_pad((string) $this->federation->id, 4, '0', STR_PAD_LEFT), $allocation->quitus_reference);
        $this->assertSame(45, $allocation->delai_justification_jours);
        $this->assertSame('termine', $this->campaign->fresh()->statut);
        $this->assertSame(12, $this->campaign->fresh()->etape);
        // La fédération est prévenue, avec le délai figé.
        $avis = $this->federation->fresh()->notifications->sole()->data;
        $this->assertSame('Quitus 2027 délivré', $avis['titre']);
        $this->assertStringContainsString('au plus tard 45 jours après sa fin réelle', $avis['message']);

        // Le délai changé ensuite ne modifie pas le quitus délivré.
        Parametre::definir('delai_justification_jours', '20');
        $this->get($this->url('prepare'))->assertOk()->assertSee('Délai figé à la délivrance')->assertSee('45 jours après la fin de l’activité', false);
        $this->actingAs($this->federation)->get($this->url('download'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_le_premier_quitus_ouvre_l_etape_12_et_le_dernier_termine_la_campagne(): void
    {
        // La page de la campagne lit la grille de pondération.
        (require database_path('migrations/2026_09_17_100000_create_ponderation_tables.php'))->up();
        if (! \Illuminate\Support\Facades\Schema::hasColumn('campaigns', 'grille_ponderation')) {
            (require database_path('migrations/2026_09_17_100001_add_grille_ponderation_to_campaigns_table.php'))->up();
        }
        // Une seconde fédération, dont le quitus reste à délivrer.
        $autre = User::create(['name' => 'Présidente', 'email' => 'boxe@example.test', 'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active', 'federation_name' => 'Fédération Burkinabè de Boxe']);
        CampaignAllocation::create(['campaign_id' => $this->campaign->id, 'user_id' => $autre->id, 'montant_final' => 90000]);
        $programme = Report::create(['user_id' => $autre->id, 'type' => 'programme_reamenage', 'year' => 2027, 'status' => 'valide']);
        $programme->budgetLines()->create(['axe' => 'I', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions', 'numero_ligne' => 1, 'designation' => 'Gala', 'montant' => 90000]);

        $this->actingAs($this->dshn)->post($this->url('deliver'))->assertRedirect();
        $campagne = $this->campaign->fresh();
        $this->assertSame([12, 'en_cours'], [$campagne->etape, $campagne->statut]);
        $this->get(route('campagnes.show', $campagne))->assertOk()->assertSee('Délivrez les quitus restants');
        $this->assertSame([[11, true], [12, false]], \App\Models\CampagneEtape::where('campaign_id', $campagne->id)->orderBy('id')->get()
            ->map(fn ($e) => [$e->etape, $e->fin !== null])->all());

        $this->post(route('campagnes.quitus.deliver', [$campagne, $autre]))->assertRedirect();
        $this->assertSame([12, 'termine'], [$campagne->fresh()->etape, $campagne->fresh()->statut]);
        $this->assertNull(\App\Models\CampagneEtape::where('campaign_id', $campagne->id)->whereNull('fin')->first());
    }

    public function test_l_apercu_produit_le_pdf_sans_rien_enregistrer(): void
    {
        $this->actingAs($this->dshn)
            ->post($this->url('preview'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertNull(CampaignAllocation::first()->quitus_delivered_at);
        $this->assertNull(CampaignAllocation::first()->delai_justification_jours);
    }

    public function test_le_montant_est_ecrit_en_lettres(): void
    {
        $this->assertSame('cent quarante mille', Quitus::enLettres(140000));
        $this->assertSame('deux millions quatre cent quatre-vingt-cinq mille', Quitus::enLettres(2485000));
        $this->assertSame('140 000', Quitus::fcfa(140000));
    }
}
