<?php

namespace Tests\Feature;

use App\Models\FederationActivity;
use App\Models\User;
use App\Notifications\RappelJustification;
use Database\Seeders\Talents\ReferentielSeeder;
use Database\Seeders\Talents\RolesPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Rappels du délai de justification : e-mail à 7 jours de l'échéance puis la veille,
 * une seule fois chacun, et alerte sur le tableau de bord de la fédération.
 */
class RappelJustificationTest extends TestCase
{
    private User $federation;

    protected function setUp(): void
    {
        parent::setUp();
        UiDatabase::create();
        $this->seed([RolesPermissionsSeeder::class, ReferentielSeeder::class]);
        Notification::fake();
        // 10 mars + 1 mois = échéance le 10 avril
        $this->travelTo(now()->setDate((int) now()->year, 3, 10)->setTime(10, 0));
        $this->federation = $this->federation('Fédération Burkinabè de Judo');
    }

    private function federation(string $nom, string $statut = 'active'): User
    {
        return User::create(['name' => $nom, 'email' => uniqid().'@example.test', 'password' => 'Mot2passe!Solide',
            'role' => 'federation', 'status' => $statut, 'federation_name' => $nom]);
    }

    private function declarer(?User $federation = null, string $designation = 'Championnat cadets', string $statut = 'brouillon'): FederationActivity
    {
        return FederationActivity::create(['user_id' => ($federation ?? $this->federation)->id, 'axe' => 'I', 'axe_label' => 'Axe I',
            'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Jeunes', 'year' => (int) now()->year, 'designation' => $designation,
            'montant' => 1000000, 'status' => $statut]);
    }

    private function rappels(): void
    {
        $this->artisan('rappels:justification')->assertSuccessful();
    }

    public function test_un_rappel_a_j_moins_7_puis_la_veille_et_jamais_en_double(): void
    {
        $activite = $this->declarer();

        $this->travel(20)->days(); // J-11 : trop tôt
        $this->rappels();
        Notification::assertNothingSent();

        $this->travelTo(now()->setDate((int) now()->year, 4, 3)->setTime(7, 30)); // J-7
        $this->rappels();
        $this->rappels(); // relancée le même jour : pas de doublon
        Notification::assertSentToTimes($this->federation, RappelJustification::class, 1);
        $this->assertNotNull($activite->fresh()->rappel_j7_at);

        $this->travelTo(now()->setDate((int) now()->year, 4, 9)->setTime(7, 30)); // la veille
        $this->rappels();
        $this->rappels();
        Notification::assertSentToTimes($this->federation, RappelJustification::class, 2);
        $this->assertNotNull($activite->fresh()->rappel_j1_at);

        $this->travelTo(now()->setDate((int) now()->year, 4, 15)); // hors délai : plus de rappel
        $this->rappels();
        Notification::assertSentToTimes($this->federation, RappelJustification::class, 2);
    }

    public function test_un_seul_e_mail_par_federation_avec_toutes_ses_activites(): void
    {
        $this->declarer(null, 'Championnat cadets');
        $this->declarer(null, 'Stage national');
        $autre = $this->federation('Fédération Burkinabè de Cyclisme');
        $this->declarer($autre, 'Tour du Faso');

        $this->travel(26)->days();
        $this->rappels();

        Notification::assertSentToTimes($this->federation, RappelJustification::class, 1);
        Notification::assertSentTo($this->federation, RappelJustification::class, function (RappelJustification $n) {
            $mail = $n->toMail($this->federation);

            return $n->activites->count() === 2
                && str_contains($mail->subject, 'pièces justificatives attendues avant le 10/04')
                && collect($mail->introLines)->contains(fn ($l) => str_contains($l, 'Stage national'));
        });
        Notification::assertSentToTimes($autre, RappelJustification::class, 1);
    }

    public function test_pas_de_rappel_pour_une_activite_justifiee_ni_un_compte_inactif(): void
    {
        $justifiee = $this->declarer(null, 'Activité justifiée', 'soumis');
        $justifiee->documents()->create(['file_path' => 'pieces/f.pdf', 'original_filename' => 'facture.pdf']);
        $this->declarer(null, 'Activité validée', 'valide');
        $this->declarer($this->federation('Fédération suspendue', 'inactive'), 'Activité suspendue');

        $this->travel(26)->days();
        $this->artisan('rappels:justification')->expectsOutputToContain('Aucun rappel')->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_la_simulation_n_envoie_rien_et_ne_marque_rien(): void
    {
        $activite = $this->declarer();
        $this->travel(26)->days();

        $this->artisan('rappels:justification --simuler')->expectsOutputToContain('Championnat cadets')->assertSuccessful();
        Notification::assertNothingSent();
        $this->assertNull($activite->fresh()->rappel_j7_at);
    }

    public function test_un_rejet_de_la_dgf_relance_les_rappels_sur_le_nouveau_delai(): void
    {
        $activite = $this->declarer();
        $activite->forceFill(['status' => 'soumis', 'rappel_j7_at' => now(), 'rappel_j1_at' => now()])->save();

        $dgf = User::create(['name' => 'DGF', 'email' => 'dgf@example.test', 'password' => 'Mot2passe!Solide', 'role' => 'dgf', 'status' => 'active']);
        $this->actingAs($dgf)->post(route('dgf.activities.reject', $activite), ['rejection_reason' => 'Facture manquante'])->assertSessionHasNoErrors();
        $this->assertNull($activite->fresh()->rappel_j7_at);
        $this->assertNull($activite->fresh()->rappel_j1_at);

        $this->travel(25)->days();
        $this->rappels();
        Notification::assertSentToTimes($this->federation, RappelJustification::class, 1);
    }

    public function test_le_tableau_de_bord_signale_les_activites_bientot_hors_delai(): void
    {
        $proche = $this->declarer(null, 'Championnat cadets');
        $this->travel(26)->days();
        $this->declarer(null, 'Activité récente'); // échéance lointaine : pas d'alerte

        $page = $this->actingAs($this->federation)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<section class="card rappel-delai.*?</section>#s', $page, $alerte));
        $this->assertStringContainsString('bientôt hors délai', $alerte[0]);
        $this->assertStringContainsString('Championnat cadets', $alerte[0]);
        $this->assertStringContainsString(route('activities.show', $proche), $alerte[0]);
        $this->assertStringNotContainsString('Activité récente', $alerte[0]);

        $this->travel(10)->days(); // la première passe hors délai
        $this->actingAs($this->federation)->get(route('dashboard'))->assertOk()
            ->assertSee('Délai de justification dépassé')
            ->assertSee('Contactez la DSHN');
    }

    public function test_pas_d_alerte_quand_tout_est_dans_les_temps(): void
    {
        $this->declarer();
        $this->actingAs($this->federation)->get(route('dashboard'))->assertOk()
            ->assertDontSee('rappelDelaiTitre', false);
    }
}
