<?php

namespace Tests\Feature;

use App\Models\Talents\SuiviMedical;
use App\Models\Talents\Talent;
use App\Models\User;
use Database\Seeders\Talents\ReferentielSeeder;
use Database\Seeders\Talents\RolesPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Sécurité : authentification, mots de passe, sessions, en-têtes, chiffrement des données sensibles.
 */
class SecuriteTest extends TestCase
{
    private const MDP = 'Mot2passe!Solide';

    protected function setUp(): void
    {
        parent::setUp();
        UiDatabase::create();
        $this->seed([RolesPermissionsSeeder::class, ReferentielSeeder::class]);
        RateLimiter::clear('connexion-ip:127.0.0.1');
    }

    private function compte(array $attributs = []): User
    {
        return User::create([
            'name' => 'Agent DSHN', 'email' => 'agent@example.test', 'password' => self::MDP,
            'role' => 'dshn', 'status' => 'active', ...$attributs,
        ]);
    }

    public function test_les_mots_de_passe_sont_haches_en_base(): void
    {
        $user = $this->compte();

        $this->assertNotSame(self::MDP, $user->getRawOriginal('password'));
        $this->assertStringStartsWith('$2y$', $user->getRawOriginal('password'));
        $this->assertTrue(Hash::check(self::MDP, $user->password));
    }

    public function test_la_connexion_est_bloquee_apres_cinq_essais_rates(): void
    {
        $this->compte();

        foreach (range(1, 5) as $essai) {
            $this->post(route('login'), ['identifiant' => 'agent@example.test', 'password' => 'mauvais'])
                ->assertSessionHasErrors('identifiant');
        }

        // Même le bon mot de passe est refusé tant que le blocage dure.
        $message = $this->post(route('login'), ['identifiant' => 'agent@example.test', 'password' => self::MDP])
            ->assertSessionHasErrors('identifiant')->getSession()->get('errors')->first('identifiant');
        $this->assertMatchesRegularExpression('/^Trop de tentatives de connexion\. Réessayez dans \d+ secondes\.$/', $message);
        $this->assertGuest();
    }

    public function test_le_message_ne_revele_pas_si_le_compte_existe(): void
    {
        $this->compte();

        $inconnu = $this->post(route('login'), ['identifiant' => 'personne@example.test', 'password' => 'x'])->getSession()->get('errors')->first('identifiant');
        $mauvais = $this->post(route('login'), ['identifiant' => 'agent@example.test', 'password' => 'x'])->getSession()->get('errors')->first('identifiant');

        $this->assertSame($inconnu, $mauvais);
    }

    public function test_un_compte_desactive_ne_peut_pas_se_connecter(): void
    {
        $this->compte(['status' => 'rejected']);

        $this->post(route('login'), ['identifiant' => 'agent@example.test', 'password' => self::MDP])->assertSessionHasErrors('identifiant');
        $this->assertGuest();
    }

