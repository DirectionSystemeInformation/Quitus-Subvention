<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\BudgetLine;
use App\Models\CampagneEtape;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\FicheRenseignement;
use App\Models\Report;
use App\Support\AnalyseActivites;
use App\Support\AnalyseBudgetaire;
use App\Support\AnalyseCircuit;
use App\Support\AnalyseParite;
use App\Support\HistoriqueEtapes;
use App\Support\MouvementsCategorie;
use Illuminate\Support\Facades\DB;
use Tests\Support\ScenarioPilotage;
use Tests\TestCase;

/**
 * Analyses complémentaires : catégories, concentration de l'enveloppe et athlètes (portail Talents) dans
 * « Budget et efficience » ; « Activités par axe » ; « Parité et classement » ; « Délais du circuit »
 * (historique des étapes, examen DSHN et DGF, dépôts de dernière minute) ; comparateur ; simulateur.
 */
class StatistiquesAnalysesTest extends TestCase
{
    use ScenarioPilotage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerScenario();

        // Axes : programme réaménagé 2026 de la Boxe (I.1, II.2, III.3) et lignes de la Lutte au championnat national (II.1).
        $boxe = Report::where('user_id', $this->f['Boxe']->id)->where('type', 'programme_reamenage')->where('year', 2026)->first();
        foreach ([['Championnat national cadets', 16e6, 'I', 'I.1', 'Championnat de jeunes et relève sportive', 'Politique Nationale des Sports AXE-1 : Masse et relève sportive'],
            ['Tournoi zonal', 6e6, 'II', 'II.2', 'Activités sous-régionales', 'Politique Nationale des Sports AXE-2 : Élite'],
            ['Fonctionnement', 8e6, 'III', 'III.3', 'Fonctionnement', 'Politique Nationale des Sports AXE 3 : Cadre d’évolution']] as $i => [$designation, $montant, $axe, $code, $label, $axeLabel]) {
            BudgetLine::create(['report_id' => $boxe->id, 'axe' => $axe, 'axe_label' => $axeLabel, 'sous_axe_code' => $code, 'sous_axe_label' => $label,
                'numero_ligne' => $i + 1, 'designation' => $designation, 'montant' => $montant]);
        }
        $this->programme('Judo', 'programme_reamenage', 2026, 'valide', [['Championnat d’Afrique', 20e6, null, null, null, 'II', 'II.4', 'Activités continentales', 'Politique Nationale des Sports AXE-2 : Élite']]);
        $this->programme('Natation', 'programme_reamenage', 2026, 'valide', [['Équipements', 5e6, null, null, null, 'III', 'III.3', 'Fonctionnement', 'Politique Nationale des Sports AXE 3 : Cadre d’évolution']]);
        $lutte = Report::where('user_id', $this->f['Lutte']->id)->where('type', 'programme_reamenage')->where('year', 2026)->first();
        BudgetLine::where('report_id', $lutte->id)->update(['axe' => 'II', 'axe_label' => 'Politique Nationale des Sports AXE-2 : Élite', 'sous_axe_code' => 'II.1', 'sous_axe_label' => 'Championnat national d’élite']);
        foreach (['Boxe' => ['I', 'I.1', 'Championnat de jeunes et relève sportive'], 'Judo' => ['II', 'II.4', 'Activités continentales'], 'Natation' => ['III', 'III.3', 'Fonctionnement']] as $nom => [$axe, $code, $label]) {
            FederationActivity::where('user_id', $this->f[$nom]->id)->where('year', 2026)->where('status', 'valide')->update(['axe' => $axe, 'sous_axe_code' => $code, 'sous_axe_label' => $label]);
        }

