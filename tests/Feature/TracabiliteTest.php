<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\FederationActivity;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Support\ConservationJournal;
use App\Support\RapportAudit;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Traçabilité : journal enrichi (élément, fédération, adresse IP, avant / après), actions tracées
 * (téléchargements, exports), historique d'un dossier, journal de sécurité (filtres, export,
 * regroupement des refus), rapport d'audit et conservation du journal.
 */
class TracabiliteTest extends TestCase
{
    private User $judo;

    private User $boxe;

    private User $dshn;

    private User $dgf;

    private User $admin;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 30)->setTime(10, 0));
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        Schema::table('federation_activities', function (Blueprint $table) {
            foreach (['date_debut', 'date_fin'] as $colonne) {
                if (! Schema::hasColumn('federation_activities', $colonne)) {
                    $table->date($colonne)->nullable();
                }
            }
        });
        // Le schéma de test simplifié des documents n'a pas les colonnes de validation.
        Schema::table('reports', function (Blueprint $table) {
            $table->foreignId('validated_by')->nullable();
            $table->timestamp('validated_at')->nullable();
        });
        Storage::fake('local');
        $this->judo = $this->compte('federation', 'Fédération Burkinabè de Judo');
        $this->boxe = $this->compte('federation', 'Fédération Burkinabè de Boxe');
        $this->dshn = $this->compte('dshn', 'Mariam Ouédraogo');
        $this->dgf = $this->compte('dgf', 'Aïcha Konaté');
        $this->admin = $this->compte('admin', 'Issouf Kaboré');
        $this->superadmin = $this->compte('superadmin', 'Support technique');
    }

    private function compte(string $role, string $nom): User
    {
        return User::create(['name' => $nom, 'federation_name' => $role === 'federation' ? $nom : null, 'email' => uniqid().'@example.test',
            'password' => 'Test-only-password', 'role' => $role, 'status' => 'active']);
    }

    private function activite(User $federation, string $statut = 'soumis'): FederationActivity
    {
        $activite = FederationActivity::create(['user_id' => $federation->id, 'year' => 2026, 'status' => $statut, 'designation' => 'Championnat national',
            'axe' => 'I', 'axe_label' => 'Axe I', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions', 'montant' => 1500000]);
        Storage::disk('local')->put('activites/'.$activite->id.'/facture.pdf', '%PDF-1.4 test');
        $activite->documents()->create(['file_path' => 'activites/'.$activite->id.'/facture.pdf', 'original_filename' => 'facture.pdf']);

        return $activite;
    }

    public function test_un_rejet_avec_un_long_motif_est_trace_avec_l_element_la_federation_et_l_adresse(): void
    {
        $activite = $this->activite($this->judo);
        $motif = str_repeat('Pièce illisible, merci de la scanner à nouveau. ', 10); // ~ 490 caractères

        $this->actingAs($this->dgf)->post(route('dgf.activities.reject', $activite), ['rejection_reason' => $motif])->assertSessionHasNoErrors();

        $log = ActivityLog::where('action', 'rejected')->sole();
        $this->assertSame('activite', $log->subject_type);
        $this->assertSame($activite->id, $log->subject_id);
        $this->assertSame($this->judo->id, $log->federation_id);
        $this->assertSame('127.0.0.1', $log->ip);
        $this->assertGreaterThan(255, mb_strlen($log->description)); // la colonne n'est plus limitée à 255 caractères
    }

    public function test_une_modification_de_compte_garde_les_valeurs_avant_apres_sans_le_mot_de_passe(): void
    {
        $this->actingAs($this->superadmin)->withSession(['auth.password_confirmed_at' => time()])
            ->put(route('admin.users.update', $this->dgf), ['name' => 'Aïcha Konaté', 'email' => 'aicha.konate@example.test', 'role' => 'dshn',
                'password' => 'Nouveau-Mot2passe!', 'password_confirmation' => 'Nouveau-Mot2passe!'])
            ->assertSessionHasNoErrors();

        $log = ActivityLog::where('action', 'updated')->where('subject_type', 'compte')->sole();
        $modifications = $log->details['modifications'];
        $this->assertSame(['avant' => 'dgf', 'apres' => 'dshn'], $modifications['Rôle']);
        $this->assertSame('aicha.konate@example.test', $modifications['E-mail']['apres']);
        $this->assertSame(['avant' => '•••', 'apres' => 'modifié'], $modifications['Mot de passe']);
        $this->assertStringNotContainsString('Nouveau-Mot2passe!', json_encode($log->details));
    }

    public function test_les_montants_modifies_s_affichent_avec_separateur_de_milliers(): void
    {
        $activite = $this->activite($this->judo, 'brouillon');
        $activite->montant = 1750000;
        $modifications = ActivityLog::modifications($activite, ['montant' => 'Montant']);
        $activite->save();
        // Enregistrées brutes (calculs, archives) ; seul l'affichage est mis en forme.
        $this->assertSame(['avant' => '1500000.00', 'apres' => '1750000.00'], $modifications['Montant']);

        $this->actingAs($this->judo);
        ActivityLog::record('updated', "a modifié l'activité « Championnat national » (2026)", null, $this->judo->federation_name, $activite,
            ['modifications' => $modifications + ['Date de fin' => ['avant' => null, 'apres' => '05/03/2026']]]);

        $this->actingAs($this->dshn)->get(route('dshn.activity-log.index'))->assertOk()
            ->assertSee('1 500 000 FCFA')->assertSee('1 750 000 FCFA')->assertDontSee('1500000.00');
        $csv = $this->get(route('dshn.activity-log.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Montant : 1 500 000 FCFA → 1 750 000 FCFA ; Date de fin : - → 05/03/2026', $csv);

        $this->assertSame('85,50', ActivityLog::valeurLisible('Score', '85.50'));
        $this->assertSame('2026', ActivityLog::valeurLisible('Année', 2026));
        $this->assertSame('30', ActivityLog::valeurLisible('Délai de justification (jours)', 30));
    }

    public function test_les_telechargements_et_les_exports_sont_traces(): void
    {
        $activite = $this->activite($this->judo);
        $piece = $activite->documents()->first();

        $this->actingAs($this->dgf)->get(route('dgf.activities.documents.download', [$activite, $piece]))->assertOk();
        $telechargement = ActivityLog::where('action', 'downloaded')->sole();
        $this->assertSame('piece', $telechargement->subject_type);
        $this->assertSame($this->judo->id, $telechargement->federation_id);

        $this->actingAs($this->dshn)->get(route('dshn.activity-log.export', ['action' => 'validated']))->assertOk();
        $export = ActivityLog::where('action', 'exported')->sole();
        $this->assertSame("a exporté : journal d’activité", $export->description);
        $this->assertSame(['action' => 'validated'], $export->details['filtres']);
    }

    public function test_l_historique_d_une_activite_et_le_filtre_par_federation(): void
    {
        $activite = $this->activite($this->judo);
        $this->actingAs($this->dgf)->post(route('dgf.activities.validate', $activite))->assertSessionHasNoErrors();
        $autre = $this->activite($this->boxe);
        $this->actingAs($this->dgf)->post(route('dgf.activities.reject', $autre), ['rejection_reason' => 'Facture manquante']);

        // Page DGF : l'historique de l'activité ne mélange pas les autres fédérations.
        $this->actingAs($this->dgf)->get(route('dgf.activities.show', $activite))->assertOk()
            ->assertSee('Historique')->assertSee("a validé l'activité")->assertDontSee('Facture manquante');

        // Journal filtré sur une fédération.
        $this->actingAs($this->dshn)->get(route('dshn.activity-log.index', ['federation' => $this->boxe->id, 'periode' => 'tout']))->assertOk()
            ->assertSee('Facture manquante')->assertDontSee('a validé l');
        $this->assertSame([$autre->id], ActivityLog::where('federation_id', $this->boxe->id)->pluck('subject_id')->all());
    }

    public function test_le_journal_de_securite_filtre_exporte_et_est_reserve_a_l_administration(): void
    {
        SecurityEvent::create(['type' => 'connexion_echouee', 'niveau' => 'avertissement', 'identifiant' => 'pirate@example.test', 'ip' => '10.0.0.9', 'description' => 'Échec de connexion']);
        SecurityEvent::create(['type' => 'connexion_reussie', 'niveau' => 'info', 'user_id' => $this->dshn->id, 'ip' => '10.0.0.2', 'description' => 'Connexion']);

        $this->actingAs($this->dshn)->get('/admin/securite/export')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/securite')->assertForbidden();

        $this->actingAs($this->superadmin)->get(route('admin.securite.index', ['q' => 'pirate']))->assertOk()
            ->assertSee('pirate@example.test')->assertDontSee('10.0.0.2');
        $csv = $this->actingAs($this->superadmin)->get(route('admin.securite.export', ['type' => 'connexion_echouee']))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\u{FEFF}Date;Heure;Niveau;Événement", $csv);
        $this->assertStringContainsString('10.0.0.9', $csv);
        $this->assertStringNotContainsString('10.0.0.2', $csv);
        $this->assertDatabaseHas('activity_logs', ['action' => 'exported', 'description' => 'a exporté : journal de sécurité']);
    }

    public function test_les_acces_refuses_repetes_sont_regroupes_par_heure(): void
    {
        foreach (range(1, 6) as $i) {
            $this->actingAs($this->judo)->get(route('dshn.activity-log.index'))->assertForbidden();
        }

        $refus = SecurityEvent::where('type', 'acces_refuse')->get();
        $this->assertCount(1, $refus);
        $this->assertSame(6, $refus->first()->occurrences());

        $this->travel(1)->hours();
        $this->actingAs($this->judo)->get(route('dshn.activity-log.index'))->assertForbidden();
        $this->assertSame(2, SecurityEvent::where('type', 'acces_refuse')->count());
    }

    public function test_le_rapport_d_audit_pdf_et_la_synthese_de_securite_reservee_a_l_administration(): void
    {
        $this->actingAs($this->dgf)->post(route('dgf.activities.reject', $this->activite($this->judo)), ['rejection_reason' => 'Facture manquante']);

        $this->actingAs($this->dshn)->get(route('dshn.activity-log.rapport', ['periode' => '30']))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseHas('activity_logs', ['action' => 'exported', 'description' => 'a exporté : rapport d’audit']);

        $this->actingAs($this->dshn);
        $rapport = RapportAudit::construire(today()->subDays(29), today(), false);
        $this->assertNull($rapport['securite']);
        $this->assertSame(['Activité' => ['validees' => 0, 'rejetees' => 1]], $rapport['decisions']);
        $this->assertNotNull(RapportAudit::construire(today()->subDays(29), today(), true)['securite']);
        $this->actingAs($this->judo)->get(route('dshn.activity-log.rapport'))->assertForbidden();
    }

    public function test_la_conservation_archive_puis_retire_les_lignes_anciennes(): void
    {
        $ancienne = fn (string $quand) => ActivityLog::forceCreate(['causer_name' => 'Ancien agent', 'action' => 'validated',
            'description' => 'a validé un dossier', 'created_at' => $quand, 'updated_at' => $quand]);
        $ancienne('2012-03-01 10:00:00');
        $ancienne('2015-06-01 10:00:00');
        $recente = $ancienne('2024-01-10 10:00:00');

        $this->actingAs($this->dshn)->put('/admin/historique/conservation', ['annees' => 3])->assertForbidden();
        // Administrateur métier : la conservation relève du super administrateur.
        $this->actingAs($this->admin)->put(route('admin.activity-log.conservation'), ['annees' => 10])->assertForbidden();
        $this->actingAs($this->superadmin)->put(route('admin.activity-log.conservation'), ['annees' => 10])->assertSessionHasNoErrors();

        $this->artisan('journal:archiver --simuler')->assertSuccessful();
        $this->assertSame(3, ActivityLog::where('causer_name', 'Ancien agent')->count());

        $this->artisan('journal:archiver')->assertSuccessful();
        $this->assertSame([$recente->id], ActivityLog::where('causer_name', 'Ancien agent')->pluck('id')->all());
        $fichiers = Storage::disk('local')->files(ConservationJournal::DOSSIER);
        $this->assertCount(2, $fichiers);
        $contenu = gzdecode(Storage::disk('local')->get(collect($fichiers)->first(fn ($f) => str_contains($f, '-2012-'))));
        $this->assertStringContainsString('a validé un dossier', $contenu);
    }

    public function test_journaux_en_tableau_ou_en_chronologie_et_pagination_par_10(): void
    {
        foreach (range(1, 23) as $i) {
            ActivityLog::forceCreate(['causer_id' => $this->dshn->id, 'causer_name' => $this->dshn->name, 'action' => 'validated',
                'description' => 'a validé le dossier '.$i, 'created_at' => now()->subMinutes($i), 'updated_at' => now()]);
            SecurityEvent::create(['type' => 'connexion_reussie', 'niveau' => 'info', 'user_id' => $this->dshn->id, 'ip' => '10.0.0.'.$i, 'description' => 'Connexion '.$i]);
        }

        $this->actingAs($this->dshn)->get(route('dshn.activity-log.index'))->assertOk()
            ->assertViewHas('vue', 'chronologie')->assertViewHas('logs', fn ($l) => $l->count() === 10 && $l->total() === 23)
            ->assertSee('1–10 sur 23')->assertDontSee('class="market-table journal-tableau"', false);
        $this->actingAs($this->dshn)->get(route('dshn.activity-log.index', ['vue' => 'tableau', 'page' => 3]))->assertOk()
            ->assertSee('class="market-table journal-tableau"', false)->assertSee('21–23 sur 23')
            ->assertSee('name="vue" value="tableau"', false);

        $this->actingAs($this->superadmin)->get(route('admin.securite.index'))->assertOk()
            ->assertViewHas('vue', 'tableau')->assertViewHas('evenements', fn ($e) => $e->count() === 10)->assertSee('1–10 sur 23');
        $this->actingAs($this->superadmin)->get(route('admin.securite.index', ['vue' => 'chronologie']))->assertOk()
            ->assertSee('class="journal-liste"', false)->assertSee('Connexion 1');
    }
}
