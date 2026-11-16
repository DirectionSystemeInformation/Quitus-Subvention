<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Contrôle de sécurité à lancer avant et après chaque mise en production :
 *   php artisan securite:verifier
 * Code de sortie 1 si un point bloquant est détecté (utilisable dans un script de déploiement).
 */
class VerifierSecurite extends Command
{
    protected $signature = 'securite:verifier';

    protected $description = 'Vérifie la configuration de sécurité (application, sessions, base de données, mots de passe)';

    private int $echecs = 0;

    private int $alertes = 0;

    public function handle(): int
    {
        $prod = app()->isProduction();
        $this->info($prod ? 'Environnement : production' : 'Environnement : '.app()->environment().' (les contrôles de production sont signalés en alerte)');
        $this->newLine();

        $this->titre('PHP');
        // Versions corrigeant « PHP2Shell » (CVE-2026-109618 et CVE-2026-109619, exécution de code à distance, octobre 2026).
        $corrigees = ['8.2' => '8.2.35', '8.3' => '8.3.36', '8.4' => '8.4.27', '8.5' => '8.5.12'];
        $branche = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        $minimum = $corrigees[$branche] ?? null;
        $this->controle($minimum !== null || version_compare(PHP_VERSION, '8.6.0', '>='), 'Branche PHP '.$branche.' maintenue', 'PHP '.PHP_VERSION.' n’est plus maintenu : passer à PHP 8.4 ou 8.5.', bloquant: true);
        if ($minimum) {
            $this->controle(version_compare(PHP_VERSION, $minimum, '>='), 'PHP '.PHP_VERSION.' corrige les failles critiques connues', "PHP ".PHP_VERSION." est vulnérable à PHP2Shell (CVE-2026-109618/109619) : mettre à jour vers {$minimum} ou plus.", bloquant: true);
        }

        $this->titre('Application');
        $this->controle(app()->isProduction(), 'APP_ENV=production', 'APP_ENV doit valoir « production » sur le serveur.');
        $this->controle(! config('app.debug'), 'APP_DEBUG désactivé', 'APP_DEBUG=true affiche le code, la configuration et des données en cas d’erreur.');
        $this->controle(strlen((string) config('app.key')) >= 32, 'APP_KEY définie', 'APP_KEY absente : générer avec « php artisan key:generate » (une seule fois, puis la sauvegarder hors du serveur).', bloquant: true);
        $this->controle(str_starts_with((string) config('app.url'), 'https://'), 'APP_URL en HTTPS', 'APP_URL doit commencer par https://.');
        $this->controle(app()->configurationIsCached(), 'Configuration mise en cache', 'Lancer « php artisan config:cache » après chaque déploiement (le fichier .env n’est alors plus relu).');
        $this->controle(! in_array(config('logging.channels.'.config('logging.default').'.level', 'debug'), ['debug'], true) || ! $prod, 'Niveau de journalisation adapté', 'LOG_LEVEL=debug en production peut écrire des données personnelles dans les journaux.');

        $this->titre('Sessions et cookies');
        $this->controle((bool) config('session.secure'), 'Cookie de session réservé au HTTPS', 'SESSION_SECURE_COOKIE=true en production.');
        $this->controle((bool) config('session.http_only'), 'Cookie inaccessible au JavaScript', 'SESSION_HTTP_ONLY doit rester à true.', bloquant: true);
        $this->controle(in_array(config('session.same_site'), ['lax', 'strict'], true), 'Protection SameSite', 'SESSION_SAME_SITE=lax (ou strict).');
        $this->controle((bool) config('session.encrypt'), 'Sessions chiffrées', 'SESSION_ENCRYPT=true en production.');
        $this->controle((int) config('session.lifetime') <= 120, 'Durée d’inactivité limitée ('.config('session.lifetime').' min)', 'SESSION_LIFETIME ne devrait pas dépasser 120 minutes.');

        $this->titre('Base de données');
        $connexion = config('database.connections.'.config('database.default'));
        $this->controle(($connexion['username'] ?? '') !== 'root', 'Compte MySQL dédié (pas « root »)', 'Créer un compte dédié avec database/securite/utilisateur-mysql-production.sql.');
        $this->controle(strlen((string) ($connexion['password'] ?? '')) >= 16, 'Mot de passe MySQL robuste (16 caractères ou plus)', 'DB_PASSWORD vide ou trop court.');
        $hote = (string) ($connexion['host'] ?? '127.0.0.1');
        $local = in_array($hote, ['127.0.0.1', 'localhost', '::1'], true) || str_starts_with($hote, '/');
        $ssl = ! empty(($connexion['options'] ?? [])[\PDO::MYSQL_ATTR_SSL_CA] ?? null);
        $this->controle($local || $ssl, $local ? 'Base sur le même serveur (connexion locale)' : 'Connexion chiffrée vers la base distante', 'Base distante sans TLS : renseigner MYSQL_ATTR_SSL_CA.');
        $this->verifierDroitsMysql();

        $this->titre('Administration et surveillance');
        $this->controle(config('securite.admin_ips') !== [], 'Administration limitée à des adresses autorisées', 'Définir ADMIN_IPS (réseau du ministère) pour fermer l’administration au reste d’Internet.');
        $this->controle(config('securite.confirmation_minutes') <= 30, 'Confirmation du mot de passe pour les actions sensibles', 'SECURITE_CONFIRMATION_MINUTES ne devrait pas dépasser 30.');
        $this->controle(config('trustedproxy.proxies') !== '*', 'Proxys de confiance explicitement listés', 'TRUSTED_PROXIES=* fait confiance à n’importe quelle adresse : lister l’adresse du proxy.');
        try {
            $this->controle(\Illuminate\Support\Facades\Schema::hasTable('security_events'), 'Journal de sécurité installé', 'Lancer « php artisan migrate ».', bloquant: true);
        } catch (Throwable) {
        }

        $this->titre('Mots de passe et comptes');
        try {
            $nonHaches = User::all(['id', 'password'])->filter(fn ($u) => ! str_starts_with((string) $u->getRawOriginal('password'), '$2y$') && ! str_starts_with((string) $u->getRawOriginal('password'), '$argon2'))->count();
            $this->controle($nonHaches === 0, 'Tous les mots de passe sont hachés', "$nonHaches compte(s) avec un mot de passe non haché.", bloquant: true);
            $this->controle((int) config('hashing.bcrypt.rounds', 12) >= 12, 'Coût de hachage bcrypt ≥ 12', 'BCRYPT_ROUNDS doit valoir au moins 12.');
        } catch (Throwable $e) {
            $this->controle(false, 'Lecture des comptes', 'Base inaccessible : '.$e->getMessage(), bloquant: true);
        }

        $this->titre('Fichiers');
        $env = base_path('.env');
        if (DIRECTORY_SEPARATOR === '/' && is_file($env)) {
            $this->controle((fileperms($env) & 0o007) === 0, 'Fichier .env non lisible par les autres utilisateurs', 'Appliquer « chmod 640 .env ».');
        }
        $this->controle(! is_link(public_path('storage')) || ! is_dir(public_path('storage/activites')), 'Pièces justificatives hors du dossier public', 'Les pièces ne doivent pas être servies directement par le serveur web.', bloquant: true);
        $this->controle(! file_exists(public_path('.env')) && ! file_exists(public_path('info.php')), 'Aucun fichier sensible dans public/', 'Supprimer les fichiers .env ou info.php présents dans public/.', bloquant: true);

        $this->newLine();
        if ($this->echecs) {
            $this->error("$this->echecs point(s) bloquant(s), $this->alertes alerte(s).");

            return self::FAILURE;
        }
        $this->alertes ? $this->warn("Aucun point bloquant, $this->alertes alerte(s) à traiter avant la production.") : $this->info('Tous les contrôles sont au vert.');

        return self::SUCCESS;
    }

