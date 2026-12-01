<?php

namespace Tests\Feature;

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
use App\Notifications\AvisPlateforme;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Avis de la plateforme : chaque étape du circuit prévient l'acteur suivant
 * (cloche de l'en-tête, page « Avis »).
 */
class AvisTest extends TestCase
{
    private User $judo;

    private User $boxe;

    private User $dshn;

    private User $dgf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 9, 30)->setTime(10, 0));
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        (require database_path('migrations/2026_09_30_100000_add_delai_justification_to_budget_lines_table.php'))->up();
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
        // Le schéma de test simplifié des documents n'a pas les colonnes de validation.
        Schema::table('reports', function (Blueprint $table) {
            $table->foreignId('validated_by')->nullable();
            $table->timestamp('validated_at')->nullable();
        });
        $this->judo = $this->compte('federation', 'Fédération Burkinabè de Judo');
        $this->boxe = $this->compte('federation', 'Fédération Burkinabè de Boxe');
        $this->dshn = $this->compte('dshn', null);
        $this->dgf = $this->compte('dgf', null);
    }

    private function compte(string $role, ?string $federation): User
    {
        return User::create(['name' => $federation ?? 'Agent '.$role, 'federation_name' => $federation, 'email' => uniqid().'@example.test',
            'password' => 'Test-only-password', 'role' => $role, 'status' => 'active']);
    }

    /** Derniers avis reçus : [titre, message, url, ton]. */
    private function avis(User $user): array
    {
        return $user->fresh()->notifications->map(fn ($n) => $n->data)->all();
    }

    public function test_la_decision_de_la_dshn_sur_un_document_previent_la_federation(): void
    {
        $programme = Report::create(['user_id' => $this->judo->id, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'soumis']);
        $rapport = Report::create(['user_id' => $this->judo->id, 'type' => 'rapport_activite', 'year' => 2026, 'status' => 'soumis']);

        $this->actingAs($this->dshn)->post(route('dshn.reports.validate', $programme))->assertSessionHasNoErrors();
        $this->travel(1)->minutes();
        $this->post(route('dshn.reports.reject', $rapport), ['rejection_reason' => 'Pièces illisibles'])->assertSessionHasNoErrors();

        [$rejet, $validation] = $this->avis($this->judo);
        $this->assertSame('Programme budgétisé 2027 validé', $validation['titre']);
        $this->assertSame('succes', $validation['ton']);
        $this->assertSame(route('activity-form.show', $programme), $validation['url']);
        $this->assertSame('Rapport d’activité 2026 rejeté', $rejet['titre']);
        $this->assertStringContainsString('Motif : Pièces illisibles', $rejet['message']);
        $this->assertSame('alerte', $rejet['ton']);
        $this->assertSame([], $this->avis($this->boxe));
    }

    public function test_un_programme_transmis_previent_les_agents_de_la_dshn(): void
    {
        $autreAgent = $this->compte('dshn', null);
        $admin = $this->compte('admin', null);
        SessionDepot::create(['type' => 'programme_budgetise', 'annee' => 2027, 'ouvre_le' => '2026-09-01', 'ferme_le' => '2026-12-31']);
        $axe = CanvasAxe::create(['code' => 'I', 'label' => 'Activités sportives', 'sort_order' => 1]);
        CanvasSousAxe::create(['canvas_axe_id' => $axe->id, 'code' => 'I.1', 'label' => 'Compétitions', 'lignes_count' => 1, 'sort_order' => 1]);
        $saisie = ['year' => 2027, 'form_loaded' => '1', 'confirm_submission' => '1', 'lignes' => ['I.1' => [1 => ['designation' => 'Tournoi régional', 'montant' => '150000']]]];

        $this->actingAs($this->judo)->post(route('programme-budgetise.store'), $saisie + ['action' => 'draft'])->assertSessionHasNoErrors();
        $this->assertSame([], $this->avis($this->dshn)); // un brouillon ne prévient personne
        $this->post(route('programme-budgetise.store'), $saisie + ['action' => 'submit'])->assertSessionHasNoErrors();

        foreach ([$this->dshn, $autreAgent] as $agent) {
            [$avis] = $this->avis($agent);
            $this->assertSame('Programme budgétisé 2027 à examiner', $avis['titre']);
            $this->assertSame('Fédération Burkinabè de Judo a transmis son programme budgétisé 2027 : il attend votre examen.', $avis['message']);
        }
        $this->assertSame([], $this->avis($admin));
        $this->assertSame([], $this->avis($this->dgf));
    }

    public function test_la_fiche_de_renseignement_previent_la_dshn_puis_la_federation(): void
    {
        $fiche = FicheRenseignement::create(['user_id' => $this->judo->id, 'annee' => 2026, 'statut' => 'brouillon', 'donnees' => []]);
        $this->actingAs($this->judo)->put(route('fiche.save', 2026), ['intent' => 'submit', 'donnees' => [
            'execution' => ['programmees' => ['nat' => '12', 'inter' => '9'], 'realisees' => ['nat' => '3', 'inter' => '2'],
                'hors_programme' => ['nat' => '3', 'inter' => '6'], 'non_realisees' => ['nat' => '9', 'inter' => '7']],
            'financements' => ['subvention' => '24 000 000', 'fonds_propres' => '5 000 000', 'apport_partenaires' => '5 000 000', 'nb_partenaires' => '4', 'partenaires' => 'SONABY'],
            'performance' => ['competitions' => ['zonales' => '3'], 'medailles' => ['zonales' => ['or' => '5']]],
            'gouvernance' => ['instances' => ['ben' => '9', 'dtn' => '6', 'conseil_gestion' => '1', 'assemblee_generale' => '2']],
            'contraintes' => 'Insuffisance de ressources.', 'observations' => 'RAS',
        ]])->assertSessionHasNoErrors();
        [$avis] = $this->avis($this->dshn);
        $this->assertSame('Fiche de renseignement 2026 à vérifier', $avis['titre']);
        $this->assertSame(route('dshn.fiches.show', $fiche), $avis['url']);

        $this->actingAs($this->dshn)->post(route('dshn.fiches.correct', $fiche), ['motif' => 'Médailles à détailler'])->assertSessionHasNoErrors();
        [$correction] = $this->avis($this->judo);
        $this->assertSame('Fiche de renseignement 2026 à corriger', $correction['titre']);
        $this->assertStringContainsString('Motif : Médailles à détailler', $correction['message']);
        $this->assertSame(route('fiche.index', ['annee' => 2026]), $correction['url']);
    }

    /** Programme réaménagé 2026 validé, quitus délivré (30 jours) : une ligne à justifier. */
    private function ligneAJustifier(): BudgetLine
    {
        $campagne = Campaign::create(['annee_n1' => 2026, 'etape' => 12, 'statut' => 'en_cours']);
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $this->judo->id, 'montant_final' => 500000, 'quitus_delivered_at' => now(), 'delai_justification_jours' => 30]);
        $programme = Report::create(['user_id' => $this->judo->id, 'type' => 'programme_reamenage', 'year' => 2026, 'status' => 'valide']);

        return $programme->budgetLines()->create(['axe' => 'II', 'axe_label' => 'AXE-2 : Élite', 'sous_axe_code' => 'II.3', 'sous_axe_label' => 'Activités régionales',
            'numero_ligne' => 1, 'designation' => 'Stage des arbitres', 'montant' => 200000, 'date' => '2026-09-10', 'date_fin' => '2026-09-12']);
    }

    public function test_les_justifications_circulent_entre_federation_dgf_et_dshn(): void
    {
        $ligne = $this->ligneAJustifier();
        $this->actingAs($this->judo)->post(route('activities.store'), ['programme_line_id' => $ligne->id, 'intent' => 'submit', 'montant' => '210 000', 'date_debut' => '2026-09-10', 'date_fin' => '2026-09-12'])
            ->assertSessionHasNoErrors();
        $activite = FederationActivity::firstOrFail();
        [$transmise] = $this->avis($this->dgf);
        $this->assertSame('Justification à vérifier', $transmise['titre']);
        $this->assertSame('Fédération Burkinabè de Judo a transmis la justification de l’activité « Stage des arbitres » (2026).', $transmise['message']);
        $this->assertSame(route('dgf.activities.show', $activite), $transmise['url']);

        // Validation par la DGF : la fédération est prévenue, la DSHN aussi (rapport à vérifier).
        $activite->documents()->create(['file_path' => 'activites/test.pdf', 'original_filename' => 'facture.pdf']);
        $this->travel(1)->minutes();
        $this->actingAs($this->dgf)->post(route('dgf.activities.validate', $activite))->assertSessionHasNoErrors();
        [$validee] = $this->avis($this->judo);
        $this->assertSame('Activité validée par la DGF', $validee['titre']);
        $this->assertSame('succes', $validee['ton']);
        [$rapport] = $this->avis($this->dshn);
        $this->assertSame('Rapport d’activité 2026 à examiner', $rapport['titre']);

        // Une deuxième activité validée alors que le rapport attend déjà la DSHN : pas de nouvel avis à la DSHN.
        $autre = FederationActivity::create(['user_id' => $this->judo->id, 'year' => 2026, 'status' => 'soumis', 'designation' => 'Hors programme', 'axe' => 'II',
            'axe_label' => 'AXE-2', 'sous_axe_code' => 'II.3', 'sous_axe_label' => 'Activités régionales', 'montant' => 1000]);
        $autre->documents()->create(['file_path' => 'activites/autre.pdf', 'original_filename' => 'autre.pdf']);
        $this->travel(1)->minutes();
        $this->post(route('dgf.activities.validate', $autre))->assertSessionHasNoErrors();
        $this->assertCount(1, $this->avis($this->dshn));

        // Rejet : la fédération reçoit le motif.
        $troisieme = $autre->replicate()->fill(['status' => 'soumis', 'designation' => 'Coupe', 'budget_line_id' => null]);
        $troisieme->save();
        $this->travel(1)->minutes();
        $this->post(route('dgf.activities.reject', $troisieme), ['rejection_reason' => 'Facture manquante'])->assertSessionHasNoErrors();
        [$rejet] = $this->avis($this->judo);
        $this->assertSame('Activité à corriger', $rejet['titre']);
        $this->assertStringContainsString('Motif : Facture manquante', $rejet['message']);
    }

    public function test_une_session_de_depot_previent_les_federations_attendues(): void
    {
        Report::create(['user_id' => $this->boxe->id, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'soumis']);
        $this->compte('federation', 'Fédération en attente')->update(['status' => 'pending']);

        $this->actingAs($this->dshn)->post(route('dshn.delais.sessions.store'), ['type' => 'programme_budgetise', 'annee' => 2027, 'ouvre_le' => '2026-09-30', 'ferme_le' => '2026-10-31'])
            ->assertSessionHasNoErrors();
        [$avis] = $this->avis($this->judo);
        $this->assertSame('Session de dépôt ouverte : programme budgétisé 2027', $avis['titre']);
        $this->assertSame('Vous pouvez saisir et transmettre votre programme budgétisé 2027 jusqu’au 31/10/2026.', $avis['message']);
        $this->assertSame(route('documents.index', ['type' => 'programme_budgetise', 'annee' => 2027]), $avis['url']);
        $this->assertSame([], $this->avis($this->boxe)); // déjà transmis
        $this->assertSame(1, \Illuminate\Notifications\DatabaseNotification::count());

        // Réaménagé : seules les fédérations dont la subvention est arrêtée.
        $campagne = Campaign::create(['annee_n1' => 2027, 'etape' => 11, 'statut' => 'en_cours']);
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $this->boxe->id, 'montant_final' => 800000]);
        $this->post(route('dshn.delais.sessions.store'), ['type' => 'programme_reamenage', 'annee' => 2027, 'ouvre_le' => '2026-10-15', 'ferme_le' => '2026-11-15'])
            ->assertSessionHasNoErrors();
        [$reamenage] = $this->avis($this->boxe);
        $this->assertSame('Session de dépôt fixée : programme réaménagé 2027', $reamenage['titre']);
        $this->assertSame('La saisie de votre programme réaménagé 2027 ouvrira le 15/10/2026 et fermera le 15/11/2026.', $reamenage['message']);
        $this->assertCount(1, $this->avis($this->judo));
    }

    public function test_une_reouverture_previent_la_federation(): void
    {
        $this->ligneAJustifier();
        $this->actingAs($this->dshn)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('dshn.ouvertures.store', $this->judo), ['type' => 'activites', 'year' => 2026, 'expires_on' => '2026-10-15', 'motif' => 'Pièces reçues tardivement'])
            ->assertSessionHasNoErrors();
        [$avis] = $this->avis($this->judo);
        $this->assertSame('Dépôt des justifications rouvert', $avis['titre']);
        $this->assertSame('La DSHN a ouvert exceptionnellement le dépôt des justifications 2026 jusqu’au 15/10/2026. Motif : Pièces reçues tardivement', $avis['message']);
    }

    public function test_la_cloche_et_la_page_des_avis(): void
    {
        $this->judo->notify(new AvisPlateforme('document', 'Programme budgétisé 2027 validé', 'La DSHN a validé votre programme budgétisé 2027.', route('documents.index'), 'succes'));
        $this->travel(5)->minutes();
        $this->judo->notify(new AvisPlateforme('rappel', 'Pièces justificatives attendues', 'Une activité attend encore ses pièces.', route('activities.index'), 'alerte', ['« Stage » : au plus tard le 12/10/2026']));
        [$recent, $ancien] = $this->judo->fresh()->notifications;

        $this->actingAs($this->judo)->get(route('dashboard'))->assertOk()
            ->assertSee('aria-label="Avis : 2 non lus"', false)
            ->assertSee('<span class="platform-avis-count" aria-hidden="true">2</span>', false)
            ->assertSeeInOrder(['Pièces justificatives attendues', 'Programme budgétisé 2027 validé', 'Voir tous les avis']);

        // Ouvrir un avis le marque comme lu et mène à sa page.
        $this->get(route('avis.ouvrir', $recent->id))->assertRedirect(route('activities.index'));
        $this->assertNotNull($recent->fresh()->read_at);
        $this->get(route('avis.index', ['filtre' => 'non-lus']))->assertOk()
            ->assertViewHas('avis', fn ($avis) => $avis->total() === 1 && $avis->first()->data['titre'] === 'Programme budgétisé 2027 validé')
            ->assertSee('aria-label="Avis : 1 non lu"', false);
        $this->get(route('avis.index'))->assertOk()->assertSee('« Stage » : au plus tard le 12/10/2026');

        // L'avis d'un autre compte reste inaccessible.
        $this->actingAs($this->boxe)->get(route('avis.ouvrir', $ancien->id))->assertNotFound();

        $this->actingAs($this->judo)->post(route('avis.tout-lire'))->assertSessionHasNoErrors();
        $this->assertSame(0, $this->judo->fresh()->unreadNotifications()->count());
        $this->get(route('dashboard'))->assertOk()->assertSee('aria-label="Avis"', false)->assertDontSee('platform-avis-count', false);
    }

    public function test_le_courriel_s_ajoute_quand_il_est_active(): void
    {
        $avis = new AvisPlateforme('document', 'Titre', 'Message', route('dashboard'));
        $this->assertSame(['database'], $avis->via($this->judo));
        config(['avis.courriel' => true]);
        $this->assertSame(['database', 'mail'], $avis->via($this->judo));
        $courriel = $avis->toMail($this->judo);
        $this->assertSame('Titre - '.config('app.name'), $courriel->subject);
        $this->assertSame(route('dashboard'), $courriel->actionUrl);
    }
}
