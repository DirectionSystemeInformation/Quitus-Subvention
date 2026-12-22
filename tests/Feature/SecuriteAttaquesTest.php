<?php

namespace Tests\Feature;

use App\Models\FederationActivity;
use App\Models\Report;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Talents\ReferentielSeeder;
use Database\Seeders\Talents\RolesPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Test général de sécurité : scénarios d'attaque courants rejoués contre la plateforme
 * (accès aux données d'autrui, fichiers piégés, liens de réinitialisation, configuration...).
 */
class SecuriteAttaquesTest extends TestCase
{
    private const MDP = 'Mot2passe!Solide';

    private User $judo;

    private User $boxe;

    protected function setUp(): void
    {
        parent::setUp();
        UiDatabase::create();
        $this->seed([RolesPermissionsSeeder::class, ReferentielSeeder::class]);
        Storage::fake('local');
        Storage::fake('public');

        $this->judo = $this->federation('judo', 'Fédération Burkinabè de Judo');
        $this->boxe = $this->federation('boxe', 'Fédération Burkinabè de Boxe');
    }

    private function federation(string $cle, string $nom): User
    {
        return User::create(['name' => $nom, 'email' => "$cle@example.test", 'password' => self::MDP, 'role' => 'federation',
            'status' => 'active', 'federation_name' => $nom]);
    }

    private function activiteDe(User $federation): FederationActivity
    {
        return FederationActivity::create(['user_id' => $federation->id, 'axe' => 'I', 'axe_label' => 'Axe I', 'sous_axe_code' => 'I.1',
            'sous_axe_label' => 'Jeunes', 'year' => (int) now()->year, 'designation' => 'Championnat cadets', 'montant' => 1000000, 'status' => 'brouillon']);
    }

    // ------------------------------------------------------------------ cloisonnement entre fédérations

    public function test_une_federation_ne_peut_pas_lire_ni_modifier_l_activite_d_une_autre(): void
    {
        $activite = $this->activiteDe($this->judo);

        $this->actingAs($this->boxe)->get(route('activities.show', $activite))->assertForbidden();
        $this->actingAs($this->boxe)->get(route('activities.edit', $activite))->assertForbidden();
        $this->actingAs($this->boxe)->post(route('activities.submit', $activite))->assertForbidden();
        $this->actingAs($this->boxe)->delete(route('activities.destroy', $activite))->assertForbidden();
        $this->assertDatabaseHas('federation_activities', ['id' => $activite->id, 'status' => 'brouillon']);
    }

    public function test_une_federation_ne_peut_pas_telecharger_la_piece_d_une_autre(): void
    {
        $activite = $this->activiteDe($this->judo);
        Storage::disk('local')->put("activites/{$activite->id}/facture.pdf", '%PDF-1.4 test');
        $piece = $activite->documents()->create(['file_path' => "activites/{$activite->id}/facture.pdf", 'original_filename' => 'facture.pdf']);

        $this->actingAs($this->boxe)->get(route('activities.documents.download', [$activite, $piece]))->assertForbidden();
        $this->actingAs($this->boxe)->get(route('activities.documents.view', [$activite, $piece]))->assertForbidden();
        // Une pièce rattachée à une autre activité ne peut pas être obtenue en changeant l'identifiant dans l'adresse
        $autre = $this->activiteDe($this->boxe);
        $this->actingAs($this->boxe)->get(route('activities.documents.download', [$autre, $piece]))->assertNotFound();
    }

    public function test_une_federation_ne_peut_pas_lire_le_document_d_une_autre(): void
    {
        $rapport = Report::create(['user_id' => $this->judo->id, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'soumis']);

        $this->actingAs($this->boxe)->get(route('activity-form.show', $rapport))->assertForbidden();
    }

    public function test_une_federation_ne_peut_pas_ouvrir_les_espaces_d_administration(): void
    {
        foreach (['/admin', '/admin/comptes', '/admin/securite', '/dshn', '/dgf/activites', '/campagnes'] as $url) {
            $this->actingAs($this->judo)->get($url)->assertForbidden();
        }
    }

    public function test_les_pages_privees_exigent_une_connexion(): void
    {
        $publiques = ['/', 'login', 'mot-de-passe-oublie', 'up', 'robots.txt'];
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('GET', $r->methods()) && ! str_contains($r->uri(), '{') && ! in_array($r->uri(), $publiques, true) && ! str_starts_with($r->uri(), 'storage'));

        $this->assertGreaterThan(40, $routes->count());
        foreach ($routes as $route) {
            $this->get('/'.ltrim($route->uri(), '/'))->assertRedirect(route('login'));
        }
    }

    // ------------------------------------------------------------------ fichiers envoyés

    public function test_un_script_deguise_en_pdf_est_refuse(): void
    {
        $activite = $this->activiteDe($this->judo);
        // Vrai fichier (type détecté d'après son contenu, comme en production), renommé en .pdf.
        $chemin = tempnam(sys_get_temp_dir(), 'quitus-piege');
        file_put_contents($chemin, '<?php echo "bonjour"; ?>');
        $piege = new UploadedFile($chemin, 'facture.pdf', null, null, true);

        $this->actingAs($this->judo)->post(route('activities.documents.store', $activite), ['pieces' => [$piege]])
            ->assertSessionHasErrors('pieces.0');
        $this->assertSame(0, $activite->documents()->count());
    }

    public function test_les_fichiers_trop_lourds_ou_trop_nombreux_sont_refuses(): void
    {
        $activite = $this->activiteDe($this->judo);

        $this->actingAs($this->judo)->post(route('activities.documents.store', $activite), ['pieces' => [UploadedFile::fake()->create('lourd.pdf', 6000, 'application/pdf')]])
            ->assertSessionHasErrors('pieces.0');
        $this->actingAs($this->judo)->post(route('activities.documents.store', $activite), ['pieces' => array_map(fn ($i) => UploadedFile::fake()->create("p$i.pdf", 10, 'application/pdf'), range(1, 11))])
            ->assertSessionHasErrors('pieces');
        $this->assertSame(0, $activite->documents()->count());
    }

    public function test_un_nom_de_fichier_piege_est_nettoye(): void
    {
        $activite = $this->activiteDe($this->judo);
        $piece = UploadedFile::fake()->create('../../etc/passwd.pdf', 10, 'application/pdf');

        $this->actingAs($this->judo)->post(route('activities.documents.store', $activite), ['pieces' => [$piece]])->assertSessionHasNoErrors();

        $document = $activite->documents()->first();
        $this->assertSame('passwd.pdf', $document->original_filename);
        $this->assertStringStartsWith("activites/{$activite->id}/", $document->file_path);
        $this->assertStringNotContainsString('..', $document->file_path);
    }

    public function test_la_photo_d_un_athlete_n_est_ni_publique_ni_visible_par_une_autre_federation(): void
    {
        \App\Services\Talents\AccesTalents::synchroniser($this->judo);
        \App\Services\Talents\AccesTalents::synchroniser($this->boxe);
        $federation = $this->judo->federationTalents();
        $discipline = \App\Models\Talents\Discipline::create(['nom' => 'Judo', 'federation_id' => $federation->id]);
        $this->actingAs($this->judo);
        $talent = \App\Models\Talents\Talent::create(['nom' => 'SANOU', 'prenoms' => 'Awa', 'date_naissance' => '2008-01-19', 'genre' => 'Féminin',
            'federation_id' => $federation->id, 'discipline_id' => $discipline->id]);
        $talent->forceFill(['photo' => 'photos-talents/awa.jpg'])->save();
        Storage::disk('local')->put('photos-talents/awa.jpg', 'image');

        $this->assertStringNotContainsString('/storage/', $talent->photo_url);
        $this->actingAs($this->judo)->get(route('suivi.talents.photo', $talent))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->boxe)->get(route('suivi.talents.photo', $talent))->assertNotFound();
        \Illuminate\Support\Facades\Auth::logout();
        $this->get(route('suivi.talents.photo', $talent))->assertRedirect(route('login'));
    }

    // ------------------------------------------------------------------ mots de passe et liens de réinitialisation

    public function test_un_lien_de_reinitialisation_expire_au_bout_de_30_minutes(): void
    {
        $jeton = Password::broker()->createToken($this->judo);
        $this->travel(31)->minutes();

        $this->post(route('password.update'), ['token' => $jeton, 'email' => $this->judo->email,
            'password' => 'Nouveau#Passe2026', 'password_confirmation' => 'Nouveau#Passe2026'])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check(self::MDP, $this->judo->fresh()->password));
    }

    public function test_un_lien_de_reinitialisation_ne_sert_qu_une_fois_et_saute_si_le_mot_de_passe_change(): void
    {
        $jeton = Password::broker()->createToken($this->judo);
        $donnees = ['token' => $jeton, 'email' => $this->judo->email, 'password' => 'Nouveau#Passe2026', 'password_confirmation' => 'Nouveau#Passe2026'];

        $this->post(route('password.update'), $donnees)->assertRedirect(route('login'));
        $this->post(route('password.update'), [...$donnees, 'password' => 'Encore#Autre2026', 'password_confirmation' => 'Encore#Autre2026'])->assertSessionHasErrors('email');

        // Un lien demandé puis rendu inutile par un changement de mot de passe depuis le profil
        $jeton = Password::broker()->createToken($this->boxe);
        $this->actingAs($this->boxe)->put(route('profile.password'), ['current_password' => self::MDP,
            'password' => 'Change#Moi2026', 'password_confirmation' => 'Change#Moi2026'])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', $this->boxe->email)->count());
    }

    public function test_le_seeder_ne_contient_aucun_mot_de_passe_et_ne_reinitialise_jamais_un_compte(): void
    {
        $source = file_get_contents(database_path('seeders/DatabaseSeeder.php'));
        $this->assertDoesNotMatchRegularExpression("/bcrypt\\('|'password' => '[^'$]/", $source);

        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@sports.gov.bf')->firstOrFail();
        $this->assertFalse(Hash::check('Admin@2026', $admin->password));
        $admin->forceFill(['password' => self::MDP])->save();

        $this->seed(DatabaseSeeder::class);
        $this->assertTrue(Hash::check(self::MDP, $admin->fresh()->password));
    }

    // ------------------------------------------------------------------ configuration

    public function test_la_protection_csrf_est_active_sur_les_formulaires(): void
    {
        $this->get(route('login'))->assertSee('name="_token"', false);

        // Laravel désactive la vérification pendant les tests : on l'appelle ici telle qu'en production.
        $csrf = new class(app(), app('encrypter')) extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken {
            protected function runningUnitTests() { return false; }
        };
        $requete = \Illuminate\Http\Request::create('/login', 'POST', ['identifiant' => 'x', 'password' => 'y']);
        $requete->setLaravelSession(app('session')->driver());

        $this->expectException(\Illuminate\Session\TokenMismatchException::class);
        $csrf->handle($requete, fn () => response('ne doit pas passer'));
    }

    public function test_en_production_les_cookies_sont_securises_et_les_sessions_chiffrees(): void
    {
        // Serveur de production où SESSION_SECURE_COOKIE et SESSION_ENCRYPT auraient été oubliées.
        $cles = ['APP_ENV', 'SESSION_SECURE_COOKIE', 'SESSION_ENCRYPT'];
        $avant = array_map(fn ($c) => [$_SERVER[$c] ?? null, $_ENV[$c] ?? null, getenv($c)], array_combine($cles, $cles));
        foreach ($cles as $c) {
            unset($_SERVER[$c], $_ENV[$c]);
            putenv($c);
        }
        $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'production';
        putenv('APP_ENV=production');
        try {
            $session = require config_path('session.php');
        } finally {
            foreach ($avant as $c => [$serveur, $env, $getenv]) {
                unset($_SERVER[$c], $_ENV[$c]);
                if ($serveur !== null) {
                    $_SERVER[$c] = $serveur;
                }
                if ($env !== null) {
                    $_ENV[$c] = $env;
                }
                putenv($getenv === false ? $c : "$c=$getenv");
            }
        }

        $this->assertTrue($session['secure']);
        $this->assertTrue($session['encrypt']);
        $this->assertTrue($session['http_only']);
        $this->assertSame('lax', $session['same_site']);
    }

    public function test_tous_les_en_tetes_de_securite_sont_presents(): void
    {
        $reponse = $this->get(route('login'));
        foreach (['Content-Security-Policy', 'X-Frame-Options', 'X-Content-Type-Options', 'Referrer-Policy', 'Permissions-Policy',
            'Cross-Origin-Opener-Policy', 'Cross-Origin-Resource-Policy', 'X-Permitted-Cross-Domain-Policies'] as $entete) {
            $reponse->assertHeader($entete);
        }
        $reponse->assertHeaderMissing('X-Powered-By');
    }
}
