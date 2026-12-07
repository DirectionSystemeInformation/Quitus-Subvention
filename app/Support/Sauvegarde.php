<?php

namespace App\Support;

use App\Notifications\AvisPlateforme;
use Closure;
use Generator;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;

/**
 * Sauvegarde de la plateforme, chaque nuit (sauvegarde:lancer, planifiée dans routes/console.php) ou à la
 * demande de l'administrateur (Administration > Sauvegardes). Dans le dossier des sauvegardes :
 * - base/ : une copie complète de la base par sauvegarde (base-AAAA-MM-JJ-HHMMSS.sql.gz), gardée « jours »
 *   jours (30 par défaut) ; les 7 plus récentes sont toujours gardées ;
 * - fichiers/ : copie des pièces déposées (storage/app/private et storage/app/public), mise à jour à chaque
 *   sauvegarde ; une pièce retirée de la plateforme y reste « jours » jours ;
 * - etat.json : résultat de la dernière sauvegarde ; LISEZMOI.txt : la marche à suivre pour restaurer.
 *
 * La copie de la base est écrite en SQL par PHP (MySQL, MariaDB ou SQLite), sans outil externe à installer
 * sur le serveur. Les tables sont lues dans une seule transaction : la copie est cohérente.
 */
final class Sauvegarde
{
    /** Au-delà, la sauvegarde quotidienne est en retard (tâche planifiée du serveur arrêtée ?). */
    public const RETARD_HEURES = 26;

    /** Copies de la base gardées quelle que soit leur ancienneté. */
    public const MINIMUM_COPIES = 7;

    /** Lignes lues à la fois dans une table, et lignes par instruction INSERT. */
    private const PAQUET = 1000;

    private const LIGNES_PAR_INSERT = 200;

    public static function dossier(): string
    {
        return rtrim(str_replace('\\', '/', (string) config('sauvegarde.dossier')), '/');
    }

    public static function jours(): int
    {
        return max(1, (int) config('sauvegarde.jours', 30));
    }

    /**
     * Lance une sauvegarde complète et renvoie son bilan, ou null si une autre sauvegarde est en cours.
     * En cas d'échec, l'erreur est notée dans etat.json, puis l'exception est relancée.
     */
    public static function lancer(): ?array
    {
        $verrou = Cache::lock('sauvegarde-plateforme', 3600);
        if (! $verrou->get()) {
            return null;
        }

        $debut = microtime(true);
        $maintenant = now();
        $etat = self::lireEtat();
        $etat['derniere_tentative'] = $maintenant->toIso8601String();

        try {
            $dossier = self::preparerDossier();
            $etat = array_merge($etat, [
                'base' => self::copierBase($dossier, $maintenant),
                'fichiers' => self::copierFichiers($dossier, $maintenant),
                'copies_supprimees' => self::nettoyer($dossier, $maintenant),
            ]);
            self::ecrireLisezmoi($dossier);
            $etat = array_merge($etat, [
                'succes' => true,
                'erreur' => null,
                'derniere_reussite' => $maintenant->toIso8601String(),
                'duree' => round(microtime(true) - $debut, 1),
            ]);
            self::ecrireEtat($etat);

            return $etat;
        } catch (Throwable $e) {
            $etat = array_merge($etat, ['succes' => false, 'erreur' => $e->getMessage()]);
            rescue(fn () => self::ecrireEtat($etat), report: false);
            Log::error('Sauvegarde de la plateforme en échec', ['erreur' => $e->getMessage()]);

            throw $e;
        } finally {
            $verrou->release();
        }
    }

