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
 * Page des campagnes : la campagne en cours mise en avant (phases, étape, chiffres clés),
 * l'historique des campagnes et l'ouverture d'une nouvelle campagne.
 */
class CampagnesPageTest extends TestCase
{
    private User $dshn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(10, 0));
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        (require database_path('migrations/2026_09_17_100000_create_ponderation_tables.php'))->up();
        if (! Schema::hasColumn('campaigns', 'grille_ponderation')) {
            (require database_path('migrations/2026_09_17_100001_add_grille_ponderation_to_campaigns_table.php'))->up();
        }
        $this->dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
    }

    private function federation(string $nom): User
    {
        return User::create(['name' => $nom, 'federation_name' => $nom, 'email' => uniqid().'@example.test', 'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);
    }

    /** Campagne 2026 terminée, campagne 2027 en pondération : 2 fédérations notées sur 3. */
    private function campagnes(): Campaign
    {
        $precedente = Campaign::create(['annee_n1' => 2026, 'etape' => 12, 'statut' => 'termine']);
        $courante = Campaign::create(['annee_n1' => 2027, 'etape' => 4, 'statut' => 'en_cours']);
        $complet = collect(PonderationGrille::current()->criteres())->mapWithKeys(fn ($c) => [$c['slug'] => 1])->all();
        foreach (['Judo', 'Boxe', 'Lutte'] as $i => $nom) {
            $federation = $this->federation('Fédération Burkinabè de '.$nom);
            CampaignAllocation::create(['campaign_id' => $precedente->id, 'user_id' => $federation->id, 'montant_final' => 10000000, 'quitus_delivered_at' => $i < 2 ? now()->subMonths(6) : null]);
            CampaignAllocation::create(['campaign_id' => $courante->id, 'user_id' => $federation->id, 'criteres_scores' => $i < 2 ? $complet : ['gouv_1' => 1]]);
        }

        return $courante;
    }

    public function test_la_campagne_en_cours_est_mise_en_avant_avec_ses_chiffres(): void
    {
        $courante = $this->campagnes();

        $this->actingAs($this->dshn)->get(route('campagnes.index'))->assertOk()
            ->assertSeeInOrder(['Campagne en cours', 'Campagne 2027', 'En cours', 'Rapports d’activité 2026 · Programmes budgétisés 2027'])
            ->assertSeeInOrder(['À votre tour', 'DSHN', 'Étape 4 sur 12 · Pondération des activités', 'Accéder à cette étape'])
            ->assertSee(route('campagnes.show', $courante).'#campaignWork', false)
            ->assertSeeInOrder(['Fédérations retenues', '3', 'Pondération', '2', '/ 3', 'fédérations entièrement notées', 'Subvention', 'pas encore répartie', 'Quitus délivrés', '0'])
            // Historique : les deux campagnes, avec subvention et quitus de 2026.
            ->assertSeeInOrder(['Toutes les campagnes', '2 campagnes', '2027', 'Étape 4 · Pondération des activités', '2026', 'Circuit parcouru', '30,0 M FCFA', '2 / 3', 'Terminée']);
    }

    public function test_la_nouvelle_campagne_propose_les_annees_libres(): void
    {
        $this->campagnes();
        $this->federation('Fédération Burkinabè de Rugby')->reports()->create(['type' => 'programme_budgetise', 'year' => 2028, 'status' => 'valide']);

        $this->actingAs($this->dshn)->get(route('campagnes.index'))->assertOk()
            ->assertSee('Nouvelle campagne')
            ->assertSee('name="annee_n1" class="form-input" min="2000" max="2100" value="2028"', false)
            ->assertSeeInOrder(['data-annee="2028"', '1 programme validé'], false)
            ->assertDontSee('data-annee="2027"', false)
            ->assertSee('Déjà ouvertes : 2026 et 2027.')
            ->assertSee('js/campagnes.js', false);

        // Année déjà ouverte : refus, panneau rouvert avec le message.
        $this->from(route('campagnes.index'))->post(route('campagnes.store'), ['annee_n1' => 2027])->assertRedirect(route('campagnes.index'))
            ->assertSessionHasErrors(['annee_n1' => 'La campagne 2027 existe déjà : ouvrez-la depuis la liste des campagnes.']);
        $this->get(route('campagnes.index'))->assertSee('<details class="campagne-nouvelle"  open', false)->assertSee('aria-invalid="true"', false);

        $this->post(route('campagnes.store'), ['annee_n1' => 2028])->assertRedirect();
        $this->assertDatabaseHas('campaigns', ['annee_n1' => 2028, 'etape' => 3]);
    }

    public function test_avant_la_ponderation_les_federations_eligibles_sont_annoncees(): void
    {
        Campaign::create(['annee_n1' => 2027, 'etape' => 3, 'statut' => 'en_cours']);
        foreach (['Judo', 'Boxe'] as $nom) {
            $this->federation('Fédération Burkinabè de '.$nom)->reports()->create(['type' => 'programme_budgetise', 'year' => 2027, 'status' => 'valide']);
        }

        $this->actingAs($this->dshn)->get(route('campagnes.index'))->assertOk()
            ->assertSeeInOrder(['Fédérations éligibles', '2', 'programme 2027 validé', 'Pondération', 'pas encore lancée'])
            ->assertDontSee('Toutes les campagnes');
    }

    public function test_le_directeur_general_voit_son_tour_sans_pouvoir_creer_de_campagne(): void
    {
        $courante = Campaign::create(['annee_n1' => 2027, 'etape' => 7, 'statut' => 'en_cours']);
        $dg = User::create(['name' => 'Directeur Général', 'email' => 'dg@example.test', 'password' => 'Test-only-password', 'role' => 'dg', 'status' => 'active']);

        $this->actingAs($dg)->get(route('campagnes.index'))->assertOk()
            ->assertSeeInOrder(['À votre tour', 'Direction générale', 'Étape 7 sur 12 · Pré-validation DG'])
            ->assertDontSee('Nouvelle campagne');
        $this->actingAs($this->dshn)->get(route('campagnes.index'))->assertOk()
            ->assertSee('Suivi de la campagne')->assertDontSee('À votre tour')
            ->assertSee(route('campagnes.show', $courante).'#campaignSummary', false);
    }

    public function test_sans_campagne_la_page_l_explique(): void
    {
        $this->actingAs($this->dshn)->get(route('campagnes.index'))->assertOk()
            ->assertSee('Aucune campagne pour le moment')
            ->assertSee('value="2027"', false);
    }
}
