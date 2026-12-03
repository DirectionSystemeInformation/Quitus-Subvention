# Passage du serveur à PHP 8.4

**Pourquoi :** PHP 8.2 ne reçoit plus de correctifs de sécurité après le **31 décembre 2026**.
PHP 8.4 en reçoit jusqu'à fin 2028.

## Compatibilité vérifiée (3 décembre 2026)

- Les 260 tests automatiques passent sous **PHP 8.4.28**, comme sous PHP 8.2, sans aucune alerte de PHP. Les deux portails sont couverts : Quitus et Suivi des talents.
- Tout le code de la plateforme a été relu par PHP 8.4 (`php -l`) : aucune erreur, aucun avertissement.
- `composer check-platform-reqs` : toutes les bibliothèques installées acceptent PHP 8.4.
- La seule alerte relevée concernait les exports CSV (paramètre `escape` de `fputcsv`). Elle est corrigée : les exports suivent maintenant la norme CSV, même quand un texte contient `\"`.

La plateforme fonctionne toujours sous PHP 8.2 : le serveur peut donc passer à 8.4 au moment choisi.

## Sur le serveur

1. Installez PHP 8.4 avec ces extensions, les mêmes qu'aujourd'hui : `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `zip`, `xml`, `zlib`.
2. Faites utiliser PHP 8.4 par le serveur web (Apache ou PHP-FPM) **et** par la ligne de commande. La ligne de commande sert à la tâche planifiée `schedule:run`, qui lance les rappels et les sauvegardes. Vérifiez avec `php -v`.
3. Dans le dossier de la plateforme :
   ```
   composer install --no-dev --optimize-autoloader
   php artisan optimize:clear
   php artisan optimize
   ```
4. Contrôlez :
   - la connexion ;
   - l'ouverture d'un PDF (quitus, dossier d'une fédération) ;
   - un export Excel ;
   - le bon déroulement de la sauvegarde, dans **Administration > Sauvegardes**.

**En cas de problème :** revenez à PHP 8.2 (étape 2). Aucune donnée n'est modifiée par le changement de version.
