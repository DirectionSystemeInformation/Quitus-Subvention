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
}
