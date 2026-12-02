# Notes de développement

## Isolation par organisation : où vit chaque donnée

Pilotes par défaut : `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`
(`.env.example`). `phpunit.xml` garde le cache en `array` ; les tests de cache et de queue passent en `database`.

| Donnée | Où | Comment |
|---|---|---|
| Sessions | table `sessions` de la base de l'organisation | `ResolveOrganization` initialise le tenant avant `StartSession` ; le nom du cookie porte en plus l'identifiant de l'organisation (défense en profondeur) |
| Cache et verrous | tables `cache` et `cache_locks` de la base de l'organisation | `StoresTenancyBootstrapper` oublie le magasin à chaque bascule (sinon il resterait collé à la connexion du tenant précédent) ; les tags de stancl ne sont pas utilisés |
| File d'attente | tables `jobs`, `job_batches`, `failed_jobs` de la base **centrale** | `config/queue.php` désigne la connexion centrale ; `QueueTenancyBootstrapper` ajoute `tenant_id` au job et le worker initialise ce tenant avant de l'exécuter |
| Fichiers | `storage/app/tenants/{id}/private` (disque `local`) et `.../public` (disque `public`) | `FilesystemTenancyBootstrapper`, uniquement le root des disques ; `storage_path()` n'est pas suffixé (sinon les logs bougent) |

- Worker : `php artisan queue:work` (un seul pour toutes les organisations, hors tenant). Il lit le signal de
  redémarrage dans le cache central : la base centrale garde donc des tables `cache`/`cache_locks`, uniquement pour
  le contexte hors organisation (worker, planificateur).
- Dispatch : un job lancé pendant qu'un tenant est initialisé porte son identifiant. Attention à
  `Job::dispatch()` renvoyé par une closure de `$organisation->run(...)` : l'envoi est fait à la destruction de l'objet,
  donc après la fin du tenant (job sans `tenant_id`). Ne pas renvoyer la valeur.
- Ne pas mettre `'central' => true` sur la connexion de queue : ce drapeau de stancl retire le tenant du job.
- Un objet qui garde une connexion (verrou de cache, magasin de session) ne doit pas survivre à une bascule de tenant :
  on le recrée dans le contexte courant.
- Pas de service de fichiers : la route `storage/{path}` du disque `local` est désactivée (`serve => false`), car
  centrale elle ne verrait jamais les fichiers d'une organisation. Un téléchargement passera par une route tenant.
  L'URL publique du disque `public` (lien `public/storage`) n'est pas non plus servie par organisation : à traiter
  avec la première fonctionnalité qui publie des fichiers.
- Déploiement d'une base existante, dans cet ordre : (1) déployer le code, (2) `php artisan kintai:tenants:migrate`
  (crée `sessions`, `cache`, `cache_locks` dans chaque organisation), (3) seulement ensuite passer `SESSION_DRIVER`,
  `CACHE_STORE` et `QUEUE_CONNECTION` à `database` dans `.env`. Si une organisation reste en retard, ses requêtes
  répondent 503 (« mise à jour en cours », `Retry-After: 60`, avertissement dans les logs) au lieu d'une 500 ;
  les autres organisations ne sont pas touchées (`SchemaEnRetard`, test `SchemaEnRetardTest`).
- Garde au démarrage (`IsolationGuard`, appelée par `TenancyServiceProvider`) : en mode `saas`, l'application refuse de
  démarrer si `CACHE_STORE` ou `SESSION_DRIVER` n'est pas `database` ; l'auto-hébergé (une organisation) tolère `file` et
  `array`. Si la queue est en `database`, sa connexion, celle des lots et celle des échecs doivent être la connexion centrale.
- Jobs : un job qui touche aux données d'une organisation implémente `App\Tenancy\RequiresTenant` ; l'envoyer hors
  tenant lève une exception (garde de charge utile dans `TenancyServiceProvider`). Cela attrape aussi le piège de la
  closure de `run()` qui renvoie le dispatch (voir plus haut).
- Dette restante : les logs (`storage/logs`) sont communs à toutes les organisations (voir « Logs et CI »).
- MySQL en production : l'utilisateur de la connexion centrale doit avoir le droit
  `CREATE DATABASE` (une base par organisation).

## Routes tenant et routes centrales

Le middleware `ResolveOrganization` est ajouté au groupe `web`. Une route centrale
s'exclut avec `->withoutMiddleware(ResolveOrganization::class)` et doit être listée
dans `tests/Feature/Tenancy/RouteGuardTest.php`. `/up` est exempté dans le middleware.
Les domaines centraux se règlent avec `KINTAI_CENTRAL_DOMAINS` (liste séparée par des virgules).

## Authentification

