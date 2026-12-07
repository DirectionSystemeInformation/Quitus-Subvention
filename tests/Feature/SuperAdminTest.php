<?php

namespace Tests\Feature;

use App\Http\Middleware\ExigerChangementMotDePasse;
use App\Models\ActivityLog;
use App\Models\SecurityEvent;
use App\Models\Talents\JournalActivite;
use App\Models\User;
use App\Services\Talents\AccesTalents;
use Database\Seeders\Talents\RolesPermissionsSeeder;
use Illuminate\Support\Facades\Hash;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Répartition des droits : le super administrateur (techniciens) détient les journaux complets, la sécurité,
 * les sauvegardes et l'accès de secours, et consulte les écrans métier sans rien modifier ni exporter ;
 * l'administrateur métier (rôle « admin », inchangé) garde la gestion et voit un journal simplifié.
 */
class SuperAdminTest extends TestCase
{
    private User $admin;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        UiDatabase::create();
        $this->admin = User::create(['name' => 'Issouf Kaboré', 'email' => 'admin@example.test', 'password' => 'Ancien-Mot2passe!', 'role' => 'admin', 'status' => 'active']);
        $this->superadmin = User::create(['name' => 'Support technique', 'email' => 'superadmin@example.test', 'password' => 'Super-Mot2passe!', 'role' => 'superadmin', 'status' => 'active']);
    }

    public function test_le_volet_administration_et_les_ecrans_techniques_sont_reserves_au_super_administrateur(): void
    {
        $confirme = ['auth.password_confirmed_at' => time()];
        foreach (['/admin/comptes', '/admin/historique', '/admin/statistiques-plateforme', '/admin/securite', '/admin/securite/export', '/admin/sauvegardes',
            '/admin/statistiques-plateforme/export?format=xlsx', '/admin/historique/export', '/admin/historique/rapport-audit'] as $url) {
            $this->actingAs($this->admin)->withSession($confirme)->get($url)->assertForbidden();
        }
        foreach (['admin.users.index', 'admin.activity-log.index', 'admin.plateforme', 'admin.securite.index', 'admin.sauvegardes.index'] as $route) {
            $this->actingAs($this->superadmin)->withSession($confirme)->get(route($route))->assertOk();
        }

        // Menu de l'administrateur métier : ni « Administration » ni « Technique » ; il garde les écrans métier.
        $this->actingAs($this->admin)->get(route('admin.federations.index'))->assertOk()
            ->assertDontSee('Comptes agents')->assertDontSee('Statistiques de la plateforme')->assertDontSee('Journal de sécurité');
        $this->actingAs($this->superadmin)->get(route('admin.federations.index'))->assertOk()
            ->assertSee('Comptes agents')->assertSee('Statistiques de la plateforme')->assertSee('Journal de sécurité');
    }

    public function test_le_super_administrateur_consulte_sans_modifier_ni_exporter(): void
    {
        $this->actingAs($this->superadmin)->get(route('admin.federations.index'))->assertOk()->assertSee('Mode consultation');

        // Écrans métier : consultation seule.
        $this->actingAs($this->superadmin)->from(route('admin.delais.index'))
            ->put(route('admin.delais.justification.update'), ['jours' => 45])
            ->assertRedirect(route('admin.delais.index'))->assertSessionHasErrors('consultation');
        $this->actingAs($this->superadmin)->putJson(route('admin.delais.justification.update'), ['jours' => 45])->assertForbidden();
        $this->actingAs($this->superadmin)->get(route('admin.statistiques.export', ['format' => 'xlsx']))->assertSessionHasErrors('consultation');

        // Son volet : journal exporté, comptes agents gérés.
        $this->actingAs($this->superadmin)->get(route('admin.activity-log.export'))->assertOk();
        $this->actingAs($this->superadmin)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('admin.users.store'), ['name' => 'Nouvel agent', 'email' => 'nouveau@example.test', 'role' => 'dshn',
                'password' => 'Nouveau-Mot2passe!', 'password_confirmation' => 'Nouveau-Mot2passe!'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'nouveau@example.test', 'role' => 'dshn']);
    }

    public function test_le_super_administrateur_change_son_propre_mot_de_passe(): void
    {
        $this->actingAs($this->superadmin)->put(route('profile.password'), [
            'current_password' => 'Super-Mot2passe!', 'password' => 'Nouveau-Mot2passe!', 'password_confirmation' => 'Nouveau-Mot2passe!',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('Nouveau-Mot2passe!', $this->superadmin->fresh()->password));
    }

    public function test_l_acces_de_secours_debloque_l_administrateur_metier_et_impose_un_nouveau_mot_de_passe(): void
    {
        // Réservé au super administrateur, et seulement pour un administrateur métier.
        $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('admin.users.secours', $this->admin))->assertForbidden();
        $this->actingAs($this->superadmin)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('admin.users.secours', $this->superadmin))->assertNotFound();

        $this->admin->forceFill(['status' => 'inactive'])->save();

        $reponse = $this->actingAs($this->superadmin)->withSession(['auth.password_confirmed_at' => time()])
            ->from(route('admin.users.index'))->post(route('admin.users.secours', $this->admin))
            ->assertRedirect(route('admin.users.index'))->assertSessionHas('secours');
        $temporaire = $reponse->getSession()->get('secours')['mot_de_passe'];

        $admin = $this->admin->fresh();
        $this->assertSame('active', $admin->status);
        $this->assertTrue($admin->mot_de_passe_a_changer);
        $this->assertTrue(Hash::check($temporaire, $admin->password));
        $this->assertTrue(SecurityEvent::where('type', 'acces_secours')->exists());

        // À la connexion, le mot de passe temporaire doit être remplacé.
        auth()->logout();
        $this->flushSession();
        $this->post('/login', ['identifiant' => 'admin@example.test', 'password' => $temporaire])
            ->assertSessionHas(ExigerChangementMotDePasse::CLE);
        $this->get(route('admin.users.index'))->assertRedirect(route('profile.edit'));
        $this->put(route('profile.password'), ['current_password' => $temporaire, 'password' => 'Nouveau-Mot2passe!', 'password_confirmation' => 'Nouveau-Mot2passe!'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($admin->fresh()->mot_de_passe_a_changer);
    }

    public function test_le_journal_du_super_administrateur_est_complet(): void
    {
        ActivityLog::create(['causer_id' => $this->admin->id, 'causer_name' => $this->admin->name, 'action' => 'validated',
            'description' => 'a validé le dossier de la fédération', 'ip' => '203.0.113.45']);
        ActivityLog::create(['causer_name' => 'Système', 'action' => 'created', 'description' => 'tâche planifiée exécutée']);

        $this->actingAs($this->superadmin)->get(route('admin.activity-log.index', ['vue' => 'tableau']))->assertOk()
            ->assertSee('a validé le dossier de la fédération')->assertSee('203.0.113.45')->assertSee('tâche planifiée exécutée');
    }

    public function test_le_journal_talents_masque_les_adresses_ip_a_l_administrateur_metier(): void
    {
        $this->seed(RolesPermissionsSeeder::class);
        AccesTalents::synchroniser($this->admin);
        AccesTalents::synchroniser($this->superadmin);
        JournalActivite::create(['user_id' => $this->admin->id, 'action' => 'modification', 'module' => 'Talent', 'libelle' => 'Fiche de A. Ouédraogo',
            'modifications' => ['discipline_id' => 3, 'taille_cm' => 182], 'ip' => '198.51.100.7']);
        JournalActivite::create(['action' => 'création', 'module' => 'Talent', 'libelle' => 'Import automatique', 'ip' => '127.0.0.1']);

        $this->actingAs($this->admin)->get(route('suivi.journal.index'))->assertOk()
            ->assertSee('Fiche de A. Ouédraogo')->assertSee('Taille cm')
            ->assertDontSee('198.51.100.7')->assertDontSee('discipline_id')->assertDontSee('Import automatique');

        $this->actingAs($this->superadmin)->get(route('suivi.journal.index'))->assertOk()
            ->assertSee('198.51.100.7')->assertSee('Import automatique')->assertSee('Mode consultation');
    }

    public function test_les_roles_automatiques_n_apparaissent_pas_dans_roles_et_permissions(): void
    {
        $this->seed(RolesPermissionsSeeder::class);
        AccesTalents::synchroniser($this->admin);
        AccesTalents::synchroniser($this->superadmin);
        $support = \Spatie\Permission\Models\Role::findByName('Support technique');
        $this->withSession(['auth.password_confirmed_at' => time()]);

        $this->actingAs($this->admin)->get(route('suivi.roles.index'))->assertOk()
            ->assertSee('Fédération')->assertDontSee('Support technique')->assertDontSee('Super administrateur');
        $this->actingAs($this->admin)->get(route('suivi.roles.index'))->assertDontSee('Permissions : Administrateur');
        $this->actingAs($this->admin)->get(route('suivi.roles.index', ['role' => $support->id]))->assertOk()
            ->assertDontSee('Permissions : Support technique');
        $this->actingAs($this->admin)->put(route('suivi.roles.update', $support), ['permissions' => []])->assertStatus(422);
        $this->actingAs($this->admin)->post(route('suivi.roles.store'), ['name' => 'Support technique'])->assertSessionHasErrors('name');

        // Le compte du super administrateur n'apparaît pas dans la liste des utilisateurs.
        $this->actingAs($this->admin)->get(route('suivi.utilisateurs.index', ['origine' => 'quitus']))->assertOk()
            ->assertSee('admin@example.test')->assertDontSee('superadmin@example.test');
    }
}
