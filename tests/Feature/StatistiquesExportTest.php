<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Statistiques : filtres (fédération, catégorie), export Excel / PDF tracé dans le journal,
 * synthèse nationale (DG, comité, ministre) et statistiques d'une fédération (ses seules données).
 */
class StatistiquesExportTest extends TestCase
{
    private User $judo;

    private User $football;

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

        $campagne = Campaign::create(['annee_n1' => 2027, 'etape' => 12, 'statut' => 'en_cours']);
        $this->judo = $this->federation('Fédération Burkinabè de Judo');
        $this->football = $this->federation('Fédération Burkinabè de Football');
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $this->judo->id, 'montant_final' => 500000, 'score_total' => 52,
            'categorie' => 'B', 'categorie_ajustee' => 'B3', 'quitus_delivered_at' => '2027-01-15 10:00:00', 'quitus_reference' => 'QUITUS-2027-0001']);
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $this->football->id, 'montant_final' => 9100000, 'score_total' => 80.5,
            'categorie' => 'A', 'categorie_ajustee' => 'A3']);

        foreach ([[$this->judo, 'Stage des arbitres', 'valide'], [$this->judo, 'Coupe du Faso', 'rejete'], [$this->football, 'Championnat Ligue 1', 'valide']] as [$f, $nom, $statut]) {
            $a = FederationActivity::create(['user_id' => $f->id, 'year' => 2027, 'status' => $statut, 'designation' => $nom, 'axe' => 'I', 'sous_axe_code' => 'I.1',
                'sous_axe_label' => 'Compétitions', 'montant' => 150000, 'submitted_at' => '2027-03-20 09:00:00', 'validated_at' => $statut === 'valide' ? '2027-03-24 09:00:00' : null]);
            $a->documents()->create(['file_path' => 'activites/test.pdf', 'original_filename' => 'facture.pdf']);
        }
    }

    private function federation(string $nom): User
    {
        return User::create(['name' => $nom, 'federation_name' => $nom, 'email' => uniqid().'@example.test', 'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);
    }

    private function agent(string $role): User
    {
        return User::create(['name' => 'Agent '.$role, 'email' => $role.'@example.test', 'password' => 'Test-only-password', 'role' => $role, 'status' => 'active']);
    }

    public function test_le_filtre_par_categorie_et_par_federation(): void
    {
        $dshn = $this->agent('dshn');
        $this->actingAs($dshn)->get(route('dshn.statistiques', ['annee' => 2027, 'categorie' => 'A']))->assertOk()
            ->assertViewHas('stats', fn ($s) => $s['classement']->pluck('user_id')->all() === [$this->football->id]);

        $this->actingAs($this->agent('dgf'))->get(route('dgf.statistiques', ['annee' => 2027, 'federation' => $this->judo->id]))->assertOk()
            ->assertViewHas('stats', fn ($s) => $s['statuts']['valeurs'] === [0, 1, 1, 0]);

        // Une valeur inconnue est refusée.
        $this->actingAs($dshn)->get(route('dshn.statistiques', ['categorie' => 'Z']))->assertSessionHasErrors('categorie');
    }

    public function test_l_export_excel_reprend_les_filtres_et_est_trace(): void
    {
        $reponse = $this->actingAs($this->agent('dshn'))->get(route('dshn.statistiques.export', ['annee' => 2027, 'categorie' => 'B', 'format' => 'xlsx']))->assertOk();
        $this->assertStringContainsString('statistiques-dshn-2027-categorie-b.xlsx', $reponse->headers->get('Content-Disposition'));

        $fichier = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($fichier, $reponse->streamedContent());
        $classeur = IOFactory::load($fichier);
        unlink($fichier);
        $this->assertSame('Synthèse', $classeur->getSheet(0)->getTitle());
        $this->assertSame('Campagne 2027 - Catégorie B', $classeur->getSheet(0)->getCell('A2')->getValue());
        $classement = $classeur->getSheetByName('Classement de la campagne 2027');
        $this->assertSame('Fédération Burkinabè de Judo', $classement->getCell('B4')->getValue());
        $this->assertNull($classement->getCell('B5')->getValue()); // le football (catégorie A) est exclu

        $trace = ActivityLog::where('action', 'exported')->sole();
        $this->assertSame('a exporté : statistiques DSHN (XLSX)', $trace->description);
        $this->assertSame(['annee' => '2027', 'categorie' => 'B'], $trace->details['filtres']);
    }

    public function test_l_export_pdf_de_la_dgf(): void
    {
        $this->actingAs($this->agent('dgf'))->get(route('dgf.statistiques.export', ['annee' => 2027, 'format' => 'pdf']))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_la_synthese_nationale_est_reservee_au_dg_au_comite_et_au_ministre(): void
    {
        foreach (['dg', 'comite_arbitrage', 'ministre'] as $role) {
            $this->actingAs($this->agent($role))->get(route('statistiques.nationales', ['annee' => 2027]))->assertOk()
                ->assertSee('Statistiques nationales')->assertSee('Fédération Burkinabè de Football')->assertSee('Exécution financière');
        }
        $this->actingAs($this->agent('dgf'))->get(route('statistiques.nationales'))->assertForbidden();
        $this->actingAs($this->judo)->get(route('statistiques.nationales.export', ['format' => 'xlsx']))->assertForbidden();
    }

    public function test_une_federation_ne_voit_et_n_exporte_que_ses_propres_chiffres(): void
    {
        $this->actingAs($this->judo)->get(route('statistiques.federation', ['annee' => 2027]))->assertOk()
            ->assertSee('Stage des arbitres')->assertSee('Coupe du Faso')->assertDontSee('Championnat Ligue 1');

        $pdf = $this->actingAs($this->judo)->get(route('statistiques.federation.export', ['annee' => 2027, 'format' => 'xlsx']))->assertOk();
        $fichier = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($fichier, $pdf->streamedContent());
        $activites = IOFactory::load($fichier)->getSheetByName('Activités 2027')->toArray();
        unlink($fichier);
        $this->assertSame(['Coupe du Faso', 'Stage des arbitres'], array_values(array_filter(array_column(array_slice($activites, 3), 0))));

        // Les statistiques des agents lui restent fermées.
        $this->actingAs($this->judo)->get(route('dshn.statistiques'))->assertForbidden();
        $this->actingAs($this->judo)->get(route('dgf.statistiques.export', ['format' => 'xlsx']))->assertForbidden();
    }

    public function test_l_export_de_la_plateforme_est_reserve_a_l_administration(): void
    {
        $this->actingAs($this->agent('superadmin'))->get(route('admin.plateforme.export', ['format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->agent('admin'))->get(route('admin.plateforme.export', ['format' => 'pdf']))->assertForbidden();
        $this->actingAs($this->agent('dshn'))->get('/admin/statistiques-plateforme/export?format=xlsx')->assertForbidden();
    }

    public function test_trois_presentations_et_la_vue_d_ensemble_par_defaut(): void
    {
        $dshn = $this->agent('dshn');
        $this->actingAs($dshn)->get(route('dshn.statistiques', ['annee' => 2027]))->assertOk()
            ->assertViewHas('vue', 'ensemble')
            ->assertSee('Vue d’ensemble', false)->assertSee('vs 2026')                       // évolution sur un an
            ->assertSee('Fédérations par catégorie')->assertSee('class="ens-barres"', false)
            ->assertDontSee('id="g_categories"', false);                                       // pas de graphique Chart.js
        $this->actingAs($dshn)->get(route('dshn.statistiques', ['annee' => 2027, 'vue' => 'graphiques']))->assertOk()
            ->assertSee('id="g_categories"', false);
        $this->actingAs($dshn)->get(route('dshn.statistiques', ['annee' => 2027, 'vue' => 'tableaux', 'categorie' => 'A']))->assertOk()
            ->assertSee('Classement de la campagne 2027')->assertSee('<td class="">Fédération Burkinabè de Football</td>', false)->assertDontSee('<td class="">Fédération Burkinabè de Judo</td>', false)
            ->assertSee('name="vue" value="tableaux"', false);                                // la présentation suit les filtres
        $this->actingAs($dshn)->get(route('dshn.statistiques', ['vue' => 'inconnue']))->assertOk()->assertViewHas('vue', 'ensemble');
    }

    public function test_l_evolution_compare_a_l_annee_precedente_et_inverse_la_couleur_des_indicateurs_a_reduire(): void
    {
        $this->assertSame(126600000.0, \App\Support\Statistiques::nombre('126,6 M FCFA'));
        $this->assertSame(3.0, \App\Support\Statistiques::nombre('3 / 16'));
        $this->assertSame(61.3, \App\Support\Statistiques::nombre('61,3 %'));
        $this->assertNull(\App\Support\Statistiques::nombre('-'));

        $evo = \App\Support\Statistiques::evolutions(
            [['Validées en 2027', 12], ['Rejetées (à corriger)', 2], ['Quitus délivrés', '0 / 3'], ['Taux', '-']],
            [['Validées en 2026', 8], ['Rejetées (à corriger)', 4], ['Quitus délivrés', '0 / 2'], ['Taux', '50 %']]);
        $this->assertSame(['+50 %', 'hausse', true], [$evo[0]['texte'], $evo[0]['sens'], $evo[0]['favorable']]);
        $this->assertSame(['−50 %', 'baisse', true], [$evo[1]['texte'], $evo[1]['sens'], $evo[1]['favorable']]); // moins de rejets : favorable
        $this->assertSame('=', $evo[2]['texte']);
        $this->assertArrayNotHasKey(3, $evo);
    }
}
