<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Fiche d'une fédération côté DSHN / administration : l'arrêté est visible et
 * se corrige depuis le formulaire « Modifier le compte ».
 */
class FederationAdminTest extends TestCase
{
    private User $federation;

    private User $dshn;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        $this->federation = User::create(['name' => 'Fédération Burkinabè de Judo', 'federation_name' => 'Fédération Burkinabè de Judo', 'email' => 'judo@example.test',
            'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'pending', 'arrete_numero' => '2021-045/MSJE/SG', 'arrete_date' => '2021-03-12']);
        $this->dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
    }

    public function test_la_fiche_affiche_l_arrete(): void
    {
        $this->actingAs($this->dshn)->get(route('dshn.federations.show', $this->federation))
            ->assertOk()
            ->assertSeeInOrder(['Arrêté n° 2021-045/MSJE/SG', 'du 12/03/2021'])
            ->assertSee('Vérifiez l’arrêté avant de valider', false);

        // Le formulaire « Modifier le compte » (administration) reprend l'arrêté.
        $admin = User::create(['name' => 'Administrateur', 'email' => 'admin@example.test', 'password' => 'Test-only-password', 'role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin)->get(route('admin.federations.show', $this->federation))
            ->assertOk()->assertSee('value="2021-045/MSJE/SG"', false)->assertSee('value="2021-03-12"', false);
    }

    public function test_le_formulaire_modifier_le_compte_enregistre(): void
    {
        $this->actingAs($this->dshn)->put(route('dshn.federations.update', $this->federation), [
            'federation_name' => 'Fédération Burkinabè de Judo', 'arrete_numero' => '2021-046/MSJE/SG', 'arrete_date' => '2021-03-15',
            'email' => 'judo@example.test', 'status' => 'active',
        ])->assertSessionHasNoErrors();

        $this->federation->refresh();
        $this->assertSame('2021-046/MSJE/SG', $this->federation->arrete_numero);
        $this->assertSame('2021-03-15', $this->federation->arrete_date->toDateString());
        $this->assertSame('active', $this->federation->status);
    }

    public function test_la_dshn_ne_peut_pas_changer_le_mot_de_passe_d_une_federation(): void
    {
        // Ni champ dans les formulaires…
        $this->actingAs($this->dshn)->get(route('dshn.federations.show', $this->federation))->assertOk()
            ->assertDontSee('name="password"', false)->assertSee('Le mot de passe reste personnel à la fédération');
        $this->actingAs($this->dshn)->get(route('dshn.federations.index'))->assertOk()->assertDontSee('name="password"', false);

        // … ni prise en compte si le mot de passe est envoyé quand même.
        $motDePasse = $this->federation->fresh()->password;
        $this->actingAs($this->dshn)->put(route('dshn.federations.update', $this->federation), [
            'federation_name' => 'Fédération Burkinabè de Judo', 'arrete_numero' => $this->federation->arrete_numero,
            'arrete_date' => $this->federation->arrete_date->toDateString(), 'email' => 'judo@example.test', 'status' => 'active',
            'password' => 'Agent-Mot2passe!', 'password_confirmation' => 'Agent-Mot2passe!',
        ])->assertSessionHasNoErrors();

        $this->assertSame($motDePasse, $this->federation->fresh()->password);
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check('Agent-Mot2passe!', $this->federation->fresh()->password));
    }

    public function test_changer_l_adresse_de_connexion_est_trace_au_journal_de_securite(): void
    {
        $this->actingAs($this->dshn)->put(route('dshn.federations.update', $this->federation), [
            'federation_name' => 'Fédération Burkinabè de Judo', 'arrete_numero' => $this->federation->arrete_numero,
            'arrete_date' => $this->federation->arrete_date->toDateString(), 'email' => 'secretariat.judo@example.test', 'status' => 'active',
        ])->assertSessionHasNoErrors();

        $evenement = \App\Models\SecurityEvent::where('type', 'adresse_connexion_modifiee')->firstOrFail();
        $this->assertSame('avertissement', $evenement->niveau);
        $this->assertSame($this->dshn->id, $evenement->user_id);
        $this->assertStringContainsString('judo@example.test → secretariat.judo@example.test', $evenement->description);
    }
}
