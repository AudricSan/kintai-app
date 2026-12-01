# Notes de développement

## Dette : isolation cache, sessions, fichiers, queue

Ticket à ouvrir : « isolation cache, sessions, fichiers, queue ».

Tant que cette isolation n'est pas faite, la configuration impose
`SESSION_DRIVER=file`, `CACHE_STORE=file` et `QUEUE_CONNECTION=sync`
(`.env.example`, `phpunit.xml`) : les tables `sessions`, `cache` et `jobs`
n'existent que dans la base centrale, pas dans celle des organisations.

- Cache : le bootstrapper de cache de stancl exige des tags (absents du driver
  `database`) ; les clés ne sont donc pas préfixées par organisation.
- Sessions : à isoler par organisation (ordre session/tenancy à trancher avec l'authentification).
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