    /** État affiché dans Administration > Sauvegardes et sur le tableau de bord de l'administrateur. */
    public static function etat(): array
    {
        $dossier = self::dossier();
        $etat = self::lireEtat();
        $copies = self::copiesBase($dossier);
        $reussite = isset($etat['derniere_reussite']) ? Carbon::parse($etat['derniere_reussite']) : null;

        return [
            'dossier' => $dossier,
            'dans_la_plateforme' => self::contient(base_path(), $dossier),
            'alerte' => match (true) {
                ($etat['succes'] ?? null) === false => 'echec',
                $reussite === null => 'jamais',
                $reussite->lt(now()->subHours(self::RETARD_HEURES)) => 'retard',
                default => null,
            },
            'reussite' => $reussite,
            'tentative' => isset($etat['derniere_tentative']) ? Carbon::parse($etat['derniere_tentative']) : null,
            'erreur' => $etat['erreur'] ?? null,
            'duree' => $etat['duree'] ?? null,
            'base' => $etat['base'] ?? null,
            'fichiers' => $etat['fichiers'] ?? null,
            'copies' => $copies,
            'taille' => array_sum(array_column($copies, 'taille')) + (int) ($etat['fichiers']['taille'] ?? 0),
            'jours' => self::jours(),
            'heure' => (string) config('sauvegarde.heure', '02:00'),
        ];
    }

    /** Message à montrer à l'administrateur quand les sauvegardes ne se font pas, sinon null. */
    public static function messageAlerte(array $etat): ?string
    {
        // Texte compréhensible sans connaissance technique : le détail de l'erreur reste dans le journal du serveur.
        $tache = 'La sauvegarde automatique ne s’est pas lancée : prévenez l’équipe technique.';

        return match ($etat['alerte']) {
            'echec' => 'La sauvegarde du '.$etat['tentative']?->format('d/m/Y à H:i').' a échoué. '.self::ECHEC,
            'jamais' => 'Aucune sauvegarde n’a encore été faite. '.$tache,
            'retard' => 'La dernière sauvegarde date du '.$etat['reussite']->format('d/m/Y à H:i').'. '.$tache,
            default => null,
        };
    }

    /** Conduite à tenir après un échec ; la cause exacte est enregistrée dans le journal du serveur. */
    public const ECHEC = 'Les données ne sont pas perdues, mais aucune nouvelle copie n’a été faite : prévenez l’équipe technique.';

    /** Avis « Sauvegarde en échec » aux super administrateurs (cloche, et courriel si l'envoi est activé). */
    public static function avertirAdministrateurs(string $erreur): void
    {
        rescue(fn () => Avis::envoyer(Avis::agents('superadmin'), new AvisPlateforme(
            'sauvegarde',
            'Sauvegarde en échec',
            'La sauvegarde du '.now()->format('d/m/Y à H:i').' a échoué. '.self::ECHEC,
            route('admin.sauvegardes.index'),
            'alerte',
        )), report: false);
    }

    /** « Sauvegarde faite en 2,4 s : base 52 tables, 1 234 lignes (1,2 Mo) ; pièces : 18 (4,5 Mo), dont 2 copiées. » */
    public static function resume(array $bilan): string
    {
        $base = $bilan['base'];
        $pieces = $bilan['fichiers'];
        $supprimees = (int) ($bilan['copies_supprimees'] ?? 0);

        return 'Sauvegarde faite en '.number_format((float) $bilan['duree'], 1, ',', ' ').' s : base '.$base['tables'].' tables, '
            .number_format($base['lignes'], 0, ',', ' ').' lignes ('.self::taille($base['taille']).') ; pièces : '
            .number_format($pieces['total'], 0, ',', ' ').' ('.self::taille($pieces['taille']).'), dont '
            .$pieces['copiees'].' '.self::pluriel($pieces['copiees'], 'copiée').' cette fois.'
            .($supprimees ? ' '.$supprimees.' '.self::pluriel($supprimees, 'ancienne copie').' de la base '.self::pluriel($supprimees, 'supprimée').'.' : '');
    }

    /** Message affiché à l'écran après « Sauvegarder maintenant » : sans détail technique. */
    public static function resumeSimple(array $bilan): string
    {
        $pieces = (int) $bilan['fichiers']['total'];

        return 'Sauvegarde terminée : toutes les données de la plateforme et '.number_format($pieces, 0, ',', ' ').' '
            .self::pluriel($pieces, 'pièce').' '.self::pluriel($pieces, 'jointe').' ont été copiées.';
    }

