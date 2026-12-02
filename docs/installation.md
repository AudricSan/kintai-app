# Guide d'installation (auto-hébergé)

## Prérequis

- PHP 8.3 ou plus, avec les extensions `mbstring`, `openssl`, `pdo` (et `pdo_sqlite` ou `pdo_mysql`), `ctype`, `json`, `tokenizer`, `xml`, `dom`, `fileinfo` ; recommandées : `zip` (sauvegardes), `curl`.
- Un serveur web qui pointe sur le dossier `public/` (Apache avec `mod_rewrite` : le fichier `public/.htaccess` est fourni ; ou Nginx avec la configuration Laravel habituelle).
- Pas de Node : l'archive de publication contient `vendor/` et les assets compilés (`public/build`).
- Une tâche cron chaque minute : `* * * * * php /chemin/vers/kintai/artisan schedule:run` (sauvegardes nocturnes, vérification de licence, mises à jour).
- MySQL/MariaDB (facultatif) : une base vide et un utilisateur qui peut **créer des bases** (Kintai en crée une par organisation).

## Installation par l'installateur web

1. Téléchargez l'archive `kintai-X.Y.Z.zip` de la dernière release et décompressez-la sur le serveur. Les dossiers `storage`, `bootstrap/cache` et `database` doivent être inscriptibles par le serveur web, ainsi que la racine (pour créer `.env`).
2. Ouvrez `https://votre-site/install.php`.
3. L'installateur vérifie le serveur (PHP, extensions, droits d'écriture). Corrigez ce qui est signalé en rouge.
4. Renseignez : la langue ; la base (SQLite ne demande rien, MySQL demande serveur, port, base, utilisateur, mot de passe) ; l'adresse publique du site ; le nom de l'organisation ; le propriétaire (nom, e-mail, mot de passe de 12 caractères minimum avec majuscule, minuscule et chiffre) ; une clé de licence si vous en avez une (facultatif).
5. L'installateur contrôle la base, écrit le `.env` (clé d'application générée, droits 0600), lance les migrations, crée l'organisation et son propriétaire, puis se **verrouille**.
6. **Supprimez `public/install.php`** et connectez-vous à `https://votre-site/connexion`.

Garanties : aucun secret n'est réaffiché ni écrit hors du `.env` ; les valeurs saisies sont validées avant d'être écrites ; un formulaire forgé depuis un autre site est refusé (jeton CSRF) ; l'installateur est livré avec chaque version mais ne répond plus dès qu'une installation existe (fichier `storage/installed.lock`, ou `.env` portant déjà une `APP_KEY`). Une installation interrompue se relance : elle reprend là où elle s'est arrêtée.

## Installation manuelle (développeurs)

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --force
npm ci && npm run build        # seulement pour travailler sur les sources
php artisan tinker             # créer l'organisation et le propriétaire (voir docs/dev.md)
```

## Réglages utiles du `.env`

| Variable | Rôle |
|---|---|
| `KINTAI_MODE` | `selfhosted` (une organisation) ou `saas` (une organisation par domaine) |
| `APP_URL` | adresse publique ; en production seul cet hôte est accepté |
| `QUEUE_CONNECTION` | `sync` par défaut à l'installation ; `database` avec `php artisan queue:work` pour des envois asynchrones (webhooks, e-mails) |
| `KINTAI_LICENCE_URL`, `KINTAI_LICENCE_CLE_PRODUIT`, `KINTAI_LICENCE_CLE_PUBLIQUE_B64` | serveur de licences (sans URL : aucun plafond) |
| `KINTAI_MAJ_DEPOT` | dépôt GitHub des releases pour les mises à jour |
| `KINTAI_CRON_TOKEN` | jeton de l'endpoint de sauvegarde pour un cron externe |
| `KINTAI_SAUVEGARDES_CONSERVER` | nombre d'archives gardées (7) |
| `KINTAI_API_LIMITE` | requêtes par minute et par jeton d'API (120) |

## Après l'installation

- **Administration** (menu) : utilisateurs, rôles, magasins, types de shift, bundles, jetons d'API, webhooks, licence, mises à jour, sauvegardes.
- Sauvegardes : `docs/sauvegardes.md`. API : `docs/api-v1.md`. Écrire un bundle : `docs/creer-un-bundle.md`.
- Mises à jour : écran Administration > Mises à jour (la mise à jour est appliquée par la tâche planifiée, jamais dans une requête web).