    public function test_une_federation_rejetee_pendant_sa_session_ne_peut_plus_que_corriger_sa_demande(): void
    {
        $federation = $this->compte(['role' => 'federation', 'email' => 'fede@example.test', 'federation_name' => 'Fédération Burkinabè de Judo']);
        $this->actingAs($federation)->get(route('dashboard'))->assertOk();

        // Rejetée : plus rien d'accessible, sauf la correction de sa demande.
        $federation->forceFill(['status' => 'rejected'])->save();
        $this->actingAs($federation->fresh())->get(route('dashboard'))->assertRedirect(route('demande-compte.edit'));
        $this->assertAuthenticated();

        // Remise en attente : session coupée.
        $federation->forceFill(['status' => 'pending'])->save();
        $this->actingAs($federation->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_un_mot_de_passe_faible_est_refuse_a_l_inscription(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $donnees = ['federation_name' => 'Fédération Test', 'arrete_numero' => '2026-001', 'arrete_date' => '2026-01-10', 'email' => 'test@example.test',
            'arrete_fichier' => \Illuminate\Http\UploadedFile::fake()->create('arrete.pdf', 120, 'application/pdf')];

        $this->post(route('register'), $donnees + ['password' => 'motdepasse', 'password_confirmation' => 'motdepasse'])
            ->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'test@example.test']);

        $this->post(route('register'), $donnees + ['password' => self::MDP, 'password_confirmation' => self::MDP])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'test@example.test', 'status' => 'pending']);
    }

    public function test_les_formulaires_publics_sont_limites(): void
    {
        foreach (range(1, 5) as $essai) {
            $this->post(route('password.email'), ['email' => "x$essai@example.test"])->assertRedirect();
        }

        // Au-delà : renvoyé au formulaire avec un message, sans que la demande soit traitée.
        \Illuminate\Support\Facades\Notification::fake();
        $this->from(route('password.request'))->post(route('password.email'), ['email' => 'x6@example.test'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHasErrors('trop_de_tentatives');
        \Illuminate\Support\Facades\Notification::assertNothingSent();
    }

    public function test_changer_son_mot_de_passe_invalide_les_autres_sessions(): void
    {
        $user = $this->compte();
        $user->forceFill(['remember_token' => 'ancien-jeton'])->save();

        $this->actingAs($user)->from(route('profile.edit'))->put(route('profile.password'), [
            'current_password' => self::MDP, 'password' => 'Nouveau#Passe2026', 'password_confirmation' => 'Nouveau#Passe2026',
        ])->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();

        $this->assertNotSame('ancien-jeton', $user->fresh()->remember_token);
        $this->assertTrue(Hash::check('Nouveau#Passe2026', $user->fresh()->password));
    }

    public function test_les_en_tetes_de_securite_sont_envoyes(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_la_politique_csp_n_autorise_que_les_scripts_marques_du_jeton_de_la_page(): void
    {
        $reponse = $this->get(route('login'))->assertOk();
        $csp = $reponse->headers->get('Content-Security-Policy');

        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9+\\/=]+)'/", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringNotContainsString("'unsafe-inline' https://cdn", explode('; ', $csp)[1]);
        preg_match("/'nonce-([^']+)'/", $csp, $jeton);
        // Chaque script intégré à la page porte le jeton ; aucun script sans jeton.
        $this->assertStringNotContainsString('<script>', $reponse->getContent());
        if (str_contains($reponse->getContent(), '<script nonce')) {
            $this->assertStringContainsString('<script nonce="'.$jeton[1].'"', $reponse->getContent());
        }
    }

    public function test_un_nom_piege_est_affiche_sans_etre_execute(): void
    {
        $admin = $this->compte(['role' => 'admin', 'email' => 'admin@example.test']);
        User::create(['name' => 'X', 'email' => 'xss@example.test', 'password' => self::MDP, 'role' => 'federation', 'status' => 'pending',
            'federation_name' => '<script>alert("piratage")</script>Fédération piégée']);

        $this->actingAs($admin)->get(route('admin.federations.index'))->assertOk()
            ->assertDontSee('<script>alert("piratage")</script>', false)
            ->assertSee('&lt;script&gt;alert', false);
    }

    public function test_les_echecs_de_connexion_sont_journalises(): void
    {
        $this->compte();
        $this->post(route('login'), ['identifiant' => 'agent@example.test', 'password' => 'mauvais']);
        $this->post(route('login'), ['identifiant' => 'agent@example.test', 'password' => self::MDP]);

        $this->assertDatabaseHas('security_events', ['type' => 'connexion_echouee', 'identifiant' => 'agent@example.test']);
        $this->assertDatabaseHas('security_events', ['type' => 'connexion_reussie']);
        $this->assertSame(0, DB::table('security_events')->where('description', 'like', '%'.self::MDP.'%')->count());
    }

    public function test_un_acces_refuse_est_journalise(): void
    {
        $federation = $this->compte(['role' => 'federation', 'email' => 'fede@example.test', 'federation_name' => 'Fédération Burkinabè de Judo']);

        $this->actingAs($federation)->get('/admin')->assertForbidden();

        $this->assertDatabaseHas('security_events', ['type' => 'acces_refuse', 'user_id' => $federation->id]);
    }

    public function test_la_gestion_des_comptes_exige_de_reconfirmer_son_mot_de_passe(): void
    {
        $admin = $this->compte(['role' => 'superadmin', 'email' => 'admin@example.test']);

        $this->actingAs($admin)->get(route('admin.users.index'))->assertRedirect(route('mot-de-passe.confirmer'));
        // Une création de compte sans confirmation est refusée
        $this->post(route('admin.users.store'), ['name' => 'Pirate', 'email' => 'pirate@example.test', 'role' => 'admin',
            'password' => self::MDP, 'password_confirmation' => self::MDP])->assertRedirect(route('mot-de-passe.confirmer'));
        $this->assertDatabaseMissing('users', ['email' => 'pirate@example.test']);

        $this->post(route('mot-de-passe.confirmer'), ['password' => 'mauvais'])->assertSessionHasErrors('password');
        $this->post(route('mot-de-passe.confirmer'), ['password' => self::MDP])->assertSessionHasNoErrors();
        $this->get(route('admin.users.index'))->assertOk();
    }

    public function test_l_administration_peut_etre_limitee_a_des_adresses_autorisees(): void
    {
        $admin = $this->compte(['role' => 'admin', 'email' => 'admin@example.test']);
        config(['securite.admin_ips' => ['10.20.30.0/24']]);

        $this->actingAs($admin)->get('/admin')->assertForbidden();
        $this->assertDatabaseHas('security_events', ['type' => 'ip_non_autorisee', 'niveau' => 'critique']);

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.44'])->get('/admin')->assertOk();
    }

    public function test_une_redirection_vers_un_site_externe_est_ignoree(): void
    {
        $admin = $this->compte(['role' => 'admin', 'email' => 'admin@example.test']);
        \App\Services\Talents\AccesTalents::synchroniser($admin);
        $donnees = ['nom' => 'Tournoi test', 'niveau' => 'National', 'date_debut' => '2026-11-20'];

        $this->actingAs($admin)->post(route('suivi.competitions.store'), $donnees + ['retour' => 'http://localhost.pirate.example/vol'])
            ->assertRedirect(route('suivi.competitions.index'));
        $this->post(route('suivi.competitions.store'), ['nom' => 'Tournoi 2'] + $donnees + ['retour' => url('/suivi-talents/competitions?page=2')])
            ->assertRedirect(url('/suivi-talents/competitions?page=2'));
    }

    public function test_un_ancien_mot_de_passe_public_doit_etre_change_avant_de_continuer(): void
    {
        $admin = $this->compte(['role' => 'admin', 'email' => 'admin@example.test', 'password' => 'Admin@2026']);

        $this->post(route('login'), ['identifiant' => 'admin@example.test', 'password' => 'Admin@2026']);
        $this->assertAuthenticatedAs($admin);
        $this->get('/admin')->assertRedirect(route('profile.edit'));
        $this->get(route('profile.edit'))->assertOk();
        $this->assertDatabaseHas('security_events', ['type' => 'mot_de_passe_a_changer', 'niveau' => 'critique']);

        $this->put(route('profile.password'), ['current_password' => 'Admin@2026', 'password' => 'Nouveau#Admin2026', 'password_confirmation' => 'Nouveau#Admin2026'])
            ->assertSessionHasNoErrors();
        $this->get('/admin')->assertOk();
    }

    public function test_une_donnee_medicale_anterieure_au_chiffrement_reste_lisible(): void
    {
        $federation = $this->compte(['role' => 'federation', 'email' => 'fede@example.test', 'federation_name' => 'Fédération Burkinabè de Judo']);
        \App\Services\Talents\AccesTalents::synchroniser($federation);
        $this->actingAs($federation);
        $discipline = \App\Models\Talents\Discipline::create(['nom' => 'Judo', 'federation_id' => $federation->federationTalents()->id]);
        $talent = Talent::create(['nom' => 'SANOU', 'prenoms' => 'Awa', 'date_naissance' => '2006-01-19', 'genre' => 'Féminin',
            'federation_id' => $federation->federationTalents()->id, 'discipline_id' => $discipline->id]);
        // Ligne écrite en clair (poste d'un collègue pas encore migré)
        $id = DB::table('talent_suivis_medicaux')->insertGetId(['talent_id' => $talent->id, 'date_consultation' => '2026-11-02', 'statut_medical' => 'En Soins',
            'type_blessure' => 'Entorse', 'avis_medical' => 'Repos', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame('Entorse', SuiviMedical::find($id)->type_blessure);
        $this->assertSame('Repos', SuiviMedical::find($id)->avis_medical);
    }

    public function test_les_donnees_medicales_sont_chiffrees_en_base(): void
    {
        $federation = $this->compte(['role' => 'federation', 'email' => 'fede@example.test', 'federation_name' => 'Fédération Burkinabè de Judo']);
        \App\Services\Talents\AccesTalents::synchroniser($federation);
        $this->actingAs($federation);
        $discipline = \App\Models\Talents\Discipline::create(['nom' => 'Judo', 'federation_id' => $federation->federationTalents()->id]);
        $talent = Talent::create(['nom' => 'SANOU', 'prenoms' => 'Awa', 'date_naissance' => '2006-01-19', 'genre' => 'Féminin',
            'federation_id' => $federation->federationTalents()->id, 'discipline_id' => $discipline->id]);

        $suivi = SuiviMedical::create(['talent_id' => $talent->id, 'date_consultation' => '2026-11-02', 'statut_medical' => 'En Soins',
            'type_blessure' => 'Entorse de la cheville', 'localisation' => 'Cheville droite', 'avis_medical' => 'Repos de 15 jours']);

        $brut = DB::table('talent_suivis_medicaux')->where('id', $suivi->id)->first();
        $this->assertStringNotContainsString('Entorse', $brut->type_blessure);
        $this->assertStringNotContainsString('Cheville', $brut->localisation);
        $this->assertStringNotContainsString('Repos', $brut->avis_medical);
        $this->assertSame('Entorse de la cheville', $suivi->fresh()->type_blessure);
    }
}