    private function verifierDroitsMysql(): void
    {
        if (DB::getDriverName() !== 'mysql' && DB::getDriverName() !== 'mariadb') {
            return;
        }
        try {
            $droits = collect(DB::select('SHOW GRANTS FOR CURRENT_USER()'))->map(fn ($l) => strtoupper(implode(' ', (array) $l)))->implode("\n");
        } catch (Throwable) {
            return;
        }
        $dangereux = collect(['ALL PRIVILEGES ON *.*', 'GRANT OPTION', 'SUPER', 'FILE', 'PROCESS', 'SHUTDOWN', 'CREATE USER'])
            ->filter(fn ($d) => str_contains($droits, $d));
        $this->controle($dangereux->isEmpty(), 'Droits MySQL limités à la base de l’application', 'Droits trop larges : '.$dangereux->implode(', ').'.');
    }

    private function titre(string $titre): void
    {
        $this->newLine();
        $this->line("<options=bold>$titre</>");
    }

    /** En dehors de la production, un contrôle de production non satisfait est une alerte, pas un échec. */
    private function controle(bool $ok, string $libelle, string $correction, bool $bloquant = false): void
    {
        if ($ok) {
            $this->line("  <fg=green>✔</> $libelle");

            return;
        }
        if ($bloquant || app()->isProduction()) {
            $this->echecs++;
            $this->line("  <fg=red>✘</> $libelle : $correction");

            return;
        }
        $this->alertes++;
        $this->line("  <fg=yellow>!</> $libelle : $correction");
    }
}
