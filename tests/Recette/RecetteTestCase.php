<?php

namespace Tests\Recette;

use App\Models\User;
use Database\Seeders\Talents\RolesPermissionsSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Exécution des cas de tests fonctionnels (document DSI, décembre 2026) par requêtes HTTP sur l'application,
 * dans une base SQLite isolée. Chaque étape est enregistrée (réponse obtenue, succès / échec, commentaire)
 * dans le fichier désigné par la variable d'environnement RECETTE_RESULTATS.
 *
 * Lancement : RECETTE_RESULTATS=chemin/resultats.json php vendor/bin/phpunit tests/Recette
 */
abstract class RecetteTestCase extends TestCase
{
    public const MDP = 'Recette-Mot2passe!';

    /** @var array<string, array{obtenu: string, statut: string, commentaire: string}> */
    private static array $resultats = [];

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        (require database_path('migrations/2026_09_17_100000_create_ponderation_tables.php'))->up();
        (require database_path('migrations/2026_09_17_100001_add_grille_ponderation_to_campaigns_table.php'))->up();
        // Règles de proposition des notes des critères officiels (la table des critères vient d'être créée).
        (require database_path('migrations/2026_12_02_100000_add_propositions_ponderation.php'))->up();
        (require database_path('migrations/2026_09_30_100000_add_delai_justification_to_budget_lines_table.php'))->up();
        // Colonnes que le schéma de test simplifié n'a pas encore (mêmes compléments que les tests existants).
        Schema::table('federation_activities', function (Blueprint $table) {
            foreach (['date_debut' => 'date', 'date_fin' => 'date', 'submitted_at' => 'timestamp', 'first_submitted_at' => 'timestamp'] as $colonne => $type) {
                if (! Schema::hasColumn('federation_activities', $colonne)) {
                    $table->{$type}($colonne)->nullable();
                }
            }
        });
        Schema::table('reports', function (Blueprint $table) {
            if (! Schema::hasColumn('reports', 'validated_by')) {
                $table->foreignId('validated_by')->nullable();
                $table->timestamp('validated_at')->nullable();
            }
        });
        $this->seed(RolesPermissionsSeeder::class);
    }

    /** @var array{activite: int, securite: int, avis: int}|null */
    private ?array $repere = null;

    private ?int $casCourant = null;

    private function instantane(): array
    {
        return [
            'activite' => (int) DB::table('activity_logs')->max('id'),
            'securite' => Schema::hasTable('security_events') ? (int) DB::table('security_events')->max('id') : 0,
            'avis' => Schema::hasTable('notifications') ? DB::table('notifications')->count() : 0,
        ];
    }

    /**
     * Traces laissées pendant le cas (journal d'activité, journal de sécurité, avis), relevées à la fin du
     * cas pour contrôler les postconditions « actualisation du journal » que le cas ne vérifie pas lui-même.
     */
    protected function tearDown(): void
    {
        if ($this->repere !== null && $this->casCourant !== null) {
            try {
                $activite = DB::table('activity_logs')->where('id', '>', $this->repere['activite'])->orderBy('id')->get(['action', 'description', 'details']);
                $securite = Schema::hasTable('security_events')
                    ? DB::table('security_events')->where('id', '>', $this->repere['securite'])->orderBy('id')->get(['type', 'description'])
                    : collect();
                self::$resultats[$this->casCourant.'.traces'] = [
                    'activite' => $activite->map(fn ($l) => ['action' => $l->action, 'description' => $l->description,
                        'avant_apres' => str_contains((string) $l->details, '"modifications"')])->all(),
                    'securite' => $securite->map(fn ($e) => ['type' => $e->type, 'description' => $e->description])->all(),
                    'avis' => (Schema::hasTable('notifications') ? DB::table('notifications')->count() : 0) - $this->repere['avis'],
                ];
            } catch (\Throwable) {
                // Relevé impossible : la postcondition restera « non vérifiée » dans le rapport.
            }
        }
        $this->repere = null;
        $this->casCourant = null;
        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        $fichier = getenv('RECETTE_RESULTATS');
        if ($fichier && self::$resultats) {
            $existants = is_file($fichier) ? (json_decode((string) file_get_contents($fichier), true) ?: []) : [];
            file_put_contents($fichier, json_encode(self::$resultats + $existants, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            self::$resultats = [];
        }
        parent::tearDownAfterClass();
    }

    /**
     * Exécute une étape : la fonction renvoie la réponse obtenue (texte) ; toute exception ou assertion
     * en échec est consignée comme « Échec » avec son message, sans interrompre les étapes suivantes.
     */
    protected function etape(int $cas, int $numero, \Closure $action, string $commentaire = ''): void
    {
        // Repère pris avant la première étape : les traces laissées par la préparation du cas n'en font pas partie.
        if ($this->repere === null) {
            $this->casCourant = $cas;
            $this->repere = $this->instantane();
        }
        try {
            $obtenu = (string) $action();
            $statut = 'Succès';
        } catch (\Throwable $e) {
            $obtenu = $this->resumeErreur($e);
            $statut = 'Échec';
        }
        $this->addToAssertionCount(1);
        self::$resultats["$cas.$numero"] = ['obtenu' => $obtenu, 'statut' => $statut, 'commentaire' => $commentaire];
    }

    /** Vérification des postconditions d'un cas (enregistrée à part des étapes). */
    protected function postcondition(int $cas, \Closure $verification): void
    {
        $this->etape($cas, 0, $verification);
    }

    /**
     * Étape vérifiée en partie : la partie serveur est contrôlée, mais une partie du résultat attendu
     * relève du navigateur (calcul ou affichage en JavaScript) et n'est pas observable par requête HTTP.
     */
    protected function partiel(int $cas, int $numero, \Closure $action, string $nonVerifie): void
    {
        $this->etape($cas, $numero, $action, 'Non vérifié automatiquement : '.$nonVerifie);
        if (self::$resultats["$cas.$numero"]['statut'] === 'Succès') {
            self::$resultats["$cas.$numero"]['statut'] = 'Partiel';
        }
    }

    /** Étape qui ne peut pas être exécutée par requête HTTP (rendu JavaScript, attente réelle, etc.). */
    protected function nonAutomatisable(int $cas, int $numero, string $motif, string $obtenu = 'Non exécuté automatiquement'): void
    {
        self::$resultats["$cas.$numero"] = ['obtenu' => $obtenu, 'statut' => 'Non exécuté', 'commentaire' => $motif];
    }

    private function resumeErreur(\Throwable $e): string
    {
        $message = trim(preg_replace('/\s+/u', ' ', $e->getMessage()));
        // Les assertions de Laravel joignent parfois le contenu entier de la page : on ne garde que le début.
        $message = preg_replace('/(Failed asserting that ).{300,}?( contains| is identical| matches)/su', '$1[contenu de la page]$2', $message);

        return mb_strimwidth($message, 0, 600, '…');
    }

    // ---------------------------------------------------------------------------------------------
    // Lecture des pages
    // ---------------------------------------------------------------------------------------------

    /** Texte visible de la page, espaces et apostrophes normalisés. */
    protected function texte(TestResponse|string $page): string
    {
        $html = is_string($page) ? $page : (string) $page->getContent();
        $html = preg_replace('#<(script|style)\b.*?</\1>#si', ' ', $html);

        return $this->normaliser(html_entity_decode(strip_tags(str_replace(['<br>', '</li>', '</p>', '</div>'], ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    protected function normaliser(string $texte): string
    {
        $texte = str_replace(["\u{2019}", "\u{00A0}", "\u{202F}", "\u{2009}"], ["'", ' ', ' ', ' '], $texte);

        return trim(preg_replace('/\s+/u', ' ', $texte));
    }

    /** Vérifie que chaque fragment apparaît dans le texte visible de la page. */
    protected function voir(TestResponse|string $page, string ...$fragments): void
    {
        $texte = $this->texte($page);
        foreach ($fragments as $fragment) {
            if (! str_contains($texte, $this->normaliser($fragment))) {
                throw new \RuntimeException("Texte attendu absent de la page : « $fragment ».".$this->contexte($page));
            }
        }
    }

    protected function pasVoir(TestResponse|string $page, string ...$fragments): void
    {
        $texte = $this->texte($page);
        foreach ($fragments as $fragment) {
            if (str_contains($texte, $this->normaliser($fragment))) {
                throw new \RuntimeException("Texte inattendu présent dans la page : « $fragment ».");
            }
        }
    }

    /** Messages affichés (succès, erreurs, erreurs sous les champs) d'une page. */
    protected function messages(TestResponse|string $page): string
    {
        $html = is_string($page) ? $page : (string) $page->getContent();
        $trouves = [];
        $motifs = [
            '#<div[^>]*id="flashStatus"[^>]*>(.*?)</div>#si',
            '#<div[^>]*class="auth-feedback[^"]*"[^>]*>(.*?)</div>#si',
            '#<section[^>]*id="flashErrors"[^>]*>.*?<ul>(.*?)</ul>#si',
            '#<p[^>]*class="field-error[^"]*"[^>]*>(.*?)</p>#si',
            '#<div[^>]*class="notice notice-(?:warning|error|info)[^"]*"[^>]*>(.*?)</div>#si',
        ];
        foreach ($motifs as $motif) {
            if (preg_match_all($motif, $html, $m)) {
                foreach ($m[1] as $bloc) {
                    $t = $this->texte($bloc);
                    if ($t !== '' && ! in_array($t, $trouves, true) && ! str_contains($t, 'Mode consultation')) {
                        $trouves[] = $t;
                    }
                }
            }
        }

        return $trouves ? 'Message : « '.implode(' » ; « ', $trouves).' »' : '';
    }

    private function contexte(TestResponse|string $page): string
    {
        $messages = $this->messages($page);
        $titre = '';
        $html = is_string($page) ? $page : (string) $page->getContent();
        if (preg_match('#<h1[^>]*>(.*?)</h1>#si', $html, $m)) {
            $titre = ' Page affichée : « '.$this->texte($m[1]).' ».';
        }

        return $titre.($messages ? ' '.$messages.'.' : '');
    }

    /** Adresse du lien (ou du bouton-lien) dont le texte contient $texte : on suit l'interface. */
    protected function lien(TestResponse|string $page, string $texte): string
    {
        $html = is_string($page) ? $page : (string) $page->getContent();
        preg_match_all('#<a\b[^>]*href="([^"]*)"[^>]*>(.*?)</a>#si', $html, $liens, PREG_SET_ORDER);
        foreach ($liens as [, $href, $contenu]) {
            if (str_contains($this->texte($contenu), $this->normaliser($texte))) {
                return html_entity_decode($href, ENT_QUOTES | ENT_HTML5);
            }
        }
        throw new \RuntimeException("Lien « $texte » absent de la page.".$this->contexte($page));
    }

    /** Adresse du formulaire qui contient un bouton dont le texte contient $texte. */
    protected function formulaire(TestResponse|string $page, string $texte): string
    {
        $html = is_string($page) ? $page : (string) $page->getContent();
        preg_match_all('#<form\b([^>]*)>(.*?)</form>#si', $html, $formulaires, PREG_SET_ORDER);
        foreach ($formulaires as [, $attributs, $contenu]) {
            if (preg_match_all('#<button\b([^>]*)>(.*?)</button>#si', $contenu, $boutons, PREG_SET_ORDER)) {
                foreach ($boutons as [, $attributsBouton, $bouton]) {
                    if (str_contains($this->texte($bouton), $this->normaliser($texte))) {
                        if (preg_match('/formaction="([^"]*)"/', $attributsBouton, $fa)) {
                            return html_entity_decode($fa[1], ENT_QUOTES | ENT_HTML5);
                        }

                        return preg_match('/\baction="([^"]*)"/', $attributs, $a) ? html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5) : '';
                    }
                }
            }
        }
        throw new \RuntimeException("Bouton « $texte » absent de la page.".$this->contexte($page));
    }

    /** Titre principal (h1) de la page. */
    protected function titre(TestResponse|string $page): string
    {
        $html = is_string($page) ? $page : (string) $page->getContent();

        return preg_match('#<h1[^>]*>(.*?)</h1>#si', $html, $m) ? $this->texte($m[1]) : '';
    }

    /** Résumé de la page obtenue : titre et messages. */
    protected function obtenu(TestResponse $page, string $prefixe = ''): string
    {
        $parties = array_filter([
            $prefixe,
            ($t = $this->titre($page)) !== '' ? 'Page « '.$t.' » affichée' : 'Réponse HTTP '.$page->getStatusCode(),
            $this->messages($page),
        ]);

        return implode('. ', $parties);
    }

    /** Fichier téléchargé : vérifie le statut et le type, renvoie la description. */
    protected function fichier(TestResponse $reponse, string $type): string
    {
        $reponse->assertOk();
        $contentType = (string) $reponse->headers->get('content-type');
        $attendus = ['pdf' => 'application/pdf', 'xlsx' => 'spreadsheetml', 'csv' => 'text/csv'];
        if (! str_contains($contentType, $attendus[$type] ?? $type)) {
            throw new \RuntimeException("Type de fichier inattendu : $contentType (attendu : $type).");
        }
        $disposition = (string) $reponse->headers->get('content-disposition');
        $nom = preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";]+)"?/i', $disposition, $m) ? rawurldecode($m[1]) : '';
        $taille = strlen($this->contenu($reponse));
        if ($taille === 0) {
            throw new \RuntimeException('Le fichier téléchargé est vide.');
        }

        return 'Fichier '.strtoupper($type).' téléchargé'.($nom ? " « $nom »" : '').' ('.number_format($taille / 1024, 0, ',', ' ').' Ko)';
    }

    /** Contenu d'une réponse, qu'elle soit transmise en flux ou non. */
    protected function contenu(TestResponse $reponse): string
    {
        $base = $reponse->baseResponse;
        if ($base instanceof \Symfony\Component\HttpFoundation\StreamedResponse) {
            return (string) $reponse->streamedContent();
        }
        if ($base instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse) {
            return (string) file_get_contents($base->getFile()->getPathname());
        }

        return (string) $base->getContent();
    }

    /** Texte des cellules d'un classeur Excel téléchargé. */
    protected function lireXlsx(TestResponse $reponse): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($chemin, $this->contenu($reponse));
        $zip = new \ZipArchive();
        $zip->open($chemin);
        $texte = (string) $zip->getFromName('xl/sharedStrings.xml');
        for ($i = 1; $i <= 20 && ($feuille = $zip->getFromName("xl/worksheets/sheet$i.xml")) !== false; $i++) {
            $texte .= ' '.$feuille;
        }
        $zip->close();
        @unlink($chemin);

        return html_entity_decode(strip_tags(str_replace('<', ' <', $texte)), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** Texte d'un PDF téléchargé (flux décompressés, sans mise en forme). */
    protected function lirePdf(TestResponse $reponse): string
    {
        $contenu = $this->contenu($reponse);
        $texte = '';
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $contenu, $m)) {
            foreach ($m[1] as $flux) {
                $texte .= (@gzuncompress($flux) ?: '').' ';
            }
        }

        return $texte;
    }

    protected function statut(TestResponse $reponse, int $attendu): string
    {
        if ($reponse->getStatusCode() !== $attendu) {
            throw new \RuntimeException("Code HTTP {$reponse->getStatusCode()} au lieu de $attendu.".$this->contexte($reponse));
        }
        $libelles = [403 => 'Accès refusé', 404 => 'Page introuvable', 419 => 'Session expirée', 422 => 'Données invalides'];

        return "Page d'erreur « ".($libelles[$attendu] ?? $attendu)." » ($attendu)";
    }

    // ---------------------------------------------------------------------------------------------
    // Comptes
    // ---------------------------------------------------------------------------------------------

    protected function compte(string $role, array $attributs = []): User
    {
        static $numero = 0;
        $numero++;
        $libelles = ['dshn' => 'Agent DSHN', 'admin' => 'Administrateur métier', 'superadmin' => 'Super administrateur', 'dgf' => 'Agent DGF',
            'dg' => 'Directeur Général', 'comite_arbitrage' => 'Membre du Comité d\'arbitrage', 'ministre' => 'Cabinet du Ministre'];

        return User::create($attributs + [
            'name' => ($libelles[$role] ?? ucfirst($role)).' '.$numero,
            'email' => "$role$numero@recette.test",
            'password' => self::MDP,
            'role' => $role,
            'status' => 'active',
        ]);
    }

    protected function federation(string $sport, array $attributs = []): User
    {
        static $arrete = 100;
        $arrete++;

        return $this->compte('federation', $attributs + [
            'name' => "Fédération Burkinabè de $sport",
            'federation_name' => "Fédération Burkinabè de $sport",
            'email' => mb_strtolower(str_replace(' ', '-', $sport)).'@recette.test',
            'arrete_numero' => "2024-0$arrete/MSJE/SG",
            'arrete_date' => '2024-03-15',
        ]);
    }

    /** Connexion par le formulaire, comme un utilisateur. */
    protected function connecter(string $identifiant, string $motDePasse = self::MDP): TestResponse
    {
        $page = $this->followingRedirects()->from('/login')->post('/login', ['identifiant' => $identifiant, 'password' => $motDePasse]);
        $this->flushHeaders();

        return $page;
    }

    protected function deconnecter(): void
    {
        if (auth()->check()) {
            $this->post('/logout');
        }
        auth()->forgetGuards();
        $this->flushSession();
    }

    /** Ouvre une page en suivant les redirections. */
    protected function ouvrir(string $url): TestResponse
    {
        return $this->followingRedirects()->get($url);
    }

    /** Envoie un formulaire depuis une page, en suivant les redirections. */
    protected function envoyer(string $methode, string $url, array $donnees = [], ?string $depuis = null): TestResponse
    {
        $requete = $this->followingRedirects();
        if ($depuis) {
            $requete = $requete->from($depuis);
        }

        $reponse = $requete->{strtolower($methode)}($url, $donnees);
        $this->flushHeaders();

        return $reponse;
    }

    protected function motDePasseConfirme(): static
    {
        return $this->withSession(['auth.password_confirmed_at' => time()]);
    }
}
