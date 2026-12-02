<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\BudgetLine;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\FicheRenseignement;
use App\Models\PonderationCritere;
use App\Models\Report;
use App\Models\User;
use App\Support\PonderationGrille;
use App\Support\PropositionPonderation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Aide à la pondération : une note proposée par critère à partir du dossier de la
 * fédération (fiche N-1, rapport N-1, programme N, justifications, campagne précédente),
 * des règles réglables par la DSHN et un commentaire facultatif en cas d'écart important.
 */
class PropositionPonderationTest extends TestCase
{
    private Campaign $campagne;

    private CampaignAllocation $boxe;

    private User $federation;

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
        // Règles par défaut des critères officiels (la table des critères vient d'être créée).
        (require database_path('migrations/2026_12_02_100000_add_propositions_ponderation.php'))->up();
        Schema::table('federation_activities', function (Blueprint $table) {
            foreach (['date_debut' => 'date', 'date_fin' => 'date', 'submitted_at' => 'timestamp', 'first_submitted_at' => 'timestamp'] as $colonne => $type) {
                if (! Schema::hasColumn('federation_activities', $colonne)) {
                    $table->{$type}($colonne)->nullable();
                }
            }
        });

        $this->federation = User::create(['name' => 'Boxe', 'federation_name' => 'Fédération Burkinabè de Boxe', 'email' => 'boxe@example.test',
            'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active', 'arrete_numero' => '2019-112/MSJE/SG', 'arrete_date' => '2019-04-02']);
        $this->dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);

        // Campagne 2026 : quitus délivré (délai de 30 jours) et notes reprises pour les données stables.
        $precedente = Campaign::create(['annee_n1' => 2026, 'etape' => 12, 'statut' => 'termine']);
        CampaignAllocation::create(['campaign_id' => $precedente->id, 'user_id' => $this->federation->id, 'delai_justification_jours' => 30,
            'criteres_scores' => ['perf_2' => 5, 'couv_1' => 8, 'perf_3' => null]]);

        $this->campagne = Campaign::create(['annee_n1' => 2027, 'etape' => 4, 'statut' => 'en_cours']);
        $this->boxe = CampaignAllocation::create(['campaign_id' => $this->campagne->id, 'user_id' => $this->federation->id]);
    }

    /** Dossier complet : fiche 2026 soumise, rapport 2026, programme 2027 validé, 10 justifications 2026. */
    private function dossier(string $statutFiche = 'soumise'): void
    {
        FicheRenseignement::create(['user_id' => $this->federation->id, 'annee' => 2026, 'statut' => $statutFiche, 'submitted_at' => '2026-11-20 10:00:00', 'donnees' => [
            'execution' => ['programmees' => ['nat' => 12, 'inter' => 9], 'realisees' => ['nat' => 9, 'inter' => 6], 'hors_programme' => ['nat' => 3, 'inter' => 1]],
            'financements' => ['subvention' => 24000000, 'fonds_propres' => 5000000, 'apport_partenaires' => 5000000, 'nb_partenaires' => 4],
            'performance' => ['competitions' => ['zonales' => 3, 'continentales' => 1, 'internationales' => 2],
                'medailles' => ['zonales' => ['or' => 5, 'argent' => 8, 'bronze' => 4], 'continentales' => ['or' => 1, 'bronze' => 9], 'internationales' => ['argent' => 1]]],
            'gouvernance' => ['instances' => ['assemblee_generale' => 2], 'formations' => ['hommes' => 30, 'femmes' => 3], 'passages_grade' => ['hommes' => 12, 'femmes' => 4]],
        ]]);
        $rapport = Report::create(['user_id' => $this->federation->id, 'type' => 'rapport_activite', 'year' => 2026, 'status' => 'valide']);
        BudgetLine::create(['report_id' => $rapport->id, 'axe' => 2, 'axe_label' => 'Axe 2', 'sous_axe_code' => '2.1', 'sous_axe_label' => 'Compétitions',
            'numero_ligne' => 1, 'designation' => 'Championnat national seniors', 'montant' => 4500000]);
        Report::create(['user_id' => $this->federation->id, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'valide']);
        foreach (range(1, 10) as $i) {
            FederationActivity::create(['user_id' => $this->federation->id, 'year' => 2026, 'status' => 'valide', 'designation' => 'Activité '.$i, 'montant' => 100000,
                'date_debut' => '2026-03-01', 'date_fin' => '2026-03-05',
                // Délai : 30 jours après la fin, soit le 04/04/2026 ; la dixième arrive en retard.
                'first_submitted_at' => $i < 10 ? '2026-03-20 09:00:00' : '2026-05-20 09:00:00', 'submitted_at' => '2026-03-20 09:00:00']);
        }
    }

    private function propositions(): array
    {
        return PropositionPonderation::pour($this->boxe->fresh(), PonderationGrille::current()->criteres());
    }

    public function test_les_propositions_sont_calculees_a_partir_du_dossier(): void
    {
        $this->dossier();
        $p = $this->propositions();
        $c = $p['criteres'];

        $this->assertSame([1.0, 'Assemblée générale tenue en 2026 (2 sessions) (palier « 1 et plus »)'], [$c['gouv_1']['note'], $c['gouv_1']['explication']]);
        $this->assertSame([4.5, 'Taux de réalisation 2026 : 71,4 % (15 / 21 activités) × 6 = 4,3'], [$c['gouv_3']['note'], $c['gouv_3']['explication']]);
        $this->assertSame([4.0, 'Programme budgétisé 2027 validé par la DSHN'], [$c['gouv_4']['note'], $c['gouv_4']['explication']]);
        $this->assertSame([4.0, '33 cadres formés en 2026 (palier « 10 et plus »)'], [$c['gouv_6']['note'], $c['gouv_6']['explication']]);
        $this->assertSame([4.0, '3 compétitions hors zone en 2026 : 1 continentale, 2 internationales (palier « 2 et plus »)'], [$c['acti_2']['note'], $c['acti_2']['explication']]);
        $this->assertSame([6.0, '40 points-médailles en 2026 : 17 zonales × 1, 10 continentales × 2, 1 internationale × 3 (palier « 25 et plus »)'], [$c['perf_1']['note'], $c['perf_1']['explication']]);
        $this->assertSame(1.0, $c['fin_1']['note']);
        $this->assertStringStartsWith('Apport des partenaires : 14,7 % du financement 2026', $c['fin_1']['explication']);
        $this->assertStringContainsString('4 partenaires', $c['fin_1']['explication']);
        $this->assertSame([4.5, 'Rapport 2026 transmis ; 9 justifications sur 10 transmises dans le délai (90 %) × 5 = 4,5'], [$c['fin_2']['note'], $c['fin_2']['explication']]);
        $this->assertSame(3.0, $c['fin_3']['note']);

        // Indices : arrêté (note proposée), place des femmes et championnats (donnée seule).
        $this->assertSame(['indice', 2.0], [$c['gouv_2']['nature'], $c['gouv_2']['note']]);
        $this->assertNull($c['gouv_5']['note']);
        $this->assertSame('Femmes : 9 % des cadres formés (3 / 33) et 25 % des passages de grade (4 / 16)', $c['gouv_5']['explication']);
        $this->assertSame('12 activités nationales réalisées (fiche 2026), dont « Championnat national seniors » (rapport 2026)', $c['acti_1']['explication']);

        // Reprise de la campagne 2026 ; sans note l'an dernier, pas de proposition.
        $this->assertSame(['reprise', 5.0, 2026], [$c['perf_2']['nature'], $c['perf_2']['note'], $c['perf_2']['annee']]);
        $this->assertSame([null, 'Pas de note lors d’une campagne précédente'], [$c['perf_3']['note'], $c['perf_3']['explication']]);

        // Fiche seulement soumise : propositions tirées de la fiche provisoires, pas les autres.
        $this->assertTrue($p['provisoire']);
        $this->assertTrue($c['gouv_3']['provisoire']);
        $this->assertFalse($c['gouv_4']['provisoire']);
        $this->assertSame(['calcul' => 9, 'indice' => 3, 'reprise' => 11], $p['natures']);
        $this->assertSame(1 + 2 + 4.5 + 4 + 4 + 4 + 6 + 5 + 1 + 4.5 + 3 + 8, $p['total']);
    }

    public function test_sans_fiche_ni_rapport_les_criteres_tires_du_dossier_n_ont_pas_de_proposition(): void
    {
        $c = $this->propositions()['criteres'];

        $this->assertNull($c['gouv_3']['note']);
        $this->assertSame('Fiche de renseignement 2026 non transmise : pas de proposition', $c['gouv_3']['explication']);
        $this->assertSame([0.0, 'Rapport d’activité 2026 non transmis'], [$c['fin_2']['note'], $c['fin_2']['explication']]);
        $this->assertSame([0.0, 'Programme budgétisé 2027 non déposé'], [$c['gouv_4']['note'], $c['gouv_4']['explication']]);

        $this->actingAs($this->dshn)->get(route('campagnes.ponderation.federation', [$this->campagne, $this->boxe]))->assertOk()
            ->assertSee('Notes proposées par la plateforme')
            ->assertSee('Aucune fiche de renseignement 2026 transmise');
    }

    public function test_la_page_de_notation_affiche_les_propositions(): void
    {
        $this->dossier();

        $this->actingAs($this->dshn)->get(route('campagnes.ponderation.federation', [$this->campagne, $this->boxe]))->assertOk()
            ->assertSee('Notes proposées par la plateforme')
            ->assertSee('pas encore validée', false)
            ->assertSee('Taux de réalisation 2026 : 71,4 % (15 / 21 activités) × 6 = 4,3')
            ->assertSee('data-proposition="4.5"', false)
            ->assertSee('Repris de 2026')
            ->assertSee('Note libre')
            ->assertSee('Reprendre les propositions des 12 critères vides')
            ->assertSee('js/ponderation-propositions.js', false)
            ->assertSee(route('dshn.ponderation.index').'#propositions', false);
    }

    public function test_l_enregistrement_garde_les_propositions_et_le_commentaire_d_un_ecart(): void
    {
        $this->dossier('validee');
        $id = $this->boxe->id;

        $this->actingAs($this->dshn)->post(route('campagnes.ponderation.update', $this->campagne), [
            'scores' => [$id => ['gouv_1' => 1, 'perf_1' => 3, 'gouv_3' => 4]],
            'commentaires' => [$id => ['perf_1' => '  Médailles zonales surtout en juniors.  ', 'gouv_1' => 'Sans écart : non conservé.']],
        ])->assertRedirect(route('campagnes.show', $this->campagne).'#ponderation');

        $boxe = $this->boxe->fresh();
        $this->assertSame(6, (int) $boxe->criteres_propositions['perf_1']);
        $this->assertSame(['perf_1' => 'Médailles zonales surtout en juniors.'], $boxe->criteres_commentaires);
        $this->assertSame(['perf_1'], PropositionPonderation::ecarts($boxe, ['gouv_1' => 1, 'perf_1' => 8, 'gouv_3' => 6]));

        $log = ActivityLog::where('description', 'like', '%a mis à jour la pondération%')->sole();
        $this->assertSame(['note' => 3, 'proposition' => 6, 'commentaire' => 'Médailles zonales surtout en juniors.'],
            array_map(fn ($v) => is_float($v) ? (int) $v : $v, $log->details['ecarts_propositions']['Fédération Burkinabè de Boxe']['Médailles remportées par niveau de compétitions']));

        // Liste des fédérations : l'écart apparaît, avec son commentaire.
        $this->get(route('campagnes.show', $this->campagne))->assertOk()
            ->assertSee('Écart avec les propositions')
            ->assertSee('1 écart important')
            ->assertSee('1 commenté');

        // Page de notation : l'écart est signalé et le commentaire réaffiché.
        $this->get(route('campagnes.ponderation.federation', [$this->campagne, $this->boxe]))->assertOk()
            ->assertSee('Médailles zonales surtout en juniors.')
            ->assertSee('Écart de <span data-prop-ecart-valeur>3</span> points', false)
            ->assertDontSee('pas encore validée', false);
    }

    public function test_la_dshn_regle_les_propositions_sur_la_grille(): void
    {
        $this->dossier();
        $cadres = PonderationCritere::where('slug', 'gouv_6')->first();
        $centre = PonderationCritere::where('slug', 'perf_3')->first();
        $partenaires = PonderationCritere::where('slug', 'fin_1')->first();

        $this->actingAs($this->dshn)->get(route('dshn.ponderation.index'))->assertOk()
            ->assertSee('Propositions')
            ->assertSee('1 et plus → 2 · 5 et plus → 3 · 10 et plus → 4')
            ->assertSee('Proportionnel : taux × 6');
        $this->get(route('dshn.ponderation.index', ['edition' => 'propositions']))->assertOk()
            ->assertSee('name="regles['.$cadres->id.'][paliers][0][seuil]"', false);

        // Points au-delà du barème, pourcentage au-delà de 100 % : refusés.
        $this->put(route('dshn.ponderation.propositions.update'), ['_form' => 'propositions', 'regles' => [
            $cadres->id => ['source' => 'cadres_formes', 'source_initiale' => 'cadres_formes', 'paliers' => [['seuil' => 1, 'points' => 9]]],
            $partenaires->id => ['source' => 'part_partenaires', 'source_initiale' => 'part_partenaires', 'paliers' => [['seuil' => 120, 'points' => 5]]],
        ]])->assertSessionHasErrors(['regles.'.$cadres->id.'.paliers', 'regles.'.$partenaires->id.'.paliers']);

        // Nouveaux paliers pour les cadres formés ; nouvelle source (sans seuils) pour le centre d'excellence.
        $this->put(route('dshn.ponderation.propositions.update'), ['_form' => 'propositions', 'regles' => [
            $cadres->id => ['source' => 'cadres_formes', 'source_initiale' => 'cadres_formes', 'paliers' => [['seuil' => 50, 'points' => 4], ['seuil' => 1, 'points' => 1], ['seuil' => '', 'points' => '']]],
            $centre->id => ['source' => 'cadres_formes', 'source_initiale' => 'reprise', 'paliers' => [['seuil' => 99, 'points' => 4]]],
        ]])->assertRedirect(route('dshn.ponderation.index').'#propositions')->assertSessionHasNoErrors();

        $this->assertSame(['source' => 'cadres_formes', 'paliers' => [[1, 1], [50, 4]]], $cadres->fresh()->proposition);
        $this->assertSame(['source' => 'cadres_formes'], $centre->fresh()->proposition); // seuils par défaut de la nouvelle source

        $c = $this->propositions()['criteres'];
        $this->assertSame([1.0, '33 cadres formés en 2026 (palier « 1 et plus »)'], [$c['gouv_6']['note'], $c['gouv_6']['explication']]);
        $this->assertSame(4.0, $c['perf_3']['note']); // défaut : 10 et plus → 4 (barème 4)

        $log = ActivityLog::where('description', 'like', '%règles de proposition%')->sole();
        $this->assertSame(['avant' => '1 et plus → 2 · 5 et plus → 3 · 10 et plus → 4', 'apres' => '1 et plus → 1 · 50 et plus → 4'],
            $log->details['modifications']['Formation des cadres administratifs et techniques']);

        // Les fédérations n'ont pas accès au réglage.
        $this->actingAs($this->federation)->put(route('dshn.ponderation.propositions.update'), ['regles' => []])->assertStatus(403);
    }

    public function test_arrondi_et_ecart_important(): void
    {
        $this->assertSame(4.5, PropositionPonderation::arrondir(4.29, 6));
        $this->assertSame(6.0, PropositionPonderation::arrondir(7.2, 6));
        $this->assertTrue(PropositionPonderation::ecartImportant(3, 6, 8));   // 3 > 8 / 3
        $this->assertFalse(PropositionPonderation::ecartImportant(4, 6, 8));  // 2 < 2,67
        $this->assertFalse(PropositionPonderation::ecartImportant(4, 6, 6));  // exactement un tiers : pas important
        $this->assertFalse(PropositionPonderation::ecartImportant(null, 6, 8));
    }
}
