<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Journal d'activité (DSHN, administration) : filtres, regroupement par jour,
 * compteurs par type d'action et export CSV.
 */
class JournalActiviteTest extends TestCase
{
    private User $dshn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 30)->setTime(15, 0));
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        $this->dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
        $federation = User::create(['name' => 'Fédération Burkinabè de Judo', 'federation_name' => 'Fédération Burkinabè de Judo', 'email' => 'judo@example.test', 'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);

        $log = fn (?User $qui, string $action, string $description, string $quand) => ActivityLog::forceCreate([
            'causer_id' => $qui?->id, 'causer_name' => $qui?->name, 'subject_name' => 'Fédération Burkinabè de Judo',
            'action' => $action, 'description' => $description, 'created_at' => $quand, 'updated_at' => $quand]);
        $log($federation, 'created', 'a soumis son programme budgétisé 2027', '2026-11-30 09:12:00');
        $log($this->dshn, 'validated', 'a validé le programme budgétisé 2027 de Fédération Burkinabè de Judo', '2026-11-30 10:30:00');
        $log($this->dshn, 'rejected', 'a demandé une correction de la fiche de renseignement 2026', '2026-11-29 16:00:00');
        $log(null, 'updated', 'Mise à jour automatique', '2026-10-01 08:00:00');
    }

    public function test_le_journal_regroupe_par_jour_et_compte_par_action(): void
    {
        $this->actingAs($this->dshn)->get(route('dshn.activity-log.index'))
            ->assertOk()
            ->assertSee('Journal d’activité', false)
            ->assertSeeInOrder(['3', 'actions du 01/11/2026 au 30/11/2026'])
            ->assertSeeInOrder(['Aujourd’hui', '2', '10:30', 'Agent DSHN', 'a validé le programme budgétisé 2027', 'Instruction DSHN', 'Validation',
                '09:12', 'Fédération Burkinabè de Judo', 'a soumis son programme budgétisé 2027', 'Espace fédération',
                'Hier', '16:00', 'a demandé une correction'], false)
            ->assertDontSee('Mise à jour automatique');   // hors des 30 derniers jours
    }

    public function test_les_filtres(): void
    {
        $this->actingAs($this->dshn);
        $this->get(route('dshn.activity-log.index', ['profil' => 'federation']))
            ->assertOk()->assertSee('a soumis son programme budgétisé 2027')->assertDontSee('a validé le programme');
        $this->get(route('dshn.activity-log.index', ['action' => 'rejected']))
            ->assertOk()->assertSee('a demandé une correction')->assertDontSee('a soumis son programme');
        $this->get(route('dshn.activity-log.index', ['q' => 'fiche']))
            ->assertOk()->assertSee('a demandé une correction')->assertDontSee('a validé le programme');
        $this->get(route('dshn.activity-log.index', ['periode' => 'tout', 'profil' => 'systeme']))
            ->assertOk()->assertSee('Mise à jour automatique')->assertDontSee('a soumis son programme');
        $this->get(route('dshn.activity-log.index', ['du' => '2026-11-29', 'au' => '2026-11-29']))
            ->assertOk()->assertSee('a demandé une correction')->assertDontSee('a validé le programme');
    }

    public function test_l_export_csv(): void
    {
        $reponse = $this->actingAs($this->dshn)->get(route('dshn.activity-log.export', ['action' => 'validated']));
        $reponse->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $reponse->streamedContent();
        $this->assertStringStartsWith("\u{FEFF}Date;Heure;Acteur;Profil;Action;Description;Concerne", $csv);
        $this->assertStringContainsString('30/11/2026;10:30;"Agent DSHN";"Instruction DSHN";Validation;', $csv);
        $this->assertStringNotContainsString('a soumis son programme', $csv);
    }

    public function test_l_export_csv_suit_la_norme_meme_avec_barre_oblique_et_guillemets(): void
    {
        // Un guillemet précédé d'une barre oblique inverse (chemin Windows, texte copié) cassait la ligne dans Excel.
        $description = 'a joint C:\dossier\"rapport final".pdf ; voir "annexe"';
        ActivityLog::forceCreate(['causer_id' => $this->dshn->id, 'causer_name' => $this->dshn->name, 'action' => 'downloaded',
            'description' => $description, 'created_at' => '2026-11-30 11:00:00', 'updated_at' => '2026-11-30 11:00:00']);

        $csv = $this->actingAs($this->dshn)->get(route('dshn.activity-log.export', ['action' => 'downloaded']))->assertOk()->streamedContent();
        $lignes = array_values(array_filter(explode("\n", $csv)));

        $this->assertCount(2, $lignes);
        $this->assertSame($description, str_getcsv($lignes[1], ';', '"', '')[5]);
    }

    public function test_acces_reserve_a_la_dshn_et_a_l_administration(): void
    {
        $dgf = User::create(['name' => 'Agent DGF', 'email' => 'dgf@example.test', 'password' => 'Test-only-password', 'role' => 'dgf', 'status' => 'active']);
        $this->actingAs($dgf)->get(route('dshn.activity-log.index'))->assertForbidden();

        // Volet Administration : super administrateur ; l'administrateur métier n'a pas accès au journal.
        $admin = User::create(['name' => 'Administrateur', 'email' => 'admin@example.test', 'password' => 'Test-only-password', 'role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin)->get(route('admin.activity-log.index'))->assertForbidden();
        $superadmin = User::create(['name' => 'Support technique', 'email' => 'superadmin@example.test', 'password' => 'Test-only-password', 'role' => 'superadmin', 'status' => 'active']);
        $this->actingAs($superadmin)->get(route('admin.activity-log.index'))->assertOk()->assertSee('a validé le programme budgétisé 2027');
    }
}
