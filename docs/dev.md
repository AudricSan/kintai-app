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