    /** « 850 Ko », « 1,2 Mo », « 35 Mo ». */
    public static function taille(int|float $octets): string
    {
        foreach (['Go' => 1024 ** 3, 'Mo' => 1024 ** 2, 'Ko' => 1024] as $unite => $valeur) {
            if ($octets >= $valeur) {
                return number_format($octets / $valeur, $octets >= 10 * $valeur ? 0 : 1, ',', ' ').' '.$unite;
            }
        }

        return (int) $octets.' o';
    }

    /** @return list<array{fichier: string, chemin: string, date: Carbon, taille: int}> de la plus récente à la plus ancienne */
    public static function copiesBase(?string $dossier = null): array
    {
        $copies = [];
        foreach (glob(($dossier ?? self::dossier()).'/base/base-*.sql.gz') ?: [] as $chemin) {
            if (preg_match('/base-(\d{4}-\d{2}-\d{2}-\d{6})\.sql\.gz$/', $chemin, $m)) {
                $copies[] = ['fichier' => basename($chemin), 'chemin' => $chemin, 'date' => Carbon::createFromFormat('Y-m-d-His', $m[1]), 'taille' => (int) filesize($chemin)];
            }
        }
        usort($copies, fn (array $a, array $b) => $b['date'] <=> $a['date']);

        return $copies;
    }

    // ---------------------------------------------------------------- Dossier

    private static function preparerDossier(): string
    {
        $dossier = self::dossier();
        if ($dossier === '') {
            throw new RuntimeException('Aucun dossier de sauvegarde n’est configuré (SAUVEGARDE_DOSSIER).');
        }
        // Un dossier de sauvegarde placé dans un dossier copié se recopierait lui-même à chaque fois.
        foreach (self::sources() as $source) {
            if (self::contient($source, $dossier)) {
                throw new RuntimeException("Le dossier des sauvegardes ne peut pas être placé dans {$source}.");
            }
        }
        foreach ([$dossier, $dossier.'/base', $dossier.'/fichiers'] as $chemin) {
            if (! is_dir($chemin) && ! @mkdir($chemin, 0750, true) && ! is_dir($chemin)) {
                throw new RuntimeException("Impossible de créer le dossier {$chemin}.");
            }
        }
        if (! is_writable($dossier.'/base')) {
            throw new RuntimeException("Le dossier {$dossier} n’est pas accessible en écriture.");
        }

        return $dossier;
    }

    /** @return array<string, string> nom du dossier dans fichiers/ => dossier des pièces */
    private static function sources(): array
    {
        $sources = [];
        foreach ((array) config('sauvegarde.fichiers', []) as $chemin) {
            $chemin = rtrim(str_replace('\\', '/', (string) $chemin), '/');
            if ($chemin === '') {
                continue;
            }
            $nom = basename($chemin);
            for ($i = 2; isset($sources[$nom]); $i++) {
                $nom = basename($chemin).'-'.$i;
            }
            $sources[$nom] = $chemin;
        }

        return $sources;
    }

    private static function contient(string $parent, string $chemin): bool
    {
        $normaliser = function (string $p): string {
            $p = rtrim(str_replace('\\', '/', realpath($p) ?: $p), '/');

            return PHP_OS_FAMILY === 'Windows' ? mb_strtolower($p) : $p;
        };

        return str_starts_with($normaliser($chemin).'/', $normaliser($parent).'/');
    }

    // ---------------------------------------------------------------- Base

