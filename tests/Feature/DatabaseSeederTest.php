<?php

namespace Tests\Feature;

use App\Models\Talents\Federation;
use App\Models\Talents\Referentiel;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Spatie\Permission\Models\Role;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/** Le seeder principal installe aussi le portail « Suivi des talents » (talents:installer), sans données fictives. */
class DatabaseSeederTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        UiDatabase::create();
    }

    public function test_le_seeder_installe_le_portail_talents(): void
    {
        $judo = User::create(['name' => 'Judo', 'email' => 'judo@example.test', 'password' => 'Test-only-password', 'role' => 'federation',
            'status' => 'active', 'federation_name' => 'Fédération Burkinabè de Judo']);
        User::create(['name' => 'Attente', 'email' => 'attente@example.test', 'password' => 'Test-only-password', 'role' => 'federation',
            'status' => 'pending', 'federation_name' => 'Fédération en attente']);

        $this->seed(DatabaseSeeder::class);

        // Rôles et listes de référence du portail.
        foreach (['Super administrateur', 'Ministère des Sports', 'Fédération', 'Observateur national'] as $role) {
            $this->assertTrue(Role::where('name', $role)->exists(), "Rôle manquant : $role");
        }
        $this->assertGreaterThan(0, Referentiel::count());
        // Seule la fédération active est rattachée ; les comptes reçoivent leur rôle talents.
        $this->assertSame([$judo->id], Federation::pluck('user_id')->all());
        $this->assertTrue($judo->fresh()->hasRole('Fédération'));
        $this->assertTrue(User::where('email', 'dshn@sports.gov.bf')->firstOrFail()->hasRole('Ministère des Sports'));
        $this->assertTrue(User::where('email', 'admin@sports.gov.bf')->firstOrFail()->hasRole('Super administrateur'));
        // Aucune donnée fictive : pas d'athlète.
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('talents')->count());

        // Relancé, rien n'est dupliqué.
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(1, Federation::count());
    }
}
