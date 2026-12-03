# Sauvegardes de la plateforme

Chaque nuit, la plateforme copie sa base de données et les pièces déposées dans le dossier des sauvegardes.
L'administrateur en suit l'état dans **Administration > Sauvegardes**. Il peut aussi y lancer une sauvegarde à la demande, par exemple avant une opération importante.

## Ce qui est sauvegardé

| Dossier | Contenu | Conservation |
|---|---|---|
| `base/` | une copie complète de la base par sauvegarde (`base-AAAA-MM-JJ-HHMMSS.sql.gz`) | 30 jours ; les 7 plus récentes sont toujours gardées |
| `fichiers/private`, `fichiers/public` | la copie de `storage/app/private` et `storage/app/public`, mise à jour à chaque sauvegarde | une pièce retirée de la plateforme y reste 30 jours |
| `etat.json` | le résultat de la dernière sauvegarde | — |
| `LISEZMOI.txt` | la marche à suivre pour restaurer | — |

La copie de la base est écrite en SQL par la plateforme elle-même : aucun outil n'est à installer sur le serveur.
Toutes les tables sont lues dans une même transaction, la copie est donc cohérente.

Les données temporaires (`cache`, `sessions`, `jobs`…) sont sauvegardées sans leur contenu.

## Mise en place sur le serveur

1. **Tâche planifiée** : le serveur doit lancer `php artisan schedule:run` chaque minute. Les rappels du matin l'utilisent déjà.
   - Linux (crontab de l'utilisateur du site) :
     ```
     * * * * * cd /chemin/vers/quitus-subventions && php artisan schedule:run >> /dev/null 2>&1
     ```
   - Windows : utiliser le Planificateur de tâches, avec `php artisan schedule:run` lancé chaque minute depuis le dossier de la plateforme.
2. **Dossier** (fichier `.env`) :
   ```
   SAUVEGARDE_DOSSIER=/mnt/sauvegardes/quitus   # vide = storage/app/sauvegardes
   SAUVEGARDE_JOURS=30
   SAUVEGARDE_HEURE=02:00
   ```
   De préférence, placez ce dossier sur un autre disque que la plateforme.
   Dans tous les cas, faites-le copier régulièrement hors du serveur (autre machine, disque externe) : une sauvegarde sur le même disque ne protège pas d'une panne de ce disque.
3. **Premier essai** : ouvrez **Administration > Sauvegardes**, puis cliquez sur **Sauvegarder maintenant**. On peut aussi lancer `php artisan sauvegarde:lancer` sur le serveur.

## Alertes

- Si une sauvegarde échoue, les administrateurs reçoivent un avis « Sauvegarde en échec », dans la cloche et par courriel si l'envoi est activé.
- Le tableau de bord de l'administrateur affiche une alerte dans trois cas :
  - la dernière sauvegarde a échoué ;
  - aucune sauvegarde n'a encore été faite ;
  - la dernière sauvegarde réussie date de plus de 26 heures. C'est le signe que la tâche planifiée ne tourne plus.

## Restaurer

1. Mettez la plateforme en maintenance : `php artisan down`.
2. Restaurez la base :
   - décompressez la copie voulue avec 7-Zip, ou avec `gunzip base-….sql.gz` ;
   - importez-la avec la commande ci-dessous, ou dans phpMyAdmin, menu Importer :
     ```
     mysql -u UTILISATEUR -p --default-character-set=utf8mb4 NOM_DE_LA_BASE < base-AAAA-MM-JJ-HHMMSS.sql
     ```
   Les tables de la plateforme sont remplacées par celles de la copie. Une copie complète se termine par la ligne `-- Fin de la sauvegarde` ; sinon, elle est incomplète.
3. Restaurez les pièces : recopiez `fichiers/private` dans `storage/app/private`, et `fichiers/public` dans `storage/app/public`.
4. Si la copie est plus ancienne que la version installée, lancez `php artisan migrate --force`.
5. Remettez la plateforme en service : `php artisan up`.

## Sécurité

- Le dossier contient toutes les données de la plateforme : comptes, dossiers des fédérations, athlètes et suivis médicaux. Son accès doit être réservé aux administrateurs du serveur.
- Par choix, les copies ne se téléchargent pas depuis la plateforme. Ainsi, un compte administrateur volé ne suffit pas à emporter toute la base.
