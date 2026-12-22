<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Formulaire « Créer un compte » : en cas d'erreur, rien n'est enregistré, et chaque champ reçoit
 * un message court qui dit comment corriger. La page charge la vérification faite avant l'envoi.
 */
class CreationCompteMessagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        UiDatabase::create();
        Storage::fake('local');
    }

    private function demande(array $changements = []): array
    {
        return array_merge([
            'federation_name' => 'Fédération Burkinabè de Judo', 'arrete_numero' => '2026-045/MSJE/SG', 'arrete_date' => '2026-03-12',
            'arrete_fichier' => UploadedFile::fake()->create('arrete.pdf', 300, 'application/pdf'),
            'email' => 'judo@example.test', 'password' => 'judo2026!', 'password_confirmation' => 'judo2026!',
        ], $changements);
    }

    public function test_formulaire_vide_messages_courts_et_rien_enregistre(): void
    {
        $this->post(route('register'), ['federation_name' => '', 'arrete_numero' => '', 'arrete_date' => '', 'email' => '', 'password' => ''])
            ->assertSessionHasErrors([
                'federation_name' => 'Indiquez le nom de votre fédération.',
                'arrete_numero' => 'Indiquez le numéro de l’arrêté, par exemple 2024-0123/MSJE/SG.',
                'arrete_date' => 'Indiquez la date de l’arrêté.',
                'arrete_fichier' => 'Joignez l’arrêté scanné en PDF.',
                'email' => 'Indiquez votre adresse e-mail.',
                'password' => 'Saisissez le mot de passe.',
            ]);

        $this->assertSame(0, User::where('role', 'federation')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_mot_de_passe_dit_ce_qu_il_faut_ajouter(): void
    {
        $this->post(route('register'), $this->demande(['password' => 'ab1!', 'password_confirmation' => 'ab1!']))
            ->assertSessionHasErrors(['password' => 'Le mot de passe doit faire au moins 8 caractères.']);
        $this->post(route('register'), $this->demande(['password' => 'judojudo!', 'password_confirmation' => 'judojudo!']))
            ->assertSessionHasErrors(['password' => 'Ajoutez au moins un chiffre.']);
        $this->post(route('register'), $this->demande(['password' => 'judo20266', 'password_confirmation' => 'judo20266']))
            ->assertSessionHasErrors(['password' => 'Ajoutez au moins un caractère spécial, par exemple ! @ # ou -.']);
        $this->post(route('register'), $this->demande(['password_confirmation' => 'autre2026!']))
            ->assertSessionHasErrors(['password' => 'Les deux mots de passe ne sont pas identiques : saisissez-les de nouveau.']);

        $this->assertSame(0, User::where('role', 'federation')->count());
    }

    public function test_date_future_adresse_et_doublons(): void
    {
        $this->post(route('register'), $this->demande(['arrete_date' => now()->addDay()->toDateString(), 'email' => 'judo@']))
            ->assertSessionHasErrors([
                'arrete_date' => 'La date de l’arrêté ne peut pas être dans le futur.',
                'email' => 'Adresse incomplète : elle doit ressembler à nom@exemple.bf.',
            ]);

        $this->post(route('register'), $this->demande())->assertSessionHasNoErrors();
        $this->post(route('register'), $this->demande(['email' => 'autre@example.test']))
            ->assertSessionHasErrors(['arrete_numero' => 'Ce numéro d’arrêté a déjà un compte : connectez-vous, ou contactez la DSHN.']);
        $this->post(route('register'), $this->demande(['arrete_numero' => '2026-046/MSJE/SG']))
            ->assertSessionHasErrors(['email' => 'Cette adresse a déjà un compte : connectez-vous, ou utilisez « Mot de passe oublié ».']);
        $this->assertSame(1, User::where('role', 'federation')->count());
    }

    public function test_page_rappel_discret_et_verification_avant_envoi(): void
    {
        $this->get(route('login', ['tab' => 'register']))->assertOk()
            ->assertSee('js/creation-compte.js', false)
            ->assertSee('id="registerPasswordRegles"', false)
            ->assertSee('max="'.now()->toDateString().'"', false);

        $this->followingRedirects()->from(route('login', ['tab' => 'register']))
            ->post(route('register'), $this->demande(['federation_name' => '', 'email' => 'judo@']))
            ->assertSee('2 champs sont à corriger')
            ->assertSee('data-rappel-serveur', false)      // retiré par creation-compte.js au prochain envoi : un seul rappel à la fois
            ->assertSee('Indiquez le nom de votre fédération.')
            ->assertDontSee('Vérifiez les informations saisies.')
            ->assertDontSee('fuite de données');
    }
}
