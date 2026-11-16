-- =============================================================================
-- Comptes MySQL de production : principe du moindre privilège
-- =============================================================================
-- À exécuter UNE FOIS sur le serveur de base de données, avec un compte administrateur MySQL :
--     mysql -u root -p < database/securite/utilisateur-mysql-production.sql
--
-- AVANT de l'exécuter, remplacer les deux mots de passe ci-dessous par des valeurs longues et
-- aléatoires (32 caractères ou plus), par exemple générées avec :  openssl rand -base64 32
-- Ne jamais commiter ce fichier une fois les vrais mots de passe saisis.
--
-- Deux comptes distincts :
--   quitus_app        utilisé par la plateforme au quotidien (lecture et écriture des données
--                     uniquement) : même en cas de faille dans l'application, impossible de
--                     supprimer des tables, de lire d'autres bases ou d'écrire des fichiers.
--   quitus_migration  utilisé seulement pendant un déploiement (php artisan migrate), pour
--                     modifier la structure des tables.
--
-- Les deux comptes ne peuvent se connecter que depuis le serveur de l'application
-- ('localhost' ici ; remplacer par l'adresse IP du serveur web si la base est sur une autre machine).
-- =============================================================================

CREATE DATABASE IF NOT EXISTS quitus_subvention CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Compte de l'application : données uniquement
CREATE USER IF NOT EXISTS 'quitus_app'@'localhost' IDENTIFIED BY 'REMPLACER_PAR_UN_MOT_DE_PASSE_ALEATOIRE_APP';
GRANT SELECT, INSERT, UPDATE, DELETE ON quitus_subvention.* TO 'quitus_app'@'localhost';

-- Compte de déploiement : structure des tables (migrations)
CREATE USER IF NOT EXISTS 'quitus_migration'@'localhost' IDENTIFIED BY 'REMPLACER_PAR_UN_MOT_DE_PASSE_ALEATOIRE_MIGRATION';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES ON quitus_subvention.* TO 'quitus_migration'@'localhost';

-- Si la base est sur une autre machine que l'application, exiger une connexion chiffrée :
-- ALTER USER 'quitus_app'@'10.0.0.5' REQUIRE SSL;
-- ALTER USER 'quitus_migration'@'10.0.0.5' REQUIRE SSL;

FLUSH PRIVILEGES;

-- Vérification :
-- SHOW GRANTS FOR 'quitus_app'@'localhost';