        // Fiches 2026 et 2025 : activités nationales / internationales, cadres formés et passages de grade.
        $boxe2026 = FicheRenseignement::where('user_id', $this->f['Boxe']->id)->where('annee', 2026)->first();
        $boxe2026->update(['donnees' => array_replace_recursive($boxe2026->donnees, [
            'execution' => ['programmees' => ['nat' => 10, 'inter' => 4], 'realisees' => ['nat' => 8, 'inter' => 2], 'hors_programme' => ['nat' => 1, 'inter' => 0]],
            'gouvernance' => ['formations' => ['femmes' => 3, 'hommes' => 9], 'passages_grade' => ['femmes' => 2, 'hommes' => 2]],
        ])]);
        $boxe2025 = FicheRenseignement::where('user_id', $this->f['Boxe']->id)->where('annee', 2025)->first();
        $boxe2025->update(['donnees' => array_replace_recursive($boxe2025->donnees, ['gouvernance' => ['formations' => ['femmes' => 1, 'hommes' => 9]]])]);

        // Portail Talents : trois athlètes validés à la Boxe (dont un à haut potentiel, plus un brouillon), deux au Judo.
        $discipline = DB::table('talent_disciplines')->insertGetId(['nom' => 'Boxe anglaise', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['Boxe' => [['Validé', true], ['Validé', false], ['Validé', false], ['Brouillon', false]], 'Judo' => [['Validé', false], ['Validé', false]]] as $nom => $athletes) {
            $federation = DB::table('talent_federations')->insertGetId(['user_id' => $this->f[$nom]->id, 'sigle' => mb_strtoupper(mb_substr($nom, 0, 4)), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($athletes as $i => [$statut, $hautPotentiel]) {
                DB::table('talents')->insert(['code' => 'TLT-'.$nom.'-'.$i, 'nom' => 'Athlète', 'prenoms' => (string) $i, 'date_naissance' => '2004-01-01', 'genre' => 'Féminin',
                    'federation_id' => $federation, 'discipline_id' => $discipline, 'statut_profil' => $statut, 'haut_potentiel' => $hautPotentiel, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function test_budget_par_categorie_concentration_et_athletes(): void
    {
        $analyse = AnalyseBudgetaire::pour(2026);

        $this->assertSame(['Catégorie A', 'Catégorie B', 'Catégorie C', 'Catégorie D'], array_column($analyse['categories'], 'libelle'));
        $this->assertSame([40e6, 20e6, '50 %'], [$analyse['categories'][0]['demande'], $analyse['categories'][0]['final'], AnalyseBudgetaire::pct($analyse['categories'][0]['couverture'])]);

        $c = $analyse['concentration'];
        $this->assertSame([4, 'Judo', 'Natation', 13.25e6], [$c['nombre'], $c['plus_grosse']['nom'], $c['plus_petite']['nom'], $c['mediane']]);
        $this->assertEqualsWithDelta(3.08, $c['rapport'], 0.01);
        $this->assertSame([2025, '100 %'], [$c['annee_avant'], AnalyseBudgetaire::pct($c['part_premieres_avant'])]);

        $a = $analyse['athletes'];
        $this->assertSame([5, 1, 2], [$a['total'], $a['haut_potentiel'], $a['federations']]);
        $this->assertEqualsWithDelta(7.7e6, $a['par_athlete'], 1);

        $this->actingAs($this->dshn)->get(route('dshn.statistiques', ['annee' => 2026, 'vue' => 'budget']))->assertOk()
            ->assertSeeInOrder(['Par catégorie', 'Catégorie A', '40,0 M', '20,0 M', '50 %', 'Catégorie D', '9,0 M', '6,5 M', '72 %'])
            ->assertSeeInOrder(['Concentration de l’enveloppe', '4 fédérations financées · 53,0 M FCFA', 'Plus grosse / plus petite', '× 3,1', 'Judo 20,0 M FCFA · Natation 6,5 M FCFA',
                'Subvention médiane', '13,3 M FCFA'], false)
            ->assertDontSee('Part des 5 premières')
            ->assertSeeInOrder(['Athlètes suivis et subvention', 'Athlètes suivis', '5', 'dont 1 à haut potentiel', '2 / 4', 'Subvention par athlète', '7,7 M FCFA',
                'Boxe', '3', '1', '18,5 M', '6,2 M FCFA', 'Judo', '2', '0', '20,0 M', '10,0 M FCFA']);
    }

    public function test_activites_par_axe_et_portee(): void
    {
        $activites = AnalyseActivites::pour(2026);

        $this->assertSame(['Axe I · Masse et relève sportive', 'Axe II · Élite', 'Axe III · Cadre d’évolution'], $activites['axes']->pluck('libelle')->all());
        $sousAxes = $activites['axes']->flatMap(fn ($a) => $a['sous_axes'])->keyBy('code');
        $this->assertSame([16e6, 15e6, 1, 1], [$sousAxes['I.1']['prevu'], $sousAxes['I.1']['realise'], $sousAxes['I.1']['prevues'], $sousAxes['I.1']['realisees']]);
        $this->assertSame([6e6, 3e6, 3], [$sousAxes['II.1']['prevu'], $sousAxes['II.1']['realise'], $sousAxes['II.1']['prevues']]);
        $this->assertSame([20e6, 18e6, '90 %'], [$sousAxes['II.4']['prevu'], $sousAxes['II.4']['realise'], AnalyseBudgetaire::pct($sousAxes['II.4']['taux'])]);
        $this->assertSame([22e6, 18e6, '81 %'], [$activites['portees']['national']['prevu'], $activites['portees']['national']['realise'], AnalyseBudgetaire::pct($activites['portees']['national']['taux'])]);
        $this->assertSame([26e6, 18e6, '69 %'], [$activites['portees']['international']['prevu'], $activites['portees']['international']['realise'], AnalyseBudgetaire::pct($activites['portees']['international']['taux'])]);
        $this->assertSame([13e6, 6e6, '46 %'], [$activites['portees']['cadre']['prevu'], $activites['portees']['cadre']['realise'], AnalyseBudgetaire::pct($activites['portees']['cadre']['taux'])]);
        $this->assertSame([3, '80 %', '50 %', 1], [$activites['fiches']['nombre'], AnalyseBudgetaire::pct($activites['fiches']['national']['taux']),
            AnalyseBudgetaire::pct($activites['fiches']['international']['taux']), $activites['fiches']['hors_programme']]);

        $this->actingAs($this->dshn)->get(route('dshn.statistiques', ['annee' => 2026, 'vue' => 'activites']))->assertOk()
            ->assertSeeInOrder(['Activités par axe', 'Du prévu au réalisé, par axe', '4 programmes réaménagés · 8 activités prévues',
                'Axe I · Masse et relève sportive', 'I.1', 'Championnat de jeunes et relève sportive', '16,0 M', '15,0 M', '93 %',
                'Axe II · Élite', 'II.1', 'II.2', 'II.4', 'Axe III · Cadre d’évolution', 'III.3'], false)
            ->assertSeeInOrder(['National et international', 'Compétitions et activités nationales', '18,0 M FCFA', 'sur 22,0 M FCFA prévus', '81 % réalisé',
                'Activités nationales', '80 %', '8 réalisées sur 10 programmées', 'Activités internationales', '50 %', 'Hors programme', '1'], false);
    }

    public function test_parite_sur_quatre_ans_et_par_federation(): void
    {
        $parite = AnalyseParite::pour(2026);

        $this->assertSame([2023, 2024, 2025, 2026], $parite['annees']);
        $this->assertSame(2026, $parite['derniere']);
        $this->assertSame(['42 %', '25 %', '50 %'], [AnalyseBudgetaire::pct($parite['serie'][2026]['medailles']['part']),
            AnalyseBudgetaire::pct($parite['serie'][2026]['formations']['part']), AnalyseBudgetaire::pct($parite['serie'][2026]['grades']['part'])]);
        $this->assertSame([16, 38], [$parite['serie'][2026]['medailles']['femmes'], $parite['serie'][2026]['medailles']['total']]);
        $this->assertSame('10 %', AnalyseBudgetaire::pct($parite['serie'][2025]['formations']['part']));
        $this->assertSame(['Boxe', 'Judo'], $parite['federations']->pluck('nom')->all());

        $this->actingAs($this->dshn)->get(route('dshn.statistiques', ['annee' => 2026, 'vue' => 'parite']))->assertOk()
            ->assertSeeInOrder(['Parité', 'Fiches 2026 · 3 reçues', 'Médailles remportées par des femmes', '42 %', '16 sur 38 médailles en 2026',
                'Femmes parmi les cadres formés', '25 %', '3 sur 12 cadres formés en 2026', '+15 points par rapport à 2025',
                'Femmes parmi les passages de grade', '50 %'], false)
            ->assertSeeInOrder(['Par fédération en 2026', 'Boxe', '41 %', '7 / 17', '25 %', '50 %', 'Judo', '42 %', '9 / 21'], false);
    }

    public function test_mouvements_de_categorie(): void
    {
        $m = MouvementsCategorie::pour(2026);

        $this->assertSame('pret', $m['etat']);
        $this->assertSame(['montee' => 0, 'descente' => 1, 'progres' => 1, 'recul' => 0, 'stable' => 2, 'entree' => 0, 'sortie' => 0], $m['comptes']);
        $this->assertSame([1, 1, 1, 1], [$m['matrice']['A']['A'], $m['matrice']['B']['B'], $m['matrice']['C']['C'], $m['matrice']['C']['D']]);
        $this->assertSame(['descente', 'B2', 'B1'], [$m['lignes']->firstWhere('nom', 'Natation')['sens'], $m['lignes']->firstWhere('nom', 'Boxe')['avant'], $m['lignes']->firstWhere('nom', 'Boxe')['maintenant']]);
        $this->assertSame('non_notee', MouvementsCategorie::pour(2027)['etat']);

        $this->actingAs($this->dshn)->get(route('dshn.statistiques', ['annee' => 2026, 'vue' => 'parite']))->assertOk()
            ->assertSeeInOrder(['Mouvements de catégorie', 'Campagne 2025 → 2026', 'Montent de catégorie', '0', 'et 1 progresse dans sa catégorie',
                'Descendent de catégorie', '1', 'Descentes de catégorie', 'Natation', 'C3 → D1', '38 → 30 points'], false);
        $this->get(route('dshn.statistiques', ['annee' => 2027, 'vue' => 'parite']))->assertOk()
            ->assertSee('Les catégories 2027 seront connues une fois la pondération validée (étape 5).');
    }

    public function test_historique_des_etapes_enregistre_et_reconstitue(): void
    {
        // Enregistrement : changement d'étape puis clôture.
        $campagne = $this->c[2027];
        $this->travelTo(now()->addDays(3));
        $campagne->update(['etape' => 5]);
        $this->travelTo(now()->addDays(2));
        $campagne->update(['statut' => 'termine']);
        $passages = CampagneEtape::where('campaign_id', $campagne->id)->orderBy('id')->get();
        $this->assertSame([[4, true], [5, true]], $passages->map(fn ($p) => [$p->etape, $p->fin !== null])->all());
        $this->assertSame([3.0, 2.0], HistoriqueEtapes::pour($campagne)->pluck('jours')->all());

        // Campagne antérieure au suivi : reconstitution depuis le journal, fin à la délivrance du dernier quitus.
        CampagneEtape::where('campaign_id', $this->c[2025]->id)->delete();
        foreach ([['created', 'a créé la campagne 2025', '2024-12-01 08:00'], ['updated', 'a lancé la pondération de la campagne 2025 (3 fédérations retenues)', '2025-01-10 08:00'],
            ['updated', 'a validé la pondération de la campagne 2025', '2025-01-20 08:00']] as [$action, $description, $le]) {
            $log = ActivityLog::create(['action' => $action, 'description' => $description, 'subject_type' => 'campagne', 'subject_id' => $this->c[2025]->id]);
            $log->forceFill(['created_at' => $le])->save();
        }
        $reconstitue = HistoriqueEtapes::pour($this->c[2025]->refresh());
        // L'étape 12 commence au premier quitus délivré (10 avril 2025) et finit avec le dernier, le même jour.
        $this->assertSame([3, 4, 5, 12], $reconstitue->pluck('etape')->all());
        $this->assertSame([40.0, 10.0, 79.7, 0.0, 'journal'], [...$reconstitue->pluck('jours')->map(fn ($j) => round($j, 1))->all(), $reconstitue->first()['source']]);
    }

    public function test_delais_du_circuit(): void
    {
        // Étapes 2026 : la répartition renvoyée une fois par le DG (étapes 6 et 7 en deux passages).
        CampagneEtape::where('campaign_id', $this->c[2026]->id)->delete();
        $dates = [[3, '2025-12-01', '2026-01-05'], [4, '2026-01-05', '2026-01-16'], [5, '2026-01-16', '2026-01-17'], [6, '2026-01-17', '2026-01-20'], [7, '2026-01-20', '2026-01-22'],
            [6, '2026-01-22', '2026-01-24'], [7, '2026-01-24', '2026-01-25'], [8, '2026-01-25', '2026-01-28'], [9, '2026-01-28', '2026-02-03'], [10, '2026-02-03', '2026-02-10'], [11, '2026-02-10', '2026-04-15']];
        foreach ($dates as [$etape, $debut, $fin]) {
            CampagneEtape::create(['campaign_id' => $this->c[2026]->id, 'etape' => $etape, 'debut' => $debut, 'fin' => $fin]);
        }
        // Examen des programmes budgétisés 2026 : la Boxe renvoyée une fois (une ligne signalée), puis validée.
        $programmes = Report::where('type', 'programme_budgetise')->where('year', 2026)->get()->keyBy(fn ($r) => $r->user->name);
        $journal = [
            ['Boxe', 'created', 'a soumis à la DSHN le programme', '2025-12-30 10:00', null], ['Boxe', 'rejected', 'a rejeté', '2026-01-02 10:00', ['corrections' => ['Compétitions n° 1 · Championnat national' => 'Montant à revoir']]],
            ['Boxe', 'created', 'a soumis à la DSHN le programme', '2026-01-03 10:00', null], ['Boxe', 'validated', 'a validé', '2026-01-04 10:00', null],
            ['Judo', 'created', 'a soumis à la DSHN le programme', '2025-12-31 09:00', null], ['Judo', 'validated', 'a validé', '2026-01-05 09:00', null],
            ['Lutte', 'created', 'a soumis à la DSHN le programme', '2025-12-15 09:00', null], ['Lutte', 'validated', 'a validé', '2025-12-20 09:00', null],
            ['Natation', 'created', 'a soumis à la DSHN le programme', '2025-12-31 15:00', null], ['Natation', 'validated', 'a validé', '2026-01-02 15:00', null],
        ];
        foreach ($journal as [$nom, $action, $description, $le, $details]) {
            $log = ActivityLog::create(['action' => $action, 'description' => $description, 'subject_type' => 'document', 'subject_id' => $programmes[$nom]->id, 'details' => $details]);
            $log->forceFill(['created_at' => $le])->save();
        }

        $circuit = AnalyseCircuit::pour(2026);
        $etapes = $circuit['etapes']->keyBy('etape');
        $this->assertSame([2, 5.0, 2, 3.0], [$etapes[6]['passages'], $etapes[6]['jours'], $etapes[7]['passages'], $etapes[7]['jours']]);
        $this->assertSame(135.0, $etapes[3]['total']);
        $budgetises = $circuit['documents']['programme_budgetise'];
        $this->assertSame([4, 3.2, 5.0, 1, '25 %'], [$budgetises['transmis'], round($budgetises['delai_moyen'], 1), $budgetises['delai_max'], $budgetises['renvoyes'], AnalyseBudgetaire::pct($budgetises['part_renvoyes'])]);
        $this->assertSame(['Compétitions' => 1], $circuit['lignes_signalees']);
        $depots = $circuit['depots']['programme_budgetise'];
        $this->assertSame([4, 2, '50 %', '75 %'], [$depots['nombre'], $depots['dernier_jour'], AnalyseBudgetaire::pct($depots['part_dernier_jour']), AnalyseBudgetaire::pct($depots['part_trois_derniers'])]);
        $j = $circuit['justifications'];
        $this->assertSame([5, 4, '4,3 jours', 1, 1], [$j['transmises'], $j['validees'], AnalyseCircuit::duree($j['delai_moyen']), $j['renvoyees'], $j['plusieurs_renvois']]);

        $this->actingAs($this->dshn)->get(route('dshn.statistiques', ['annee' => 2026, 'vue' => 'circuit']))->assertOk()
            ->assertSeeInOrder(['Étapes de la campagne 2026', '135 jours au total', 'Traitement des rapports', '35 jours', 'Répartition de la subvention', '2 passages', '5 jours',
                'Examen des documents par la DSHN', 'Programmes budgétisés 2026', '4', '3,2 jours', '5 jours', '1', '25 %',
                'Sous-axes les plus souvent signalés', 'Compétitions', '1 ligne signalée',
                'Examen des justifications par la DGF', '4,3 jours', 'Renvoyées au moins une fois', '20 %',
                'Dépôts de dernière minute', 'Programme budgétisé 2026', '50 %', 'le dernier jour', '75 %'], false);

        // La DGF voit ses seuls délais d'examen ; la synthèse nationale n'a pas cet onglet.
        $this->actingAs($this->agent('dgf'))->get(route('dgf.statistiques', ['annee' => 2026, 'vue' => 'circuit']))->assertOk()
            ->assertSee('Délais d’examen', false)->assertSee('Examen des justifications par la DGF')->assertDontSee('Étapes de la campagne');
        $this->actingAs($this->agent('ministre'))->get(route('statistiques.nationales', ['annee' => 2026, 'vue' => 'circuit']))->assertOk()
            ->assertDontSee('Délais du circuit')->assertSee('Parité et classement');
    }

    public function test_le_comparateur_met_les_federations_cote_a_cote(): void
    {
        $boxe = CampaignAllocation::where('campaign_id', $this->c[2026]->id)->where('user_id', $this->f['Boxe']->id)->first();
        $judo = CampaignAllocation::where('campaign_id', $this->c[2026]->id)->where('user_id', $this->f['Judo']->id)->first();
        $comite = $this->agent('comite_arbitrage');

        $this->actingAs($comite)->get(route('campagnes.show', $this->c[2026]))->assertOk()->assertSee(route('campagnes.comparer', $this->c[2026]), false);
        $this->get(route('campagnes.comparer', $this->c[2026]))->assertOk()
            ->assertSee('Fédérations à comparer')->assertSee('name="federations[]" value="'.$boxe->id.'"', false)->assertDontSee('comparer-table');
        $this->get(route('campagnes.comparer', [$this->c[2026], 'federations' => [$boxe->id]]))->assertOk()
            ->assertSee('Choisissez de 2 à 4 fédérations à comparer.');

        $this->get(route('campagnes.comparer', [$this->c[2026], 'federations' => [$boxe->id, $judo->id]]))->assertOk()
            ->assertSee('js/comparateur.js', false)
            ->assertSeeInOrder(['Fédération Burkinabè de Boxe', 'Catégorie B1', 'Fédération Burkinabè de Judo', 'Catégorie A3'])
            ->assertSeeInOrder(['Classement 2026', 'Score', '61 points', '70 points', 'Rang', '2e sur 4', '1er sur 4'])
            ->assertSeeInOrder(['Subvention', 'Demandé 2026', '35,0 M FCFA', '40,0 M FCFA', 'Final 2026', '18,5 M FCFA', '20,0 M FCFA', 'Final 2025', '16,0 M FCFA', '18,0 M FCFA'])
            ->assertSeeInOrder(['Exécution 2025', 'Part de la subvention justifiée', '87 %', '83 %', 'Médailles 2025', 'Zonales', '8', '-', 'Points-médailles', '8', '-'])
            ->assertSeeInOrder(['Ressources', 'Athlètes suivis (portail Talents)', '3', '2'])
            ->assertSee('<td class="is-meilleure">', false)
            ->assertSee(route('campagnes.comparer.pdf', [$this->c[2026], 'federations' => [$boxe->id, $judo->id]]));

        // Export PDF pour la séance du comité, tracé au journal ; une sélection incomplète renvoie au choix.
        $pdf = $this->get(route('campagnes.comparer.pdf', [$this->c[2026], 'federations' => [$boxe->id, $judo->id]]))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringContainsString('comparaison-federations-2026.pdf', $pdf->headers->get('content-disposition'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'exported', 'description' => 'a exporté : comparaison de fédérations 2026']);
        $this->get(route('campagnes.comparer.pdf', [$this->c[2026], 'federations' => [$boxe->id]]))
            ->assertRedirect(route('campagnes.comparer', [$this->c[2026], 'federations' => [$boxe->id]]));

        $html = view('pdf.comparaison-federations', ['campaign' => $this->c[2026], 'auteur' => $comite,
            'comparaison' => \App\Support\ComparateurFederations::pour($this->c[2026], collect([$boxe, $judo]))])->render();
        foreach (['Comparaison de fédérations · campagne 2026', 'DIRECTION DU SPORT DE HAUT NIVEAU', 'Fédération Burkinabè de Boxe', 'Fédération Burkinabè de Judo',
            'Classement 2026', '1er sur 4', 'Part de la subvention justifiée', '<td class="meilleure">87 %</td>', 'éditée le 03/12/2026 à 10:00 par Agent comite_arbitrage'] as $texte) {
            $this->assertStringContainsString($texte, $html);
        }
    }

    /** Classeur Excel d'une réponse d'export : [nom d'onglet => lignes (tableau de valeurs)]. */
    private function classeur(\Illuminate\Testing\TestResponse $reponse): array
    {
        $fichier = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($fichier, $reponse->streamedContent());
        $classeur = \PhpOffice\PhpSpreadsheet\IOFactory::load($fichier);
        unlink($fichier);

        return collect($classeur->getAllSheets())->mapWithKeys(fn ($feuille) => [$feuille->getTitle() => $feuille->toArray(null, false, false)])->all();
    }

    public function test_l_export_d_un_onglet_ou_de_tous_les_onglets(): void
    {
        $this->actingAs($this->dshn);
        $this->get(route('dshn.statistiques', ['annee' => 2026, 'vue' => 'budget']))->assertOk()
            ->assertSeeInOrder(['name="vue" value="budget"', 'name="portee"', 'Cet onglet', 'Tous les onglets', 'name="format" value="xlsx"', 'name="format" value="pdf"'], false);

        // Cet onglet : ses chiffres clés en synthèse, puis ses seuls tableaux.
        $reponse = $this->get(route('dshn.statistiques.export', ['annee' => 2026, 'vue' => 'budget', 'portee' => 'onglet', 'format' => 'xlsx']))->assertOk();
        $this->assertStringContainsString('statistiques-dshn-budget-et-efficience-2026.xlsx', $reponse->headers->get('Content-Disposition'));
        $onglets = $this->classeur($reponse);
        $synthese = collect($onglets['Synthèse'])->mapWithKeys(fn ($ligne) => [$ligne[0] => $ligne[1]]);
        $this->assertSame(['Statistiques DSHN · Budget et efficience', '53 %', '−5 %', '13,3 M FCFA', '5 (dont 1 à haut potentiel)'],
            [$synthese->keys()->first(), $synthese['Demande couverte (final / demandé)'], str_replace('-', '−', $synthese['Écart d’arbitrage (arbitré / proposé)']), $synthese['Subvention médiane'], $synthese['Athlètes suivis (portail Talents)']]);
        $this->assertSame(['Synthèse', 'Budget par fédération', 'Budget par catégorie', 'Concentration', 'Efficience', 'Athlètes et subvention'], array_keys($onglets));

        // Tous les onglets, depuis la vue d'ensemble : la page, comparée à 2025, puis chaque analyse avec sa synthèse.
        $tout = $this->classeur($this->get(route('dshn.statistiques.export', ['annee' => 2026, 'portee' => 'tout', 'format' => 'xlsx']))->assertOk());
        $this->assertSame(['Indicateur', 'Valeur', 'En 2025', 'Évolution'], array_slice($tout['Synthèse'][4], 0, 4));
        foreach (['Classement de la campagne 2026', 'Synthèse budget et efficience', 'Synthèse activités par axe', 'Synthèse parité et classement', 'Synthèse délais du circuit',
            'Parité par fédération', 'Passages de catégorie', 'National et international', 'Examen des documents'] as $nom) {
            $this->assertArrayHasKey($nom, $tout);
        }
        $this->assertSame(['Catégorie 2025', 'Catégorie A', 'Catégorie B', 'Catégorie C', 'Catégorie D', 'Hors classement'], array_slice($tout['Passages de catégorie'][2], 0, 6));
        $this->get(route('dshn.statistiques.export', ['annee' => 2026, 'vue' => 'parite', 'portee' => 'tout', 'format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Côté DGF : l'onglet des délais d'examen s'exporte seul.
        $dgf = $this->classeur($this->actingAs($this->agent('dgf'))->get(route('dgf.statistiques.export', ['annee' => 2026, 'vue' => 'circuit', 'format' => 'xlsx']))->assertOk());
        $synthese = collect($dgf['Synthèse'])->mapWithKeys(fn ($ligne) => [$ligne[0] => $ligne[1]]);
        $this->assertSame(['4,3 jours', '1 (20 %)'], [$synthese['Délai moyen de validation par la DGF'], $synthese['Justifications renvoyées au moins une fois']]);

        // La page d'une fédération n'a pas d'onglets d'analyse : pas de choix.
        $this->actingAs($this->f['Boxe'])->get(route('statistiques.federation', ['annee' => 2026]))->assertOk()->assertDontSee('name="portee"', false);
    }

    public function test_l_export_des_federations_a_suivre(): void
    {
        $this->actingAs($this->dshn)->get(route('dshn.dashboard'))->assertOk()
            ->assertSee(route('dshn.federations-a-suivre.export', ['format' => 'xlsx']), false)
            ->assertSee(route('dshn.federations-a-suivre.export', ['format' => 'pdf']), false);

        $reponse = $this->get(route('dshn.federations-a-suivre.export', ['format' => 'xlsx']))->assertOk();
        $this->assertStringContainsString('federations-a-suivre-2026-12-03.xlsx', $reponse->headers->get('Content-Disposition'));
        $onglets = $this->classeur($reponse);
        $this->assertSame(['Fédérations à suivre', 'Fédération Burkinabè de Lutte', 'C2', 'Priorité élevée',
            '1 justification en retard ; Subvention 2025 justifiée à 42 %'], [$onglets['Fédérations à suivre'][0][0], ...array_slice($onglets['Fédérations à suivre'][3], 0, 4)]);
        $this->assertSame(['Fédération Burkinabè de Lutte', 'Priorité élevée', '1 justification en retard', 'Retard ou manquement'], array_slice($onglets['Raisons, une par ligne'][3], 0, 4));
        $synthese = collect($onglets['Synthèse'])->mapWithKeys(fn ($ligne) => [$ligne[0] => $ligne[1]]);
        $this->assertSame([4, 3, 1], [$synthese['Fédérations à suivre'], $synthese['Priorité élevée (retard ou manquement constaté)'], $synthese['À surveiller (tendance ou échéance proche)']]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'exported', 'description' => 'a exporté : fédérations à suivre (XLSX)']);

        $this->get(route('dshn.federations-a-suivre.export', ['format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->f['Boxe'])->get(route('dshn.federations-a-suivre.export', ['format' => 'xlsx']))->assertForbidden();
    }

    public function test_le_simulateur_accompagne_la_repartition(): void
    {
        $this->c[2027]->update(['etape' => 6]);
        CampaignAllocation::where('campaign_id', $this->c[2027]->id)->update(['score_total' => 50, 'categorie' => 'B', 'categorie_ajustee' => 'B1']);

        $this->actingAs($this->dshn)->get(route('campagnes.show', $this->c[2027]))->assertOk()
            ->assertSeeInOrder(['Simulateur de répartition', 'Enveloppe à répartir (FCFA)', 'Ajuster le barème à l’enveloppe', 'name="bareme['], false)
            ->assertSee('data-categorie-ajustee="B1"', false)
            ->assertSee('data-montant-propose=""', false)
            ->assertSee('js/repartition-simulateur.js', false);

        // Le comité ne voit pas le simulateur (la répartition appartient à la DSHN).
        $this->actingAs($this->agent('comite_arbitrage'))->get(route('campagnes.show', $this->c[2027]))->assertOk()->assertDontSee('Simulateur de répartition');
    }
}
