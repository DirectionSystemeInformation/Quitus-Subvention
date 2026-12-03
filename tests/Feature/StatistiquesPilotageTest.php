<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\FicheRenseignement;
use App\Models\Report;
use App\Models\SessionDepot;
use App\Models\User;
use App\Support\AnalyseBudgetaire;
use App\Support\BilanCampagne;
use App\Support\FederationsASuivre;
use Tests\Support\ScenarioPilotage;
use Tests\TestCase;

/**
 * Pilotage statistique : onglet « Budget et efficience », fédérations à suivre (tableau de bord et seuils)
 * et bilan national de campagne (PDF). Situation au 3 décembre 2026 : campagnes 2025 et 2026 terminées,
 * campagne 2027 en pondération, session du programme budgétisé 2027 close le 15 décembre.
 */
class StatistiquesPilotageTest extends TestCase
{
    use ScenarioPilotage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerScenario();
    }

    public function test_l_analyse_suit_la_subvention_du_demande_au_justifie(): void
    {
        $analyse = AnalyseBudgetaire::pour(2026);
        $t = $analyse['totaux'];

        $this->assertSame([4, 4, 4, 100e6, 57e6, 54e6, 53e6, 42e6], [$t['federations'], $t['financees'], $t['quitus'], $t['demande'], $t['propose'], $t['arbitre'], $t['final'], $t['justifie']]);
        $this->assertSame(['53 %', '79 %'], [AnalyseBudgetaire::pct($analyse['indicateurs']['couverture']), AnalyseBudgetaire::pct($analyse['indicateurs']['part_justifiee'])]);
        $this->assertEqualsWithDelta(-5.26, $analyse['indicateurs']['ecart_arbitrage'], 0.01);
        $this->assertSame(['Judo', 'Boxe', 'Lutte', 'Natation'], $analyse['lignes']->pluck('nom')->all());

        $boxe = $analyse['lignes']->firstWhere('nom', 'Boxe');
        $this->assertSame([35e6, 'B1', 'B', 17, 26.0], [$boxe['demande'], $boxe['categorie'], $boxe['lettre'], $boxe['medailles'], $boxe['points']]);
        $this->assertSame(['100 %', '57 %', '54 %', '53 %', '42 %'], array_map(fn ($e) => AnalyseBudgetaire::pct($e['part']), $analyse['etapes']));

        // Efficience : coût moyen national = 46,5 M / 50 points ; la Lutte, financée, n'a déclaré aucune médaille.
        $efficience = $analyse['efficience'];
        $this->assertEqualsWithDelta(930000, $efficience['moyenne'], 0.01);
        $this->assertSame(['Boxe'], $efficience['plus_bas']->pluck('nom')->all());
        $this->assertSame(['Judo'], $efficience['plus_eleves']->pluck('nom')->all());
        $this->assertSame(['Lutte'], $efficience['sans_medaille']->pluck('nom')->all());
        $this->assertStringContainsString('<svg class="budget-nuage-svg"', $efficience['nuage']);
        $this->assertStringContainsString('Moins cher que la moyenne', $efficience['nuage']);
        $this->assertSame(['total' => 38, 'hors_zone' => 8, 'part' => '42 %'], ['total' => $analyse['medailles']['total'], 'hors_zone' => $analyse['medailles']['hors_zone'],
            'part' => AnalyseBudgetaire::pct($analyse['medailles']['part_femmes'])]);
        $this->assertSame(['18 %', '11 %', 3, 4], [AnalyseBudgetaire::pct($analyse['cofinancement']['part']), AnalyseBudgetaire::pct($analyse['cofinancement']['avant']),
            $analyse['fiches']['recues'], $analyse['fiches']['attendues']]);

        // Filtre sur une fédération : ses seuls montants, mais la moyenne reste nationale.
        $filtree = AnalyseBudgetaire::pour(2026, collect([$this->f['Boxe']->id]));
        $this->assertSame([35e6, 18.5e6], [$filtree['totaux']['demande'], $filtree['totaux']['final']]);
        $this->assertEqualsWithDelta(930000, $filtree['efficience']['moyenne'], 0.01);

        // Demande incomplète (programme de la Natation absent) : couverture sur les seules fédérations dont la demande est connue,
        // barres sans part de la demande.
        Report::where('user_id', $this->f['Natation']->id)->where('type', 'programme_budgetise')->where('year', 2026)->delete();
        $incomplete = AnalyseBudgetaire::pour(2026);
        $this->assertSame([3, 91e6, '51 %'], [$incomplete['totaux']['avec_demande'], $incomplete['totaux']['demande'], AnalyseBudgetaire::pct($incomplete['indicateurs']['couverture'])]);
        $this->assertSame([null, null, null, null, null], array_column($incomplete['etapes'], 'part'));
        $this->assertNull($incomplete['lignes']->firstWhere('nom', 'Natation')['demande']);

        // Campagne en pondération : rien à justifier ni de médailles, sans erreur.
        $enCours = AnalyseBudgetaire::pour(2027);
        $this->assertNull($enCours['totaux']['final']);
        $this->assertNull($enCours['efficience']['nuage']);
    }

    public function test_l_onglet_budget_et_efficience_des_statistiques(): void
    {
        $this->actingAs($this->dshn)->get(route('dshn.statistiques', ['annee' => 2026, 'vue' => 'budget']))->assertOk()
            ->assertSee('class="vue-bascule-option is-active"', false)
            ->assertSeeInOrder(['Vue d’ensemble', 'Graphiques', 'Tableaux', 'Budget et efficience'])
            ->assertSee(route('campagnes.bilan.pdf', $this->c[2026]), false)
            ->assertSeeInOrder(['Demandé, accordé, justifié', 'Demandé', '100 %', '100,0 M FCFA', 'Proposé', '57 %', '57,0 M FCFA', 'Arbitré', '54,0 M FCFA', 'Final', '53,0 M FCFA', 'Justifié', '42 %', '42,0 M FCFA'])
            ->assertSeeInOrder(['Demande couverte', '53 %', 'Écart d’arbitrage', '−5 %', 'Subvention justifiée', '79 %'])
            ->assertSeeInOrder(['Judo', '40,0 M', '20,0 M', '50 %', '18,0 M', '90 %', 'Boxe', '35,0 M', '18,5 M', '52 %', '15,0 M', '81 %', 'Lutte', '16,0 M', '8,0 M', '50 %', '3,0 M', '37 %', 'Natation', '9,0 M', '6,5 M', '72 %', '6,0 M', '92 %'])
            ->assertSeeInOrder(['Total', '100,0 M', '53,0 M', '53 %', '42,0 M', '79 %'])
            ->assertSeeInOrder(['Efficience : subvention et médailles', 'budget-nuage-svg', 'Moyenne nationale : 930 k FCFA par point-médaille',
                'Coût par point-médaille le plus bas', 'Boxe', '712 k FCFA', 'Coût par point-médaille le plus élevé', 'Judo', '833 k FCFA',
                'Financées sans médaille déclarée', 'Lutte', 'Cofinancement', '18 % des ressources déclarées', 'contre 11 % en 2025'], false)
            ->assertSee('Médailles : fiches de renseignement 2026 (3 reçues sur 4 fédérations financées), transmises pour la campagne 2027.');

        // Campagne en pondération : pas de bilan, et l'efficience attend la validation du Ministre.
        $this->get(route('dshn.statistiques', ['annee' => 2027, 'vue' => 'budget']))->assertOk()
            ->assertDontSee('Bilan de la campagne (PDF)')
            ->assertSee('Aucune subvention finale pour l’instant : l’efficience se calcule après la validation du Ministre.', false);

        // La vue « Tableaux » et les exports reprennent les deux tableaux.
        $this->get(route('dshn.statistiques', ['annee' => 2026, 'vue' => 'tableaux']))->assertOk()
            ->assertSee('Demandé, accordé, justifié par fédération (campagne 2026)')
            ->assertSee('Efficience : subvention 2026 et médailles 2026 (fiches de renseignement)');
        foreach (['xlsx', 'pdf'] as $format) {
            $this->get(route('dshn.statistiques.export', ['annee' => 2026, 'format' => $format]))->assertOk()->assertDownload();
        }

        // Synthèse nationale (DG) : même onglet ; la DGF n'a pas cet onglet.
        $this->actingAs($this->agent('dg'))->get(route('statistiques.nationales', ['annee' => 2026, 'vue' => 'budget']))->assertOk()
            ->assertSee('Demandé, accordé, justifié')->assertSee(route('campagnes.bilan.pdf', $this->c[2026]), false);
        $this->actingAs($this->agent('dgf'))->get(route('dgf.statistiques', ['annee' => 2026, 'vue' => 'budget']))->assertOk()
            ->assertDontSee('Budget et efficience')->assertDontSee('Demandé, accordé, justifié');
    }

    public function test_les_federations_a_suivre_donnent_leur_priorite_et_leurs_raisons(): void
    {
        $liste = FederationsASuivre::liste()->keyBy(fn ($l) => $l['federation']->name);

        $this->assertSame(['Lutte', 'Judo', 'Natation', 'Boxe'], $liste->keys()->all());
        $this->assertSame(['elevee', 'elevee', 'elevee', 'surveiller'], $liste->pluck('priorite')->values()->all());
        $this->assertSame([
            ['1 justification en retard', true],
            ['Subvention 2025 justifiée à 42 %', true],
            ['1 justification transmise hors délai en 2026', false],
            ['1 activité à justifier · échéance le 10/12/2026', false],
            ['Programme budgétisé 2027 non transmis · clôture le 15/12/2026', false],
        ], array_map(fn ($s) => [$s['texte'], $s['fort']], $liste['Lutte']['signaux']));
        $this->assertSame([['Programme budgétisé 2027 renvoyé 2 fois', true], ['Programme budgétisé 2027 à corriger · clôture le 15/12/2026', false]],
            array_map(fn ($s) => [$s['texte'], $s['fort']], $liste['Judo']['signaux']));
        $this->assertSame([['Justification « Coupe nationale » renvoyée 2 fois', true], ['Score 2026 : −8 points (C3 → D1)', false]],
            array_map(fn ($s) => [$s['texte'], $s['fort']], $liste['Natation']['signaux']));
        $this->assertSame([['Programme budgétisé 2027 non transmis · clôture le 15/12/2026', false]], array_map(fn ($s) => [$s['texte'], $s['fort']], $liste['Boxe']['signaux']));
        $this->assertSame(['C2', 'A3', 'D1', 'B1'], $liste->pluck('categorie')->values()->all());
    }

    public function test_le_tableau_de_bord_affiche_les_federations_a_suivre(): void
    {
        $this->actingAs($this->dshn)->get(route('dshn.dashboard'))->assertOk()
            ->assertSeeInOrder(['Fédérations à suivre', 'Calculé à l’ouverture · 4 fédérations', 'Toutes (4)', 'Priorité élevée (3)', 'À surveiller (1)'], false)
            ->assertSeeInOrder(['Fédération Burkinabè de Lutte', 'Catégorie C2 · priorité élevée', '1 justification en retard', 'Subvention 2025 justifiée à 42 %',
                'Fédération Burkinabè de Judo', 'Fédération Burkinabè de Natation', 'Fédération Burkinabè de Boxe', 'Catégorie B1 · à surveiller'], false)
            ->assertSee('class="suivi-signal is-fort"', false)
            ->assertSee(route('dshn.federations.show', $this->f['Lutte']), false)
            ->assertSee(route('dshn.delais.index').'#suiviSeuilsTitre', false)
            ->assertSee('js/federations-a-suivre.js', false);

        // Sans signal : la carte le dit.
        ActivityLog::query()->delete();
        SessionDepot::query()->delete();
        FederationActivity::query()->delete();
        Report::query()->delete();
        CampaignAllocation::query()->update(['quitus_delivered_at' => null, 'score_total' => 50]);
        $this->get(route('dshn.dashboard'))->assertOk()
            ->assertSee('Aucune fédération à suivre avec les seuils actuels', false)
            ->assertSee('Calculé à l’ouverture · 0 fédération', false);
    }

    public function test_les_seuils_du_suivi_se_reglent_dans_delais_et_sessions(): void
    {
        $this->actingAs($this->dshn)->get(route('dshn.delais.index'))->assertOk()
            ->assertSeeInOrder(['Seuils du suivi des fédérations', 'Subvention peu justifiée', 'value="70"', 'Renvois répétés', 'value="2"', 'Score en baisse', 'value="5"', 'Échéance proche', 'value="15"'], false);

        $this->put(route('dshn.delais.suivi.update'), ['seuils' => ['suivi_part_justifiee' => 150, 'suivi_renvois' => 2, 'suivi_baisse_score' => 5, 'suivi_jours_echeance' => 15]])
            ->assertSessionHasErrors('seuils.suivi_part_justifiee');

        $this->put(route('dshn.delais.suivi.update'), ['seuils' => ['suivi_part_justifiee' => 40, 'suivi_renvois' => 3, 'suivi_baisse_score' => 10, 'suivi_jours_echeance' => 5]])
            ->assertRedirect(route('dshn.delais.index').'#suiviSeuilsTitre')->assertSessionHas('status', 'Seuils du suivi des fédérations enregistrés.');
        $this->assertSame(['suivi_part_justifiee' => 40, 'suivi_renvois' => 3, 'suivi_baisse_score' => 10, 'suivi_jours_echeance' => 5], FederationsASuivre::seuils());
        $journal = ActivityLog::where('action', 'updated')->latest('id')->first();
        $this->assertStringContainsString('a modifié les seuils du suivi des fédérations (subvention peu justifiée (%) : 70 → 40', $journal->description);
        $this->assertSame(['avant' => 2, 'apres' => 3], $journal->details['modifications']['Renvois répétés (renvois)']);

        // Nouveaux seuils : la Lutte (42 % > 40 %) n'est plus signalée pour sa subvention ; deux renvois ne suffisent plus,
        // une baisse de 8 points non plus, et la session qui ferme dans 12 jours n'est plus « proche » (5 jours).
        $liste = FederationsASuivre::liste()->keyBy(fn ($l) => $l['federation']->name);
        $this->assertSame(['Lutte'], $liste->keys()->all());
        $this->assertSame(['1 justification en retard', '1 justification transmise hors délai en 2026'], array_column($liste['Lutte']['signaux'], 'texte'));
    }

    public function test_le_bilan_de_campagne_rassemble_chiffres_faits_et_comparaison(): void
    {
        $bilan = BilanCampagne::donnees($this->c[2026], $this->dshn);

        $this->assertFalse($bilan['provisoire']);
        $this->assertFalse($bilan['clos']);
        $this->assertSame([
            ['Enveloppe répartie', '53,0 M FCFA', '+29 % par rapport à 2025'],
            ['Fédérations financées', '4', '+1 par rapport à 2025'],
            ['Quitus délivrés', '4 / 4', 'tous délivrés'],
            ['Subvention justifiée', '79 %', 'exercice en cours, au 03/12/2026'],
            ['Médailles obtenues en 2026', '38', 'dont 8 continentales ou plus'],
            ['Cofinancement', '18 %', 'partenaires et fonds propres'],
        ], $bilan['chiffres']);
        $this->assertSame([
            'La demande des fédérations retenues (100,0 M FCFA) a été couverte à 53 %.',
            'Exercice en cours : 79 % de la subvention justifiée et validée par la DGF au 03/12/2026.',
            'Les femmes ont remporté 42 % des médailles.',
            'La DGF a examiné les justifications en 4 jours en moyenne (9 jours en 2025).',
            'Partenaires et fonds propres représentent 18 % des ressources déclarées, contre 11 % un an plus tôt.',
        ], $bilan['faits']);
        $this->assertSame(['Catégorie A', 'Catégorie B', 'Catégorie C', 'Catégorie D'], array_column($bilan['categories'], 'libelle'));
        $this->assertSame([
            ['Dépôt des programmes budgétisés', 'du 1er décembre 2025 au 31 décembre 2025', '4 programmes transmis'],
            ['Validation par le Ministre', '3 février 2026', '53,0 M FCFA répartis'],
            ['Délivrance des quitus', 'du 10 avril 2026 au 15 avril 2026', '4 quitus délivrés'],
        ], $bilan['deroulement']);
        $this->assertSame([
            ['Enveloppe répartie', '41,0 M FCFA', '53,0 M FCFA', '+29 %'],
            ['Fédérations financées', '3', '4', '+1'],
            ['Subvention justifiée', '78 %', '79 %', '+1 point'],
            ['Médailles obtenues', '8', '38', '+375 %'],
            ['Délai moyen d’examen par la DGF', '9 jours', '4 jours', '-5 jours'],
            ['Programmes renvoyés pour correction', '0', '1', '+1'],
        ], $bilan['comparaison']);
        $this->assertSame(['Lutte : 1 justification en retard.'], $bilan['attention']);

        // Exercice 2025 clos : la part justifiée de chaque fédération compte.
        $clos = BilanCampagne::donnees($this->c[2025]);
        $this->assertContains('Une fédération a justifié moins de 70 % de sa subvention : Lutte.', $clos['faits']);
        $this->assertSame(['Lutte : 42 % de la subvention justifiée.'], $clos['attention']);
        $this->assertSame([], $clos['comparaison']);

        $html = view('pdf.bilan-campagne', $bilan)->render();
        foreach (['Bilan de la campagne de subvention 2026', 'DIRECTION DU SPORT DE HAUT NIVEAU', '1. Chiffres clés', '2. Faits marquants', '3. Répartition par catégorie',
            '4. Déroulement de la campagne', '5. Répartition et justification par fédération', '6. Comparaison avec la campagne 2025', '7. Points d’attention',
            'Fédération Burkinabè de Judo', '712 k', 'édité le 03/12/2026 à 10:00 par Agent DSHN',
            '3. Répartition par catégorie et concentration', 'Plus grosse / plus petite subvention', '× 3,1', 'Subvention médiane', '13,3 M FCFA',
            '8. Parité', 'Médailles remportées par des femmes', '42 % (16 / 38)', '9. Mouvements de catégorie', 'Par rapport à la campagne 2025',
            '10. Délais du circuit', 'Justifications 2026 : validées par la DGF en 4,3 jours en moyenne'] as $texte) {
            $this->assertStringContainsString($texte, $html);
        }
    }

    public function test_le_bilan_se_telecharge_depuis_les_campagnes(): void
    {
        $this->actingAs($this->dshn);
        $this->get(route('campagnes.show', $this->c[2026]))->assertOk()->assertSee(route('campagnes.bilan.pdf', $this->c[2026]), false);
        $this->get(route('campagnes.show', $this->c[2027]))->assertOk()->assertDontSee(route('campagnes.bilan.pdf', $this->c[2027]), false);
        $this->get(route('campagnes.index'))->assertOk()
            ->assertSee(route('campagnes.bilan.pdf', $this->c[2026]), false)->assertSee(route('campagnes.bilan.pdf', $this->c[2025]), false)
            ->assertDontSee(route('campagnes.bilan.pdf', $this->c[2027]), false);

        $reponse = $this->get(route('campagnes.bilan.pdf', $this->c[2026]))->assertOk();
        $this->assertSame('application/pdf', $reponse->headers->get('content-type'));
        $this->assertStringContainsString('bilan-campagne-2026.pdf', $reponse->headers->get('content-disposition'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'exported', 'description' => 'a exporté : bilan de la campagne 2026']);

        // Le ministre y accède aussi (synthèse nationale) ; une fédération non.
        $this->actingAs($this->agent('ministre'))->get(route('campagnes.bilan.pdf', $this->c[2026]))->assertOk();
        $this->actingAs($this->f['Boxe'])->get(route('campagnes.bilan.pdf', $this->c[2026]))->assertForbidden();
    }
}
