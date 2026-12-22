<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\BudgetLine;
use App\Models\CampaignAllocation;
use App\Models\FicheRenseignement;
use App\Models\Report;
use App\Models\User;
use App\Support\PonderationGrille;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Pondération (étape 4) : la liste des fédérations retenues, puis une page par
 * fédération ; l'enregistrement ramène à la liste. À côté des critères, le dossier
 * de la fédération : fiche de renseignement N-1, rapport d'activité N-1, programme N.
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
            ->assertSee('Programme d’activités budgétisé 2027')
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

    public function test_le_dossier_de_la_federation_est_consultable_a_cote_des_criteres(): void
    {
        $judo = $this->judo->user_id;
        $fiche = FicheRenseignement::create(['user_id' => $judo, 'annee' => 2026, 'statut' => 'soumise', 'submitted_at' => '2026-11-20 10:00:00', 'donnees' => [
            'execution' => ['programmees' => ['nat' => 12, 'inter' => 8], 'realisees' => ['nat' => 10, 'inter' => 5]],
            'financements' => ['subvention' => 24000000, 'fonds_propres' => 3000000, 'apport_partenaires' => 3000000, 'nb_partenaires' => 2, 'partenaires' => 'SONABY, ONASER'],
            'performance' => ['competitions' => ['zonales' => 3], 'medailles' => ['zonales' => ['or' => 2, 'argent' => 1], 'continentales' => ['bronze' => 4]]],
            'gouvernance' => ['instances' => ['ben' => 9, 'assemblee_generale' => 1]],
            'contraintes' => 'Retard de décaissement de la subvention.',
        ]]);
        $rapport = Report::create(['user_id' => $judo, 'type' => 'rapport_activite', 'year' => 2026, 'status' => 'valide']);
        $this->ligne($rapport, 1, 'Axe 1 : Développement de la pratique', '1.1', 'Championnat national seniors', 4500000, '2026-03-14', '2026-03-16');
        $this->ligne($rapport, 2, 'Axe 2 : Haut niveau', '2.1', 'Open de Dakar', 2500000, '2026-06-02', null);
        $programme = Report::where('user_id', $judo)->where('type', 'programme_budgetise')->first();
        $this->ligne($programme, 1, 'Axe 1 : Développement de la pratique', '1.1', 'Coupe du Faso', 3000000, '2027-05-10', '2027-05-12');
        // Brouillons et documents d'autres années : hors du dossier.
        Report::create(['user_id' => $judo, 'type' => 'rapport_activite', 'year' => 2025, 'status' => 'valide']);

        $this->actingAs($this->dshn)->get(route('campagnes.ponderation.federation', [$this->campagne, $this->judo]))
            ->assertOk()
            ->assertSee('Dossier de la fédération')
            ->assertSeeInOrder(['title="Fiche 2026"', 'title="Rapport 2026"', 'title="Programme 2027"'], false)
            // Fiche N-1 résumée.
            ->assertSeeInOrder(['Fiche de renseignement 2026', 'À vérifier', 'Fiche soumise à la DSHN le 20/11/2026',
                'Taux de réalisation', '75 %', 'Autofinancement', '20 %', 'Ressources mobilisées', '30 000 000 FCFA', 'Médailles', '7'])
            ->assertSee('SONABY, ONASER')
            ->assertSee('Retard de décaissement de la subvention.')
            ->assertSee(route('dshn.fiches.show', $fiche), false)
            ->assertSee(route('dshn.fiches.pdf', $fiche), false)
            // Rapport N-1 ligne par ligne, par axe, avec la période.
            ->assertSeeInOrder(['Rapport d’activité 2026', 'Validé', '7 000 000 FCFA',
                'Développement de la pratique', '4 500 000 FCFA', 'Championnat national seniors', '14/03/2026 – 16/03/2026',
                'Haut niveau', 'Open de Dakar', '02/06/2026'])
            ->assertSee(route('activity-form.show', $rapport), false)
            // Programme N.
            ->assertSeeInOrder(['Programme d’activités budgétisé 2027', 'Coupe du Faso', '3 000 000 FCFA', '10/05/2027 – 12/05/2027'])
            ->assertSee(route('activity-form.show', $programme), false);
    }

    public function test_le_dossier_signale_les_pieces_absentes_ou_non_transmises(): void
    {
        $boxe = $this->boxe->user_id;
        FicheRenseignement::create(['user_id' => $boxe, 'annee' => 2026, 'statut' => 'brouillon', 'donnees' => ['contraintes' => 'Texte non transmis']]);
        Report::create(['user_id' => $boxe, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'brouillon']);

        $this->actingAs($this->dshn)->get(route('campagnes.ponderation.federation', [$this->campagne, $this->boxe]))
            ->assertOk()
            ->assertSee('La fédération a commencé sa fiche 2026 mais ne l’a pas encore transmise à la DSHN.')
            ->assertDontSee('Texte non transmis')
            ->assertSee('Aucun rapport d’activité 2026 transmis : fédération entrée sans quitus 2026.')
            ->assertSee('Aucun programme budgétisé 2027 transmis.');
    }

    private function ligne(Report $document, int $numero, string $axe, string $code, string $designation, int $montant, string $debut, ?string $fin): void
    {
        BudgetLine::create(['report_id' => $document->id, 'axe' => (int) $code, 'axe_label' => $axe, 'sous_axe_code' => $code, 'sous_axe_label' => 'Sous-axe '.$code,
            'numero_ligne' => $numero, 'designation' => $designation, 'montant' => $montant, 'date' => $debut, 'date_fin' => $fin]);
    }

    public function test_les_exports_excel_de_la_campagne_ne_restent_pas_en_cache(): void
    {
        $this->campagne->update(['ministre_decision' => 'valide']);
        foreach (['ponderation', 'recap', 'classement', 'repartition-definitive'] as $export) {
            $reponse = $this->actingAs($this->dshn)->get(route("campagnes.{$export}.export", $this->campagne))->assertOk();
            unlink($reponse->baseResponse->getFile()->getPathname());
            $this->assertTrue($reponse->headers->hasCacheControlDirective('no-store'), $export);
            $this->assertFalse($reponse->headers->hasCacheControlDirective('public'), $export);
        }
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
