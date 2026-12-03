🌐 Source of truth: the French version ([docs/installation.md](../../installation.md)).

# Installation guide (self-hosted)

## Requirements

- PHP 8.3 or later, with the extensions `mbstring`, `openssl`, `pdo` (and `pdo_sqlite` or `pdo_mysql`), `ctype`, `json`, `tokenizer`, `xml`, `dom`, `fileinfo`; recommended: `zip` (backups), `curl`.
- A web server pointing at the `public/` folder (Apache with `mod_rewrite`: the `public/.htaccess` file is provided; or Nginx with the usual Laravel configuration).
- No Node: the release archive contains `vendor/` and the compiled assets (`public/build`).
- A cron job every minute: `* * * * * php /chemin/vers/kintai/artisan schedule:run` (nightly backups, license check, updates).
- MySQL/MariaDB (optional): an empty database and a user who can **create databases** (Kintai creates one per organization).

## Installing with the web installer

1. Download the `kintai-X.Y.Z.zip` archive from the latest release and unzip it on the server. The `storage`, `bootstrap/cache` and `database` folders must be writable by the web server, as must the root folder (to create `.env`).
2. Open `https://votre-site/install.php`.
3. The installer checks the server (PHP, extensions, write permissions). Fix anything flagged in red.
4. Fill in: the language; the database (SQLite asks for nothing, MySQL asks for host, port, database, user, password); the public URL of the site; the organization name; the owner (name, email, password of at least 12 characters with an uppercase letter, a lowercase letter and a digit); and a license key if you have one (optional).
5. The installer checks the database, writes the `.env` (application key generated, permissions 0600), runs the migrations, creates the organization and its owner, then **locks itself**.
6. **Delete `public/install.php`** and sign in at `https://votre-site/connexion`.

Guarantees: no secret is displayed again or written anywhere other than the `.env`; entered values are validated before being written; a form forged from another site is rejected (CSRF token); the installer ships with every version but stops responding as soon as an installation exists (`storage/installed.lock` file, or a `.env` that already contains an `APP_KEY`). An interrupted installation can be restarted: it resumes where it stopped.

## Manual installation (developers)

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --force
npm ci && npm run build        # seulement pour travailler sur les sources
php artisan tinker             # créer l'organisation et le propriétaire (voir docs/dev.md)
```

## Useful `.env` settings

| Variable | Purpose |
|---|---|
| `KINTAI_MODE` | `selfhosted` (one organization) or `saas` (one organization per domain) |
| `APP_URL` | public address; in production only this host is accepted |
| `QUEUE_CONNECTION` | `sync` by default at installation; `database` with `php artisan queue:work` for asynchronous sending (webhooks, emails) |
| `KINTAI_LICENCE_URL`, `KINTAI_LICENCE_CLE_PRODUIT`, `KINTAI_LICENCE_CLE_PUBLIQUE_B64` | license server (without a URL: no cap) |
| `KINTAI_MAJ_DEPOT` | GitHub repository of the releases, used for updates |
| `KINTAI_CRON_TOKEN` | token for the backup endpoint, for an external cron |
| `KINTAI_SAUVEGARDES_CONSERVER` | number of archives kept (7) |
| `KINTAI_API_LIMITE` | requests per minute per API token (120) |

## After installation

- **Administration** (menu): users, roles, stores, shift types, bundles, API tokens, webhooks, license, updates, backups.
- Backups: [sauvegardes.md](sauvegardes.md). API: [api-v1.md](api-v1.md). Writing a bundle: [creer-un-bundle.md](creer-un-bundle.md). Development notes (in French): [docs/dev.md](../../dev.md).
- Updates: Administration > Updates screen (the update is applied by the scheduled task, never within a web request).