    /** Copie SQL compressée de toute la base, écrite sous un nom provisoire puis renommée une fois complète. */
    private static function copierBase(string $dossier, Carbon $maintenant): array
    {
        $connexion = DB::connection(config('sauvegarde.connexion'));
        $pilote = $connexion->getDriverName();
        if (! in_array($pilote, ['mysql', 'mariadb', 'sqlite'], true)) {
            throw new RuntimeException("La sauvegarde ne prend pas en charge les bases {$pilote}.");
        }
        $mysql = $pilote !== 'sqlite';
        $pdo = $connexion->getPdo();
        $nom = 'base-'.$maintenant->format('Y-m-d-His').'.sql.gz';
        $chemin = $dossier.'/base/'.$nom;
        $partiel = $chemin.'.partiel';
        $flux = @gzopen($partiel, 'wb6');
        if ($flux === false) {
            throw new RuntimeException("Impossible d’écrire dans {$dossier}/base.");
        }
        $ecrire = function (string $texte) use ($flux): void {
            if (gzwrite($flux, $texte) !== strlen($texte)) {
                throw new RuntimeException('Écriture de la copie de la base impossible (disque plein ?).');
            }
        };
        $nommer = $mysql
            ? fn (string $nom) => '`'.str_replace('`', '``', $nom).'`'
            : fn (string $nom) => '"'.str_replace('"', '""', $nom).'"';

        $fuseau = null;
        $transaction = false;
        $erreur = null;
        $tables = $lignes = 0;
        try {
            if ($mysql) {
                // Dates lues et réécrites en temps universel, comme le fait mysqldump.
                $fuseau = $pdo->query('SELECT @@session.time_zone')->fetchColumn();
                $pdo->exec("SET time_zone = '+00:00'");
            }
            if (! $pdo->inTransaction()) {
                if ($mysql) {
                    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                }
                $pdo->exec($mysql ? 'START TRANSACTION WITH CONSISTENT SNAPSHOT' : 'BEGIN');
                $transaction = true;
            }

            $ecrire(self::entete($connexion, $maintenant, $mysql));
            $structureSeule = (array) config('sauvegarde.structure_seule', []);
            foreach (self::tables($pdo, $mysql) as $table) {
                $tables++;
                $ecrire("\n-- Table {$table}\nDROP TABLE IF EXISTS ".$nommer($table).";\n".self::creation($pdo, $mysql, $table).";\n");
                if (! in_array($table, $structureSeule, true)) {
                    $lignes += self::copierLignes($pdo, $mysql, $table, $nommer, $ecrire);
                }
            }
            if (! $mysql) {
                foreach ($pdo->query("SELECT sql FROM sqlite_master WHERE type IN ('index', 'trigger') AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN) as $sql) {
                    $ecrire($sql.";\n");
                }
            }
            $ecrire(($mysql ? "\nSET foreign_key_checks = 1;\nSET unique_checks = 1;\n" : "\nCOMMIT;\nPRAGMA foreign_keys = ON;\n")
                ."-- Fin de la sauvegarde : {$tables} tables, {$lignes} lignes.\n");
        } catch (Throwable $e) {
            $erreur = $e;
        } finally {
            if ($transaction) {
                rescue(fn () => $pdo->exec('COMMIT'), report: false);
            }
            if (is_string($fuseau)) {
                rescue(fn () => $pdo->exec('SET time_zone = '.$pdo->quote($fuseau)), report: false);
            }
            gzclose($flux);
        }

        if ($erreur || ! @rename($partiel, $chemin)) {
            @unlink($partiel);

            throw $erreur ?? new RuntimeException("Impossible d’enregistrer {$nom}.");
        }

        return ['fichier' => $nom, 'taille' => (int) filesize($chemin), 'tables' => $tables, 'lignes' => $lignes, 'sha256' => hash_file('sha256', $chemin)];
    }

    private static function entete(Connection $connexion, Carbon $maintenant, bool $mysql): string
    {
        $texte = '-- '.config('app.name').' : copie de la base « '.basename((string) $connexion->getDatabaseName())." »\n"
            .'-- Faite le '.$maintenant->format('d/m/Y à H:i:s').' ('.config('app.timezone').").\n"
            ."-- Restauration : voir LISEZMOI.txt dans le dossier des sauvegardes.\n\n";

        return $texte.($mysql
            ? "SET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET foreign_key_checks = 0;\nSET unique_checks = 0;\nSET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';\n"
            : "PRAGMA foreign_keys = OFF;\nBEGIN TRANSACTION;\n");
    }

    /** @return list<string> */
    private static function tables(PDO $pdo, bool $mysql): array
    {
        return $mysql
            ? $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN, 0)
            : $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
    }

