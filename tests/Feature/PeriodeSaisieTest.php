<?php

namespace Tests\Feature;

use App\Models\FederationActivity;
use App\Models\OuvertureSaisie;
use App\Models\Parametre;
use App\Models\SessionDepot;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Le programme budgétisé ne se remplit que pendant une session de dépôt ouverte,
 * fixée par la DSHN ; hors session, seule l'administration peut rouvrir une année
 * (ouverture exceptionnelle). La justification des activités suit le délai du
 * quitus : voir ProgrammeJustificationTest.
 */
class PeriodeSaisieTest extends TestCase
{
    private User $federation;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        // Mot de passe déjà re-confirmé : ces tests ne portent pas sur la confirmation (voir SecuriteTest).
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->travelTo(now()->setDate(2026, 9, 30));
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        // Le schéma de test simplifié précède la période et la date de soumission.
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
        $this->federation = User::create(['name' => 'Président', 'email' => 'fede@example.test', 'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active', 'federation_name' => 'Fédération de test']);
        $this->admin = User::create(['name' => 'Administrateur', 'email' => 'admin@example.test', 'password' => 'Test-only-password', 'role' => 'admin', 'status' => 'active']);
        $axe = \App\Models\CanvasAxe::create(['code' => 'I', 'label' => 'Politique Nationale des Sports AXE-1 : Masse', 'sort_order' => 1]);
        \App\Models\CanvasSousAxe::create(['canvas_axe_id' => $axe->id, 'code' => 'I.1', 'label' => 'Compétitions', 'lignes_count' => 1, 'sort_order' => 1]);
    }

    private function ouvrir(string $type, int $annee, ?string $limite = null): OuvertureSaisie
    {
        return OuvertureSaisie::create(['user_id' => $this->federation->id, 'type' => $type, 'year' => $annee, 'motif' => 'Pièces reçues tardivement', 'expires_on' => $limite, 'granted_by' => $this->admin->id]);
    }

    public function test_une_activite_d_une_annee_close_se_consulte_sans_modification(): void
    {
        // Activité déclarée avant la règle « programme réaménagé » : elle suit encore l'année en cours.
        $activite = FederationActivity::create(['user_id' => $this->federation->id, 'year' => 2025, 'status' => 'rejete', 'designation' => 'Stage 2025',
            'axe' => 'I', 'axe_label' => 'Politique Nationale des Sports AXE-1 : Masse', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions']);

        $this->actingAs($this->federation)->get(route('activities.show', $activite))
            ->assertOk()->assertSee('Exercice 2025 clos')->assertDontSee('Modifier l’activité', false);
        $this->get(route('activities.edit', $activite))->assertRedirect(route('activities.show', $activite));
        $this->post(route('activities.submit', $activite))->assertSessionHasErrors('year');
        $this->assertSame('rejete', $activite->fresh()->status);
    }

    public function test_le_programme_ne_se_remplit_qu_a_l_ouverture_de_la_session(): void
    {
        // Sans session : fermé, même pour l'année N+1.
        $ferme = route('documents.index', ['type' => 'programme_budgetise', 'annee' => 2027]);
        $this->actingAs($this->federation)->get(route('programme-budgetise.create', ['annee' => 2027]))->assertRedirect($ferme);
        $this->get($ferme)->assertOk()
            ->assertSee('Aucune session de dépôt n’est ouverte pour le programme budgétisé 2027 : la saisie ouvrira aux dates fixées par la DSHN.', false)
            ->assertDontSee(route('programme-budgetise.create', ['annee' => 2027]), false);
        $this->post(route('programme-budgetise.store'), ['action' => 'draft', 'year' => 2027, 'form_loaded' => '1'])->assertSessionHasErrors('year');

        // Session ouverte : la saisie ouvre, et seulement pour l'année de la session.
        SessionDepot::create(['type' => 'programme_budgetise', 'annee' => 2027, 'ouvre_le' => '2026-09-15', 'ferme_le' => '2026-10-31']);
        $this->get(route('programme-budgetise.create', ['annee' => 2027]))->assertOk()->assertSee('Année 2027');
        $this->get(route('documents.index', ['type' => 'programme_budgetise']))->assertOk()->assertSee(route('programme-budgetise.create', ['annee' => 2027]), false);
        $this->post(route('programme-budgetise.store'), ['action' => 'draft', 'year' => 2028, 'form_loaded' => '1'])->assertSessionHasErrors('year');
    }

    public function test_une_ouverture_de_l_administration_rouvre_l_annee_demandee(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.ouvertures.store', $this->federation), ['type' => 'programme_budgetise', 'year' => 2026, 'motif' => 'Programme 2026 déposé hors délai'])
            ->assertRedirect();
        $this->assertDatabaseHas('ouvertures_saisie', ['user_id' => $this->federation->id, 'type' => 'programme_budgetise', 'year' => 2026, 'granted_by' => $this->admin->id]);

        $this->actingAs($this->federation)->get(route('programme-budgetise.create', ['annee' => 2026]))
            ->assertOk()->assertSee('Ouverture exceptionnelle pour 2026')->assertSee('Année 2026');

        // L'ouverture ne vaut que pour l'année accordée.
        $this->get(route('programme-budgetise.create', ['annee' => 2025]))
            ->assertRedirect(route('documents.index', ['type' => 'programme_budgetise', 'annee' => 2025]));
    }

    public function test_une_ouverture_expiree_ou_refermee_ne_vaut_plus(): void
    {
        $this->ouvrir('programme_budgetise', 2024, now()->subDay()->toDateString());
        $ouverture = $this->ouvrir('programme_budgetise', 2025);

        $this->actingAs($this->federation)->get(route('programme-budgetise.create', ['annee' => 2024]))
            ->assertRedirect(route('documents.index', ['type' => 'programme_budgetise', 'annee' => 2024]));
        $this->get(route('programme-budgetise.create', ['annee' => 2025]))->assertOk();

        $this->actingAs($this->admin)->delete(route('admin.ouvertures.destroy', $ouverture))->assertRedirect();
        $this->actingAs($this->federation)->get(route('programme-budgetise.create', ['annee' => 2025]))
            ->assertRedirect(route('documents.index', ['type' => 'programme_budgetise', 'annee' => 2025]));
    }

    public function test_seule_l_administration_rouvre_un_programme(): void
    {
        $dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
        $demande = ['type' => 'programme_budgetise', 'year' => 2025, 'motif' => 'Test'];

        $this->actingAs($dshn)->post(route('dshn.ouvertures.store', $this->federation), $demande)->assertForbidden();
        $this->actingAs($dshn)->post(route('admin.ouvertures.store', $this->federation), $demande)->assertForbidden();
        $this->actingAs($this->federation)->post(route('admin.ouvertures.store', $this->federation), $demande)->assertForbidden();

        $ouverture = $this->ouvrir('programme_budgetise', 2025);
        $this->actingAs($dshn)->delete(route('dshn.ouvertures.destroy', $ouverture))->assertForbidden();
        $this->assertModelExists($ouverture);

        // Une année dont la session est ouverte n'a pas besoin d'ouverture.
        SessionDepot::create(['type' => 'programme_budgetise', 'annee' => 2027, 'ouvre_le' => '2026-09-01', 'ferme_le' => '2026-10-31']);
        $this->actingAs($this->admin)->post(route('admin.ouvertures.store', $this->federation), ['type' => 'programme_budgetise', 'year' => 2027, 'motif' => 'Test'])
            ->assertSessionHasErrors('year');
        $this->assertSame(1, OuvertureSaisie::count());
    }

    public function test_une_session_de_depot_ouvre_et_ferme_le_programme_budgetise(): void
    {
        // Session 2027 du 15/10 au 30/11/2026 : fermée avant, ouverte pendant, close après.
        SessionDepot::create(['type' => 'programme_budgetise', 'annee' => 2027, 'ouvre_le' => '2026-10-15', 'ferme_le' => '2026-11-30']);
        $fermee = route('documents.index', ['type' => 'programme_budgetise', 'annee' => 2027]);

        $this->actingAs($this->federation)->get(route('programme-budgetise.create', ['annee' => 2027]))->assertRedirect($fermee);
        $this->get($fermee)->assertOk()->assertSee('La session de dépôt du programme budgétisé 2027 ouvre le 15/10/2026', false);

        $this->travelTo(now()->setDate(2026, 10, 20));
        $this->get(route('programme-budgetise.create', ['annee' => 2027]))->assertOk();

        $this->travelTo(now()->setDate(2026, 12, 1));
        $this->post(route('programme-budgetise.store'), ['action' => 'draft', 'year' => 2027, 'form_loaded' => '1'])
            ->assertSessionHasErrors(['year' => 'La session de dépôt du programme budgétisé 2027 close depuis le 30/11/2026. En dehors de la session, contactez l’administration pour une ouverture exceptionnelle.']);
    }

    public function test_une_session_peut_ouvrir_une_autre_annee_que_l_annee_de_droit(): void
    {
        SessionDepot::create(['type' => 'programme_budgetise', 'annee' => 2028, 'ouvre_le' => '2026-09-01', 'ferme_le' => '2026-10-31']);

        $this->actingAs($this->federation)->get(route('programme-budgetise.create', ['annee' => 2028]))->assertOk();
        // Sans session, 2027 reste fermé ; la page des programmes propose l'année de la session ouverte.
        $this->get(route('programme-budgetise.create', ['annee' => 2027]))->assertRedirect(route('documents.index', ['type' => 'programme_budgetise', 'annee' => 2027]));
        $this->get(route('documents.index', ['type' => 'programme_budgetise']))->assertOk()->assertSee(route('programme-budgetise.create', ['annee' => 2028]), false);
    }

    public function test_la_dshn_regle_les_delais_et_les_sessions(): void
    {
        $dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);

        $this->actingAs($dshn)->get(route('dshn.delais.index'))
            ->assertOk()->assertSee('Délai de dépôt des pièces justificatives')->assertSee('value="30"', false)
            ->assertSee('Aucune session fixée');

        $this->put(route('dshn.delais.justification.update'), ['jours' => 45])->assertSessionHasNoErrors();
        $this->assertSame('45', Parametre::valeur('delai_justification_jours'));

        $this->post(route('dshn.delais.sessions.store'), ['type' => 'programme_budgetise', 'annee' => 2027, 'ouvre_le' => '2026-11-30', 'ferme_le' => '2026-11-01'])
            ->assertSessionHasErrors('ferme_le');
        $this->post(route('dshn.delais.sessions.store'), ['type' => 'programme_budgetise', 'annee' => 2027, 'ouvre_le' => '2026-10-01', 'ferme_le' => '2026-11-30'])->assertSessionHasNoErrors();
        // Une seule session par année : la seconde saisie la modifie.
        $this->post(route('dshn.delais.sessions.store'), ['type' => 'programme_budgetise', 'annee' => 2027, 'ouvre_le' => '2026-10-01', 'ferme_le' => '2026-12-15'])->assertSessionHasNoErrors();
        $session = SessionDepot::sole();
        $this->assertSame('2026-12-15', $session->ferme_le->toDateString());
        $this->get(route('dshn.delais.index'))->assertOk()->assertSeeInOrder(['Programme budgétisé 2027', '01/10/2026', '15/12/2026', 'À venir']);

        $this->delete(route('dshn.delais.sessions.destroy', $session))->assertSessionHasNoErrors();
        $this->assertSame(0, SessionDepot::count());

        $this->actingAs($this->federation)->get(route('dshn.delais.index'))->assertForbidden();
    }

    public function test_le_programme_reamenage_ne_se_remplit_qu_a_l_ouverture_de_sa_session(): void
    {
        $ferme = route('documents.index', ['type' => 'programme_reamenage', 'annee' => 2027]);
        $this->actingAs($this->federation)->get(route('programme-reamenage.create', ['annee' => 2027]))->assertRedirect($ferme);
        $this->get($ferme)->assertOk()
            ->assertSee('Aucune session de dépôt n’est ouverte pour le programme réaménagé 2027 : la saisie ouvrira aux dates fixées par la DSHN.', false);
        $this->post(route('programme-reamenage.store'), ['action' => 'draft', 'year' => 2027, 'form_loaded' => '1'])->assertSessionHasErrors('year');

        // La DSHN fixe la session du programme réaménagé (distincte de celle du budgétisé).
        $dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
        $this->actingAs($dshn)->post(route('dshn.delais.sessions.store'), ['type' => 'programme_reamenage', 'annee' => 2027, 'ouvre_le' => '2026-09-20', 'ferme_le' => '2026-10-20'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sessions_depot', ['type' => 'programme_reamenage', 'annee' => 2027]);
        $this->get(route('dshn.delais.index'))->assertOk()->assertSeeInOrder(['Programme réaménagé 2027', '20/09/2026', '20/10/2026', 'Ouverte']);

        $this->actingAs($this->federation)->get(route('programme-reamenage.create', ['annee' => 2027]))->assertOk();
        // Le programme budgétisé, lui, reste fermé sans sa propre session.
        $this->get(route('programme-budgetise.create', ['annee' => 2027]))->assertRedirect(route('documents.index', ['type' => 'programme_budgetise', 'annee' => 2027]));

        // Session close : de nouveau fermé.
        $this->travelTo(now()->setDate(2026, 10, 21));
        $this->get(route('programme-reamenage.create', ['annee' => 2027]))->assertRedirect($ferme);
        $this->get($ferme)->assertOk()->assertSee('La session de dépôt du programme réaménagé 2027 close depuis le 20/10/2026', false);
    }

    public function test_le_tableau_de_bord_annonce_la_session_du_reamenage(): void
    {
        $campagne = \App\Models\Campaign::create(['annee_n1' => 2027, 'etape' => 11, 'statut' => 'en_cours']);
        \App\Models\CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $this->federation->id, 'montant_final' => 500000]);

        $this->actingAs($this->federation)->get(route('dashboard', ['annee' => 2027]))
            ->assertOk()->assertSee('Votre programme réaménagé est attendu')
            ->assertSee('La saisie du programme réaménagé 2027 ouvrira lors de la session de dépôt fixée par la DSHN.')
            ->assertDontSee(route('programme-reamenage.create', ['annee' => 2027]), false);

        SessionDepot::create(['type' => 'programme_reamenage', 'annee' => 2027, 'ouvre_le' => '2026-09-25', 'ferme_le' => '2026-10-25']);
        $this->get(route('dashboard', ['annee' => 2027]))
            ->assertOk()->assertSee('Préparer le programme réaménagé')->assertSee(route('programme-reamenage.create', ['annee' => 2027]), false);
    }
}
