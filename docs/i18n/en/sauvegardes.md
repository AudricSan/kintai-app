🌐 Source of truth: the French version ([docs/sauvegardes.md](../../sauvegardes.md)).

# Backups and restore

## What is backed up

`php artisan kintai:backup` creates an archive `storage/app/backups/kintai-AAAAMMJJ-HHMMSS.zip` containing:

- `bases/`: the central database and the database of **each organization** (SQLite: file copy; MySQL/MariaDB: `mysqldump`, see `KINTAI_MAJ_MYSQLDUMP`);
- `fichiers/<organisation>/prive` and `fichiers/<organisation>/public`: each organization's files;
- `kintai-sauvegarde.json`: version, date, organizations.

**Not** included: the `.env` file (it contains your secrets: keep it separately, in a vault), the code (can be reinstalled), and the backup folders themselves.

Archives contain all the data (hashed passwords included): keep them outside the public folder and do not share them. In SaaS, the screen and the download do not exist (the archive covers all organizations): the operator runs the command and retrieves the archives from the server.

## Scheduling

- The scheduler runs the backup every night at 02:30. It assumes the usual Laravel cron job: `* * * * * php /chemin/artisan schedule:run`.
- **External scheduler** (cron-job.org, UptimeRobot, a host's cron without shell access): set `KINTAI_CRON_TOKEN` in `.env` (a long random value), then call `POST https://votre-site/api/cron/sauvegarde` with the header `Authorization: Bearer <jeton>`. The token is never accepted in the URL. Without `KINTAI_CRON_TOKEN`, the endpoint returns 404. Limit: 10 calls per minute.
- **Retention**: the `KINTAI_SAUVEGARDES_CONSERVER` most recent archives are kept (7 by default). Folder: `KINTAI_SAUVEGARDES_DOSSIER` (absolute path).
- Screen: **Administration > Backups** (owner, self-hosted): run, download, delete.

Regularly copy the archives **off the server** (a backup that lives on the disk it protects is not a backup).

## Restoring (manually)

Do this with the application stopped: a restore replaces the current data.

1. Put the application in maintenance mode: `php artisan down`.
2. Unzip the archive into a temporary folder.
3. **SQLite**: replace each database file with its copy. The files in `bases/` are prefixed with a number (`000-` for the central database, then one per organization); remove the `NNN-` prefix to recover the original file name (in `database/` or in the `KINTAI`/`tenancy.database.sqlite_directory` folder). Also delete any stale `-wal` and `-shm` files next to the replaced database. The `manifeste.json` file in `bases/` gives the original path of each copy.
4. **MySQL/MariaDB**: re-import each dump into its database (`mysql -u utilisateur -p base < fichier.sql`). The dumps are named after the database.
5. Files: copy `fichiers/<organisation>/prive` to `storage/app/tenants/<organisation>/private` and `.../public` to `storage/app/tenants/<organisation>/public`.
6. Put back the original `.env` (same `APP_KEY`: without it, encrypted secrets, such as webhook secrets, are unreadable).
7. `php artisan kintai:tenants:migrate` (catches up on migrations if the archive comes from an older version), then `php artisan up`.
8. Check that sign-in works and that a schedule displays.

**Test the restore** on a copy before you need it.
