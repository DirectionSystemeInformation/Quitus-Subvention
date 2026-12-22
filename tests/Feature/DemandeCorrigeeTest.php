<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\AvisPlateforme;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Demande de compte rejetée par la DSHN : la fédération se connecte, lit le motif, corrige sa demande
 * et la renvoie avec le même compte (adresse et mot de passe) ; la DSHN est avertie et voit ce qui a changé.
 */
class DemandeCorrigeeTest extends TestCase
{
    private const MDP = 'Mot2passe!Solide';

    private const MOTIF = 'Numéro d’arrêté non conforme';

    private User $dshn;

    private User $federation;

    protected function setUp(): void
    {
        parent::setUp();
        UiDatabase::create();
        Storage::fake('local');
        $this->dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
        Storage::disk('local')->put(User::DOSSIER_ARRETES.'/rugby.pdf', '%PDF-1.4 premier envoi');
        $this->federation = User::create(['name' => 'Fédération Burkinabè de Rugby', 'federation_name' => 'Fédération Burkinabè de Rugby',
            'arrete_numero' => '2025-12/MSJE', 'arrete_date' => '2025-02-10', 'arrete_fichier' => User::DOSSIER_ARRETES.'/rugby.pdf',
            'email' => 'rugby@example.test', 'password' => self::MDP, 'role' => 'federation', 'status' => 'pending']);
    }

