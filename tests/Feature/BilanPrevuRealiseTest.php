<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\Report;
use App\Models\User;
use App\Support\BilanPrevuRealise;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Bilan prévu / réalisé : le programme réaménagé validé (quitus délivré) face
 * aux justifications validées par la DGF, plus les activités hors programme ;
 * sur la page du rapport d'activité et dans le dossier de la pondération.
 */
class BilanPrevuRealiseTest extends TestCase
{
    private User $judo;

    private User $dshn;

    private Report $rapport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 15));
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        (require database_path('migrations/2026_09_30_100000_add_delai_justification_to_budget_lines_table.php'))->up();
        (require database_path('migrations/2026_09_17_100000_create_ponderation_tables.php'))->up();
        if (! Schema::hasColumn('campaigns', 'grille_ponderation')) {
            (require database_path('migrations/2026_09_17_100001_add_grille_ponderation_to_campaigns_table.php'))->up();
        }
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
        $this->dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);

        // Campagne 2026 : quitus délivré sur le programme réaménagé (3 activités, 600 000 FCFA).
        $campagne = Campaign::create(['annee_n1' => 2026, 'etape' => 12, 'statut' => 'termine']);
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $this->judo->id, 'montant_final' => 600000,
            'quitus_delivered_at' => '2026-03-01', 'quitus_reference' => 'QUITUS-2026-0001', 'delai_justification_jours' => 30]);
        $reamenage = Report::create(['user_id' => $this->judo->id, 'type' => 'programme_reamenage', 'year' => 2026, 'status' => 'valide']);
        $ligne = fn (string $code, string $designation, int $montant, string $debut, string $fin) => $reamenage->budgetLines()->create([
            'axe' => 'II', 'axe_label' => 'AXE-2 : Élite', 'sous_axe_code' => $code, 'sous_axe_label' => 'Activités régionales',
            'numero_ligne' => 1, 'designation' => $designation, 'montant' => $montant, 'date' => $debut, 'date_fin' => $fin]);
        $championnat = $ligne('II.1', 'Championnat national', 300000, '2026-03-14', '2026-03-16');
        $stage = $ligne('II.2', 'Stage des arbitres', 200000, '2026-06-01', '2026-06-05');
        $ligne('II.3', 'Coupe du Faso', 100000, '2027-01-10', '2027-01-12');
        // Programme budgétisé initial : 900 000 FCFA demandés.
        Report::create(['user_id' => $this->judo->id, 'type' => 'programme_budgetise', 'year' => 2026, 'status' => 'valide'])
            ->budgetLines()->create(['axe' => 'II', 'axe_label' => 'AXE-2 : Élite', 'sous_axe_code' => 'II.1', 'sous_axe_label' => 'Activités régionales', 'numero_ligne' => 1, 'designation' => 'Demande', 'montant' => 900000]);

        $activite = fn (array $attributs) => FederationActivity::create($attributs + ['user_id' => $this->judo->id, 'year' => 2026,
            'axe' => 'II', 'axe_label' => 'AXE-2 : Élite', 'sous_axe_code' => 'II.1', 'sous_axe_label' => 'Activités régionales']);
        // Championnat validé à 280 000 (économie de 20 000), stage en contrôle, coupe à venir.
        $activite(['programme_line_id' => $championnat->id, 'status' => 'valide', 'designation' => 'Championnat national', 'montant' => 280000,
            'date_debut' => '2026-03-14', 'date_fin' => '2026-03-15', 'submitted_at' => '2026-03-20', 'first_submitted_at' => '2026-03-20']);
        $activite(['programme_line_id' => $stage->id, 'status' => 'soumis', 'designation' => 'Stage des arbitres', 'montant' => 210000,
            'date_debut' => '2026-06-01', 'date_fin' => '2026-06-05', 'submitted_at' => '2026-06-10', 'first_submitted_at' => '2026-06-10']);
        // Ancienne activité validée sans rattachement au programme.
        $activite(['status' => 'valide', 'designation' => 'Gala de fin d’année', 'montant' => 50000, 'date_debut' => '2026-11-20', 'date_fin' => '2026-11-20']);

        $this->rapport = Report::create(['user_id' => $this->judo->id, 'type' => 'rapport_activite', 'year' => 2026, 'status' => 'soumis']);
    }

    public function test_le_bilan_rapproche_le_prevu_et_le_realise_valide(): void
    {
        $bilan = BilanPrevuRealise::pour($this->judo, 2026);

        $this->assertSame([3, 1, 1, 1], [$bilan->nombrePrevues(), $bilan->nombreRealisees(), $bilan->nombreEnControle(), $bilan->nombreRestantes()]);
        $this->assertSame(600000.0, $bilan->prevu());
        $this->assertSame(280000.0, $bilan->realise());
        $this->assertSame(-20000.0, $bilan->ecart());
        $this->assertSame(33.3, $bilan->tauxRealisation());
        $this->assertSame(46.7, $bilan->tauxExecution());
        $this->assertSame(['Gala de fin d’année'], $bilan->horsProgramme->pluck('designation')->all());
        $this->assertSame(900000.0, $bilan->budgetiseInitial);

        // Sans quitus délivré pour l'année : pas de bilan.
        $this->assertNull(BilanPrevuRealise::pour($this->judo, 2025));
    }

    public function test_la_page_du_rapport_presente_le_bilan(): void
    {
        foreach ([$this->judo, $this->dshn] as $lecteur) {
            $this->actingAs($lecteur)->get(route('activity-form.show', $this->rapport))
                ->assertOk()
                ->assertSee('href="#recordBilan"', false)
                ->assertSeeInOrder(['Prévu / réalisé 2026',
                    'Activités réalisées', '1 / 3', '33,3 %', '1 en contrôle DGF',
                    'Exécution financière', '46,7 %', '280 000 FCFA sur 600 000 FCFA',
                    'Écart sur les activités réalisées', '−20 000 FCFA', '−7 % du prévu',
                    'Hors programme', '50 000 FCFA'])
                ->assertSee('Prévu : programme réaménagé 2026 validé (quitus QUITUS-2026-0001) · programme budgétisé initial : 900 000 FCFA.')
                ->assertSeeInOrder(['Championnat national', 'II.1 · prévue 14/03/2026 – 16/03/2026', 'réalisée 14/03/2026 – 15/03/2026', '300 000', '280 000', '−20 000<small>−7 %</small>', 'Validée',
                    'Stage des arbitres', '200 000', 'Transmise à la DGF',
                    'Coupe du Faso', '100 000', 'À justifier',
                    'Total', '600 000', '280 000', '−20 000<small>−7 %</small>'], false)
                ->assertSeeInOrder(['Activités validées hors programme', 'Gala de fin d’année', '50 000 FCFA']);
        }

        // Un programme n'a pas de bilan.
        $programme = Report::where('type', 'programme_reamenage')->first();
        $this->actingAs($this->dshn)->get(route('activity-form.show', $programme))->assertOk()->assertDontSee('id="recordBilan"', false);
    }

    public function test_le_dossier_de_ponderation_a_un_onglet_bilan(): void
    {
        $campagne = Campaign::create(['annee_n1' => 2027, 'etape' => 4, 'statut' => 'en_cours']);
        $allocation = CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $this->judo->id]);

        $this->actingAs($this->dshn)->get(route('campagnes.ponderation.federation', [$campagne, $allocation]))
            ->assertOk()
            ->assertSeeInOrder(['Fiche <span>2026</span>', 'Rapport <span>2026</span>', 'Programme <span>2027</span>', 'Bilan <span>2026</span>'], false)
            ->assertSeeInOrder(['Prévu / réalisé 2026', '1 / 3', '46,7 %',
                'Championnat national', 'Validée', 'Prévu 300 000 FCFA · réalisé 280 000 FCFA', '−20 000 FCFA (−7 %)',
                'Coupe du Faso', 'À justifier', 'Prévu 100 000 FCFA · réalisé –'])
            ->assertSee(route('activity-form.show', $this->rapport).'#recordBilan', false);

        // Fédération sans quitus l'an passé : le bilan l'indique.
        $boxe = User::create(['name' => 'Boxe', 'federation_name' => 'Fédération Burkinabè de Boxe', 'email' => 'boxe@example.test',
            'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);
        $autre = CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $boxe->id]);
        $this->get(route('campagnes.ponderation.federation', [$campagne, $autre]))->assertOk()
            ->assertSee('Pas de programme réaménagé 2026 avec quitus délivré : aucun bilan prévu / réalisé.');
    }
}
