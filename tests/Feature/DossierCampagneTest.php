<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\BudgetLine;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FicheRenseignement;
use App\Models\Report;
use App\Models\User;
use App\Support\DossierCampagne;
use App\Support\PonderationGrille;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Dossier complet d'une fédération pour une campagne, en un PDF : fiche, rapport,
 * bilan, programmes, pondération (avec propositions et commentaires), répartition, quitus.
 */
class DossierCampagneTest extends TestCase
{
    private Campaign $campagne;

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
        Schema::table('federation_activities', function (Blueprint $table) {
            foreach (['date_debut' => 'date', 'date_fin' => 'date', 'submitted_at' => 'timestamp', 'first_submitted_at' => 'timestamp'] as $colonne => $type) {
                if (! Schema::hasColumn('federation_activities', $colonne)) {
                    $table->{$type}($colonne)->nullable();
                }
            }
        });

        $federation = User::create(['name' => 'Boxe', 'federation_name' => 'Fédération Burkinabè de Boxe', 'email' => 'boxe@example.test',
            'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active', 'arrete_numero' => '2019-112/MSJE/SG']);
        $this->dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
        $this->campagne = Campaign::create(['annee_n1' => 2027, 'etape' => 6, 'statut' => 'en_cours']);
        $this->boxe = CampaignAllocation::create(['campaign_id' => $this->campagne->id, 'user_id' => $federation->id, 'montant_propose' => 24000000,
            'criteres_scores' => ['gouv_1' => 1, 'perf_1' => 3], 'criteres_propositions' => ['gouv_1' => 1, 'perf_1' => 6],
            'criteres_commentaires' => ['perf_1' => 'Médailles surtout en juniors.'], 'score_total' => 4, 'categorie_ajustee' => 'D3']);

        FicheRenseignement::create(['user_id' => $federation->id, 'annee' => 2026, 'statut' => 'validee', 'submitted_at' => '2026-11-20 10:00:00', 'donnees' => [
            'execution' => ['programmees' => ['nat' => 12, 'inter' => 9], 'realisees' => ['nat' => 9, 'inter' => 6]],
            'gouvernance' => ['instances' => ['assemblee_generale' => 2]],
        ]]);
        $rapport = Report::create(['user_id' => $federation->id, 'type' => 'rapport_activite', 'year' => 2026, 'status' => 'valide']);
        BudgetLine::create(['report_id' => $rapport->id, 'axe' => 2, 'axe_label' => 'Axe 2', 'sous_axe_code' => '2.1', 'sous_axe_label' => 'Compétitions',
            'numero_ligne' => 1, 'designation' => 'Championnat national seniors', 'montant' => 4500000]);
        $programme = Report::create(['user_id' => $federation->id, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'valide']);
        BudgetLine::create(['report_id' => $programme->id, 'axe' => 3, 'axe_label' => 'Axe 3', 'sous_axe_code' => '3.1', 'sous_axe_label' => 'Haut niveau',
            'numero_ligne' => 1, 'designation' => 'Préparation olympique', 'montant' => 9000000]);
    }

    public function test_le_dossier_reprend_toutes_les_pieces_de_la_federation(): void
    {
        $this->actingAs($this->dshn);
        $html = view('pdf.dossier-federation', DossierCampagne::donnees($this->campagne, $this->boxe))->render();

        foreach ([
            'Dossier de subvention · Campagne 2027', 'Fédération Burkinabè de Boxe', 'Arrêté n° 2019-112/MSJE/SG',
            '1. Synthèse du dossier', 'Étape 6 · Répartition de la subvention', '4 / 100 points · catégorie D3', '24 000 000 FCFA', 'Non délivré',
            '2. Fiche de renseignement 2026', '2.1 Exécution des programmes d’activités', '2.4 Gouvernance',
            '3. Rapport d’activité 2026', '2.1 · Compétitions', 'Championnat national seniors', '4 500 000 FCFA',
            '4. Prévu / réalisé 2026', 'Pas de programme réaménagé 2026 avec quitus délivré',
            '5.1 Programme budgétisé 2027', 'Préparation olympique', '9 000 000 FCFA', 'Pas encore de programme réaménagé',
            '6. Pondération', 'Médailles remportées par niveau de compétitions', 'Médailles surtout en juniors.',
            'édité le', 'par Agent DSHN',
        ] as $texte) {
            $this->assertStringContainsString(e($texte), $html, $texte);
        }
        // L'écart important (3 au lieu de 6 sur 8) est mis en évidence.
        $this->assertStringContainsString('class="nombre  ecart "', $html);
    }

    public function test_les_acteurs_de_la_campagne_telechargent_le_pdf_et_l_export_est_trace(): void
    {
        $reponse = $this->actingAs($this->dshn)->get(route('campagnes.dossier.pdf', [$this->campagne, $this->boxe]))->assertOk();
        $this->assertSame('application/pdf', $reponse->headers->get('content-type'));
        $this->assertStringContainsString('dossier-federation-burkinabe-de-boxe-campagne-2027.pdf', $reponse->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $reponse->getContent());
        $this->assertSame('a exporté : dossier complet de la fédération 2027', ActivityLog::where('action', 'exported')->sole()->description);

        $dg = User::create(['name' => 'Directeur Général', 'email' => 'dg@example.test', 'password' => 'Test-only-password', 'role' => 'dg', 'status' => 'active']);
        $this->actingAs($dg)->get(route('campagnes.dossier.pdf', [$this->campagne, $this->boxe]))->assertOk();

        // Une fédération n'y a pas accès ; une fédération d'une autre campagne : introuvable.
        $this->actingAs($this->boxe->federation)->get(route('campagnes.dossier.pdf', [$this->campagne, $this->boxe]))->assertForbidden();
        $autre = Campaign::create(['annee_n1' => 2026, 'etape' => 12, 'statut' => 'termine']);
        $this->actingAs($this->dshn)->get(route('campagnes.dossier.pdf', [$autre, $this->boxe]))->assertNotFound();
    }

    public function test_les_liens_du_dossier_figurent_sur_la_campagne_et_la_ponderation(): void
    {
        $this->actingAs($this->dshn)->get(route('campagnes.show', $this->campagne))->assertOk()
            ->assertSee(route('campagnes.dossier.pdf', [$this->campagne, $this->boxe]), false)->assertSee('Dossier PDF');

        $this->campagne->update(['etape' => 4, 'grille_ponderation' => PonderationGrille::current()->toSnapshot()]);
        $this->get(route('campagnes.ponderation.federation', [$this->campagne, $this->boxe]))->assertOk()
            ->assertSee('Dossier complet (PDF)');
    }
}