    private static function creation(PDO $pdo, bool $mysql, string $table): string
    {
        return $mysql
            ? (string) $pdo->query('SHOW CREATE TABLE `'.str_replace('`', '``', $table).'`')->fetch(PDO::FETCH_NUM)[1]
            : (string) $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ".$pdo->quote($table))->fetchColumn();
    }

    /**
     * Colonnes à copier (les colonnes calculées par la base sont recalculées à la restauration) et clé
     * primaire quand elle porte sur une seule colonne.
     *
     * @return array{0: list<string>, 1: ?string}
     */
    private static function colonnes(PDO $pdo, bool $mysql, string $table): array
    {
        if ($mysql) {
            $requete = $pdo->prepare('SELECT COLUMN_NAME, EXTRA, COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION');
            $requete->execute([$table]);
            $infos = array_map(fn (array $c) => ['nom' => $c[0], 'calculee' => (bool) preg_match('/VIRTUAL|STORED|PERSISTENT/i', (string) $c[1]), 'cle' => $c[2] === 'PRI'],
                $requete->fetchAll(PDO::FETCH_NUM));
        } else {
            $infos = array_map(fn (array $c) => ['nom' => $c['name'], 'calculee' => (int) $c['hidden'] !== 0, 'cle' => (int) $c['pk'] > 0],
                $pdo->query('PRAGMA table_xinfo('.$pdo->quote($table).')')->fetchAll(PDO::FETCH_ASSOC));
        }
        $copiees = array_values(array_filter($infos, fn (array $c) => ! $c['calculee']));
        $cles = array_values(array_filter($copiees, fn (array $c) => $c['cle']));

        return [array_column($copiees, 'nom'), count($cles) === 1 ? $cles[0]['nom'] : null];
    }

    /** Écrit les lignes d'une table en instructions INSERT de 200 lignes ; renvoie le nombre de lignes. */
    private static function copierLignes(PDO $pdo, bool $mysql, string $table, Closure $nommer, Closure $ecrire): int
    {
        [$colonnes, $cle] = self::colonnes($pdo, $mysql, $table);
        if (! $colonnes) {
            return 0;
        }
        $liste = implode(', ', array_map($nommer, $colonnes));
        $insertion = 'INSERT INTO '.$nommer($table).' ('.$liste.") VALUES\n";
        $tampon = [];
        $taille = $total = 0;
        $vider = function () use (&$tampon, &$taille, $insertion, $ecrire): void {
            if ($tampon) {
                $ecrire($insertion.implode(",\n", $tampon).";\n");
                $tampon = [];
                $taille = 0;
            }
        };
        $ajouter = function (array $ligne) use (&$tampon, &$taille, &$total, $pdo, $vider): void {
            $valeurs = '('.implode(', ', array_map(fn (mixed $v) => self::valeur($v, $pdo), $ligne)).')';
            $tampon[] = $valeurs;
            $taille += strlen($valeurs);
            $total++;
            if (count($tampon) >= self::LIGNES_PAR_INSERT || $taille > 1_000_000) {
                $vider();
            }
        };

        $selection = 'SELECT '.$liste.' FROM '.$nommer($table);
        if ($cle === null) {
            foreach ($pdo->query($selection, PDO::FETCH_NUM) as $ligne) {
                $ajouter($ligne);
            }
        } else {
            // Lecture par paquets dans l'ordre de la clé primaire : mémoire limitée, même pour une grande table.
            $position = array_search($cle, $colonnes, true);
            $dernier = null;
            do {
                $requete = $pdo->prepare($selection.($dernier === null ? '' : ' WHERE '.$nommer($cle).' > ?').' ORDER BY '.$nommer($cle).' LIMIT '.self::PAQUET);
                $requete->execute($dernier === null ? [] : [$dernier]);
                $paquet = $requete->fetchAll(PDO::FETCH_NUM);
                foreach ($paquet as $ligne) {
                    $ajouter($ligne);
                }
                $dernier = $paquet ? $paquet[count($paquet) - 1][$position] : null;
            } while (count($paquet) === self::PAQUET);
        }
        $vider();

        return $total;
    }

