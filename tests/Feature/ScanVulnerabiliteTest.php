<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Points relevés par le scan de vulnérabilité (ZAP) de la plateforme de test, et leur correction.
 */
class ScanVulnerabiliteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        UiDatabase::create();
        RateLimiter::clear(sha1('formulaires-publics127.0.0.1'));
    }

    private function demande(array $champs = []): array
    {
        return [
            'federation_name' => 'Fédération Burkinabè d\'Athlétisme', 'arrete_numero' => '2024-0123/MSJE/SG',
            'arrete_date' => '2024-01-10', 'arrete_fichier' => UploadedFile::fake()->create('arrete.pdf', 50, 'application/pdf'),
            'email' => 'athletisme@example.test', 'password' => 'Abcdef1!', 'password_confirmation' => 'Abcdef1!', ...$champs,
        ];
    }

    // Injection SQL (POST /register) : les conditions « vraie » et « fausse » donnent la même réponse.
    public function test_injection_sql_a_la_demande_de_compte_sans_effet(): void
    {
        foreach (['federation_name', 'arrete_numero'] as $champ) {
            $vraie = $this->from(route('login', ['tab' => 'register']))->post(route('register'), $this->demande([$champ => "ZAP' AND '1'='1' --"]));
            $fausse = $this->from(route('login', ['tab' => 'register']))->post(route('register'), $this->demande([$champ => "ZAP' AND '1'='2' --"]));

            $vraie->assertRedirect(route('login', ['tab' => 'register']))->assertSessionHasErrors($champ);
            $fausse->assertRedirect(route('login', ['tab' => 'register']))->assertSessionHasErrors($champ);
            $this->assertSame($vraie->getContent(), $fausse->getContent());
            RateLimiter::clear(sha1('formulaires-publics127.0.0.1'));
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_les_noms_et_numeros_d_arrete_habituels_restent_acceptes(): void
    {
        $this->post(route('register'), $this->demande())->assertRedirect(route('login'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['federation_name' => 'Fédération Burkinabè d\'Athlétisme', 'arrete_numero' => '2024-0123/MSJE/SG']);
    }

    // Formulaire public envoyé trop souvent : même forme de réponse (redirection), pas de page à part.
    public function test_la_limite_d_envois_renvoie_au_formulaire(): void
    {
        foreach (range(1, 6) as $essai) {
            $reponse = $this->from(route('login', ['tab' => 'register']))->post(route('register'), $this->demande(['email' => 'x']));
        }
        $reponse->assertRedirect(route('login', ['tab' => 'register']))->assertSessionHasErrors('trop_de_tentatives');
        $this->get(route('login', ['tab' => 'register']))->assertSee('Trop d’envois en peu de temps');
    }

    // L'attente annoncée est la vraie : une minute pour un formulaire public, jusqu'à une heure pour les sauvegardes.
    public function test_la_limite_d_envois_annonce_l_attente_reelle(): void
    {
        $agent = User::create(['name' => 'Technicien', 'email' => 'technicien@example.test', 'password' => 'Test-only-password', 'role' => 'superadmin', 'status' => 'active']);
        foreach (range(1, 10) as $essai) {
            RateLimiter::hit(sha1((string) $agent->id), 3600);
        }
        $this->actingAs($agent)->from(route('admin.sauvegardes.index'))->post(route('admin.sauvegardes.store'))
            ->assertRedirect(route('admin.sauvegardes.index'))
            ->assertSessionHasErrors(['trop_de_tentatives' => 'Trop d’envois en peu de temps : patientez 60 minutes, puis réessayez.']);
        $this->get(route('admin.sauvegardes.index'))->assertSee('patientez 60 minutes')->assertDontSee('sous le champ concerné');

        auth()->logout();
        foreach (range(1, 6) as $essai) {
            $reponse = $this->from(route('password.request'))->post(route('password.email'), ['email' => "x{$essai}@example.test"]);
        }
        $reponse->assertSessionHasErrors(['trop_de_tentatives' => 'Trop d’envois en peu de temps : patientez une minute, puis réessayez.']);
    }

    // Fichiers dépassant la limite du serveur : la page dit quoi faire, avec les mêmes protections que les autres.
    public function test_un_envoi_trop_lourd_est_explique(): void
    {
        $page = $this->call('POST', route('register'), server: ['CONTENT_LENGTH' => PHP_INT_MAX, 'HTTP_ACCEPT' => 'text/html']);
        $page->assertStatus(413)->assertSee('Fichiers trop lourds')
            ->assertSee('Revenez à la page précédente')
            ->assertDontSee('Cette adresse ne peut pas être ouverte');
        $this->assertStringContainsString("script-src 'self' 'nonce-", (string) $page->headers->get('Content-Security-Policy'));

        $this->post('/portails')->assertStatus(405)->assertSee('Cette adresse ne peut pas être ouverte de cette façon.');
    }

    // Page d'erreur détaillée de Laravel, sur le poste d'un développeur : lisible (ses styles sont écrits dans la page).
    public function test_la_page_d_erreur_de_developpement_n_est_pas_bloquee(): void
    {
        Route::get('/essai-erreur', fn () => throw new \RuntimeException('Essai'))->middleware('web');

        config(['app.debug' => true]);
        $this->get('/essai-erreur')->assertStatus(500)->assertSee('RuntimeException')->assertHeaderMissing('Content-Security-Policy');
        $this->assertNotNull($this->get('/login')->headers->get('Content-Security-Policy'));

        config(['app.debug' => false]);
        $page = $this->get('/essai-erreur')->assertStatus(500)->assertDontSee('RuntimeException');
        $this->assertNotNull($page->headers->get('Content-Security-Policy'));
    }

    // Traversée de chemin / attribut contrôlable (GET /login?tab=…) : seuls « inscription » et « register » comptent.
    public function test_le_parametre_tab_est_limite_a_une_liste(): void
    {
        foreach (['login', '../../etc/passwd', 'register"><script>', 'abcdef'] as $valeur) {
            $page = $this->get('/login?tab='.urlencode($valeur))->assertOk()->getContent();
            $this->assertStringNotContainsString('passwd', $page);
            $this->assertStringNotContainsString('<script>', $page);
        }

        // Liens de l'accueil et anciens liens ouvrent « Créer un compte ». Le mot des liens ne commence aucun attribut : ZAP y verrait une valeur recopiée.
        foreach (['inscription', 'register'] as $mot) {
            $this->get("/login?tab=$mot")->assertOk()->assertSee('class="auth-form creation-ui active" id="registerForm"', false);
        }
        $this->assertDoesNotMatchRegularExpression('/=["\']inscription/i', $this->get('/login?tab=inscription')->getContent());
        $this->get('/')->assertOk()->assertSee('login?tab=inscription')->assertDontSee('tab=register');
    }

    // Fausse alerte « traversée de chemin » : ZAP cherche une réponse avec le mot « error » et une autre sans, or deux
    // attaques simultanées se prennent leurs messages. Les pages publiques à formulaire l'ont donc toujours (zone masquée).
    public function test_les_formulaires_publics_ont_toujours_leur_zone_d_erreur(): void
    {
        foreach (['/login', '/login?tab=inscription', '/mot-de-passe-oublie'] as $url) {
            $this->assertMatchesRegularExpression('/<\w+[^>]*class="[^"]*-error"[^>]*\shidden\s*><\/\w+>/', $this->get($url)->assertOk()->getContent(), $url);
        }
        $apres = $this->followingRedirects()->from('/mot-de-passe-oublie')->post('/mot-de-passe-oublie', ['email' => 'x'])->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<p id="forgotEmailError" class="field-error" role="alert"\s*>[^<]+<\/p>/', $apres);
    }

    // CSP : présente partout (pages d'erreur comprises), sans 'unsafe-inline' ni source externe.
    public function test_la_csp_est_stricte_sur_toutes_les_reponses(): void
    {
        foreach (['/', '/login', '/mot-de-passe-oublie', '/sitemap.xml', '/dgf', '/mes-documents', '/reinitialiser-mot-de-passe', '/robots.txt', '/activites'] as $url) {
            $csp = $this->get($url)->headers->get('Content-Security-Policy');
            $this->assertNotNull($csp, "CSP absente sur $url");
            $this->assertStringNotContainsString('unsafe-inline', $csp, $url);
            $this->assertStringNotContainsString('https://', $csp, $url);
            $this->assertMatchesRegularExpression("/style-src 'self' 'nonce-[^']+'/", $csp);
        }
    }

    // Aucun style écrit dans les pages, aucune ressource externe (intégrité garantie : tout est servi par la plateforme).
    public function test_les_vues_n_ont_ni_style_en_ligne_ni_ressource_externe(): void
    {
        $fautes = [];
        foreach (File::allFiles(resource_path('views')) as $vue) {
            if (str_contains($vue->getPathname(), DIRECTORY_SEPARATOR.'pdf'.DIRECTORY_SEPARATOR)) {
                continue; // PDF produits sur le serveur, jamais affichés comme pages web
            }
            $contenu = $vue->getContents();
            if (preg_match('/\sstyle\s*=/', $contenu) || preg_match('/<style(?![^>]*@nonce)[^>]*>/', $contenu)
                || preg_match('#(src|href)="https?://(?!www\.w3\.org)#', $contenu)) {
                $fautes[] = $vue->getRelativePathname();
            }
        }
        $this->assertSame([], $fautes);
    }

    // Cookie sans HttpOnly : le cookie XSRF-TOKEN n'est plus envoyé ; la session reste HttpOnly.
    public function test_aucun_cookie_lisible_par_javascript(): void
    {
        $reponse = $this->get('/login');
        foreach ($reponse->headers->getCookies() as $cookie) {
            $this->assertNotSame('XSRF-TOKEN', $cookie->getName());
            $this->assertTrue($cookie->isHttpOnly(), $cookie->getName());
        }
    }

    // Redirection volumineuse : le corps d'une redirection est vide.
    public function test_les_redirections_n_ont_pas_de_corps(): void
    {
        foreach (['/activites', '/admin', '/tableau-de-bord', '/portails'] as $url) {
            $reponse = $this->get($url)->assertRedirect(route('login'));
            $this->assertSame('', $reponse->getContent(), $url);
        }
    }

    // HSTS : un seul composant l'envoie ; l'application peut laisser ce rôle à nginx.
    public function test_hsts_desactivable_quand_le_serveur_web_l_envoie(): void
    {
        $this->app['env'] = 'production';
        config(['securite.hsts' => true]);
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
        config(['securite.hsts' => false]);
        $this->get('https://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
    }

    // Horodatage Unix : la version des fichiers est une empreinte, pas une date.
    public function test_aucun_horodatage_unix_dans_les_pages(): void
    {
        foreach (['/', '/login', '/mot-de-passe-oublie', '/sitemap.xml'] as $url) {
            $this->assertDoesNotMatchRegularExpression('/\b1[6-9]\d{8}\b/', $this->get($url)->getContent(), $url);
        }
        $this->assertMatchesRegularExpression('/\?v=[0-9a-f]{12}$/', asset_versionne('css/utilitaires.css'));
    }

    // Commentaires suspects : aucun des mots repérés par ZAP dans les commentaires des scripts servis.
    public function test_aucun_commentaire_suspect_dans_les_scripts(): void
    {
        $mots = '/\b(TODO|FIXME|BUGS?|XXX|QUERY|DB|ADMIN|ADMINISTRATOR|USER|USERNAME|SELECT|WHERE|FROM|LATER|DEBUG)\b/i';
        foreach ([...File::glob(public_path('js/*.js')), ...File::glob(public_path('vendor/*/*.js'))] as $script) {
            preg_match_all('#/\*.*?\*/|(?<![:\'"\\\\])//[^\n]*#s', file_get_contents($script), $commentaires);
            foreach ($commentaires[0] as $commentaire) {
                $this->assertDoesNotMatchRegularExpression($mots, $commentaire, basename($script));
            }
        }
    }

    // Cache : pages et robots.txt jamais conservés.
    public function test_directives_de_cache(): void
    {
        $robots = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        foreach ([$this->get('/login'), $robots] as $reponse) {
            foreach (['no-cache', 'no-store', 'must-revalidate', 'private'] as $directive) {
                $this->assertTrue($reponse->headers->hasCacheControlDirective($directive), $directive);
            }
        }
        $this->assertStringContainsString('Disallow: /admin', $robots->getContent());
        $this->assertTrue(Route::has('robots'));
    }
}
