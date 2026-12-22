<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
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

    // Ponctuation d'un vrai nom ou d'un vrai numéro, comme Word, un Mac ou un téléphone l'écrivent.
    public function test_la_ponctuation_courante_est_acceptee_les_signes_techniques_refuses(): void
    {
        $accepte = fn (string $texte) => Validator::make(['x' => $texte], ['x' => User::REGLE_TEXTE_OFFICIEL])->passes();
        foreach (['Fédération de Judo – Jujitsu', 'FBF : Fédération de Football', 'Fédération « Sport pour tous »', 'Fédération “Nahouri”', 'Fédération "Nahouri"',
            'Boxe + Kick-boxing', 'Kung-Fu & Wushu (FBKW)', 'Judo / Jujitsu', "Jeu d'Awalé", 'Jeu d’Awalé', "Fe\u{0301}de\u{0301}ration de Tennis", "FBG\u{00A0}: Golf",
            '2024-0123/MSJE/SG', 'N° 2024-0123/MSJE/SG', '2024–0123/MSJE & MATD', 'Arrêté n°2024_0123, art. 2 (modifié)'] as $texte) {
            $this->assertTrue($accepte($texte), "Refusé à tort : {$texte}");
        }
        foreach (['=SOMME(A1)', '+226 70 00 00 00', '- Judo', "Judo' AND '1'='1", 'Judo <b>', 'Judo ; Karaté', 'Judo 100 %', 'Judo*'] as $texte) {
            $this->assertFalse($accepte($texte), "Accepté à tort : {$texte}");
        }

        $this->post(route('register'), $this->demande(['federation_name' => 'Fédération « Judo – Jujitsu »', 'arrete_numero' => 'N° 2026–045/MSJE/SG']))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['federation_name' => 'Fédération « Judo – Jujitsu »', 'arrete_numero' => 'N° 2026–045/MSJE/SG']);
        $this->post(route('register'), $this->demande(['federation_name' => 'Judo = Jujitsu', 'arrete_numero' => '2026;046', 'email' => 'autre@example.test']))
            ->assertSessionHasErrors([
                'federation_name' => 'Un signe n’est pas accepté : gardez les lettres, les chiffres et la ponctuation courante, en commençant par une lettre ou un chiffre.',
                'arrete_numero' => 'Un signe n’est pas accepté : écrivez le numéro comme dans cet exemple, 2024-0123/MSJE/SG.',
            ]);
    }

    // La fédération est prévenue avant l'envoi : son mot de passe et son PDF ne sont pas à ressaisir.
    public function test_le_navigateur_applique_la_meme_regle_avant_l_envoi(): void
    {
        $rejetee = User::create(['name' => 'Judo', 'federation_name' => 'Judo', 'email' => 'rejet@example.test', 'password' => 'Test-only-password',
            'role' => 'federation', 'status' => 'rejected', 'rejection_reason' => 'Numéro non conforme']);
        foreach ([$this->get(route('login', ['tab' => 'register'])), $this->actingAs($rejetee)->get(route('demande-compte.edit'))] as $page) {
            $html = $page->assertOk()->assertSee('js/verification-formulaires.js', false)->getContent();
            foreach (['federation_name', 'arrete_numero'] as $champ) {
                $this->assertMatchesRegularExpression('/<input[^>]*name="'.$champ.'"[^>]*data-signes-acceptes="'.preg_quote(e(User::SIGNES_ACCEPTES), '/').'"/', $html);
            }
        }
    }

    public function test_un_nom_avec_une_barre_oblique_ne_bloque_pas_le_pdf_du_programme(): void
    {
        $federation = User::create(['name' => 'Judo / Jujitsu', 'federation_name' => 'Judo / Jujitsu', 'email' => 'judo@example.test', 'password' => 'Test-only-password',
            'role' => 'federation', 'status' => 'active', 'arrete_numero' => '2026-045/MSJE/SG']);
        $programme = Report::create(['user_id' => $federation->id, 'type' => 'programme_budgetise', 'year' => 2026, 'status' => 'valide']);

        $this->actingAs($federation)->get(route('activity-form.pdf', $programme))->assertOk()
            ->assertDownload('programme-budgetise-judo-jujitsu-2026.pdf');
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