Les utilisateurs (`users`, `password_reset_tokens`) vivent dans la base de chaque organisation
(`database/migrations/tenant`). Connexion par e-mail ou code employé, 5 essais puis blocage de 60 s
(clé : organisation + identifiant + IP), plus un plafond par organisation et par IP tous identifiants confondus
contre le « password spraying » (20 échecs en 15 min par défaut ; `KINTAI_LOGIN_IP_MAX`, `KINTAI_LOGIN_IP_WINDOW`).
Mots de passe : 12 caractères minimum, casse mixte et chiffre (`Password::defaults()` dans `AppServiceProvider`),
contrôle des mots de passe compromis seulement en production. Le cookie « se souvenir de moi » est suffixé par
l'organisation comme celui de session (`TenantSessionGuard`). Proxys de confiance : `KINTAI_TRUSTED_PROXIES`
(IP/CIDR séparés par des virgules, ou `*`) ; aucun par défaut, donc `request()->ip()` est l'IP de la connexion.
Pages en Livewire (`app/Livewire/Auth`), textes dans `lang/fr.json`.
Le lien de réinitialisation envoyé par e-mail n'est jamais construit depuis l'en-tête Host (`ResetPassword::createUrlUsing`, `AppServiceProvider::baseUrlPublique()`) : domaine de l'organisation en SaaS, `APP_URL` en auto-hébergé. En auto-hébergé, `trustHosts` restreint aussi les hôtes à celui d'`APP_URL` (inactif en environnement local et en tests : `APP_ENV=production` et un `APP_URL` exact sont donc requis en production).

### Dette connue de l'authentification (à traiter, non codée)

- Le throttle du mot de passe oublié se limite à celui du broker (60 s par adresse), sans plafond par IP.

## Layout, CSP, langues et assets

- Layout unique : `resources/views/layouts/app.blade.php` (enveloppe les pages Livewire et `welcome`).
  Il charge Vite (`@vite`) et Livewire (`@livewireStyles` / `@livewireScripts`) et affiche le sélecteur de langue
  (`<x-language-switcher>`, sans JavaScript) et la bascule de thème.
- CSP : `ContentSecurityPolicy` (middleware global) génère un nonce par requête, l'expose via `csp_nonce()` et
  `Vite::useCspNonce()`. `script-src 'self' 'nonce-…'`, jamais `'unsafe-inline'` ni `'unsafe-eval'` : Livewire tourne
  en mode `csp_safe` (`config/livewire.php`), donc les expressions des directives `wire:` doivent rester simples
  (pas de logique JavaScript complexe dans les vues). Un script inline n'est permis qu'avec `nonce="{{ csp_nonce() }}"` ;
  aucun `style=` ni `onclick=` dans les vues (testé). En développement (`public/hot`), l'origine du serveur Vite est
  ajoutée à la politique (environnement local uniquement).
- Tokens CSS : toutes les valeurs (couleurs, espacements, rayons, typographie) sont dans `resources/css/tokens.css` ;
  les autres feuilles n'utilisent que `var(--…)` (une couleur en dur ailleurs fait échouer un test). Thème clair par
  défaut, sombre via `prefers-color-scheme`, forçable avec `data-theme="light|dark"` sur `<html>` (bouton de bascule,
  choix gardé dans `localStorage`). Polices système, aucune ressource distante.
- Langues : `lang/{fr,en,ja}.json`, `fr` est la référence et la langue de repli. Laravel ne replie pas les clés JSON
  manquantes tout seul : `AppServiceProvider` branche `Lang::handleMissingKeysUsing` pour afficher le français.
  La langue est lue dans l'ordre : colonne `users.locale` (migration tenant), session, cookie `kintai_locale`,
  langue par défaut (`SetLocale`). Le changement passe par `POST /langue` (`LocaleController`).
  `composer check-lang` (`php artisan lang:check`) échoue si une clé de `fr` manque en `en` ou `ja`, si une clé y est orpheline, ou si les paramètres (`:nom`) divergent ; il est aussi
  lancé par `composer test`. Nouvelle langue : l'ajouter à `config/kintai.php` (`locales`) et créer son fichier.
- Tests : `tests/TestCase.php` pointe Vite vers un manifeste factice (`tests/fixtures/vite`), donc les tests ne
  demandent pas de `npm run build`.

### Livraison des assets (à implémenter)

Contrainte : les assets compilés doivent fonctionner sans Node chez le client. `public/build` n'est pas versionné
(`.gitignore`). Prévu, non codé :

1. La CI exécute `npm ci && npm run build` (déjà le cas pour vérifier le build) ;
2. le workflow de release produit une archive (code PHP + `vendor` de production + `public/build`) attachée à la
   release ; le client déploie cette archive, sans Node ni Composer de développement ;
3. `public/build/manifest.json` est lu par `@vite` côté PHP : aucun serveur Node n'est nécessaire à l'exécution.

## Parcours manuel du jalon 1 (isolation de deux organisations)

À jouer une fois en local (mode `KINTAI_MODE=saas`, hosts : `alpha.kintai.test` et `beta.kintai.test` vers 127.0.0.1) :

