# Sauvegardes et restauration

## Ce qui est sauvegardé

`php artisan kintai:backup` crée une archive `storage/app/backups/kintai-AAAAMMJJ-HHMMSS.zip` contenant :

- `bases/` : la base centrale et la base de **chaque organisation** (SQLite : copie des fichiers ; MySQL/MariaDB : `mysqldump`, voir `KINTAI_MAJ_MYSQLDUMP`) ;
- `fichiers/<organisation>/prive` et `fichiers/<organisation>/public` : les fichiers de chaque organisation ;
- `kintai-sauvegarde.json` : version, date, organisations.

Ne sont **pas** inclus : le fichier `.env` (il contient vos secrets : à conserver à part, dans un coffre), le code (réinstallable), les dossiers de sauvegardes eux-mêmes.

Les archives contiennent toutes les données (mots de passe hachés compris) : gardez-les hors du dossier public, ne les partagez pas. En SaaS, l'écran et le téléchargement n'existent pas (l'archive couvre toutes les organisations) : l'exploitant lance la commande et récupère les archives sur le serveur.

## Planification

- Le planificateur lance la sauvegarde chaque nuit à 02:30. Il suppose la tâche cron habituelle de Laravel : `* * * * * php /chemin/artisan schedule:run`.
- **Ordonnanceur externe** (cron-job.org, UptimeRobot, cron d'hébergeur sans accès shell) : définir `KINTAI_CRON_TOKEN` dans `.env` (une longue valeur aléatoire), puis appeler `POST https://votre-site/api/cron/sauvegarde` avec l'en-tête `Authorization: Bearer <jeton>`. Le jeton n'est jamais accepté dans l'URL. Sans `KINTAI_CRON_TOKEN`, l'endpoint répond 404. Plafond : 10 appels par minute.
- **Rétention** : `KINTAI_SAUVEGARDES_CONSERVER` (7 par défaut) archives les plus récentes. Dossier : `KINTAI_SAUVEGARDES_DOSSIER` (chemin absolu).
- Écran : **Administration > Sauvegardes** (propriétaire, auto-hébergé) : lancer, télécharger, supprimer.

Copiez régulièrement les archives **hors du serveur** (une sauvegarde qui vit sur le disque qu'elle protège n'est pas une sauvegarde).

## Restaurer (manuellement)

À faire application arrêtée : une restauration remplace les données actuelles.

1. Mettre l'application en maintenance : `php artisan down`.
2. Dézipper l'archive dans un dossier temporaire.
3. **SQLite** : remplacer chaque fichier de base par sa copie. Les fichiers de `bases/` sont préfixés par un numéro (`000-` pour la base centrale, puis une par organisation) ; retirez le préfixe `NNN-` pour retrouver le nom du fichier d'origine (dans `database/` ou dans le dossier `KINTAI`/`tenancy.database.sqlite_directory`). Supprimez aussi d'éventuels fichiers `-wal` et `-shm` périmés à côté de la base remplacée. Le fichier `manifeste.json` de `bases/` indique le chemin d'origine de chaque copie.
4. **MySQL/MariaDB** : réimporter chaque dump dans sa base (`mysql -u utilisateur -p base < fichier.sql`). Les dumps portent le nom de la base.
5. Fichiers : copier `fichiers/<organisation>/prive` vers `storage/app/tenants/<organisation>/private` et `.../public` vers `storage/app/tenants/<organisation>/public`.
6. Remettre l'`.env` d'origine (même `APP_KEY` : sans elle, les secrets chiffrés — secrets de webhooks, par exemple — sont illisibles).
7. `php artisan kintai:tenants:migrate` (rattrape les migrations si l'archive vient d'une version plus ancienne), puis `php artisan up`.
8. Vérifier la connexion et un planning.

**Testez la restauration** sur une copie avant d'en avoir besoin.
