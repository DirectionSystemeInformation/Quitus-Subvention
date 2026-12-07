<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\FicheRenseignement;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * DGF : fédérations avec leurs programmes validés, quitus et justifications ;
 * statistiques DGF, DSHN et plateforme (administration).
 */
class StatistiquesTest extends TestCase
{
    private User $federation;

    private Campaign $campagne;

    private Report $budgetise;

    private Report $reamenage;

    private FederationActivity $aExaminer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2027, 6, 30));
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        Schema::table('federation_activities', function (Blueprint $table) {
            foreach (['date_debut', 'date_fin'] as $c) {
                if (! Schema::hasColumn('federation_activities', $c)) {
                    $table->date($c)->nullable();
                }
            }
            if (! Schema::hasColumn('federation_activities', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable();
            }
        });

        $this->federation = User::create(['name' => 'Fédération Burkinabè de Judo', 'federation_name' => 'Fédération Burkinabè de Judo', 'email' => 'judo@example.test',
            'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);
        $this->campagne = Campaign::create(['annee_n1' => 2027, 'etape' => 12, 'statut' => 'en_cours']);
        CampaignAllocation::create(['campaign_id' => $this->campagne->id, 'user_id' => $this->federation->id, 'montant_final' => 500000, 'score_total' => 72,
            'categorie' => 'B', 'categorie_ajustee' => 'B1', 'quitus_delivered_at' => '2027-01-15 10:00:00', 'quitus_reference' => 'QUITUS-2027-0001', 'delai_justification_jours' => 30]);

        $ligne = fn (Report $r, string $d, int $m) => $r->budgetLines()->create(['axe' => 'I', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions',
            'numero_ligne' => 1, 'designation' => $d, 'montant' => $m, 'date' => '2027-03-01', 'date_fin' => '2027-03-05']);
        $this->budgetise = Report::create(['user_id' => $this->federation->id, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'valide']);
        $ligne($this->budgetise, 'Championnat national', 700000);
        $this->reamenage = Report::create(['user_id' => $this->federation->id, 'type' => 'programme_reamenage', 'year' => 2027, 'status' => 'valide']);
        $championnat = $ligne($this->reamenage, 'Championnat national', 300000);
        $stage = $ligne($this->reamenage, 'Stage des arbitres', 200000);

        $justif = fn ($l, string $status, int $montant, array $plus = []) => FederationActivity::create($plus + [
            'user_id' => $this->federation->id, 'programme_line_id' => $l->id, 'year' => 2027, 'status' => $status, 'designation' => $l->designation,
            'axe' => 'I', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions', 'montant' => $montant,
            'date_debut' => '2027-03-01', 'date_fin' => '2027-03-05', 'submitted_at' => '2027-03-20 09:00:00', 'first_submitted_at' => '2027-03-20 09:00:00']);
        $justif($stage, 'valide', 150000, ['validated_at' => '2027-03-24 09:00:00']);
        $this->aExaminer = $justif($championnat, 'soumis', 310000);
        $this->aExaminer->documents()->create(['file_path' => 'activites/test.pdf', 'original_filename' => 'facture.pdf']);
    }

    private function agent(string $role): User
    {
        return User::create(['name' => 'Agent '.$role, 'email' => $role.'@example.test', 'password' => 'Test-only-password', 'role' => $role, 'status' => 'active']);
    }

    public function test_la_dgf_voit_les_federations_leurs_programmes_valides_et_le_quitus(): void
    {
        $dgf = $this->agent('dgf');

        $this->actingAs($dgf)->get(route('dgf.federations.index', ['annee' => 2027]))
            ->assertOk()
            ->assertSeeInOrder(['Fédération Burkinabè de Judo', 'Validé', '700 000 FCFA', 'Validé', '500 000 FCFA · 2 activités', 'Délivré', 'le 15/01/2027', '1', 'validée', '2 transmises / 2']);

        $this->get(route('dgf.federations.show', [$this->federation, 'annee' => 2027]))
            ->assertOk()
            ->assertSee('réf. QUITUS-2027-0001')
            ->assertSee('Pièces à déposer 30 jours après la fin de l’activité', false)
            ->assertSee(route('campagnes.quitus.download', [$this->campagne->id, $this->federation]), false)
            ->assertSeeInOrder(['Championnat national', '01/03/2027 – 05/03/2027', '300 000 FCFA', '310 000 FCFA', 'À examiner', 'Examiner'])
            ->assertSeeInOrder(['Stage des arbitres', '200 000 FCFA', '150 000 FCFA', 'Validée', 'Consulter']);

        // Programmes validés et quitus délivré : consultables par la DGF.
        $this->get(route('activity-form.show', $this->budgetise))->assertOk();
        $this->get(route('campagnes.quitus.download', [$this->campagne, $this->federation]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Un brouillon reste privé.
        $brouillon = Report::create(['user_id' => $this->federation->id, 'type' => 'programme_budgetise', 'year' => 2028, 'status' => 'brouillon']);
        $this->get(route('activity-form.show', $brouillon))->assertForbidden();
    }

    public function test_le_menu_dgf_signale_les_justifications_a_examiner(): void
    {
        $this->actingAs($this->agent('dgf'))->get(route('dgf.activities.index'))
            ->assertOk()
            ->assertSee('Fédérations et programmes')
            ->assertSeeInOrder(['Activités à vérifier', '1', 'en attente'])
            ->assertSee(route('dgf.statistiques'), false);
    }

    public function test_les_statistiques_dgf(): void
    {
        $this->actingAs($this->agent('dgf'))->get(route('dgf.statistiques', ['annee' => 2027, 'vue' => 'graphiques']))
            ->assertOk()
            ->assertSeeInOrder(['1', 'Justifications à examiner', '1', 'Validées en 2027', '4 j', 'Délai moyen d’examen', '1 / 1', 'Quitus délivrés'])
            ->assertSee('Exécution financière')
            ->assertSee('30 %')                 // 150 000 / 500 000
            ->assertSee('Exécution par fédération')
            ->assertSee('Dernières justifications transmises');
    }

    public function test_les_statistiques_dshn_et_plateforme(): void
    {
        FicheRenseignement::create(['user_id' => $this->federation->id, 'annee' => 2026, 'statut' => 'validee',
            'donnees' => ['execution' => ['programmees' => ['nat' => 10], 'realisees' => ['nat' => 8]], 'performance' => ['medailles' => ['zonales' => ['or' => 3]]]]]);
        $dshn = $this->agent('dshn');

        $this->actingAs($dshn)->get(route('dshn.statistiques', ['annee' => 2027, 'vue' => 'graphiques']))
            ->assertOk()
            ->assertSeeInOrder(['Fédérations retenues', '500 k FCFA', 'Subvention répartie', '1 / 1', 'Quitus délivrés'])
            ->assertSeeInOrder(['80 %', 'Taux de réalisation moyen', '3', 'Médailles 2026'])
            ->assertSeeInOrder(['Classement de la campagne 2027', 'Fédération Burkinabè de Judo', '72', 'B1', '500 000 FCFA', 'Délivré'])
            ->assertSeeInOrder(['Bilan d’exécution 2026', 'Fédération Burkinabè de Judo', '80 %'], false);

        // Statistiques de la plateforme : super administrateur seulement.
        $this->get(route('admin.plateforme'))->assertForbidden();
        $admin = $this->agent('admin');
        $this->actingAs($admin)->get(route('admin.plateforme'))->assertForbidden();
        $this->actingAs($this->agent('superadmin'))->get(route('admin.plateforme', ['vue' => 'graphiques']))
            ->assertOk()->assertSee('Statistiques de la plateforme')->assertSee('Connexions réussies par jour')->assertSee('Comptes par profil');
        $this->actingAs($admin)->get(route('admin.statistiques', ['annee' => 2027]))->assertOk();

        // La DGF n'accède pas aux statistiques DSHN.
        $this->actingAs($this->agent('dgf'))->get(route('dshn.statistiques'))->assertForbidden();
    }
}
