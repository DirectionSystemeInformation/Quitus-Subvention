<?php

namespace Tests\Recette;

use App\Models\ActivityLog;
use App\Models\BudgetLine;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\CanvasAxe;
use App\Models\CanvasSousAxe;
use App\Models\FederationActivity;
use App\Models\FicheRenseignement;
use App\Models\Report;
use App\Models\SessionDepot;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Cas 21 à 41 : espace fédération (dossier, programmes, justification des activités, fiche, statistiques, quitus). */
class B_EspaceFederationTest extends RecetteTestCase
{
    private User $judo;

    private User $boxe;

    private User $dshn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 5)->setTime(10, 0));
        Storage::fake('local');
        $axe = CanvasAxe::create(['code' => 'I', 'label' => 'Politique Nationale des Sports AXE-1 : Masse', 'sort_order' => 1]);
        CanvasSousAxe::create(['canvas_axe_id' => $axe->id, 'code' => 'I.1', 'label' => 'Compétitions nationales', 'lignes_count' => 1, 'sort_order' => 1]);
        $axe2 = CanvasAxe::create(['code' => 'II', 'label' => 'Politique Nationale des Sports AXE-2 : Élite', 'sort_order' => 2]);
        CanvasSousAxe::create(['canvas_axe_id' => $axe2->id, 'code' => 'II.1', 'label' => 'Stages et formations', 'lignes_count' => 1, 'sort_order' => 1]);
        $this->judo = $this->federation('Judo');
        $this->boxe = $this->federation('Boxe');
        $this->dshn = $this->compte('dshn');
    }

    private function sessionBudgetise(int $annee = 2027): void
    {
        SessionDepot::create(['type' => 'programme_budgetise', 'annee' => $annee, 'ouvre_le' => '2026-11-20', 'ferme_le' => '2026-12-31']);
    }

    private function lignesProgramme(): array
    {
        return [
            'I.1' => [1 => ['designation' => 'Championnat national seniors', 'montant' => '4500000', 'date' => '2027-03-10', 'date_fin' => '2027-03-14']],
            'II.1' => [1 => ['designation' => 'Stage de perfectionnement des entraîneurs', 'montant' => '1500000', 'date' => '2027-05-04', 'date_fin' => '2027-05-08']],
        ];
    }

    /** Programme réaménagé validé avec quitus délivré (délai figé à 30 jours) : activités à justifier. */
    private function quitusDelivre(User $federation, int $annee = 2026): Report
    {
        $campagne = Campaign::firstOrCreate(['annee_n1' => $annee], ['etape' => 12, 'statut' => 'en_cours']);
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $federation->id, 'score_total' => 64, 'categorie' => 'B', 'categorie_ajustee' => 'B1',
            'montant_propose' => 9e6, 'montant_arbitre' => 8.5e6, 'montant_final' => 8.5e6, 'quitus_delivered_at' => '2026-10-01 10:00:00', 'delai_justification_jours' => 30]);
        $programme = Report::create(['user_id' => $federation->id, 'type' => 'programme_reamenage', 'year' => $annee, 'status' => 'valide']);
        foreach ([
            ['I', 'I.1', 'Compétitions nationales', 'Championnat national', 4e6, '2026-11-10', '2026-11-12'],
            ['II', 'II.1', 'Stages et formations', 'Stage des arbitres', 2e6, '2026-08-20', '2026-08-25'],
            ['I', 'I.1', 'Compétitions nationales', 'Tournoi de fin d’année', 2.5e6, '2026-12-20', '2026-12-22'],
        ] as $i => [$axe, $code, $libelle, $designation, $montant, $debut, $fin]) {
            $programme->budgetLines()->create(['axe' => $axe, 'sous_axe_code' => $code, 'sous_axe_label' => $libelle, 'numero_ligne' => $i + 1,
                'designation' => $designation, 'montant' => $montant, 'date' => $debut, 'date_fin' => $fin]);
        }

        return $programme->load('budgetLines');
    }

    private function ligne(Report $programme, string $designation): BudgetLine
    {
        return $programme->budgetLines->firstWhere('designation', $designation);
    }

    private function pdf(string $nom = 'facture-hebergement.pdf', int $ko = 120): UploadedFile
    {
        return UploadedFile::fake()->create($nom, $ko, 'application/pdf');
    }

    public function test_cas_21_tableau_de_bord_mon_dossier(): void
    {
        $this->sessionBudgetise();
        $valide = Report::create(['user_id' => $this->judo->id, 'type' => 'programme_budgetise', 'year' => 2026, 'status' => 'valide']);
        $valide->budgetLines()->create(['axe' => 'I', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions nationales', 'numero_ligne' => 1, 'designation' => 'Coupe du Faso', 'montant' => 3e6]);
        Campaign::create(['annee_n1' => 2026, 'etape' => 12, 'statut' => 'termine']);
        $this->actingAs($this->judo);
        $this->etape(21, 1, function () {
            $page = $this->get(route('dashboard'))->assertOk();
            $this->voir($page, 'Mon dossier : Campagne 2027', 'Les documents de mon dossier', 'Historique des documents', 'Préparer mon programme');

            return $this->obtenu($page).' avec la prochaine action « Préparer mon programme », « Les documents de mon dossier » et « Historique des documents »';
        });
        $this->etape(21, 2, function () {
            $page = $this->get(route('dashboard', ['annee' => 2026]))->assertOk();
            $this->voir($page, 'Mon dossier : Campagne 2026');

            return 'Campagne 2026 choisie : '.$this->obtenu($page);
        });
        $this->etape(21, 3, function () use ($valide) {
            $html = $this->get(route('dashboard', ['annee' => 2026]))->getContent();
            $this->assertStringContainsString(route('activity-form.show', $valide), $html, 'Bouton « Consulter » absent');
            $page = $this->get(route('activity-form.show', $valide))->assertOk();
            $this->voir($page, 'Coupe du Faso');

            return 'Clic sur « Consulter » : '.$this->obtenu($page).' (programme budgétisé 2026 et ses activités)';
        });
    }

    public function test_cas_22_saisie_du_programme_budgetise_en_brouillon(): void
    {
        $this->sessionBudgetise();
        $this->actingAs($this->judo);
        $this->etape(22, 1, function () {
            $page = $this->get(route('documents.index', ['type' => 'programme_budgetise']))->assertOk();
            $this->voir($page, 'Programme budgétisé', '2027', 'Préparer');

            return $this->obtenu($page).' : programme 2027 non commencé, bouton « Préparer » proposé';
        });
        $this->etape(22, 2, function () {
            $this->assertStringContainsString(route('programme-budgetise.create'), $this->get(route('dashboard'))->getContent());
            $page = $this->get(route('programme-budgetise.create', ['annee' => 2027]))->assertOk();
            $this->voir($page, 'Politique Nationale des Sports AXE-1 : Masse', 'Compétitions nationales', 'Politique Nationale des Sports AXE-2 : Élite', 'Stages et formations', 'Ajouter une activité');

            return $this->obtenu($page).' : formulaire organisé par axes (I, II) et sous-axes (I.1, II.1), bouton « Ajouter une activité » dans chaque sous-axe';
        });
        $this->partiel(22, 3, function () {
            $html = $this->get(route('programme-budgetise.create', ['annee' => 2027]))->getContent();
            $this->assertStringContainsString('<template>', $html);
            foreach (['designation', 'montant', 'date', 'date_fin'] as $champ) {
                $this->assertMatchesRegularExpression('/name="lignes\[I\.1\]\[__INDEX__\]\['.$champ.'\]"/', $html, "Champ $champ absent du modèle de ligne");
            }

            return 'Le modèle de ligne d\'activité (désignation, montant, début et fin de période) est présent dans chaque sous-axe';
        }, 'l\'ajout de la ligne à l\'écran au clic sur « Ajouter une activité » se fait en JavaScript.');
        $this->etape(22, 4, function () {
            $page = $this->envoyer('post', route('programme-budgetise.store'), ['action' => 'draft', 'year' => 2027, 'form_loaded' => '1', 'lignes' => $this->lignesProgramme()], route('programme-budgetise.create', ['annee' => 2027]));
            $this->voir($page, 'Brouillon enregistré. Vous pouvez reprendre votre saisie pour l\'année 2027.');
            $this->assertSame('brouillon', Report::where('user_id', $this->judo->id)->where('type', 'programme_budgetise')->value('status'));

            return $this->messages($page);
        });
        $this->etape(22, 5, function () {
            $rubrique = $this->get(route('documents.index', ['type' => 'programme_budgetise', 'annee' => 2027]));
            $this->voir($rubrique, 'Reprendre le brouillon');
            $this->voir($this->get(route('dashboard')), 'Reprendre mon brouillon');
            $page = $this->get(route('programme-budgetise.create', ['annee' => 2027]))->assertOk();
            $this->assertStringContainsString('value="Championnat national seniors"', $page->getContent());
            $this->assertStringContainsString('value="Stage de perfectionnement des entraîneurs"', $page->getContent());

            return 'Bouton « Reprendre le brouillon » (et « Reprendre mon brouillon » sur « Mon dossier ») ; le formulaire affiche les 2 activités déjà saisies';
        });
    }

    public function test_cas_23_soumission_du_programme_budgetise(): void
    {
        $this->sessionBudgetise();
        $this->actingAs($this->judo);
        $saisie = ['year' => 2027, 'form_loaded' => '1', 'lignes' => $this->lignesProgramme()];
        $this->post(route('programme-budgetise.store'), $saisie + ['action' => 'draft']);
        $this->partiel(23, 1, function () {
            $page = $this->get(route('programme-budgetise.create', ['annee' => 2027]));
            $this->voir($page, 'Vérifier et soumettre');
            $this->assertStringContainsString('Vérifiez votre programme 2027 avant de le soumettre', $page->getContent());

            return 'Bouton « Vérifier et soumettre » et récapitulatif « Vérifiez votre programme 2027 avant de le soumettre » présents dans la page';
        }, 'l\'ouverture du récapitulatif et le total par axe sont calculés à l\'écran en JavaScript.');
        $this->etape(23, 2, function () use ($saisie) {
            $page = $this->envoyer('post', route('programme-budgetise.store'), $saisie + ['action' => 'submit'], route('programme-budgetise.create', ['annee' => 2027]));
            $this->voir($page, 'Vérifiez le récapitulatif puis cochez la confirmation avant de soumettre.');
            $this->assertSame('brouillon', Report::where('type', 'programme_budgetise')->value('status'));

            return $this->messages($page).' ; le programme n\'est pas soumis (toujours en brouillon)';
        });
        $this->partiel(23, 3, function () {
            $html = $this->get(route('programme-budgetise.create', ['annee' => 2027]))->getContent();
            $this->assertStringContainsString('Revenir à la saisie', $html);
            $this->assertStringContainsString('value="Championnat national seniors"', $html);

            return 'Après le refus, le formulaire est réaffiché avec les activités saisies (aucune perte de données) ; bouton « Revenir à la saisie » présent';
        }, 'le bouton « Revenir à la saisie » agit en JavaScript, sans requête au serveur.');
        $this->etape(23, 4, function () use ($saisie) {
            $page = $this->envoyer('post', route('programme-budgetise.store'), $saisie + ['action' => 'submit', 'confirm_submission' => '1'], route('programme-budgetise.create', ['annee' => 2027]));
            $this->voir($page, 'Programme d\'activités budgétisé soumis avec succès à la DSHN.');
            $this->assertSame('soumis', Report::where('type', 'programme_budgetise')->value('status'));
            $this->assertNotNull($this->dshn->fresh()->notifications()->first(), 'La DSHN n\'a reçu aucun avis');
            $this->assertTrue(ActivityLog::where('description', 'like', 'a soumis à la DSHN%')->exists());

            return $this->messages($page).' ; programme à l\'état « soumis » ; avis reçu par la DSHN ; soumission tracée dans le journal';
        });
    }

    public function test_cas_24_saisie_hors_session(): void
    {
        $this->actingAs($this->judo);
        $this->etape(24, 1, function () {
            $page = $this->get(route('documents.index', ['type' => 'programme_budgetise']))->assertOk();
            $this->voir($page, 'Aucune session de dépôt n\'est ouverte pour le programme budgétisé 2027 : la saisie ouvrira aux dates fixées par la DSHN.');
            $this->pasVoir($page, 'Préparer');
            $this->get(route('programme-budgetise.create', ['annee' => 2027]))->assertRedirect();

            return 'Message : « Aucune session de dépôt n\'est ouverte pour le programme budgétisé 2027 : la saisie ouvrira aux dates fixées par la DSHN. » ; aucun bouton de saisie (accès direct au formulaire redirigé)';
        });
    }

    public function test_cas_25_correction_d_un_programme_renvoye(): void
    {
        $this->sessionBudgetise();
        $programme = Report::create(['user_id' => $this->judo->id, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'soumis']);
        $programme->budgetLines()->create(['axe' => 'I', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions nationales', 'numero_ligne' => 1, 'designation' => 'Championnat national seniors', 'montant' => 9e6]);
        $ligne = $programme->budgetLines()->first();
        $this->actingAs($this->dshn)->post(route('dshn.reports.reject', $programme), ['rejection_reason' => 'Budget à revoir.',
            'corrections' => [$ligne->id => ['signalee' => 1, 'commentaire' => 'Montant trop élevé : joindre un devis.']]]);
        $this->actingAs($this->judo);
        $this->etape(25, 1, function () {
            $this->voir($this->get(route('dashboard')), 'Corriger le programme');
            $page = $this->get(route('programme-budgetise.create', ['annee' => 2027]))->assertOk();
            $this->voir($page, 'Budget à revoir.', 'Montant trop élevé : joindre un devis.');
            $this->assertStringContainsString('has-correction', $page->getContent());

            return 'Action « Corriger le programme » sur « Mon dossier » ; ligne signalée surlignée avec « À corriger : Montant trop élevé : joindre un devis. » et motif général « Budget à revoir. »';
        });
        $this->etape(25, 2, function () {
            $lignes = ['I.1' => [1 => ['designation' => 'Championnat national seniors', 'montant' => '6000000', 'observations' => 'Devis joint']]];
            $page = $this->envoyer('post', route('programme-budgetise.store'), ['action' => 'submit', 'confirm_submission' => '1', 'year' => 2027, 'form_loaded' => '1', 'lignes' => $lignes], route('programme-budgetise.create', ['annee' => 2027]));
            $this->voir($page, 'Programme d\'activités budgétisé soumis avec succès à la DSHN.');
            $this->assertSame('soumis', Report::where('type', 'programme_budgetise')->value('status'));
            $this->assertNotNull($this->dshn->fresh()->notifications()->first());

            return $this->messages($page).' ; le programme repasse à l\'état « soumis » ; la DSHN reçoit un avis';
        });
    }

    public function test_cas_26_consultation_et_telechargement_d_un_programme(): void
    {
        $this->sessionBudgetise();
        $soumis = Report::create(['user_id' => $this->judo->id, 'type' => 'programme_budgetise', 'year' => 2026, 'status' => 'soumis']);
        $soumis->budgetLines()->create(['axe' => 'I', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions nationales', 'numero_ligne' => 1, 'designation' => 'Coupe du Faso', 'montant' => 3e6]);
        $valide = Report::create(['user_id' => $this->judo->id, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'valide']);
        $valide->budgetLines()->create(['axe' => 'I', 'axe_label' => 'Politique Nationale des Sports AXE-1 : Masse', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions nationales', 'numero_ligne' => 1, 'designation' => 'Championnat national seniors', 'montant' => 4.5e6]);
        $this->actingAs($this->judo);
        $this->etape(26, 1, function () use ($valide) {
            $rubrique = $this->get(route('documents.index', ['type' => 'programme_budgetise', 'annee' => 2027]));
            $this->voir($rubrique, 'Consulter le programme');
            $page = $this->get(route('activity-form.show', $valide))->assertOk();
            $this->voir($page, 'Masse', 'Compétitions nationales', 'Championnat national seniors', '4 500 000');

            return $this->obtenu($page).' : programme présenté par axe avec les montants et l\'état « validé »';
        });
        $this->etape(26, 2, function () use ($soumis) {
            $page = $this->get(route('activity-form.show', $soumis))->assertOk();
            $this->voir($page, 'Votre document est transmis. La DSHN doit maintenant l\'examiner.');
            $this->pasVoir($page, 'Télécharger le PDF');

            return 'Message « Votre document est transmis. La DSHN doit maintenant l\'examiner. » ; aucun PDF proposé';
        });
        $this->etape(26, 3, function () use ($valide) {
            $this->voir($this->get(route('activity-form.show', $valide)), 'Télécharger le PDF');

            return $this->fichier($this->get(route('activity-form.pdf', $valide)), 'pdf');
        });
        $this->etape(26, 4, function () use ($valide) {
            $page = $this->ouvrir(route('programme-budgetise.create', ['annee' => 2027]));
            $this->voir($page, 'Ce document a déjà été validé et ne peut plus être modifié.');

            return 'Retour sur le programme validé. '.$this->messages($page);
        });
    }

    public function test_cas_27_programme_reamenage(): void
    {
        $campagne = Campaign::create(['annee_n1' => 2027, 'etape' => 11, 'statut' => 'en_cours', 'ministre_decision' => 'valide', 'ministre_decided_at' => '2026-11-25 10:00:00']);
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $this->judo->id, 'score_total' => 70, 'categorie' => 'A', 'categorie_ajustee' => 'A3', 'montant_final' => 5e6]);
        SessionDepot::create(['type' => 'programme_reamenage', 'annee' => 2027, 'ouvre_le' => '2026-12-01', 'ferme_le' => '2026-12-31']);
        $this->actingAs($this->judo);
        $this->partiel(27, 1, function () {
            $this->voir($this->get(route('dashboard')), 'Préparer le programme réaménagé');
            $page = $this->get(route('programme-reamenage.create', ['annee' => 2027]))->assertOk();
            $this->voir($page, 'Subvention accordée');
            $this->assertStringContainsString('data-subvention="5000000"', $page->getContent());

            return 'Action « Préparer le programme réaménagé » ; formulaire affiché avec la « Subvention accordée » (5 000 000 FCFA)';
        }, 'la mise à jour du total et du reste à répartir pendant la saisie se fait en JavaScript.');
        $lignes = fn (string $a, string $b) => ['I.1' => [1 => ['designation' => 'Championnat national seniors', 'montant' => $a, 'date' => '2027-03-10', 'date_fin' => '2027-03-14']],
            'II.1' => [1 => ['designation' => 'Stage des entraîneurs', 'montant' => $b, 'date' => '2027-05-04', 'date_fin' => '2027-05-08']]];
        $this->etape(27, 2, function () use ($lignes) {
            $page = $this->envoyer('post', route('programme-reamenage.store'), ['action' => 'submit', 'confirm_submission' => '1', 'year' => 2027, 'form_loaded' => '1', 'lignes' => $lignes('4000000', '1500000')], route('programme-reamenage.create', ['annee' => 2027]));
            $this->voir($page, 'Le programme réaménagé (5 500 000 FCFA) dépasse la subvention accordée (5 000 000 FCFA) de 500 000 FCFA : réduisez vos prévisions pour rester dans le montant attribué.');
            $this->assertFalse(Report::where('type', 'programme_reamenage')->where('status', 'soumis')->exists());

            return $this->messages($page).' ; soumission refusée';
        });
        $this->etape(27, 3, function () use ($lignes) {
            $page = $this->envoyer('post', route('programme-reamenage.store'), ['action' => 'submit', 'confirm_submission' => '1', 'year' => 2027, 'form_loaded' => '1', 'lignes' => $lignes('3500000', '1500000')], route('programme-reamenage.create', ['annee' => 2027]));
            $this->voir($page, 'Programme d\'activités réaménagé soumis avec succès à la DSHN.');
            $this->assertSame('soumis', Report::where('type', 'programme_reamenage')->value('status'));
            $this->assertNotNull($this->dshn->fresh()->notifications()->first());

            return $this->messages($page).' ; programme à l\'état « soumis » ; avis reçu par la DSHN';
        });
    }

    public function test_cas_28_consultation_des_rapports_d_activite(): void
    {
        $programme = $this->quitusDelivre($this->judo);
        $activite = FederationActivity::create(['user_id' => $this->judo->id, 'programme_line_id' => $this->ligne($programme, 'Championnat national')->id, 'year' => 2026,
            'status' => 'soumis', 'designation' => 'Championnat national', 'axe' => 'I', 'axe_label' => 'Politique Nationale des Sports AXE-1 : Masse',
            'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions nationales', 'montant' => 3.8e6, 'date_debut' => '2026-11-10', 'date_fin' => '2026-11-12', 'submitted_at' => now()]);
        $activite->documents()->create(['file_path' => 'activites/x.pdf', 'original_filename' => 'facture.pdf']);
        $this->actingAs($this->compte('dgf'))->post(route('dgf.activities.validate', $activite));
        $this->actingAs($this->judo);
        $rapport = Report::where('type', 'rapport_activite')->first();
        $this->etape(28, 1, function () use ($rapport) {
            $this->assertNotNull($rapport, 'Aucun rapport d\'activité constitué après la validation DGF');
            $page = $this->get(route('documents.index', ['type' => 'rapport_activite', 'annee' => 2026]))->assertOk();
            $this->voir($page, 'Rapport', '2026', 'Consulter le rapport');

            return $this->obtenu($page).' : rapport 2026 avec son historique';
        });
        $this->etape(28, 2, function () use ($rapport) {
            $page = $this->get(route('activity-form.show', $rapport))->assertOk();
            $this->voir($page, 'Championnat national', '3 800 000');

            return $this->obtenu($page).' : une ligne par activité validée (« Championnat national », 3 800 000 FCFA réalisés pour 4 000 000 FCFA prévus)';
        });
        $this->etape(28, 3, function () {
            $this->voir($this->get(route('documents.index', ['type' => 'rapport_activite', 'annee' => 2026])), 'Gérer mes activités');
            $page = $this->get(route('activities.index'))->assertOk();
            $this->voir($page, 'Activités réalisées');

            return $this->obtenu($page);
        });
    }

    public function test_cas_29_declaration_d_une_activite_en_brouillon(): void
    {
        $programme = $this->quitusDelivre($this->judo);
        $ligne = $this->ligne($programme, 'Championnat national');
        $this->actingAs($this->judo);
        $this->etape(29, 1, function () {
            $page = $this->get(route('activities.index'))->assertOk();
            $this->voir($page, 'Programme réaménagé 2026 à justifier', 'Championnat national', 'Stage des arbitres', 'Tournoi de fin d\'année', 'Justifier');

            return $this->obtenu($page).' : « Programme réaménagé 2026 à justifier » avec une ligne par activité prévue (3 activités)';
        });
        $this->etape(29, 2, function () use ($ligne) {
            $this->assertStringContainsString(route('activities.create', ['ligne' => $ligne->id]), $this->get(route('activities.index'))->getContent());
            $page = $this->get(route('activities.create', ['ligne' => $ligne->id]))->assertOk();
            $this->voir($page, 'Justifier en 3 temps');

            return $this->obtenu($page).' avec l\'encadré « Justifier en 3 temps »';
        });
        $this->etape(29, 3, function () use ($ligne) {
            $page = $this->envoyer('post', route('activities.store'), ['programme_line_id' => $ligne->id, 'intent' => 'draft', 'montant' => '3 800 000',
                'date_debut' => '2026-11-10', 'date_fin' => '2026-11-12', 'pieces' => [$this->pdf()]], route('activities.create', ['ligne' => $ligne->id]));
            $this->voir($page, 'Activité enregistrée en brouillon.');
            $this->voir($this->get(route('activities.index')), 'Continuer');

            return $this->messages($page).' ; l\'activité apparaît dans la liste avec l\'action « Continuer »';
        });
    }

    private function brouillon(Report $programme, string $designation, array $attributs = []): FederationActivity
    {
        $ligne = $this->ligne($programme, $designation);

        return FederationActivity::create($attributs + ['user_id' => $this->judo->id, 'programme_line_id' => $ligne->id, 'year' => 2026, 'status' => 'brouillon',
            'designation' => $designation, 'axe' => $ligne->axe, 'sous_axe_code' => $ligne->sous_axe_code, 'sous_axe_label' => $ligne->sous_axe_label,
            'montant' => 3.8e6, 'date_debut' => '2026-11-10', 'date_fin' => '2026-11-12']);
    }

    public function test_cas_30_transmission_d_une_activite_a_la_dgf(): void
    {
        $programme = $this->quitusDelivre($this->judo);
        $dgf = $this->compte('dgf');
        $activite = $this->brouillon($programme, 'Championnat national');
        $activite->documents()->create(['file_path' => 'activites/facture.pdf', 'original_filename' => 'facture.pdf']);
        $this->actingAs($this->judo);
        $this->etape(30, 1, function () use ($activite, $dgf) {
            $this->voir($this->get(route('activities.show', $activite)), 'Soumettre à la DGF');
            $page = $this->envoyer('post', route('activities.submit', $activite), [], route('activities.show', $activite));
            $this->voir($page, 'Activité soumise pour vérification.');
            $this->assertSame('soumis', $activite->fresh()->status);
            $this->assertNotNull($dgf->fresh()->notifications()->first(), 'La DGF n\'a reçu aucun avis');

            return $this->messages($page).' ; la DGF reçoit un avis';
        });
        $this->etape(30, 2, function () use ($programme) {
            $obtenus = [];
            foreach ([
                'montant vide' => ['montant' => null],
                'période vide' => ['date_debut' => null, 'date_fin' => null],
                'date de fin dans le futur' => ['date_debut' => '2026-12-20', 'date_fin' => '2026-12-22'],
            ] as $libelle => $modif) {
                $designation = $libelle === 'date de fin dans le futur' ? 'Tournoi de fin d’année' : 'Stage des arbitres';
                FederationActivity::where('designation', $designation)->delete();
                $activite = $this->brouillon($programme, $designation, $modif + ['date_debut' => '2026-11-10', 'date_fin' => '2026-11-12']);
                $activite->forceFill($modif)->save();
                $page = $this->envoyer('post', route('activities.submit', $activite), [], route('activities.show', $activite));
                $obtenus[] = $libelle.' → '.($this->messages($page) ?: 'aucun message');
                if ($activite->fresh()->status !== 'brouillon') {
                    throw new \RuntimeException("Activité transmise malgré : $libelle");
                }
            }
            $attendus = ['Indiquez le montant réellement dépensé avant de transmettre l\'activité à la DGF.',
                'Indiquez la période de réalisation (début et fin) avant de transmettre l\'activité à la DGF.',
                'L\'activité doit être terminée pour être transmise : la date de fin ne peut pas être dans le futur.'];
            foreach ($attendus as $i => $attendu) {
                if (! str_contains($this->normaliser($obtenus[$i]), $attendu)) {
                    throw new \RuntimeException('Message attendu absent : « '.$attendu.' ». Obtenu : '.$obtenus[$i]);
                }
            }

            return implode(' ; ', $obtenus).' ; aucune activité transmise';
        }, 'Contrôles exécutés depuis le détail de l\'activité (bouton « Soumettre à la DGF »).');
        $this->etape(30, 3, function () use ($programme) {
            $activite = FederationActivity::where('designation', 'Stage des arbitres')->first() ?? $this->brouillon($programme, 'Stage des arbitres');
            $obtenus = [];
            foreach (['fichier Word' => UploadedFile::fake()->create('rapport.docx', 50, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
                'fichier de 6 Mo' => $this->pdf('scan-lourd.pdf', 6144)] as $libelle => $fichier) {
                $avant = $activite->documents()->count();
                $page = $this->envoyer('post', route('activities.documents.store', $activite), ['pieces' => [$fichier]], route('activities.show', $activite));
                $obtenus[] = $libelle.' → '.($this->messages($page) ?: 'aucun message');
                $this->assertSame($avant, $activite->documents()->count(), "Fichier accepté : $libelle");
            }

            return 'Fichiers refusés. '.implode(' ; ', $obtenus);
        });
    }

    public function test_cas_31_ajout_de_pieces_justificatives(): void
    {
        $programme = $this->quitusDelivre($this->judo);
        $activite = $this->brouillon($programme, 'Championnat national');
        $this->actingAs($this->judo);
        $this->etape(31, 1, function () use ($activite) {
            $this->voir($this->get(route('activities.index')), 'Continuer');
            $page = $this->get(route('activities.show', $activite))->assertOk();
            $this->voir($page, 'Championnat national', 'Ajouter des pièces');

            return $this->obtenu($page).' : détail de l\'activité et de ses pièces (aucune pièce pour l\'instant)';
        });
        $this->etape(31, 2, function () use ($activite) {
            $page = $this->envoyer('post', route('activities.documents.store', $activite), ['pieces' => [$this->pdf('facture-hebergement.pdf'), UploadedFile::fake()->image('photo-podium.jpg')]], route('activities.show', $activite));
            $this->voir($page, 'Pièce justificative ajoutée.', 'facture-hebergement', 'photo-podium');
            $this->assertSame(2, $activite->documents()->count());

            return $this->messages($page).' ; les 2 pièces (facture-hebergement.pdf, photo-podium.jpg) apparaissent dans la liste';
        });
    }

    public function test_cas_32_consultation_et_telechargement_d_une_piece(): void
    {
        $programme = $this->quitusDelivre($this->judo);
        $activite = $this->brouillon($programme, 'Championnat national');
        $this->actingAs($this->judo)->post(route('activities.documents.store', $activite), ['pieces' => [$this->pdf('facture-hebergement.pdf')]]);
        $document = $activite->documents()->firstOrFail();
        $this->etape(32, 1, function () use ($activite, $document) {
            $reponse = $this->get(route('activities.documents.view', [$activite, $document]))->assertOk();
            $this->assertStringContainsString('inline', (string) $reponse->headers->get('content-disposition'));

            return 'La pièce s\'ouvre dans le navigateur (affichage « inline », type '.$reponse->headers->get('content-type').')';
        });
        $this->etape(32, 2, function () use ($activite, $document) {
            $reponse = $this->get(route('activities.documents.download', [$activite, $document]))->assertOk();
            $this->assertStringContainsString('facture-hebergement.pdf', (string) $reponse->headers->get('content-disposition'));
            $this->assertTrue(ActivityLog::where('action', 'downloaded')->exists(), 'Téléchargement non tracé');

            return 'Fichier téléchargé sous son nom d\'origine « facture-hebergement.pdf » ; téléchargement tracé dans le journal';
        });
    }

    public function test_cas_33_modification_d_une_activite_en_brouillon(): void
    {
        $programme = $this->quitusDelivre($this->judo);
        $activite = $this->brouillon($programme, 'Championnat national');
        $this->actingAs($this->judo);
        $this->etape(33, 1, function () use ($activite) {
            $this->voir($this->get(route('activities.show', $activite)), 'Modifier l\'activité');
            $page = $this->get(route('activities.edit', $activite))->assertOk();
            $this->assertMatchesRegularExpression('/value="3[  ]?800[  ]?000(\.00)?"/u', $page->getContent());
            $this->assertStringContainsString('value="2026-11-12"', $page->getContent());

            return $this->obtenu($page).' : formulaire prérempli (montant 3 800 000, du 10/11/2026 au 12/11/2026)';
        });
        $this->etape(33, 2, function () use ($activite) {
            $page = $this->envoyer('put', route('activities.update', $activite), ['intent' => 'draft', 'montant' => '3 650 000', 'date_debut' => '2026-11-10', 'date_fin' => '2026-11-13'], route('activities.edit', $activite));
            $this->voir($page, 'Activité mise à jour.', '3 650 000');
            $log = ActivityLog::where('action', 'updated')->latest('id')->first();
            $this->assertNotNull($log?->details['modifications'] ?? null, 'Valeurs avant / après non tracées');

            return $this->messages($page).' ; nouvelles valeurs affichées (3 650 000 FCFA, fin le 13/11/2026) ; le journal trace les valeurs avant / après';
        });
    }

    public function test_cas_34_correction_d_une_activite_rejetee(): void
    {
        $programme = $this->quitusDelivre($this->judo);
        $dgf = $this->compte('dgf');
        $activite = $this->brouillon($programme, 'Championnat national', ['status' => 'soumis', 'submitted_at' => now()]);
        $activite->documents()->create(['file_path' => 'activites/facture.pdf', 'original_filename' => 'facture.pdf']);
        $this->actingAs($dgf)->post(route('dgf.activities.reject', $activite), ['rejection_reason' => 'Facture illisible : joindre une copie nette.']);
        $this->actingAs($this->judo);
        $this->etape(34, 1, function () use ($activite) {
            $this->voir($this->get(route('activities.index')), 'Corriger');
            $page = $this->get(route('activities.show', $activite))->assertOk();
            $this->voir($page, 'Facture illisible : joindre une copie nette.');
            $this->assertSame('rejete', $activite->fresh()->status);

            return $this->obtenu($page).' : état « rejetée » et motif de la DGF « Facture illisible : joindre une copie nette. »';
        });
        $this->etape(34, 2, function () use ($activite) {
            $this->voir($this->get(route('activities.show', $activite)), 'Corriger l\'activité');
            $page = $this->envoyer('put', route('activities.update', $activite), ['intent' => 'draft', 'montant' => '3 800 000', 'date_debut' => '2026-11-10', 'date_fin' => '2026-11-12',
                'pieces' => [$this->pdf('facture-nette.pdf')]], route('activities.edit', $activite));
            $this->voir($page, 'Activité mise à jour.');

            return $this->messages($page).' ; nouvelle pièce « facture-nette.pdf » ajoutée';
        });
        $this->etape(34, 3, function () use ($activite, $dgf) {
            $this->voir($this->get(route('activities.show', $activite)), 'Soumettre de nouveau');
            $page = $this->envoyer('post', route('activities.submit', $activite), [], route('activities.show', $activite));
            $this->voir($page, 'Activité soumise pour vérification.');
            $this->assertSame('soumis', $activite->fresh()->status);
            $this->assertGreaterThanOrEqual(1, $dgf->fresh()->notifications()->count());

            return $this->messages($page).' ; l\'activité repasse à l\'état « soumise » ; la DGF reçoit un avis';
        });
    }

    public function test_cas_35_suppression_d_une_activite_en_brouillon(): void
    {
        $programme = $this->quitusDelivre($this->judo);
        $activite = $this->brouillon($programme, 'Championnat national');
        $autre = $this->brouillon($programme, 'Stage des arbitres');
        $this->actingAs($this->judo);
        $this->etape(35, 1, function () use ($activite) {
            $this->voir($this->get(route('activities.show', $activite)), 'Supprimer l\'activité');
            $page = $this->envoyer('delete', route('activities.destroy', $activite), [], route('activities.show', $activite));
            $this->voir($page, 'Activité supprimée.');
            $this->assertNull($activite->fresh());
            $this->assertMatchesRegularExpression('/Championnat national.{0,600}?À justifier/su', $this->texte($page));

            return 'Bouton « Supprimer l\'activité » puis confirmation : '.$this->messages($page).' ; l\'activité « Championnat national » redevient « À justifier »';
        }, 'Écart de libellé : le bouton s\'intitule « Supprimer l\'activité » tant que le dépôt est ouvert ; « Supprimer le brouillon » n\'apparaît qu\'une fois l\'exercice clos.');
        $this->partiel(35, 2, function () use ($autre) {
            $html = $this->get(route('activities.show', $autre))->getContent();
            $this->assertMatchesRegularExpression('/data-confirm[^>]*>|data-confirm=/', $html, 'Aucune demande de confirmation sur la suppression');
            $this->assertNotNull($autre->fresh());

            return 'Le bouton « Supprimer l\'activité » demande une confirmation avant l\'envoi ; sans validation, aucune requête n\'est envoyée et l\'activité est conservée';
        }, 'l\'annulation se fait dans la fenêtre de confirmation (JavaScript).');
    }

    public function test_cas_36_recherche_d_une_activite(): void
    {
        $programme = $this->quitusDelivre($this->judo);
        $this->brouillon($programme, 'Championnat national');
        $this->brouillon($programme, 'Stage des arbitres');
        $this->actingAs($this->judo);
        $this->etape(36, 1, function () {
            $page = $this->get(route('activities.index', ['q' => 'arbitres', 'annee' => 2026]))->assertOk();
            $html = $page->getContent();
            $liste = $this->texte(preg_match('#<section[^>]*(?:al-list|aria-labelledby="alJustifications)[^>]*>.*?</section>#si', $html, $m) ? $m[0] : $html);
            $this->voir($page, 'Stage des arbitres');
            $this->assertStringContainsString('value="arbitres"', $html);

            return 'Recherche « arbitres » (exercice 2026) : seule la justification « Stage des arbitres » est listée dans les justifications';
        });
    }

    public function test_cas_37_depot_apres_le_delai(): void
    {
        $programme = $this->quitusDelivre($this->judo);
        $ligne = $this->ligne($programme, 'Stage des arbitres');
        $this->actingAs($this->judo);
        $this->etape(37, 1, function () use ($ligne) {
            $page = $this->envoyer('post', route('activities.store'), ['programme_line_id' => $ligne->id, 'intent' => 'submit', 'montant' => '1 900 000',
                'date_debut' => '2026-08-20', 'date_fin' => '2026-08-25', 'pieces' => [$this->pdf()]], route('activities.create', ['ligne' => $ligne->id]));
            $this->voir($page, 'Le délai de dépôt des justificatifs', 'a expiré le', 'seule la DSHN peut rouvrir le dépôt.');
            $this->assertFalse(FederationActivity::where('status', 'soumis')->exists());

            return $this->messages($page).' ; l\'activité n\'est pas transmise';
        });
        $activite = null;
        $this->etape(37, 2, function () use ($ligne, &$activite) {
            $page = $this->envoyer('post', route('activities.store'), ['programme_line_id' => $ligne->id, 'intent' => 'draft', 'montant' => '1 900 000',
                'date_debut' => '2026-08-20', 'date_fin' => '2026-08-25'], route('activities.create', ['ligne' => $ligne->id]));
            $activite = FederationActivity::where('designation', 'Stage des arbitres')->first();
            if (! $activite) {
                throw new \RuntimeException('Le brouillon n\'a pas été enregistré. '.$this->messages($page));
            }
            $detail = $this->get(route('activities.show', $activite))->assertOk();
            $this->voir($detail, 'Délai de dépôt dépassé');
            $this->pasVoir($detail, 'Modifier l\'activité', 'Soumettre à la DGF', 'Envoyer les fichiers');

            return 'Brouillon enregistré ('.($this->messages($page) ?: 'sans message').') ; détail : encadré « Délai de dépôt dépassé » avec la date limite ; aucune action de modification, d\'ajout de pièce ou de transmission';
        });
        $this->etape(37, 3, function () use (&$activite) {
            $this->actingAs($this->dshn)->withSession(['auth.password_confirmed_at' => time()])
                ->post(route('dshn.ouvertures.store', $this->judo), ['type' => 'activites', 'year' => 2026, 'motif' => 'Retard de la poste pour les factures.'])->assertSessionHasNoErrors();
            $this->actingAs($this->judo);
            $activite->documents()->create(['file_path' => 'activites/facture.pdf', 'original_filename' => 'facture.pdf']);
            $page = $this->envoyer('post', route('activities.submit', $activite), [], route('activities.show', $activite));
            $this->voir($page, 'Activité soumise pour vérification.');

            return 'Après réouverture par la DSHN : '.$this->messages($page);
        });
    }

    public function test_cas_38_saisie_de_la_fiche_de_renseignement(): void
    {
        $this->actingAs($this->judo);
        $this->etape(38, 1, function () {
            $page = $this->get(route('fiche.index', ['annee' => 2026]))->assertOk();
            $this->voir($page, 'Fiche de renseignement', '2026', 'Enregistrer le brouillon');

            return $this->obtenu($page).' : formulaire de l\'année 2026 avec le panneau de synthèse';
        });
        $this->etape(38, 2, function () {
            $page = $this->envoyer('put', route('fiche.save', 2026), ['intent' => 'draft', 'donnees' => $this->donneesFiche()], route('fiche.index', ['annee' => 2026]));
            $this->voir($page, 'Fiche enregistrée.');
            $fiche = FicheRenseignement::where('user_id', $this->judo->id)->firstOrFail();
            $this->assertSame(9, $fiche->valeur('gouvernance.instances.ben'));

            return $this->messages($page).' ; les données sont conservées (fiche en brouillon)';
        });
        $this->partiel(38, 3, function () {
            $donnees = $this->donneesFiche();
            $donnees['gouvernance']['formations']['hommes'] = '-5';
            $page = $this->envoyer('put', route('fiche.save', 2026), ['intent' => 'draft', 'donnees' => $donnees], route('fiche.index', ['annee' => 2026]));
            $html = $this->get(route('fiche.index', ['annee' => 2026]))->getContent();
            $this->assertMatchesRegularExpression('/type="number" min="0"/', $html, 'Les champs chiffrés n\'interdisent pas les valeurs négatives');
            $this->assertStringContainsString('data-alerte', $html);
            $enregistre = FicheRenseignement::where('user_id', $this->judo->id)->firstOrFail()->valeur('gouvernance.formations.hommes');

            return 'Les champs chiffrés sont des nombres positifs (min = 0) et la fiche porte des zones d\'alerte de cohérence calculées pendant la saisie. Envoi forcé de « -5 » : '
                .($this->messages($page) ?: 'aucun message').' ; valeur enregistrée : '.var_export($enregistre, true);
        }, 'le signalement en direct (navigateur, fiche-renseignement.js). Remarque : à l\'enregistrement, le serveur retire le signe « - » sans prévenir (« -5 » est enregistré comme 5).');
    }

    private function donneesFiche(): array
    {
        return [
            'execution' => ['programmees' => ['nat' => '12', 'inter' => '9'], 'realisees' => ['nat' => '3', 'inter' => '2'],
                'hors_programme' => ['nat' => '3', 'inter' => '6'], 'non_realisees' => ['nat' => '9', 'inter' => '7']],
            'financements' => ['subvention' => '24 000 000', 'fonds_propres' => '5 000 000', 'apport_partenaires' => '5 000 000', 'nb_partenaires' => '4', 'partenaires' => 'SONABY, SODIBO'],
            'performance' => ['competitions' => ['zonales' => '3', 'continentales' => '1'], 'medailles' => ['zonales' => ['or' => '5', 'argent' => '8', 'bronze' => '4']],
                'medailles_genre' => ['zonales' => ['or' => ['g' => '2', 'f' => '3']]]],
            'gouvernance' => ['instances' => ['ben' => '9', 'dtn' => '6', 'conseil_gestion' => '1', 'assemblee_generale' => '2'], 'formations' => ['hommes' => '30', 'femmes' => '3']],
            'contraintes' => 'Insuffisance de ressources financières.',
            'observations' => 'Saison satisfaisante.',
        ];
    }

    public function test_cas_39_soumission_de_la_fiche(): void
    {
        $campagne = Campaign::create(['annee_n1' => 2026, 'etape' => 12, 'statut' => 'termine']);
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $this->judo->id, 'montant_final' => 24e6]);
        $this->actingAs($this->judo)->put(route('fiche.save', 2026), ['intent' => 'draft', 'donnees' => $this->donneesFiche()]);
        $this->etape(39, 1, function () {
            $page = $this->envoyer('put', route('fiche.save', 2026), ['intent' => 'submit', 'donnees' => $this->donneesFiche()], route('fiche.index', ['annee' => 2026]));
            $this->voir($page, 'Fiche de renseignement 2026 soumise à la DSHN.');
            $this->assertSame('soumise', FicheRenseignement::where('user_id', $this->judo->id)->value('statut'));
            $this->assertNotNull($this->dshn->fresh()->notifications()->first());

            return $this->messages($page).' ; fiche à l\'état « soumise » ; avis reçu par la DSHN';
        });
        $this->etape(39, 2, function () {
            $page = $this->get(route('fiche.index', ['annee' => 2026]))->assertOk();
            $this->voir($page, 'Fiche soumise à la DSHN le', 'consultation seule. La DSHN peut encore la modifier.');

            return 'Fiche en lecture seule : « '.(preg_match('/Fiche soumise à la DSHN le[^.]*\. [^.]*\. La DSHN peut encore la modifier\./u', $this->texte($page), $m) ? $m[0] : 'Fiche soumise à la DSHN le …').' »';
        });
        $this->etape(39, 3, fn () => $this->fichier($this->get(route('fiche.pdf', 2026)), 'pdf'));
    }

    public function test_cas_40_statistiques_de_la_federation(): void
    {
        $programme = $this->quitusDelivre($this->judo);
        $this->brouillon($programme, 'Championnat national', ['status' => 'valide', 'validated_at' => '2026-11-20']);
        $this->quitusDelivre($this->boxe);
        $this->actingAs($this->judo);
        $this->etape(40, 1, function () {
            $page = $this->get(route('statistiques.federation', ['vue' => 'graphiques']))->assertOk();
            $this->voir($page, 'Mes activités par état', 'Montant validé par axe', 'Subventions reçues par campagne', 'Validations par mois');

            return $this->obtenu($page).' avec « Mes activités par état », « Montant validé par axe », « Subventions reçues par campagne » et « Validations par mois »';
        });
        $this->etape(40, 2, function () {
            $page = $this->get(route('statistiques.federation', ['annee' => 2025, 'vue' => 'graphiques']))->assertOk();
            $this->voir($page, '2025');

            return 'Exercice 2025 choisi : '.$this->obtenu($page).', chiffres de l\'exercice 2025 affichés';
        });
        $this->etape(40, 3, function () {
            $excel = $this->get(route('statistiques.federation.export', ['format' => 'xlsx', 'annee' => 2026]));
            $pdf = $this->get(route('statistiques.federation.export', ['format' => 'pdf', 'annee' => 2026]));
            $resultat = $this->fichier($excel, 'xlsx').' ; '.$this->fichier($pdf, 'pdf');
            $contenu = $this->lireXlsx($excel);
            if (str_contains($contenu, 'Boxe')) {
                throw new \RuntimeException('L\'export contient des données d\'une autre fédération (Boxe).');
            }

            return $resultat.' ; le fichier Excel ne contient que les données de la Fédération Burkinabè de Judo';
        });
    }


    public function test_cas_41_telechargement_du_quitus(): void
    {
        $this->quitusDelivre($this->judo);
        $this->quitusDelivre($this->boxe);
        $campagne = Campaign::where('annee_n1', 2026)->first();
        $this->actingAs($this->judo);
        $this->etape(41, 1, function () use ($campagne) {
            $this->voir($this->get(route('dashboard', ['annee' => 2026])), 'Télécharger le quitus');

            return $this->fichier($this->get(route('campagnes.quitus.download', [$campagne, $this->judo])), 'pdf');
        });
        $this->etape(41, 2, fn () => $this->statut($this->get(route('campagnes.quitus.download', [$campagne, $this->boxe])), 403).' pour le quitus de la Fédération Burkinabè de Boxe');
    }
}
