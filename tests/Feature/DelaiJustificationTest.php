<?php

namespace Tests\Feature;

use App\Models\FederationActivity;
use App\Models\Parametre;
use App\Models\User;
use App\Support\DelaiJustification;
use Database\Seeders\Talents\ReferentielSeeder;
use Database\Seeders\Talents\RolesPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Délai de soumission des pièces justificatives : 1 mois à partir de la déclaration de l'activité,
 * durée réglable par la DSHN.
 */
class DelaiJustificationTest extends TestCase
{
    private User $federation;

    protected function setUp(): void
    {
        parent::setUp();
        UiDatabase::create();
        $this->seed([RolesPermissionsSeeder::class, ReferentielSeeder::class]);
        Storage::fake('local');
        $this->travelTo(now()->setDate((int) now()->year, 3, 10)->setTime(10, 0));
        $this->federation = User::create(['name' => 'Judo', 'email' => 'judo@example.test', 'password' => 'Mot2passe!Solide',
            'role' => 'federation', 'status' => 'active', 'federation_name' => 'Fédération Burkinabè de Judo']);
    }

    private function declarer(): FederationActivity
    {
        return FederationActivity::create(['user_id' => $this->federation->id, 'axe' => 'I', 'axe_label' => 'Axe I', 'sous_axe_code' => 'I.1',
            'sous_axe_label' => 'Jeunes', 'year' => (int) now()->year, 'designation' => 'Championnat cadets', 'montant' => 1000000, 'status' => 'brouillon']);
    }

    private function piece(): array
    {
        return ['pieces' => [UploadedFile::fake()->create('facture.pdf', 10, 'application/pdf')]];
    }

    public function test_le_delai_par_defaut_est_d_un_mois_a_partir_de_la_declaration(): void
    {
        $activite = $this->declarer();

        $this->assertSame(1, DelaiJustification::mois());
        $this->assertSame(now()->copy()->addMonth()->format('Y-m-d'), DelaiJustification::echeance($activite)->format('Y-m-d'));
        $this->assertSame('en_cours', $activite->delaiJustification()['etat']);

        $this->travel(25)->days();
        $this->assertSame('proche', $activite->fresh()->delaiJustification()['etat']);
    }

    public function test_dans_le_delai_la_federation_ajoute_ses_pieces_et_soumet(): void
    {
        $activite = $this->declarer();
        $this->travel(29)->days();

        $this->actingAs($this->federation)->post(route('activities.documents.store', $activite), $this->piece())->assertSessionHasNoErrors();
        $this->actingAs($this->federation)->post(route('activities.submit', $activite))->assertSessionHasNoErrors();

        $this->assertSame('soumis', $activite->fresh()->status);
        $this->assertSame('justifiee', $activite->fresh()->delaiJustification()['etat']);
        // Une activité justifiée n'est plus concernée par le délai
        $this->travel(3)->months();
        $this->assertFalse(DelaiJustification::estDepasse($activite->fresh()));
    }

    public function test_apres_le_delai_plus_d_ajout_de_piece_ni_de_soumission(): void
    {
        $activite = $this->declarer();
        $this->travelTo(now()->addMonthNoOverflow()->addDays(2));

        $this->actingAs($this->federation)->post(route('activities.documents.store', $activite), $this->piece())->assertSessionHasErrors('pieces');
        $this->actingAs($this->federation)->post(route('activities.submit', $activite))->assertSessionHasErrors('pieces');
        $this->actingAs($this->federation)->get(route('activities.edit', $activite))->assertRedirect(route('activities.show', $activite));

        $this->assertSame('brouillon', $activite->fresh()->status);
        $this->assertSame(0, $activite->documents()->count());
        $this->actingAs($this->federation)->get(route('activities.show', $activite))->assertOk()
            ->assertSee('Délai de justification dépassé')->assertSee('Délai dépassé');
    }

    public function test_un_rejet_de_la_dgf_ouvre_un_nouveau_delai(): void
    {
        $activite = $this->declarer();
        $activite->forceFill(['status' => 'soumis', 'submitted_at' => now()])->save();
        $this->travel(40)->days();

        $dgf = User::create(['name' => 'DGF', 'email' => 'dgf@example.test', 'password' => 'Mot2passe!Solide', 'role' => 'dgf', 'status' => 'active']);
        $this->actingAs($dgf)->post(route('dgf.activities.reject', $activite), ['rejection_reason' => 'Facture manquante'])->assertSessionHasNoErrors();

        $activite->refresh();
        $this->assertSame('rejete', $activite->status);
        $this->assertSame('en_cours', $activite->delaiJustification()['etat']);
        $this->actingAs($this->federation)->post(route('activities.documents.store', $activite), $this->piece())->assertSessionHasNoErrors();
    }