    public function test_apres_un_rejet_la_federation_se_connecte_pour_corriger_sa_demande(): void
    {
        Notification::fake();
        $this->actingAs($this->dshn)->post(route('dshn.federations.reject', $this->federation), ['rejection_reason' => self::MOTIF])
            ->assertSessionHas('status', fn (string $message) => str_contains($message, 'pourra corriger sa demande'));
        Notification::assertSentTo($this->federation, AvisPlateforme::class, fn (AvisPlateforme $avis) => $avis->categorie === 'compte'
            && $avis->ton === 'alerte' && str_contains($avis->message, self::MOTIF) && $avis->url === route('demande-compte.edit'));
        $this->post(route('logout'));

        // Même adresse, même mot de passe : connexion limitée à la correction, motif affiché.
        $this->post(route('login'), ['identifiant' => 'rugby@example.test', 'password' => self::MDP])->assertRedirect(route('demande-compte.edit'));
        $this->assertAuthenticatedAs($this->federation);
        $this->get(route('demande-compte.edit'))->assertOk()
            ->assertSee('Corriger votre demande de compte')
            ->assertSee('Motif : « '.self::MOTIF.' »', false)
            ->assertSee('value="2025-12/MSJE"', false);
        // Toute autre page y ramène ; son propre PDF reste consultable.
        $this->get(route('dashboard'))->assertRedirect(route('demande-compte.edit'));
        $this->get(route('profile.edit'))->assertRedirect(route('demande-compte.edit'));
        $this->get(route('demande-compte.arrete'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_la_federation_corrige_et_renvoie_sa_demande(): void
    {
        $this->rejeter();
        User::create(['name' => 'Fédération de Lutte', 'federation_name' => 'Fédération de Lutte', 'arrete_numero' => '2025-99/MSJE',
            'email' => 'lutte@example.test', 'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);
        Notification::fake();
        $this->actingAs($this->federation);

        // Numéro déjà pris par une autre fédération, date à venir, fichier qui n'est pas un PDF : refusés.
        $this->put(route('demande-compte.update'), $this->correction(['arrete_numero' => '2025-99/MSJE']))
            ->assertSessionHasErrors(['arrete_numero' => 'Ce numéro d’arrêté est celui d’un autre compte : vérifiez-le, ou contactez la DSHN.']);
        $this->put(route('demande-compte.update'), $this->correction(['arrete_date' => now()->addDay()->toDateString()]))
            ->assertSessionHasErrors(['arrete_date' => 'La date de l’arrêté ne peut pas être dans le futur.']);
        $this->put(route('demande-compte.update'), $this->correction(['arrete_fichier' => UploadedFile::fake()->image('arrete.png')]))
            ->assertSessionHasErrors(['arrete_fichier' => 'Le fichier doit être un PDF.']);
        $this->assertSame('rejected', $this->federation->fresh()->status);

        $this->put(route('demande-compte.update'), $this->correction(['arrete_fichier' => UploadedFile::fake()->create('arrete-signe.pdf', 200, 'application/pdf')]))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', fn (string $message) => str_contains($message, 'renvoyée à la DSHN'));
        $this->assertGuest();

        $federation = $this->federation->fresh();
        $this->assertSame('pending', $federation->status);
        $this->assertSame('2025-012/MSJE/SG', $federation->arrete_numero);
        $this->assertNotNull($federation->demande_corrigee_at);
        $this->assertSame(self::MOTIF, $federation->rejection_reason, 'Le motif reste visible pour la DSHN.');
        Storage::disk('local')->assertMissing(User::DOSSIER_ARRETES.'/rugby.pdf');
        Storage::disk('local')->assertExists($federation->arrete_fichier);

        $trace = ActivityLog::where('description', 'like', 'a corrigé sa demande de compte%')->firstOrFail();
        $this->assertSame("a corrigé sa demande de compte et l’a renvoyée à la DSHN (numéro de l'arrêté, PDF de l'arrêté remplacé)", $trace->description);
        $this->assertSame(self::MOTIF, $trace->details['motif_du_rejet']);
        Notification::assertSentTo($this->dshn, AvisPlateforme::class,
            fn (AvisPlateforme $avis) => $avis->titre === 'Demande de compte corrigée' && $avis->url === route('dshn.federations.show', $federation));

        // De nouveau en attente : connexion refusée jusqu'à la validation, comme une première demande.
        $this->post(route('login'), ['identifiant' => 'rugby@example.test', 'password' => self::MDP])->assertSessionHasErrors('identifiant');
        $this->assertGuest();
    }

    public function test_la_dshn_voit_la_demande_corrigee_et_ce_qui_a_change(): void
    {
        $this->rejeter();
        $this->actingAs($this->federation)->put(route('demande-compte.update'), $this->correction())->assertRedirect(route('login'));

        $this->actingAs($this->dshn)->get(route('dshn.federations.index'))->assertOk()
            ->assertSee('Corrigée')
            ->assertSee('Rejet précédent : '.self::MOTIF, false);
        $this->actingAs($this->dshn)->get(route('dshn.federations.show', $this->federation))->assertOk()
            ->assertSee('Demande corrigée par la fédération le', false)
            ->assertSee('Motif du rejet : « '.self::MOTIF.' »', false)
            ->assertSee('2025-12/MSJE')->assertSee('2025-012/MSJE/SG');

        // Validée : compte actif, motif effacé.
        $this->actingAs($this->dshn)->post(route('dshn.federations.validate', $this->federation))->assertRedirect();
        $this->assertSame('active', $this->federation->fresh()->status);
        $this->assertNull($this->federation->fresh()->rejection_reason);
    }

    public function test_une_demande_sans_pdf_doit_le_joindre_pour_etre_renvoyee(): void
    {
        $this->federation->forceFill(['arrete_fichier' => null])->save();
        $this->rejeter();

        $this->actingAs($this->federation)->get(route('demande-compte.edit'))->assertOk()->assertSee('Arrêté de validation du MSJE (PDF)');
        $this->actingAs($this->federation)->put(route('demande-compte.update'), $this->correction())
            ->assertSessionHasErrors(['arrete_fichier' => 'Joignez l’arrêté scanné en PDF.']);
        $this->assertSame('rejected', $this->federation->fresh()->status);
    }

    public function test_la_page_de_correction_signale_les_erreurs_comme_l_inscription(): void
    {
        $this->rejeter();
        $this->actingAs($this->federation)->get(route('demande-compte.edit'))->assertOk()
            ->assertSee('js/verification-formulaires.js', false)
            ->assertSee('max="'.now()->toDateString().'"', false);

        $this->followingRedirects()->from(route('demande-compte.edit'))
            ->put(route('demande-compte.update'), $this->correction(['federation_name' => '', 'arrete_numero' => '']))
            ->assertSee('data-verif-resume>2 champs sont à corriger', false)
            ->assertSee('Indiquez le nom de votre fédération.')
            ->assertDontSee('Vérifiez les informations saisies.');
    }

    public function test_seule_une_demande_rejetee_se_corrige(): void
    {
        $active = User::create(['name' => 'Fédération de Judo', 'federation_name' => 'Fédération de Judo', 'arrete_numero' => '2024-01/MSJE',
            'arrete_date' => '2024-01-05', 'email' => 'judo@example.test', 'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);

        $this->actingAs($active)->get(route('demande-compte.edit'))->assertRedirect();
        $this->actingAs($active)->put(route('demande-compte.update'), $this->correction())->assertRedirect();
        $this->assertSame('2024-01/MSJE', $active->fresh()->arrete_numero);
        $this->assertSame('active', $active->fresh()->status);
    }

    private function rejeter(): void
    {
        $this->federation->forceFill(['status' => 'rejected', 'rejection_reason' => self::MOTIF])->save();
    }

    private function correction(array $valeurs = []): array
    {
        return $valeurs + ['federation_name' => 'Fédération Burkinabè de Rugby', 'arrete_numero' => '2025-012/MSJE/SG', 'arrete_date' => '2025-02-10'];
    }
}
