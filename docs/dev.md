# Notes de développement

## Dette : isolation cache, sessions, fichiers, queue

Ticket à ouvrir : « isolation cache, sessions, fichiers, queue ».

Tant que cette isolation n'est pas faite, la configuration impose
`SESSION_DRIVER=file`, `CACHE_STORE=file` et `QUEUE_CONNECTION=sync`
(`.env.example`, `phpunit.xml`) : les tables `sessions`, `cache` et `jobs`
n'existent que dans la base centrale, pas dans celle des organisations.

- Cache : le bootstrapper de cache de stancl exige des tags (absents du driver
  `database`) ; les clés ne sont donc pas préfixées par organisation.
- Sessions : fichiers partagés, mais le cookie de session porte l'identifiant de l'organisation
  (`ResolveOrganization`, avant `StartSession`) : une session d'une organisation n'est jamais lue par
  une autre (test `SessionIsolationTest`). Reste à isoler le stockage lui-même (dossier ou table par tenant).
- Fichiers : le bootstrapper de fichiers suffixe `storage_path()` et casse les logs ;
  disques par organisation à prévoir.
- Queue : `sync` uniquement, jobs non tenant-aware en production.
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
(clé : organisation + identifiant + IP). Pages en Livewire (`app/Livewire/Auth`), textes dans `lang/fr.json`.
Le lien de réinitialisation envoyé par e-mail utilise le domaine de l'organisation.

### Dette connue de l'authentification (à traiter, non codée)

- Pas de plafond par IP seule : la clé de limitation inclut l'identifiant, donc un « password
  spraying » (un mot de passe sur beaucoup de comptes) passe. Prévoir un second limiteur organisation + IP.
- `trustProxies` n'est pas configuré : derrière un proxy, `request()->ip()` est l'IP du proxy
  (limitation inefficace ou trop large).
- `Password::defaults()` n'est pas utilisé : longueur minimale 8, aucun contrôle de mots de passe compromis.
- Le cookie « se souvenir de moi » garde le nom commun (`remember_web_<hash>`), non lié à l'organisation.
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