    public function test_la_dshn_regle_la_duree_et_le_changement_s_applique_immediatement(): void
    {
        $activite = $this->declarer();
        $this->travel(45)->days();
        $this->assertTrue(DelaiJustification::estDepasse($activite));

        $dshn = User::create(['name' => 'DSHN', 'email' => 'dshn@example.test', 'password' => 'Mot2passe!Solide', 'role' => 'dshn', 'status' => 'active']);
        $this->actingAs($dshn)->get(route('dshn.parametres.index'))->assertOk()->assertSee('Délai de soumission des pièces justificatives');
        $this->actingAs($dshn)->put(route('dshn.parametres.update'), ['delai_justification_mois' => 2])->assertSessionHasNoErrors();

        $this->assertSame('2', Parametre::valeur(DelaiJustification::CLE));
        $this->assertFalse(DelaiJustification::estDepasse($activite->fresh()));
        $this->assertDatabaseHas('activity_logs', ['action' => 'updated']);

        $this->actingAs($dshn)->put(route('dshn.parametres.update'), ['delai_justification_mois' => 0])->assertSessionHasErrors('delai_justification_mois');
        $this->actingAs($dshn)->put(route('dshn.parametres.update'), ['delai_justification_mois' => 13])->assertSessionHasErrors('delai_justification_mois');
    }

    private function declarerParFormulaire(array $pieces = [])
    {
        foreach (['date_debut', 'date_fin'] as $colonne) {
            if (! \Illuminate\Support\Facades\Schema::hasColumn('federation_activities', $colonne)) {
                \Illuminate\Support\Facades\Schema::table('federation_activities', fn ($t) => $t->date($colonne)->nullable());
            }
        }
        $axe = \App\Models\CanvasAxe::firstOrCreate(['code' => 'I'], ['label' => 'Axe I', 'sort_order' => 1]);
        \App\Models\CanvasSousAxe::firstOrCreate(['code' => 'I.1'], ['canvas_axe_id' => $axe->id, 'label' => 'Compétitions', 'lignes_count' => 1, 'sort_order' => 1]);

        return $this->actingAs($this->federation)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('activities.store'), ['year' => (int) now()->year, 'sous_axe_code' => 'I.1',
                'designation' => 'Tournoi régional', 'montant' => '10000'] + $pieces);
    }

    public function test_une_activite_declaree_sans_piece_affiche_l_avis_du_delai_a_fermer_par_ok(): void
    {
        $reponse = $this->declarerParFormulaire()->assertSessionHasNoErrors()
            ->assertSessionHas('avis_delai', ['soumise' => false, 'duree' => '1 mois', 'echeance' => now()->addMonth()->format('d/m/Y')]);

        $this->get($reponse->headers->get('Location'))->assertOk()
            ->assertSee('id="avisDelai"', false)
            ->assertSee('au plus tard le '.now()->addMonth()->format('d/m/Y'))
            ->assertSee("OK, j'ai compris", false);

        // L'avis ne s'affiche qu'une fois, juste après la déclaration.
        $this->get($reponse->headers->get('Location'))->assertOk()->assertDontSee('id="avisDelai"', false);
    }

    public function test_une_activite_soumise_directement_sans_piece_affiche_aussi_l_avis(): void
    {
        $reponse = $this->declarerParFormulaire(['intent' => 'submit'])->assertSessionHasNoErrors()
            ->assertSessionHas('avis_delai', fn ($avis) => $avis['soumise'] === true);

        $this->get($reponse->headers->get('Location'))->assertOk()
            ->assertSee('id="avisDelai"', false)
            ->assertSee('la DGF ne pourra pas l', false);
    }

    public function test_pas_d_avis_quand_les_pieces_sont_jointes_des_la_declaration(): void
    {
        $this->declarerParFormulaire($this->piece())->assertSessionHasNoErrors()->assertSessionMissing('avis_delai');
    }

    public function test_seules_la_dshn_et_l_administration_reglent_le_delai(): void
    {
        $this->actingAs($this->federation)->get('/dshn/parametres')->assertForbidden();
        $this->actingAs($this->federation)->put('/dshn/parametres', ['delai_justification_mois' => 6])->assertForbidden();
        $this->assertSame(1, DelaiJustification::mois());
    }
}
