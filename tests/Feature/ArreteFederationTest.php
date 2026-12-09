<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Demande de compte d'une fédération : le PDF de l'arrêté de validation du MSJE est joint au formulaire,
 * rangé hors de l'espace public et ouvert par la DSHN avant la validation du compte.
 */
class ArreteFederationTest extends TestCase
{
    private const MDP = 'Mot2passe!Solide';

    private User $dshn;

    protected function setUp(): void
    {
        parent::setUp();
        UiDatabase::create();
        Storage::fake('local');
        $this->dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
    }

    public function test_la_demande_de_compte_exige_le_pdf_de_l_arrete(): void
    {
        $this->post(route('register'), $this->demande())
            ->assertSessionHasErrors(['arrete_fichier' => 'Joignez l’arrêté scanné en PDF.']);
        $this->post(route('register'), $this->demande(UploadedFile::fake()->image('arrete.jpg')))
            ->assertSessionHasErrors(['arrete_fichier' => 'Le fichier doit être un PDF.']);
        $this->post(route('register'), $this->demande(UploadedFile::fake()->create('arrete.pdf', 6000, 'application/pdf')))
            ->assertSessionHasErrors(['arrete_fichier' => 'Le PDF dépasse 5 Mo : réduisez-le, ou scannez-le en qualité plus basse.']);
        $this->assertDatabaseMissing('users', ['email' => 'judo@example.test']);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->post(route('register'), $this->demande(UploadedFile::fake()->create('arrete.pdf', 300, 'application/pdf')))
            ->assertSessionHasNoErrors()->assertRedirect(route('login'));

        $federation = User::where('email', 'judo@example.test')->firstOrFail();
        $this->assertSame('pending', $federation->status);
        $this->assertStringStartsWith(User::DOSSIER_ARRETES.'/', $federation->arrete_fichier);
        Storage::disk('local')->assertExists($federation->arrete_fichier);
    }

    public function test_le_formulaire_demande_le_pdf(): void
    {
        $this->get(route('login', ['tab' => 'register']))->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('name="arrete_fichier"', false)
            ->assertSee('Arrêté de validation du MSJE (PDF)');
    }

    public function test_la_dshn_ouvre_le_pdf_avant_de_valider(): void
    {
        $federation = $this->federationEnAttente();

        $this->actingAs($this->dshn)->get(route('dshn.federations.index'))->assertOk()
            ->assertSee(route('dshn.federations.arrete', $federation), false);
        $this->actingAs($this->dshn)->get(route('dshn.federations.show', $federation))->assertOk()
            ->assertSee('Ouvrir le PDF de l’arrêté', false)->assertDontSee('PDF de l’arrêté non joint', false);

        $reponse = $this->actingAs($this->dshn)->get(route('dshn.federations.arrete', $federation));
        $reponse->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline', $reponse->headers->get('Content-Disposition'));
        $this->assertSame('%PDF-1.4 arrêté du MSJE', $reponse->streamedContent());

        // L'administration l'ouvre aussi ; ni une autre fédération ni la DGF.
        $admin = User::create(['name' => 'Administrateur', 'email' => 'admin@example.test', 'password' => 'Test-only-password', 'role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin)->get(route('admin.federations.arrete', $federation))->assertOk();
        $autre = User::create(['name' => 'Fédération de Lutte', 'federation_name' => 'Fédération de Lutte', 'email' => 'lutte@example.test', 'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);
        $this->actingAs($autre)->get(route('dshn.federations.arrete', $federation))->assertForbidden();
        $dgf = User::create(['name' => 'Agent DGF', 'email' => 'dgf@example.test', 'password' => 'Test-only-password', 'role' => 'dgf', 'status' => 'active']);
        $this->actingAs($dgf)->get(route('dshn.federations.arrete', $federation))->assertForbidden();
    }

    public function test_une_demande_sans_pdf_est_signalee_et_la_dshn_peut_le_joindre(): void
    {
        $federation = $this->federationEnAttente(null);

        $this->actingAs($this->dshn)->get(route('dshn.federations.show', $federation))->assertOk()
            ->assertSee('PDF de l’arrêté non joint', false)->assertDontSee('Ouvrir le PDF de l’arrêté', false);
        $this->actingAs($this->dshn)->get(route('dshn.federations.arrete', $federation))->assertNotFound();

        $this->actingAs($this->dshn)->put(route('dshn.federations.update', $federation), $this->modification(UploadedFile::fake()->create('arrete.pdf', 200, 'application/pdf')))
            ->assertSessionHasNoErrors();
        $premier = $federation->fresh()->arrete_fichier;
        Storage::disk('local')->assertExists($premier);
        $this->assertDatabaseHas('activity_logs', ['description' => "a modifié le compte de Fédération Burkinabè de Judo (PDF de l'arrêté joint)"]);

        // Remplacé : le nouveau fichier est gardé, l'ancien effacé.
        $this->actingAs($this->dshn)->put(route('dshn.federations.update', $federation), $this->modification(UploadedFile::fake()->create('arrete-signe.pdf', 200, 'application/pdf')))
            ->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($premier);
        Storage::disk('local')->assertExists($federation->fresh()->arrete_fichier);
        $this->assertDatabaseHas('activity_logs', ['description' => "a modifié le compte de Fédération Burkinabè de Judo (PDF de l'arrêté remplacé)"]);

        // Un fichier qui n'est pas un PDF est refusé.
        $this->actingAs($this->dshn)->put(route('dshn.federations.update', $federation), $this->modification(UploadedFile::fake()->image('arrete.png')))
            ->assertSessionHasErrors(['arrete_fichier' => 'L’arrêté doit être un fichier PDF.']);
    }

    public function test_supprimer_le_compte_efface_le_pdf(): void
    {
        $federation = $this->federationEnAttente();

        $this->actingAs($this->dshn)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('dshn.federations.destroy', $federation))->assertRedirect();

        $this->assertDatabaseMissing('users', ['id' => $federation->id]);
        Storage::disk('local')->assertMissing(User::DOSSIER_ARRETES.'/judo.pdf');
    }

    private function demande(?UploadedFile $arrete = null): array
    {
        return ['federation_name' => 'Fédération Burkinabè de Judo', 'arrete_numero' => '2026-045/MSJE/SG', 'arrete_date' => '2026-03-12',
            'email' => 'judo@example.test', 'password' => self::MDP, 'password_confirmation' => self::MDP]
            + ($arrete ? ['arrete_fichier' => $arrete] : []);
    }

    private function modification(UploadedFile $arrete): array
    {
        return ['federation_name' => 'Fédération Burkinabè de Judo', 'arrete_numero' => '2026-045/MSJE/SG', 'arrete_date' => '2026-03-12',
            'email' => 'judo@example.test', 'status' => 'pending', 'arrete_fichier' => $arrete];
    }

    private function federationEnAttente(?string $contenu = '%PDF-1.4 arrêté du MSJE'): User
    {
        $chemin = null;
        if ($contenu !== null) {
            $chemin = User::DOSSIER_ARRETES.'/judo.pdf';
            Storage::disk('local')->put($chemin, $contenu);
        }

        return User::create(['name' => 'Fédération Burkinabè de Judo', 'federation_name' => 'Fédération Burkinabè de Judo', 'arrete_numero' => '2026-045/MSJE/SG',
            'arrete_date' => '2026-03-12', 'arrete_fichier' => $chemin, 'email' => 'judo@example.test', 'password' => 'Test-only-password',
            'role' => 'federation', 'status' => 'pending']);
    }
}
