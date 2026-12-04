<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AvisPlateforme;
use App\Support\Sauvegarde;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use PDO;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Sauvegardes : copie de la base restaurable à l'identique, copie des pièces, durées de conservation,
 * échec signalé aux administrateurs, page Administration > Sauvegardes et alerte du tableau de bord.
 */
class SauvegardeTest extends TestCase
{
    private string $racine;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        UiDatabase::create();
        $this->racine = str_replace('\\', '/', sys_get_temp_dir()).'/quitus-sauvegarde-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->racine.'/pieces/private/activites');
        File::ensureDirectoryExists($this->racine.'/pieces/public');
        file_put_contents($this->racine.'/pieces/private/activites/rapport.pdf', '%PDF-1.4 rapport');
        file_put_contents($this->racine.'/pieces/public/logo.png', 'png');
        config([
            'sauvegarde.dossier' => $this->racine.'/sauvegardes',
            'sauvegarde.fichiers' => [$this->racine.'/pieces/private', $this->racine.'/pieces/public'],
        ]);
        $this->admin = User::create(['name' => 'Administrateur', 'email' => 'admin@example.test', 'password' => 'Test-only-password', 'role' => 'superadmin', 'status' => 'active']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->racine);
        parent::tearDown();
    }

    public function test_la_copie_de_la_base_se_restaure_a_l_identique(): void
    {
        $nom = "L'équipe \"A\" \\ C:\\dossier\\\"x\" ;\nligne 2 🙂";
        User::create(['name' => $nom, 'email' => 'piege@example.test', 'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'pending']);

        $this->artisan('sauvegarde:lancer')->assertSuccessful();

        $copies = Sauvegarde::copiesBase();
        $this->assertCount(1, $copies);
        $sql = gzdecode(file_get_contents($copies[0]['chemin']));
        $this->assertStringContainsString('CREATE TABLE "users"', $sql);
        $this->assertMatchesRegularExpression('/-- Fin de la sauvegarde : \d+ tables, \d+ lignes\.\n$/', $sql);
        $this->assertSame([], glob($this->racine.'/sauvegardes/base/*.partiel'));

        // Restaurée dans une base vide : mêmes tables, mêmes lignes, mêmes valeurs, index recréés.
        $restauree = new PDO('sqlite::memory:');
        $restauree->exec($sql);
        $tables = fn (PDO $pdo) => $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame($tables(DB::connection()->getPdo()), $tables($restauree));
        foreach ($tables($restauree) as $table) {
            $this->assertSame(DB::table($table)->count(), (int) $restauree->query('SELECT COUNT(*) FROM "'.$table.'"')->fetchColumn(), "Table {$table}");
        }
        $this->assertSame($nom, $restauree->query("SELECT name FROM users WHERE email = 'piege@example.test'")->fetchColumn());
        $this->assertSame(1, (int) $restauree->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'index' AND name = 'users_email_unique'")->fetchColumn());

        // Pièces copiées à l'identique, marche à suivre et état enregistrés.
        $this->assertSame('%PDF-1.4 rapport', file_get_contents($this->racine.'/sauvegardes/fichiers/private/activites/rapport.pdf'));
        $this->assertFileExists($this->racine.'/sauvegardes/fichiers/public/logo.png');
        $this->assertFileExists($this->racine.'/sauvegardes/LISEZMOI.txt');
        $etat = Sauvegarde::etat();
        $this->assertNull($etat['alerte']);
        $this->assertSame(2, $etat['fichiers']['total']);
        $this->assertSame(hash_file('sha256', $copies[0]['chemin']), $etat['base']['sha256']);
    }

    public function test_une_piece_retiree_reste_30_jours_dans_la_copie(): void
    {
        $this->artisan('sauvegarde:lancer')->assertSuccessful();
        unlink($this->racine.'/pieces/public/logo.png');
        $copie = $this->racine.'/sauvegardes/fichiers/public/logo.png';

        $this->travel(1)->days();
        $this->artisan('sauvegarde:lancer')->assertSuccessful();
        $this->assertFileExists($copie);
        $this->assertSame(1, Sauvegarde::etat()['fichiers']['retirees']);

        $this->travel(31)->days();
        $this->artisan('sauvegarde:lancer')->assertSuccessful();
        $this->assertFileDoesNotExist($copie);
        $this->assertFileExists($this->racine.'/sauvegardes/fichiers/private/activites/rapport.pdf');
        $this->assertSame(0, Sauvegarde::etat()['fichiers']['retirees']);
    }

    public function test_les_anciennes_copies_sont_supprimees_en_gardant_les_7_plus_recentes(): void
    {
        File::ensureDirectoryExists($this->racine.'/sauvegardes/base');
        foreach (range(35, 44) as $jours) {
            file_put_contents($this->racine.'/sauvegardes/base/base-'.now()->subDays($jours)->format('Y-m-d-His').'.sql.gz', 'ancienne');
        }
        // Une copie faite à la main, sous un autre nom, n'est jamais touchée.
        file_put_contents($this->racine.'/sauvegardes/base-avant-presentation.sql', 'manuelle');

        $this->artisan('sauvegarde:lancer')->assertSuccessful();

        $copies = Sauvegarde::copiesBase();
        $this->assertCount(Sauvegarde::MINIMUM_COPIES, $copies);
        $this->assertTrue($copies[0]['date']->isSameMinute(now()));
        $this->assertTrue($copies[6]['date']->isSameDay(now()->subDays(40)));
        $this->assertFileExists($this->racine.'/sauvegardes/base-avant-presentation.sql');
    }

    public function test_un_echec_est_note_et_signale_aux_administrateurs(): void
    {
        Notification::fake();
        config([
            'database.connections.injoignable' => ['driver' => 'sqlite', 'database' => $this->racine.'/absente/base.sqlite', 'prefix' => ''],
            'sauvegarde.connexion' => 'injoignable',
        ]);

        $this->artisan('sauvegarde:lancer')->assertFailed();

        $etat = Sauvegarde::etat();
        $this->assertSame('echec', $etat['alerte']);
        $this->assertStringStartsWith('La sauvegarde du '.now()->format('d/m/Y'), Sauvegarde::messageAlerte($etat));
        $this->assertStringNotContainsString($this->racine, Sauvegarde::messageAlerte($etat)); // la cause technique reste dans le journal du serveur
        $this->assertSame([], Sauvegarde::copiesBase());
        $this->assertSame([], glob($this->racine.'/sauvegardes/base/*.partiel'));
        Notification::assertSentTo($this->admin, AvisPlateforme::class,
            fn (AvisPlateforme $avis) => $avis->categorie === 'sauvegarde' && $avis->ton === 'alerte' && $avis->url === route('admin.sauvegardes.index'));
    }

    public function test_page_des_sauvegardes_et_sauvegarde_a_la_demande(): void
    {
        $dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
        $this->actingAs($dshn)->get(route('admin.sauvegardes.index'))->assertForbidden();
        $this->actingAs($dshn)->post(route('admin.sauvegardes.store'))->assertForbidden();
        $this->assertSame([], Sauvegarde::copiesBase());

        $this->actingAs($this->admin)->get(route('admin.sauvegardes.index'))->assertOk()
            ->assertSee('Aucune sauvegarde n’a encore été faite', false)
            ->assertSee('Sauvegarder maintenant');

        $this->actingAs($this->admin)->post(route('admin.sauvegardes.store'))
            ->assertRedirect(route('admin.sauvegardes.index'))
            ->assertSessionHas('status', fn (string $message) => str_starts_with($message, 'Sauvegarde terminée'));
        $copies = Sauvegarde::copiesBase();
        $this->assertCount(1, $copies);
        $this->assertDatabaseHas('activity_logs', ['causer_id' => $this->admin->id, 'description' => 'a lancé une sauvegarde de la plateforme']);

        $this->actingAs($this->admin)->get(route('admin.sauvegardes.index'))->assertOk()
            ->assertDontSee('Aucune sauvegarde n’a encore été faite', false)
            ->assertSee('Copie complète des données')
            ->assertDontSee($copies[0]['fichier'])            // ni nom de fichier
            ->assertDontSee($this->racine);                   // ni chemin du serveur
    }

    public function test_alerte_du_tableau_de_bord_de_l_administrateur(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Aucune sauvegarde n’a encore été faite', false)->assertSee('Voir les sauvegardes');

        Sauvegarde::lancer();
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertDontSee('Voir les sauvegardes');

        // Plus de 26 heures sans sauvegarde : la tâche planifiée du serveur ne tourne plus.
        $this->travel(27)->hours();
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('La dernière sauvegarde date du', false)->assertSee('Voir les sauvegardes');

        // Les sauvegardes relèvent de l'administrateur : pas d'alerte pour la DSHN.
        $dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
        $this->actingAs($dshn)->get(route('dshn.dashboard'))->assertOk()->assertDontSee('Voir les sauvegardes');
    }
}
