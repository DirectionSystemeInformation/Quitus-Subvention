<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\Report;
use App\Models\User;
use App\Support\PonderationGrille;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Pondération (étape 4) : la liste des fédérations retenues, puis une page par
 * fédération ; l'enregistrement ramène à la liste.
 */
class PonderationFederationTest extends TestCase
{
    private Campaign $campagne;

    private CampaignAllocation $judo;

    private CampaignAllocation $boxe;

    private User $dshn;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        (require database_path('migrations/2026_09_17_100000_create_ponderation_tables.php'))->up();
        if (! Schema::hasColumn('campaigns', 'grille_ponderation')) {
            (require database_path('migrations/2026_09_17_100001_add_grille_ponderation_to_campaigns_table.php'))->up();
        }

        $this->campagne = Campaign::create(['annee_n1' => 2027, 'etape' => 4, 'statut' => 'en_cours']);
        $this->judo = $this->allocation('Fédération Burkinabè de Judo', '2021-045/MSJE/SG');
        $this->boxe = $this->allocation('Fédération Burkinabè de Boxe', '2019-112/MSJE/SG');
        Report::create(['user_id' => $this->judo->user_id, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'valide']);
        $this->dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
    }

    private function allocation(string $nom, string $arrete): CampaignAllocation
    {
        $federation = User::create(['name' => $nom, 'federation_name' => $nom, 'email' => uniqid().'@example.test', 'password' => 'Test-only-password',
            'role' => 'federation', 'status' => 'active', 'arrete_numero' => $arrete]);

        return CampaignAllocation::create(['campaign_id' => $this->campagne->id, 'user_id' => $federation->id]);
    }

    public function test_la_liste_presente_les_federations_a_ponderer(): void
    {
        $this->actingAs($this->dshn)->get(route('campagnes.show', $this->campagne))
            ->assertOk()
            ->assertSee('<strong>0 sur 2</strong> est entièrement notée', false)
            ->assertSeeInOrder(['Fédération Burkinabè de Boxe', 'Arrêté n° 2019-112/MSJE/SG', 'À pondérer', 'Pondérer',
                'Fédération Burkinabè de Judo', 'Arrêté n° 2021-045/MSJE/SG', 'À pondérer', 'Pondérer'])
            ->assertSee(route('campagnes.ponderation.federation', [$this->campagne, $this->judo]), false)
            ->assertDontSee('name="scores[', false);
    }

    public function test_une_page_par_federation_puis_retour_a_la_liste(): void
    {
        $criteres = collect(PonderationGrille::current()->criteres());

        $this->actingAs($this->dshn)->get(route('campagnes.ponderation.federation', [$this->campagne, $this->judo]))
            ->assertOk()
            ->assertSee('Fédération Burkinabè de Judo')
            ->assertSee('name="scores['.$this->judo->id.']['.$criteres->first()['slug'].']"', false)
            ->assertDontSee('name="scores['.$this->boxe->id.']', false)
            ->assertSee("Projet de programme d'activités budgétisé 2027")
            ->assertSee('Retour à la liste')
            ->assertSee(route('campagnes.show', $this->campagne).'#ponderation', false);

        // Tous les critères au maximum : enregistrement puis retour à la liste.
        $scores = $criteres->mapWithKeys(fn ($critere) => [$critere['slug'] => $critere['max']])->all();
        $total = 0 + $criteres->sum('max');
        $this->post(route('campagnes.ponderation.update', $this->campagne), ['scores' => [$this->judo->id => $scores]])
            ->assertRedirect(route('campagnes.show', $this->campagne).'#ponderation')
            ->assertSessionHas('status', 'Scores de Fédération Burkinabè de Judo enregistrés : '.$criteres->count().' / '.$criteres->count().' critères, '.$total.' points.');

        $this->get(route('campagnes.show', $this->campagne))
            ->assertOk()
            ->assertSee('<strong>1 sur 2</strong> est entièrement notée', false)
            ->assertSeeInOrder(['Fédération Burkinabè de Judo', 'Notée', $total.' / ', 'Modifier']);
    }

    public function test_seule_la_dshn_pondere_et_seulement_a_l_etape_4(): void
    {
        $dg = User::create(['name' => 'DG', 'email' => 'dg@example.test', 'password' => 'Test-only-password', 'role' => 'dg', 'status' => 'active']);
        $this->actingAs($dg)->get(route('campagnes.ponderation.federation', [$this->campagne, $this->judo]))->assertForbidden();

        $autre = Campaign::create(['annee_n1' => 2028, 'etape' => 4, 'statut' => 'en_cours']);
        $this->actingAs($this->dshn)->get(route('campagnes.ponderation.federation', [$autre, $this->judo]))->assertNotFound();

        $this->campagne->update(['etape' => 5]);
        $this->get(route('campagnes.ponderation.federation', [$this->campagne, $this->judo]))->assertNotFound();
    }
}