    private static function valeur(mixed $valeur, PDO $pdo): string
    {
        return match (true) {
            $valeur === null => 'NULL',
            is_bool($valeur) => $valeur ? '1' : '0',
            is_int($valeur) => (string) $valeur,
            is_float($valeur) => is_finite($valeur) ? var_export($valeur, true) : 'NULL',
            // Données binaires : écrites en hexadécimal, sans conversion de caractères.
            ! mb_check_encoding((string) $valeur, 'UTF-8') => "X'".bin2hex((string) $valeur)."'",
            default => $pdo->quote((string) $valeur),
        };
    }

    // ---------------------------------------------------------------- Pièces

    /** Met à jour la copie des pièces ; les pièces retirées de la plateforme y restent « jours » jours. */
    private static function copierFichiers(string $dossier, Carbon $maintenant): array
    {
        $miroir = $dossier.'/fichiers';
        $presentes = [];
        $total = $taille = $copiees = 0;
        foreach (self::sources() as $nom => $source) {
            foreach (self::parcourir($source) as $relatif => $fichier) {
                $cle = $nom.'/'.$relatif;
                $presentes[$cle] = true;
                $total++;
                $taille += $fichier->getSize();
                $cible = $miroir.'/'.$cle;
                if (is_file($cible) && filesize($cible) === $fichier->getSize() && filemtime($cible) >= $fichier->getMTime()) {
                    continue;
                }
                if (! is_dir(dirname($cible)) && ! @mkdir(dirname($cible), 0750, true) && ! is_dir(dirname($cible))) {
                    throw new RuntimeException('Impossible de créer le dossier '.dirname($cible).'.');
                }
                if (! @copy($fichier->getPathname(), $cible)) {
                    throw new RuntimeException("Impossible de copier la pièce {$cle}.");
                }
                @touch($cible, $fichier->getMTime());
                $copiees++;
            }
        }

        // Pièces absentes de la plateforme : datées à la première absence constatée, effacées après « jours » jours.
        $registre = $miroir.'/.retirees.json';
        $connues = is_file($registre) ? (json_decode((string) file_get_contents($registre), true) ?: []) : [];
        $retirees = [];
        $effacees = 0;
        $limite = $maintenant->copy()->subDays(self::jours());
        foreach (iterator_to_array(self::parcourir($miroir)) as $cle => $fichier) {
            if ($cle === '.retirees.json' || isset($presentes[$cle])) {
                continue;
            }
            $depuis = isset($connues[$cle]) ? Carbon::parse($connues[$cle]) : $maintenant;
            if ($depuis->lt($limite)) {
                @unlink($fichier->getPathname());
                $effacees++;
            } else {
                $retirees[$cle] = $depuis->toIso8601String();
            }
        }
        if (file_put_contents($registre, json_encode($retirees, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) === false) {
            throw new RuntimeException("Impossible d’écrire {$registre}.");
        }

        return ['total' => $total, 'taille' => $taille, 'copiees' => $copiees, 'retirees' => count($retirees), 'effacees' => $effacees];
    }

    /** @return Generator<string, SplFileInfo> chemin relatif (séparateur /) => fichier */
    private static function parcourir(string $racine): Generator
    {
        if (! is_dir($racine)) {
            return;
        }
        $longueur = strlen(rtrim(str_replace('\\', '/', $racine), '/')) + 1;
        $fichiers = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($racine, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($fichiers as $fichier) {
            if ($fichier->isFile() && $fichier->getFilename() !== '.gitignore') {
                yield substr(str_replace('\\', '/', $fichier->getPathname()), $longueur) => $fichier;
            }
        }
    }

    // ---------------------------------------------------------------- Rétention, état

    /** Supprime les copies de la base de plus de « jours » jours, en gardant toujours les 7 plus récentes. */
    private static function nettoyer(string $dossier, Carbon $maintenant): int
    {
        $limite = $maintenant->copy()->subDays(self::jours());
        $supprimees = 0;
        foreach (array_slice(self::copiesBase($dossier), self::MINIMUM_COPIES) as $copie) {
            if ($copie['date']->lt($limite) && @unlink($copie['chemin'])) {
                $supprimees++;
            }
        }
        // Restes d'une sauvegarde interrompue (coupure de courant…).
        foreach (glob($dossier.'/base/*.partiel') ?: [] as $reste) {
            if (filemtime($reste) < $maintenant->getTimestamp() - 86400) {
                @unlink($reste);
            }
        }

        return $supprimees;
    }

    private static function lireEtat(): array
    {
        $chemin = self::dossier().'/etat.json';

        return is_file($chemin) ? (json_decode((string) file_get_contents($chemin), true) ?: []) : [];
    }

    private static function ecrireEtat(array $etat): void
    {
        $chemin = self::dossier().'/etat.json';
        $json = json_encode($etat, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (file_put_contents($chemin.'.tmp', $json) === false || ! @rename($chemin.'.tmp', $chemin)) {
            throw new RuntimeException("Impossible d’écrire {$chemin}.");
        }
    }

    private static function ecrireLisezmoi(string $dossier): void
    {
        $jours = self::jours();
        $texte = <<<TXT
            SAUVEGARDES DE LA PLATEFORME « QUITUS DE SUBVENTION »

            Ce dossier est rempli chaque nuit par la plateforme (commande « php artisan sauvegarde:lancer »).
            Son état est visible dans la plateforme : Administration > Sauvegardes.

            CONTENU
            - base/      une copie complète de la base de données par sauvegarde (base-AAAA-MM-JJ-HHMMSS.sql.gz),
                         gardée {$jours} jours ; les 7 plus récentes sont toujours gardées.
            - fichiers/  la copie des pièces déposées (fichiers/private = storage/app/private,
                         fichiers/public = storage/app/public). Une pièce retirée de la plateforme y reste {$jours} jours.
            - etat.json  le résultat de la dernière sauvegarde.

            RESTAURER
            1. Mettre la plateforme en maintenance :  php artisan down
            2. Base de données : décompresser la copie voulue (7-Zip, ou « gunzip base-….sql.gz »), puis l'importer :
                  mysql -u UTILISATEUR -p --default-character-set=utf8mb4 NOM_DE_LA_BASE < base-AAAA-MM-JJ-HHMMSS.sql
               (ou phpMyAdmin > Importer). Les tables de la plateforme sont remplacées par celles de la copie.
               Une copie complète se termine par la ligne « -- Fin de la sauvegarde » ; sinon, elle est incomplète.
            3. Pièces : recopier fichiers/private dans storage/app/private et fichiers/public dans storage/app/public.
            4. Si la copie est plus ancienne que la version installée :  php artisan migrate --force
            5. Remettre la plateforme en service :  php artisan up

            PRÉCAUTIONS
            - Ce dossier contient toutes les données de la plateforme (comptes, dossiers des fédérations, athlètes) :
              son accès doit être réservé aux administrateurs du serveur.
            - Copiez-le régulièrement hors du serveur (autre disque, autre machine) : une sauvegarde gardée sur le
              même disque ne protège pas d'une panne de ce disque.

            TXT;
        $chemin = $dossier.'/LISEZMOI.txt';
        if (! is_file($chemin) || file_get_contents($chemin) !== $texte) {
            file_put_contents($chemin, $texte);
        }
    }

    private static function pluriel(int $nombre, string $mots): string
    {
        return $nombre > 1 ? preg_replace('/(\p{L})\b/u', '$1s', $mots) : $mots;
    }
}