1. `php artisan serve --host=127.0.0.1 --port=8000`, puis `php artisan tinker`.
2. Créer deux organisations : `Organization::create(['nom' => 'Alpha', 'slug' => 'alpha', 'domaine' => 'alpha.kintai.test']);` puis la même pour `beta`. Chaque création crée sa base et lance ses migrations.
3. Créer un utilisateur par organisation : `Organization::where('slug','alpha')->first()->run(fn () => User::create(['nom' => 'Alice', 'email' => 'alice@alpha.test', 'password' => 'motdepasse-test']));` (idem pour beta).
4. Ouvrir `http://alpha.kintai.test:8000/connexion` : Alice se connecte, pas l'utilisateur de beta ; l'inverse sur beta.
5. Suspendre une organisation (`statut` = `suspended`) : la connexion répond 403.

Ce parcours n'a pas été rejoué à la main : les tests automatisés (isolation, sessions, suspension, domaine inconnu) couvrent les mêmes cas.

## Règles pour le jalon 2 (composants Livewire métier)

- Un snapshot Livewire n'est pas lié à l'organisation : son checksum repose sur l'`APP_KEY`, partagée par toutes
  les organisations. Seul garde-fou actuel : Livewire inscrit l'origine (schéma + hôte) dans le snapshot signé et
  refuse (404) un rejeu depuis un autre hôte. Ce n'est pas une liaison à l'organisation (test `SnapshotReplayTest`) ;
  les composants d'authentification n'ont aucun état d'organisation, donc rien à craindre pour eux.
- Règle : ré-autoriser à chaque action (méthode appelée), et ne jamais faire confiance à un identifiant verrouillé
  (`#[Locked]`) ou public hydraté depuis le snapshot : recharger l'enregistrement par la base de l'organisation
  courante et vérifier les droits à chaque appel. Pas de hook global prévu. Dans un composant : trait
  `App\Livewire\Concerns\AutorisePermissions` (`autoriser($cle, $storeId)`, `autoriserQuelquePart($cle)`).

## Autorisations (jalon 2)

- Un seul contrôle d'accès : les permissions. Catalogue en code (`App\Auth\PermissionCatalog`, clés `categorie.action`),
  rôles en base (`roles`, `role_permissions`), attribués par `role_assignments` (`store_id` nul = toute l'organisation).
  Les rôles `owner` (système, immuable), `manager` et `employee` sont créés par migration (donc aussi dans les
  organisations existantes via `kintai:tenants:migrate`).
- `Permissions::allows($user, $cle, $storeId)` : sans magasin, seul un rôle global compte ; avec un magasin, un rôle
  global ou propre à ce magasin. Gate : `can('shifts.create', $store)` ; sans argument = rôle global seulement.
  `Permissions::allowsAnywhere` et `storeIdsFor` servent aux écrans de liste (filtrer sur son périmètre).
  Mémorisation par requête seulement (instance `scoped`) ; toute écriture sur rôles ou attributions appelle
  `Permissions::flush()`.
- Routes : middleware `permission:cle` (permission détenue dans au moins un périmètre, après `auth`), puis chaque
  composant revérifie par magasin à chaque action. On n'utilise pas `can:` sur les routes, car il exigerait un rôle
  global et fermerait les écrans aux managers d'un seul magasin.
- Attribuer ou retirer un rôle passe par `App\Services\RoleAssigner` : pas d'escalade (il faut détenir toutes les
  permissions du rôle dans le périmètre visé, donc un manager ne se donne pas `owner`) et le dernier propriétaire
  global garde son rôle (`ActionRefusee`).
- Utilisateurs : l'acteur voit et modifie ceux de ses magasins (`UserAccess::peutGerer`), à condition de détenir toutes
  les permissions de chaque rôle de la cible (un manager ne modifie pas un owner : changer l'e-mail d'un compte, c'est
  le prendre). Le mot de passe n'est jamais saisi : un lien de réinitialisation part à la création. Désactiver
  (`UserDeactivator`) refuse le dernier propriétaire actif et, via `UserHasUpcomingShifts`, un utilisateur avec shifts
  à venir ; les sessions ouvertes sont fermées et la connexion refusée (même message qu'un mauvais mot de passe).
- Premier utilisateur d'une organisation : aucune procédure de création d'organisation ne crée encore d'utilisateur ;
  appeler `RoleAssignment::grantOwner($user)` dans le contexte de l'organisation.

## Logs et CI

- Dette « logs partagés » : le fichier de logs est commun à toutes les organisations. `ResolveOrganization` ajoute
  `organization` au `Context` de Laravel (nettoyé en fin de requête) pour tracer l'organisation, mais les logs
  ne sont ni séparés ni filtrés par organisation (l'isolation des fichiers ne touche pas `storage_path()`).
- La CI ne teste que SQLite. Prévoir un job MySQL (une base par organisation, droit `CREATE DATABASE`) avant la
  mise en production SaaS.
