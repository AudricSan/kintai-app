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
- Service de fichiers : la route `storage/{path}` du disque `local` reste désactivée (`serve => false`), car centrale
  elle ne verrait jamais les fichiers d'une organisation. Un fichier privé se sert par une **route tenant authentifiée**
  qui contrôle l'accès, déduit le chemin de la base (jamais d'un chemin ou d'un nom fourni par le client), fixe le
  `Content-Type`, ajoute `X-Content-Type-Options: nosniff` et un cache `private, no-cache` avec ETag.
  Exemple : `AvatarController` (`/utilisateurs/{user}/avatar/{64|256}`). L'URL publique du disque `public`
  (lien `public/storage`) n'est toujours pas servie par organisation : ne rien y publier.
- Avatars (`App\Fichiers\Avatars`, `ImageAvatar`) : disque `local` de l'organisation, `avatars/{id}/{jeton}-256.{webp|jpg}` et
  `-64`. La colonne `users.avatar` ne porte que le jeton aléatoire (`{32 hex}.{webp|jpg}`), validé avant tout accès disque.
  L'envoi est validé sur le contenu (JPEG, PNG, WebP reconnus par `finfo` et `getimagesize`, 5 Mo, 64 à 4000 px de côté,
  contrôlés avant décodage pour ne pas épuiser la mémoire), puis décodé et ré-encodé par GD : EXIF/GPS, commentaires et tout contenu
  ajouté disparaissent ; l'orientation EXIF est appliquée avant. Sortie carrée 256 px et 64 px, WebP si GD le gère, sinon
  JPEG. Remplacement : nouveaux fichiers, puis base, puis suppression des anciens. L'extension GD est requise (sans elle,
  l'envoi est refusé avec un message). Imagick n'est pas utilisé.
- Qui voit un avatar (`UserAccess::peutVoirAvatar`) : l'intéressé, un collègue d'un même magasin, ou qui a `users.view` sur un
  magasin de l'intéressé (ou globalement). Qui le modifie : l'intéressé (page Profil) ou qui peut modifier l'employé
  (`users.update` via `UserAccess::peutGerer`, formulaire utilisateur). Les avatars apparaissent dans l'en-tête et la liste des
  utilisateurs, avec repli sur les initiales (`<x-avatar>`) ; pas dans la grille du planning (îlot Vue).
- Nettoyage : l'événement `deleted` de `User` supprime les fichiers. Aucune interface ne supprime un utilisateur aujourd'hui
  (seulement la désactivation, réversible) : la future anonymisation appellera `Avatars::retirer()`.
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

### Livraison des assets

Les assets compilés doivent fonctionner sans Node chez le client (auto-hébergé) : **`public/build` est versionné**
(décision du jalon 4, la grille de planning étant un îlot Vue qui exige un build). `@vite` lit
`public/build/manifest.json` côté PHP, aucun serveur Node n'est nécessaire à l'exécution. Les noms de fichiers portent
l'empreinte de leur contenu (cache navigateur sûr).

- Après toute modification de `resources/css` ou `resources/js` : `npm run build`, puis commiter `public/build` avec le
  reste (les anciens fichiers à empreinte disparaissent du dépôt : `emptyOutDir`).
- Limite assumée : rien ne vérifie en CI que le build commité correspond aux sources (un `git diff --exit-code` après
  `npm run build` serait fragile d'un système à l'autre). À relire en revue : un changement de sources sans changement
  de `public/build` est suspect.
- `public/hot` (serveur de développement `npm run dev`) reste ignoré ; ne pas le commiter, sinon la CSP et `@vite`
  pointeraient vers un serveur absent.
- La CI exécute `npm ci`, `npm test` (Vitest) puis `npm run build` ; `composer test` ne dépend pas de Node.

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

## Noyau métier (jalon 2)

### Types de shift

- `shift_types` + pivot `shift_type_store`. Un type sans magasin lié n'est proposé **nulle part** (jamais « tous ») ;
  `ShiftType::visiblesPour($storeId)` ne renvoie que les types actifs liés au magasin.
- Un type est partagé entre ses magasins : le modifier change ce que voient tous. `ShiftTypeAccess::peutGerer` exige
  donc `shift_types.manage` sur **chacun** de ses magasins (ou globalement) ; un type sans magasin n'est modifiable
  que par un rôle global. Un manager limité à ses magasins ne touche qu'aux liens de son périmètre et en garde au moins un.
- Heure de fin avant l'heure de début = shift de nuit (finit le lendemain) ; fin = début est refusé. Pas de
  suppression de type : on le désactive (`actif`).
- Couleur `#RRGGBB` validée côté serveur. La CSP interdit `style=""` : la vue pose `data-couleur` et `resources/js/app.js`
  copie la valeur dans la variable CSS `--color-chip` via le CSSOM (`element.style.setProperty`, non bloqué par la CSP),
  au chargement puis à chaque mutation du DOM (rendus Livewire). Le CSS (`.color-chip`) ne contient aucune couleur.

### Shifts, fuseaux et conflits

- Les instants sont stockés en UTC (`debut_utc`, `fin_utc`) ; `date_locale` est le jour **du début** dans le fuseau du
  magasin (un shift de nuit reste sur son jour de début). `ShiftTimeResolver` est le seul point de conversion : la
  durée est l'écart réel entre deux instants (nuit du passage à l'heure d'été : 7 h, retour d'hiver : 9 h). Heure locale
  inexistante (saut de printemps) : décalée vers l'avant ; heure ambiguë : première occurrence.
- Les colonnes `*_utc` ne se lisent ni ne s'écrivent hors de `Shift` et `ShiftTimeResolver` (test `ColonnesUtcTest`) :
  utiliser `Shift::definirHoraire()`, `debutUtc()`, `debutLocal()` et les scopes `chevauchant`, `aVenir`, `ordonnes`.
- `ShiftWriter` est l'unique point d'écriture (écrans, plus tard API). Il autorise sur le magasin du shift **tel qu'en
  base** (jamais sur un modèle ou un identifiant venu du client), vérifie employé actif et affecté, type visible, et le
  chevauchement dans la transaction (verrou de la ligne employé sur MySQL). Chevauchement strict : fin = début n'est pas
  un conflit ; tous magasins confondus ; shifts supprimés ignorés.
- Disponibilités : une information, jamais bloquante. `ShiftWriter::lastWarnings()` renvoie les avertissements ; le
  formulaire les demande avant d'écrire (`AvailabilityChecker`), affiche une confirmation, puis appelle le writer avec
  `forcerDisponibilite: true`. Toute modification d'un champ annule la confirmation en attente.
- « À venir » : un shift est à venir tant qu'il n'est pas **terminé** (`fin > maintenant`), donc un shift en cours
  compte. C'est ce qui bloque la suppression d'un magasin (`Store::aDesShiftsFuturs`) et la désactivation d'un
  employé (`UserHasUpcomingShifts`, implémenté par `DatabaseUserHasUpcomingShifts`).
- `lockForUpdate` n'a aucun effet sur SQLite : la sérialisation des écritures y suffit ; seul MySQL est protégé par le
  verrou (la CI ne teste que SQLite, voir « Logs et CI »).

### Écrans et menu

- Routes : `/shifts` (liste d'une semaine pour un magasin, filtres instantanés : magasin, semaine, employé ; la semaine
  commence au `semaine_debut` du magasin), `/shifts/creer`, `/shifts/{shift}`, `/disponibilites` (chaque utilisateur
  ne voit que les siennes, aucun identifiant d'utilisateur dans le composant).
- Menu (`layouts/app.blade.php`) : directive `@permission('cle')` (`AppServiceProvider`) = permission détenue dans au
  moins un périmètre, comme le middleware `permission:`. Ne pas utiliser `@can` pour le menu (rôle global exigé sans magasin).

### Coût de shift et taux horaires

- `App\Services\Shifts\CoutShift` est la **seule** source du coût (à réutiliser par le futur bundle `salary-report`, jamais un second calcul) :
  `taux × duree_minutes / 60`, où `duree_minutes` est déjà nette (pause déduite, durée réelle entre deux instants UTC : une
  nuit à cheval sur minuit n'a aucun cas particulier). Entier, arrondi au demi vers le haut, sans flottant (`intdiv`).
  Sans taux applicable le coût est `null` (« aucun taux »), jamais 0, et il est exclu des totaux (`resume()` compte `sans_taux`).
- Taux : table `taux_horaires` (employé, magasin, `montant`, `effectif_du`) ; on ajoute une ligne à chaque changement.
  Le taux d'un shift est la ligne la plus récente avec `effectif_du <= date_locale` (un shift de nuit prend le taux de son
  jour de début) : ajouter un taux plus récent ne change jamais le coût du passé. Écriture par `TauxHoraires::definir`
  (revérifie `salaries.manage` sur le magasin ; une ligne au même jour est corrigée, une date passée est donc une correction).
- Devise : `config('kintai.devise')` (`KINTAI_DEVISE`, JPY), montants entiers sans décimales ; à terme à passer dans les réglages.
- Permissions `salaries.view` (voir les coûts) et `salaries.manage` (fixer les taux), par magasin, accordées au seul
  propriétaire par migration. Le coût n'est calculé et rendu que si `salaries.view` est détenue sur le magasin affiché
  (liste des shifts, JSON de la grille `PlanningApiController::donnees`, API REST v1 `Api\V1\ShiftsController`). `CoutsVisibles`
  (`Services/Shifts`) est le helper partagé : droit vérifié par magasin du shift, coût calculé en une passe (`CoutShift::parShift`) ;
  il ajoute `cout` (null sans taux, jamais 0) et `cout_ajuste` aux seuls shifts autorisés (clés absentes sinon) ; la grille ajoute
  aussi `cout_libelle` (montant formaté). `ShiftPresenter` (partagé avec les webhooks) n'expose volontairement **aucun** coût.
  Les totaux de coût dans la grille/API ne sont pas faits.
  Le formulaire utilisateur n'affiche et n'écrit que les magasins où l'acteur a `salaries.manage` (revérifié à l'enregistrement).
- **Majorations, tranches, ajustements** (même service, aucun second calcul). Sans règle applicable le coût est exactement
  `taux × durée nette` (calcul simple, ancien comportement). Dès qu'une règle s'applique, `CoutShift::detaille` compte chaque
  minute réelle du shift en heure locale du magasin : taux × coefficient (pourcent, 100 = aucun), puis une **seule** division
  arrondie à la fin (jamais par tranche, pour rester égal au calcul simple). La pause (ou `minutes_ajustees`) réduit les minutes
  au prorata, comme `ShiftWageCalculator`.
  - *Majorations* (réglages par organisation, table tenant `settings`, clé `salaires.majorations`, `ReglagesCout`, valeur
    `Majorations`) : plage de nuit (défaut 22:00-05:00, peut passer minuit) avec coefficient, jours fériés (liste Y-m-d de
    l'organisation) avec coefficient. Défauts : 100 %, donc aucune majoration. Les majorations **s'additionnent**
    (`100 + (nuit - 100) + (férié - 100)`). Un shift à cheval sur minuit est majoré **jour par jour** : le jour férié se juge sur le
    jour local de chaque minute, pas sur `date_locale`. L'heure locale suppose aucun changement d'heure d'été dans le shift.
    Écrire exige `salaries.manage` **global** (réglage d'organisation) et journalise `settings.updated` (`portee: salaires`).
  - *Tranches* : table `taux_horaires_types` (employé, magasin, type de shift, `montant`, `effectif_du`, même historique que le
    taux de base), écrite par `TauxHoraires::definirPourType` (`salaries.manage` sur le magasin, journal `salaries.type_rate_set`).
    La tranche d'un type est sa plage horaire (`heure_debut`/`heure_fin`, peut passer minuit) ; une minute n'a qu'**un** type (le
    premier par `ordre` puis `id`, parmi les types actifs du magasin). Minute sans taux de type : taux de base de l'employé. Pas de
    taux de base alors qu'une minute en a besoin : coût `null`.
  - *Ajustement par shift* : colonnes `shifts.taux_ajuste` (taux plat, remplace taux de base et de types, les majorations
    s'y appliquent encore) et `shifts.minutes_ajustees` (remplace la durée nette), nulles par défaut ; `AjustementsShift::definir`
    (`salaries.manage` sur le magasin, journal `salaries.shift_adjusted`). Un taux ajusté donne un coût même sans taux de base.
  - Écarts voulus avec l'ancien `ShiftWageCalculator` : une minute hors de toute tranche est payée au taux de base (l'ancien la
    perdait) ; des tranches qui se chevauchent ne comptent qu'une fois ; un shift du petit matin rencontre une tranche qui passe
    minuit. L'ancien n'avait **ni** plage de nuit **ni** jours fériés (la nuit n'était qu'un type de shift à taux plus élevé) :
    ces deux majorations sont une conception nouvelle, pas un portage.
  - Écran des réglages (fait, lot A) : Administration > Coûts (`/administration/couts`, `App\Livewire\Admin\ReglagesCout`) saisit la
    plage de nuit, les deux majorations et les jours fériés via `ReglagesCout::definir`. La route admet `salaries.manage` dans un
    périmètre quelconque, le composant exige le rôle **global** à chaque action (403 sinon) ; l'entrée de menu n'apparaît qu'en global.
  - Saisie des taux par type (fait, lot B) : section « Taux par type de shift » de `Users/Form` (employé édité seulement), action
    `enregistrerTauxType` distincte de l'enregistrement : magasin du périmètre `salaries.manage`, type actif proposé dans ce magasin
    (`visiblesPour`), employé affecté au magasin, puis `TauxHoraires::definirPourType` ; lecture par `historiqueParType`.
  - Saisie de l'ajustement par shift (fait, lot C) : section « Ajustement du coût » de `Shifts/Form` (shift existant seulement, visible
    avec `salaries.manage` sur le magasin du shift), action `enregistrerAjustement` distincte de l'enregistrement : shift rechargé en
    base, droit réexigé (403), validation entiers >= 0 (taux <= 10 000 000, minutes <= 1440), puis `AjustementsShift::definir`. Champs
    vides = pas d'ajustement. Le coût actuel n'est montré qu'avec `salaries.view` ; `Shifts/Index` repère les shifts ajustés (même condition).
  - Fait : coût dans la grille du planning et l'API v1 (voir ci-dessus), jamais dans le Presenter ni les webhooks.
- Ajustements et modification d'un shift : `ShiftWriter::update` (changement d'horaire, réassignation par `EcritureShifts::reassigner`)
  ne touche **pas** à `taux_ajuste` / `minutes_ajustees` : l'ajustement suit le shift (décision produit : conservé, il ne s'efface que par
  une saisie explicite ; couvert par test).
  `Shift::$hidden` les masque ; `ShiftPresenter` (base de la grille, de l'API et des webhooks) n'expose aucun coût : grille et API l'ajoutent après coup via `CoutsVisibles`, les webhooks jamais.
- **Contrat de bundle (révision 5)** : `Kintai\Contract\Salaires\CalculCout` (`app(CalculCout::class)`, lié à
  `CalculCoutNoyau`, simple délégation à `CoutShift` après vérification des droits) : `devise()`, `coutShift($acteurId,
  $shiftId): ?int`, `coutPeriode($acteurId, $du, $au, $employeId = null, $magasinId = null)` (totaux, par employé, par magasin,
  `sans_taux`). `salaries.view` est vérifiée par magasin (période : seuls les magasins visibles sont comptés) ; refus par
  `CalculRefuse`. Un bundle `salary-report` s'en sert sans importer `App\`.
- Journal : `TauxHoraires::definir` journalise `salaries.rate_set` (sujet : l'employé, magasin ; métadonnées : magasin, date d'effet, montant, aucun nom).

### Import Excel de shifts

- `ShiftImportController` (`/shifts/importer`, permission `shifts.import` revérifiée sur le magasin à chaque requête) : envoi, aperçu, alias, confirmation. Le magasin et le fichier de l'import en cours sont en session, jamais dans un champ du client ; la confirmation relit le fichier stocké (`imports/shifts/` du disque privé de l'organisation, 1 h de vie, purge à chaque envoi) et réévalue la base.
- `GridShiftParser` lit, `ShiftImportPlanner` compare à la base (rien n'est écrit), `ShiftImporter` écrit ligne par ligne par `ShiftWriter` (l'erreur d'une ligne va au rapport). Jamais de suppression.
- « Employé supprimé » = désactivé (`actif = false`) : un shift identique d'un tel employé de même nom est réaffecté (`ShiftWriter::update`, droit `shifts.update` requis, sinon la ligne est ignorée). Employé résolu par alias du magasin (`shift_import_aliases`) puis par nom exact parmi les employés actifs du magasin.
- Type de shift : celui dont les horaires modèles sont identiques à ceux de la ligne, sinon aucun (pause 0).

### Parcours manuel du jalon 2

Mêmes prérequis que le parcours du jalon 1 (deux organisations `alpha` et `beta`). Dans chacune, via `tinker` dans
`$organisation->run(...)` : un owner (`RoleAssignment::grantOwner($user)`), puis dans l'interface :

1. Owner : créer un magasin `Europe/Paris` (code `PAR01`), puis un second (`LYO01`) ; créer un type de shift de nuit
   22:00 → 06:00 lié à `PAR01` seulement.
2. Owner : créer un manager affecté à `PAR01` avec le rôle Manager sur ce magasin, et un employé affecté à `PAR01`
   (le lien de réinitialisation part par e-mail).
3. Manager : `/shifts/creer`, magasin `PAR01`, employé, type de nuit, date `2027-03-27` (nuit du changement d'heure) :
   le shift apparaît dans la liste de la semaine, durée 7h00, jour du début `2027-03-27`.
4. Manager : le second magasin n'apparaît ni dans les filtres ni dans le formulaire ; `/shifts/{id}` d'un shift de `LYO01`
   répond 403 ; le menu n'affiche pas « Rôles ».
5. Employé : déclarer un jour indisponible (`/disponibilites`), puis, côté manager, créer un shift ce jour-là : la
   confirmation s'affiche avant l'enregistrement.
6. Recréer le même shift : erreur de chevauchement. Se connecter sur `beta` : aucune donnée d'`alpha`.

Non rejoué à la main (comme celui du jalon 1) : les tests `ShiftScreensTest`, `ShiftWriterTest`,
`ShiftTimeResolverTest`, `ShiftTypeTest` et `UserManagementTest` couvrent les mêmes cas.

## Moteur de plugins (jalon 3)

Le noyau n'a que le point d'extension. Marché, téléchargement et installation vivent dans un paquet séparé et
optionnel (`kintai/bundle-manager`, dépôt `kintai-bundle-manager`) ; aucun code du noyau ne le référence
(`NoyauSansGestionnaireTest`).

### Contrat et manifeste

- Contrat public versionné : `Kintai\Contract\` (`src/Contract/`, version `ContractVersion::COURANTE`). C'est tout ce que
  connaît un bundle ou un gestionnaire ; le reste (`App\Plugins`) est interne. Classe `Bundle` : toutes les méthodes sont
  optionnelles (`routes`, `vues`, `langues`, `migrations`, `permissions`, `navigation`, `widgets`, `ecouteurs`) ; les chemins
  sont relatifs au dossier du bundle et ne peuvent pas en sortir.
- `bundle.json` : `slug` (`^[a-z][a-z0-9-]{1,39}$`), `nom`, `version`, `noyau_min` (comparé à `config('kintai.version')`),
  `auteur`, `confiance` (informatif), `classe` (FQCN), `autoload` (espace de noms => dossier), `contrat` (entier). Modèle :
  `bundles-exemple/exemple/`.
- Découverte : `config('kintai.plugins.dossiers')` (`KINTAI_BUNDLES_PATH`, défaut `storage/bundles`), un sous-dossier = un
  bundle. Le premier dossier reçoit les installations du gestionnaire. `php artisan kintai:bundles:list` montre l'état de chacun.

### Chargement : global au démarrage, par organisation à la requête

- Au démarrage (`PluginServiceProvider`, `BundleLoader`) : manifeste, compatibilité, confiance, autoload, instanciation,
  validation des déclarations, puis enregistrement (routes, vues, langues, permissions, écouteurs). Chaque phase est isolée :
  JSON invalide, classe absente ou erreur de syntaxe, noyau trop ancien, chemin qui sort du bundle, permission mal
  préfixée, route de menu ou vue de widget introuvable = bundle désactivé (`Etat`) et `Log::warning`, l'application démarre.
- Par organisation : seul `BundleActivations` dit si un bundle est actif (table tenant `bundle_activations`, mémo par
  organisation). Routes (`/extensions/<slug>`, noms `bundle.<slug>.*`, middlewares `web`, `auth`, `bundle:<slug>`) : 404 là où
  le bundle est inactif. Menu et widgets (`BundleSurface`), écouteurs et permissions suivent le même état. Une ligne
  active dont le bundle n'est plus installé (ou incompatible, ou en erreur) est ignorée avec un avertissement : la page répond.
- Activer / désactiver : `kintai:bundles:activate <bundle> <organisation>`, `kintai:bundles:deactivate ...` (écran
  d'administration : `/administration/bundles`). Désactiver garde les tables, les lignes et les clés de rôles ; réactiver restaure tout.

### Confiance (auto-hébergé / SaaS)

- Le niveau est décidé par le serveur : `officiel` (slug dans `KINTAI_PLUGINS_OFFICIELS`), `valide`
  (`KINTAI_PLUGINS_VALIDES`), sinon `tiers`. Le champ `confiance` du manifeste n'est jamais cru.
- Auto-hébergé : tout bundle présent est chargé (PHP complet, sous la responsabilité de l'administrateur). Mode `saas` :
  seuls les officiels et validés sont chargés, et le refus a lieu avant tout chargement du code du bundle (test :
  `class_exists(..., false)` reste faux). La liste blanche est par slug, pas par empreinte du code : la signature des
  archives sera du ressort du gestionnaire et de la mise à jour (jalon 6a : voir plus bas).

### Permissions, migrations, extensions

- `PermissionCatalog::etendre()` : catégorie = slug (tirets en `_`) ou `<slug>_...`, jamais une catégorie du noyau ni d'un
  autre bundle. `all()`, `exists()`, `categories()` (formulaire de rôles) = noyau + bundles actifs de l'organisation courante.
  `Role::permissions()` et les droits calculés ignorent les clés d'un bundle inactif (elles restent en base). À l'activation,
  le rôle `owner` reçoit les clés du bundle (sinon il ne pourrait ni les utiliser ni les déléguer) ; les autres rôles se
  règlent dans l'écran des rôles. Les libellés viennent du `lang/` du bundle (`permissions.category.<categorie>`).
- Migrations : un dossier déclaré, chaque fichier nommé `AAAA_MM_JJ_HHMMSS_<slug_avec_underscores>_...php` (les noms de
  migration sont des clés globales). L'activation migre d'abord le bundle (un échec n'active rien) ; `kintai:tenants:migrate`
  migre le noyau puis les bundles actifs de chaque organisation, un échec de bundle apparaît en ÉCHEC sans bloquer les autres.
- Écouteurs : enregistrés globalement, n'exécutent le bundle que si celui-ci est actif sur l'organisation courante. Une
  exception d'un écouteur remonte comme pour tout écouteur Laravel.
- Limites connues : pas de `route:cache` (les routes des bundles s'ajoutent au démarrage) ; un nom de migration qui se
  recoupe entre deux slugs dont l'un préfixe l'autre (`ab` et `ab-cd`) reste possible ; écran d'administration : voir « Licence, mises à jour et administration » ;
  pas de désinstallation des tables d'un bundle ; le chargeur ne décharge jamais un bundle (redémarrer l'application).

### Surface utilisable par un bundle

Au-delà du contrat `Kintai\Contract`, le bundle d'exemple ne s'appuie que sur : le gabarit `layouts.app`, l'alias de middleware
`permission:<cle>`, les clés de permission du noyau (`stores.view`...), la table `users` (colonne `nom`) et les helpers Laravel.
Tout le reste (`App\...`) est interne et peut changer sans préavis ; un test interdit `use App\` dans `bundles-exemple/`.

### Écrire un bundle

Partir de `bundles-exemple/exemple/` : copier le dossier, changer le slug partout (manifeste, espace de noms, préfixe des
migrations, catégorie de permissions, clés de langue), le poser dans le dossier des bundles, puis
`php artisan kintai:bundles:activate <slug> <organisation>`. Les vues du bundle suivent les règles du noyau (pas de
`style=`, pas de gestionnaire inline, CSP à nonce) ; les langues fr/en/ja doivent avoir les mêmes clés.

### Gestionnaire de bundles (paquet optionnel) : lien local de développement

Ne rien committer dans `composer.json` de l'application (la CI n'a pas le dossier voisin). En local :

```bash
composer config repositories.kintai-bundle-manager path ../kintai-bundle-manager
composer require --dev kintai/bundle-manager:@dev
# ... essais ...
git checkout composer.json composer.lock && composer install   # retirer le lien
```

Le paquet est découvert automatiquement : `kintai:bundles:market`, `kintai:bundles:install {bundle}` (registre) ou
`--fichier=archive.zip [--sha256=...]`, `kintai:bundles:remove {bundle}`. Il refuse les archives dont l'empreinte, les
chemins (zip-slip, liens symboliques), la taille, le manifeste ou le filtre de confiance du noyau ne passent pas, y compris en SaaS.
Ses tests : `cd ../kintai-bundle-manager && ../Kintai-app/vendor/bin/phpunit` (autoload de l'application via `KINTAI_APP_PATH`).

### Parcours manuel du jalon 3

Deux organisations `alpha` et `beta` (voir le parcours du jalon 1), un owner dans chacune :

1. Dans `.env` : `KINTAI_BUNDLES_PATH=bundles-exemple` (un chemin relatif se lit depuis la racine de l'application ; le serveur web
   et les commandes artisan doivent voir la même valeur), puis `php artisan kintai:bundles:list` : `exemple` est chargé, actif nulle part.
2. `php artisan kintai:bundles:activate exemple alpha` (en SaaS, ajouter `exemple` à `KINTAI_PLUGINS_OFFICIELS`).
3. Owner d'alpha : l'entrée « Carnet de notes » apparaît dans le menu, `/extensions/exemple` répond, le widget est sur l'accueil,
   la page des rôles propose la catégorie « Carnet de notes ». Chaque connexion d'alpha ajoute une note.
4. Owner de beta : ni menu, ni widget, `/extensions/exemple` répond 404, aucune table `exemple_notes`.
5. `php artisan kintai:bundles:deactivate exemple alpha` : tout disparaît, les notes restent ; renommer le dossier du bundle :
   l'application répond toujours, un avertissement est journalisé.

Non rejoué à la main : `BundleRoutesTest`, `BundleSurfaceTest`, `BundleListenersTest`, `BundleMigrationsTest`,
`BundlePermissionsTest`, `BundleLoaderTest` et `ActivationTest` couvrent les mêmes cas.

## Planning : grille, mois, liste, impression (jalon 4)

Pages (`PlanningController`) : `/planning` (grille semaine/jour, îlot Vue), `/planning/mois` (calendrier mensuel rendu
par Blade), `/shifts` (liste Livewire, filtres magasin/semaine/employé/type instantanés), `/planning/impression`
(A4 paysage par la page CSS nommée « planning » appliquée à `.impression` seulement, 7 jours sur une page, sans colonne de noms ; `autoprint=1` ouvre la boîte d'impression). Les onglets sont
le composant `x-planning.onglets`. Un magasin hors périmètre de `shifts.view` répond 403 (jamais remplacé en silence).

API interne (`PlanningApiController`, session + CSRF, JSON, routes `planning.api.*`) : `GET /planning/api/donnees`
(fenêtre de dates locales du magasin, 45 jours au plus, lit aussi la veille pour les nuits à cheval sur minuit),
`POST /planning/api/shifts`, `PATCH /planning/api/shifts/{id}`, `DELETE /planning/api/shifts/{id}`. Règles :

- Aucune règle d'écriture n'est dupliquée : tout passe par `ShiftWriter`, qui réautorise par magasin tel qu'en base.
- `PATCH` recharge le shift et fusionne : seuls les champs envoyés (`date`, `heure_debut`, `heure_fin`, `user_id`,
  éventuellement `shift_type_id`, `pause_minutes`, `notes`) sont écrasés ; `store_id` est interdit (un déplacement ne
  change pas de magasin).
- Disponibilité : le writer écrit puis avertit, donc la confirmation se fait avant. Sans `confirmer`, un avertissement
  renvoie **409** `{confirmation_requise, avertissements}` et rien n'est écrit ; avec `confirmer: true` le writer est appelé
  avec `forcerDisponibilite`. Un simple changement d'heure (même employé, même jour) ne redemande pas de confirmation.
- Erreurs : 422 (chevauchement : clé `chevauchement`), 403, 404 (shift d'un magasin illisible : on ne révèle pas son
  existence), 401. Le client envoie toujours `Accept: application/json`.
- Fuseau : le serveur n'envoie que des chaînes locales du magasin (`date`, `debut`, `fin_date`, `fin`) ; le front ne
  touche jamais au fuseau du navigateur. « Aujourd'hui » est celui du magasin. Les jours de changement d'heure ne sont
  pas dessinés à l'échelle (la grille est en heures murales de 24 h) ; le serveur reste exact.

Front (`resources/js/planning/`) : `logique/` est du JavaScript pur testé par Vitest sans DOM (temps, géométrie
pixels/minutes, segments par jour, voies/collisions, zone vers créneau, déplacement) ; `composants/` contient les SFC
Vue (runtime seul, aucun `template:` en chaîne, aucun bloc `<style>`, `:style` uniquement en objet de propriétés
personnalisées, testé par `ContentSecurityPolicyTest`) ; `PlanningApp.test.js` monte l'îlot sous jsdom (clavier, glisser,
zone, confirmation). L'îlot est chargé par `import()` depuis `app.js` quand la page porte `[data-planning]`.

Clavier : bloc focalisable ; Entrée ouvre le shift ; flèches haut/bas = 15 min ; flèches gauche/droite = jour (semaine)
ou employé (jour) ; Maj + haut/bas = fin ; Suppr = supprimer ; Échap annule un glisser. Colonne vide focalisable : Entrée
crée un shift ce jour-là. Une région `aria-live` annonce chaque action. Pas de glisser au doigt (le toucher ouvre le
détail).

Tests front : `npm test` (ou `composer test:front`). Non rejoué en navigateur réel : le glisser est testé sous jsdom avec
une mise en page simulée ; un passage à la main sur de vrais écrans (souris, tactile, lecteur d'écran) reste à faire.

## Moteur de demandes, notifications et absences (jalon 5)

### Contrat : révision 1 (compatible)

`ContractVersion::COURANTE` reste 1 : un bundle écrit pour le jalon 3 (dont `bundles-exemple/exemple`) se charge sans
changement. Les nouveautés sont des méthodes **optionnelles** de `Bundle` et de nouvelles classes ; un bundle qui s'en sert
déclare `"contrat_revision": 1` dans `bundle.json` (le chargeur refuse un bundle qui déclare des types de demande ou des
fournisseurs d'absences sans cette révision, et le manifeste refuse une révision que le noyau ne connaît pas). Le noyau passe en
0.4.0 (`noyau_min` des bundles qui en dépendent). Règle pour la suite : ne jamais ajouter de méthode à une interface existante
(`PluginHost`...), seulement à `Bundle` (avec une valeur par défaut) ou de nouvelles classes ; un changement incompatible
incrémente `COURANTE`.

- `Bundle::typesDeDemande()` : liste de `Demandes\TypeDeDemande` (clé locale, libellé, permissions « demander » et « approuver »
  du noyau ou du bundle, `champs()` du formulaire, `valider()` des règles croisées qui lève `DonneesInvalides`, `resume()`,
  `apresChangement()`). Identifiant global : `<slug>.<cle>`.
- `Bundle::fournisseursAbsences()` : liste de `Absences\FournisseurAbsences` (`absences(list<int> $utilisateurs, $du, $au)`
  renvoie des `Absence` : dates locales `Y-m-d` bornes incluses, libellé traduit, `bloquante`).
- `Demandes\Statut` (brouillon, en attente, approuvée, refusée, annulée) porte la machine d'état : `transitions()`.

### Moteur de demandes (`App\Demandes\MoteurDemandes`)

Unique point d'écriture (écrans, plus tard API). Tables par organisation : `demandes` (type, demandeur, magasin, statut,
`donnees` JSON validées par le type, décideur, commentaire) et `demande_evenements` (historique d'audit).

- Transitions : brouillon -> en attente (soumettre) ou annulée ; en attente -> approuvée, refusée (approbateur) ou annulée
  (demandeur) ; approuvée -> annulée (demandeur, ou approbateur qui révoque). Refusée et annulée sont finales.
- Chaque action recharge la demande en base **dans la transaction, ligne verrouillée** (MySQL), vérifie que le type est toujours
  disponible (bundle actif sur l'organisation, sinon 404), **ré-autorise sur le magasin de la demande tel qu'en base**, puis fait
  une mise à jour **conditionnelle sur l'ancien statut** (protège aussi SQLite) : une double décision lève `TransitionInvalide`.
  Historique et `apresChangement()` du type sont dans la même transaction (une exception du bundle annule le changement). La ligne
  de l'employé demandeur est verrouillée comme dans `ShiftWriter` : une décision et l'écriture d'un shift du même employé, ou deux
  dépôts simultanés (chevauchement, solde), passent l'un après l'autre. Comme pour tout `lockForUpdate`, seul MySQL est protégé (non testable en SQLite).
- Droits : déposer = permission « demander » du type sur le magasin + compte actif affecté à ce magasin ; approuver, refuser =
  permission « approuver » sur le magasin, **jamais sur sa propre demande** ; annuler = le demandeur (même s'il a perdu le droit de
  déposer) ou un approbateur pour une demande déjà approuvée. Un tiers ne voit pas la demande (404, jamais 403 : on ne révèle
  pas l'existence) ; un approbateur ne voit pas les brouillons.
- Les clés de `donnees` non déclarées par `champs()` sont écartées ; formes (date, entier, longueur) validées par le noyau avant
  `valider()` du type.
- Écrans (Livewire `csp_safe`, aucun identifiant de demande n'est une preuve de droit : `#[Locked]` et rechargement) :
  `/demandes` (mes demandes), `/demandes/creer`, `/demandes/{id}` (détail, historique, actions), `/demandes/{id}/modifier`
  (brouillon), `/demandes/a-traiter`. Menu : « Mes demandes » si l'utilisateur peut déposer un type disponible, « À traiter (n) »
  s'il peut en traiter.

### Notifications

Boîte in-app (table `notifications`) et e-mail, par type (`App\Notifications\TypeNotification`) et par canal selon les préférences
de l'utilisateur (`notification_preferences`, tout activé par défaut ; écran `/notifications/preferences`).

- Le moteur annonce chaque changement par l'événement `DemandeChangee`, **après** la transaction ; `NotifierChangement` choisit
  les destinataires : soumise = approbateurs du magasin ; approuvée ou refusée = le demandeur ; annulée = approbateurs (par le
  demandeur) ou demandeur (par un tiers). Un brouillon ne notifie personne, un compte désactivé non plus.
- Types réglables : `App\Notifications\TypesNotification` = enum du noyau (`TypeNotification`, dont `DemandeConcernee`) puis types des bundles actifs (`<slug>:<cle>`) ; `Preferences` et l'écran lisent ce registre. Un type de demande qui implémente `DestinatairesSupplementaires` fait notifier d'autres utilisateurs (type `DemandeConcernee`, hors demandeur, acteur et destinataires déjà notifiés).
- In-app écrite tout de suite ; e-mail par la **file d'attente centrale** (`NotificationKintaiMail`, `ShouldQueue`) : le job porte
  `tenant_id`, le worker initialise l'organisation et le destinataire est relu dans sa base. Vérifié avec le vrai worker
  (`NotificationsDemandesTest`). `NotificationKintaiMail` est `RequiresTenant` : la garde de charge utile regarde aussi la notification
  portée par `SendQueuedNotifications`, donc un envoi hors organisation échoue au lieu de partir sans `tenant_id`.
- Le message stocké est une **clé de langue + paramètres** (`Rendu`) : `xxx_cle` est traduit, `demande` devient `:resume`
  (recalculé par le type). Rendu dans la langue du lecteur (écran) ou du destinataire (e-mail, `User::preferredLocale()`).
- Une panne d'envoi est journalisée et n'annule jamais la décision ; les vues d'e-mail (`resources/views/mail`) n'ont ni
  ressource distante ni style.

### Absences : le point d'extension du planning

`App\Absences\Absences` agrège les fournisseurs des bundles **actifs** de l'organisation (un fournisseur qui lève est ignoré avec un
avertissement). Désactiver le bundle retire tout : plus d'absence, plus de blocage.

- `ShiftWriter` (dans la transaction, après le verrou employé) : absence **bloquante** sur un des jours locaux du shift (un shift
  de nuit touche deux jours ; fin à minuit pile ne touche pas le lendemain) = `ValidationException` clé `absence`. Absence **non
  bloquante** = avertissement `shifts.warning_absence` dans `AvailabilityChecker` (même confirmation que les disponibilités).
- `GET /planning/api/donnees` renvoie `absences` (employés du magasin, fenêtre demandée) ; la grille les affiche sous l'en-tête du
  jour (vue semaine : « Nom : libellé ») ou de l'employé (vue jour), le calendrier mensuel dans la case du jour.
- Limite : rien n'avertit à l'approbation qu'un shift existe déjà sur la période (le shift existant n'est pas supprimé).

### Bundle « congés » (`kintai-bundle-timeoff`, dépôt voisin)

Type `timeoff.conges` (début, fin incluse, motif), permissions `timeoff.request`, `timeoff.approve`, `timeoff.configure`, absence
bloquante pour un congé approuvé, solde annuel facultatif (réglage `jours par an`, jours calendaires, demandes en attente et
approuvées, une demande à cheval sur deux années compte pour chacune), page `/extensions/timeoff/reglages`. Tables : `timeoff_demandes`
(tenue à jour par `apresChangement`, sert au chevauchement, au solde et aux absences) et `timeoff_reglages`. Pas de jours ouvrés ni
fériés ni demi-journées. À l'activation seul le rôle propriétaire reçoit les clés : les autres rôles se règlent dans l'écran des rôles.

Tests : le dépôt a les siens (`../Kintai-app/vendor/bin/phpunit`, conteneur Illuminate minimal, SQLite en mémoire). Dans le noyau,
`ParcoursBundleDeTestTest` (bundle `tests/fixtures/bundles/demande-test`, toujours exécuté) et `ParcoursCongesTest` (vrai dépôt,
ignoré s'il est absent ; `KINTAI_BUNDLE_TIMEOFF_PATH` pour un autre emplacement) jouent le même parcours : demande, notification,
approbation, absence dans la grille, shift refusé, annulation, et organisation sans le bundle.

### Parcours manuel du jalon 5

1. `KINTAI_BUNDLES_PATH` vers un dossier contenant `timeoff` (lien ou copie du dépôt), `kintai:tenants:migrate`, puis
   `php artisan kintai:bundles:activate timeoff alpha` (en SaaS : `KINTAI_PLUGINS_OFFICIELS=timeoff`).
2. Dans l'écran des rôles d'alpha : donner `timeoff.request` au rôle Employé et `timeoff.approve` au rôle Manager.
3. Employé : « Mes demandes » > « Nouvelle demande », période puis « Soumettre » ; le manager voit la notification et « À traiter (1) ».
4. Manager : ouvrir la demande, « Approuver » ; l'employé est notifié, la période apparaît dans la grille et le calendrier, et
   créer un shift ce jour-là échoue avec le message d'absence.
5. Employé : « Annuler la demande » ; la période se libère. Sur beta : ni menu, ni écran, ni absence.

Non rejoué à la main : couvert par les tests ci-dessus (écrans Livewire et grille Vue testés sous jsdom, pas en navigateur réel).

## Licence, mises à jour et administration (jalon 6a)

### Licence (auto-hébergé seulement)

La licence ne concerne que l'auto-hébergé **avec un serveur de licences configuré** (`KINTAI_LICENCE_URL`, https). En mode `saas`,
ou sans URL, elle est sans objet : aucun écran, aucun appel, aucun plafond (instance communautaire). Elle parle à
`LicenseManager-laravel` (`POST {url}/activate|validate|deactivate`, clé produit en `Authorization: Bearer`).

- Réglages : `KINTAI_LICENCE_URL`, `KINTAI_LICENCE_CLE_PRODUIT` (identifie le produit, comme dans le SDK du serveur),
  `KINTAI_LICENCE_CLE_PUBLIQUE_B64` (PEM RSA publique en base64), `KINTAI_LICENCE_PRODUIT` (slug, `kintai`),
  `KINTAI_LICENCE_EMETTEUR` (facultatif). La clé privée de signature ne quitte jamais le serveur de licences : rien ici ne la lit.
- État dans la base **centrale** (table `central_settings`, `App\Licence\ReglagesCentraux`) : clé, UUID d'instance, dernier jeton,
  refus, dernière erreur. Jamais dans la base d'une organisation.
- **Cache signé = le jeton JWT RS256 lui-même**, revérifié à chaque lecture (`VerificateurJeton`) : RS256 seulement, signature, `exp`
  (marge d'horloge de 5 min), `iat`, `product`, `iss` si réglé, et `instance_id` = cette installation (un jeton copié ailleurs ne vaut
  rien). Écrire en base ne permet donc pas de se donner des droits.
- États (`LicenceEtat`) : `inactive`, `gratuite`, `active`, `degradee`, `expiree`, `suspendue`, `revoquee`, `refusee`, `injoignable`.
  Un refus explicite du serveur (`valid:false`) retire les droits tout de suite. Serveur injoignable, clé produit refusée (401), réponse
  sans jeton ou jeton invalide : le **dernier jeton valide est gardé** (mode dégradé) ; le délai de grâce est la durée de vie du jeton
  (14 jours côté serveur). Passé ce délai, c'est le palier gratuit. Jamais de blocage des données.
- Palier gratuit (`kintai.licence.gratuit`, surchargeable par env) : 1 magasin, 15 utilisateurs actifs, 5 bundles actifs
  simultanément **au choix** (quota de nombre, `KINTAI_LICENCE_GRATUIT_BUNDLES_MAX`, pas une liste fixe). Une liste blanche
  facultative `KINTAI_LICENCE_GRATUIT_BUNDLES` (slugs séparés par des virgules) peut en plus restreindre les slugs ; vide = tous.
- Plafonds (`Quotas`) : `max_stores`, `max_employees` (utilisateurs actifs), `max_organizations` (lu et affiché, non appliqué : l'auto-hébergé est
  déjà limité à une organisation), `max_bundles` (bundles actifs simultanés ; palier gratuit : 5, licence payante : illimité sauf revendication) et `bundles` (liste de slugs ou `*`, licence payante). **Au dépassement, seules les créations sont refusées** (lecture
  seule pour la ressource) : l'existant n'est jamais masqué, désactivé ni supprimé. Un seul point d'application par ressource :
  événement `creating` de `Store` et `User`, et `BundleActivator::activer` (un bundle déjà actif le reste : seul un nouveau est refusé
  au plafond de bundles, jamais désactivé après un retour au gratuit). Les formulaires affichent le
  refus (`QuotaDepasse`).
- Vérification : `php artisan kintai:licence:verifier`, planifiée chaque jour. Écran `/administration/licence` (rôle global
  `admin.license`, 5 appels externes par minute et par utilisateur).

### Mises à jour (auto-hébergé seulement)

Code dans `App\Maj`. En SaaS : aucune mise à jour par l'interface (déploiement par l'exploitant), commandes et écran refusent.

- Source (`SourceReleases`) : liste des releases GitHub (`KINTAI_MAJ_DEPOT` = `propriétaire/dépôt`, ou `KINTAI_MAJ_URL` en https), tags
  semver, brouillons ignorés, préversions seulement avec `KINTAI_MAJ_PRERELEASES`. Convention d'assets, une seule définition
  (`Release::nomArchive()`) partagée avec le workflow : `Kintai-{version}.zip` et `Kintai-{version}.zip.sig`.
- **Signature Ed25519** (`VerificateurSignature`, `paragonie/sodium_compat` si l'extension sodium manque) : le message signé est
  `kintai|{version}|{sha256 de l'archive}`, ce qui interdit de rejouer une ancienne archive signée sous un autre numéro. La clé publique
  est **dans le code** (`App\Maj\ClePublique::BASE64`), pas dans l'environnement. **Elle est vide tant que le propriétaire n'a pas
  généré sa paire** (`php scripts/generate-release-keys.php`, qui n'écrit rien) : l'updater refuse alors de tourner. La clé secrète va
  uniquement dans le secret GitHub `KINTAI_RELEASE_SIGNING_KEY`. Une version non strictement supérieure à la version installée est refusée.
- Archive (`Archive`) : la signature est vérifiée **avant d'ouvrir** le zip. Tout est validé avant la moindre écriture, puis chaque entrée est copiée
  une à une : refus de `..`, `.`, segments vides, antislash, chemins absolus ou à lettre de lecteur, liens symboliques et fichiers
  spéciaux, `.env`, `.git`, bases SQLite, trop d'entrées, entrée ou total trop gros, taux de compression de bombe, fichiers indispensables
  absents. Jamais remplacés ni extraits : `storage/`, `bootstrap/cache`, `public/storage`, `public/hot`, `bundles/`.
- Pipeline (`Updater`, racine injectable) : verrou exclusif, téléchargement, signature, extraction en mise en scène sous
  `storage/app/maj/` (même volume pour `rename()`), cohérence version du code = version de la release, **maintenance**, sauvegarde des
  bases (SQLite : copie des fichiers central et organisations ; **MySQL/MariaDB : `mysqldump`/`mysql` si présents, sinon mise à jour
  refusée ; non testé contre un vrai serveur**), échange du code par `rename()` en gardant l'ancien dans `ancien/`, migrations
  (`migrate --force` puis `kintai:tenants:migrate`) **dans un sous-processus** (le processus courant a l'ancien code en mémoire).
  Puis `queue:restart` (au mieux : un `queue:work` déjà lancé garde l'ancien code ; un échec ici n'annule rien).
  Au moindre échec : code et bases restaurés, maintenance levée (`finally`), statut `echouee`. Un retour arrière lui-même incomplet
  garde le site en maintenance et le dit. L'ancienne version et les bases de la dernière mise à jour réussie sont gardées
  (`KINTAI_MAJ_CONSERVER`, 2 par défaut).
- La planification de `kintai:maj:appliquer` ne s'exécute qu'en auto-hébergé ; sans l'option `--maintenant`, la commande est silencieuse hors auto-hébergé
  et ne construit pas l'updater (donc pas de sauvegarde ni de requête chaque minute).
- Déclenchement : l'écran `/administration/mises-a-jour` (rôle global `admin.updates`) **demande** seulement ; `kintai:maj:appliquer`
  (planifiée chaque minute, sans effet sans demande) applique, `--maintenant` depuis un terminal. `kintai:maj:verifier` détecte chaque
  jour ; `KINTAI_MAJ_AUTO=true` transforme la détection en demande. Il faut donc le planificateur (`* * * * * php artisan schedule:run`).
  La release est relue à la source au moment d'appliquer : la demande ne porte qu'un numéro de version.
- Limite connue : pendant l'échange, le processus garde l'ancien code mais lirait un `vendor` neuf ; on n'y charge donc plus de nouvelle
  classe (exécuteur et maintenance construits d'avance, `php -v` préalable, état écrit seulement au début et à la fin). Non essayé
  avec un vrai `vendor` sous Windows (verrous de fichiers possibles).

#### Publier une version

1. Une fois : `php scripts/generate-release-keys.php` ; coller la clé publique dans `App\Maj\ClePublique::BASE64` (puis publier une
   version qui la contient : les installations existantes devront l'avoir reçue avant de pouvoir vérifier) ; enregistrer la clé secrète dans le
   secret GitHub `KINTAI_RELEASE_SIGNING_KEY`, puis l'effacer du terminal.
2. Mettre `config/kintai.php` `version` à la nouvelle version (le workflow le vérifie par `scripts/release-version.php`, sans charger Laravel), pousser le tag `vX.Y.Z` (ou lancer le workflow à la
   main). `.github/workflows/release.yml` teste, construit les assets, installe `vendor` sans dev, fabrique l'archive
   (`scripts/build-release.php`, mêmes exclusions que l'updater), la signe (`scripts/sign-release.php`, clé lue dans l'environnement, jamais
   affichée) et crée la release **en brouillon**. Relire puis publier à la main.

### Administration

- Permissions `admin.bundles`, `admin.license`, `admin.updates` (catégorie `admin`), accordées au rôle propriétaire par migration tenant ;
  **rôle global exigé** (une permission limitée à un magasin ne suffit pas).
- Accueil `/administration` (`MenuAdministration`) : tâches regroupées (Équipe, Organisation, Extensions, Système) selon les droits ; le menu principal ne
  garde que l'usage quotidien et un lien « Administration » (les types de shift y exigent `shift_types.manage` ; la liste reste lisible aux
  employés par son adresse).
- Bundles `/administration/bundles` : liste (état, confiance, avertissements : non chargé, tiers, licence, activation orpheline),
  activation et désactivation **pour l'organisation courante seulement** (`tenant()`, jamais un identifiant venu du client), slug validé.
  Point d'extension `Kintai\Contract\Administration\ActionsAdminBundles` (nouvelle classe du contrat, `ContractVersion::REVISION` inchangée :
  elle concerne les bundles) : un gestionnaire optionnel y ajoute ses boutons (`ActionAdmin`) depuis son fournisseur de services ; le noyau ne le connaît pas.
- **Super-admin SaaS** (hors des organisations) : identité centrale (`super_admins`, garde `super_admin`), routes `super-admin/*` sans
  `ResolveOrganization` mais derrière `EspaceCentral` (mode `saas` et domaine de `KINTAI_CENTRAL_DOMAINS`, 404 ailleurs ; listées dans
  `RouteGuardTest`), session centrale avec cookie propre (`…_super_admin`) et table propre (`super_admin_sessions` : la table `sessions` n'existe que dans les bases des organisations), contrôleurs Blade sans Livewire
  (les endpoints Livewire sont des routes d'organisation). Fonctions : lister, créer (avec le premier propriétaire, qui reçoit un lien pour
  choisir son mot de passe), suspendre (page de confirmation puis action) et réactiver. Aucune suppression. Premier compte :
  `php artisan kintai:super-admin:creer {email}` (mot de passe en invite masquée).
- Piège : `StoresTenancyBootstrapper` oublie le Store de session à chaque `run()`. Dans une requête centrale qui crée une organisation, le
  message flash serait perdu : le résultat passe donc dans l'adresse (identifiant relu en base à l'affichage).
- Tests d'autorisation : invité, employé, manager d'un magasin, propriétaire, compte d'une autre organisation, session centrale
  présentée à une organisation, compte désactivé, mauvais domaine, mauvais mode, identifiants forgés (slug, organisation inconnue). La
  protection CSRF est coupée par Laravel pendant les tests : non vérifiée automatiquement.

### Parcours manuel du jalon 6a

Non rejoué à la main (couvert par les tests ci-dessus) :

1. Auto-hébergé, `KINTAI_LICENCE_URL` et clés réglés : `/administration/licence`, activer une clé, vérifier le palier ; créer un magasin
   au-delà du plafond : refusé, l'existant reste visible.
2. Couper le réseau puis `php artisan kintai:licence:verifier` : état « mode dégradé », droits conservés.
3. `/administration/bundles` : activer, désactiver le bundle d'exemple ; `/administration/mises-a-jour` : rechercher, demander, puis
   `php artisan kintai:maj:appliquer --maintenant` sur une release signée de test.
4. SaaS : `php artisan kintai:super-admin:creer root@exemple.test`, ouvrir `/super-admin/connexion` sur le domaine central, créer
   une organisation, la suspendre puis la réactiver.

## Finitions de la v1 (jalon 6b)

### API REST et webhooks

- Pas de Sanctum : `api_tokens` est une table **tenant** (isolation structurelle). Jeton `kt_<id>.<secret>`, sha256 stocké, comparé
  par `hash_equals` après recherche par identifiant. Garde `api` (`Auth::viaRequest('jeton')`) : `$request->user()` et le middleware
  `permission:` marchent tels quels ; les droits sont relus à chaque requête, jamais copiés sur le jeton. Les routes (`routes/api.php`)
  passent par `ResolveOrganization` **explicitement** (le groupe `api` ne l'a pas : `RouteGuardTest` le vérifie), puis `auth:api`,
  `throttle:api` (par organisation et par jeton) et `jeton.ecriture` (refus d'écriture d'un jeton en lecture seule).
- Les écritures passent par les services existants (`ShiftWriter`, `MoteurDemandes`) : jamais de logique d'autorisation dupliquée.
  Visibilité par `Permissions::storeIdsFor`; une ressource hors périmètre répond 404.
- Webhooks : `App\Webhooks\Webhooks::emettre()` (offert aux bundles) crée une livraison par abonné puis `EnvoyerWebhook`
  (`RequiresTenant`, 3 tentatives). Le corps JSON est figé à l'émission (la signature en dépend). SSRF (`CibleWebhook`) : SaaS = `https`
  et adresses publiques (toutes les adresses résolues, adresse contrôlée = adresse utilisée via `CURLOPT_RESOLVE`) ; auto-hébergé = réseau
  local autorisé (décision de l'administrateur). Le secret est chiffré (cast `encrypted`) : changer `APP_KEY` le rend illisible.
- Contrat, révision 2 : `routesApi()` (préfixe `/api/v1/extensions/<slug>`, middlewares ajoutés par le chargeur) et `evenementsWebhook()`.
- Contrat, révision 3 : `fournisseursPointages()`, `fournisseursVentes()`, `tachesCron()` (exécuteur `App\Plugins\ExecuteurCron`, commande `kintai:bundles:cron` chaque minute), `sectionsProfil()`, `fonctionsMagasin()` et les événements `EmployeCree`, `ShiftEnregistre`, `ShiftOuvertClos` ; voir `docs/creer-un-bundle.md`.
- Contrat, révision 4 : `typesNotification()` (registre `App\Notifications\TypesNotification`, clés `<slug>:<cle>` sans point car elles servent de chemin Livewire et tiennent dans `notification_preferences.cle`, 60 caractères), façades résolues par le conteneur et liées dans `AppServiceProvider` : `Kintai\Contract\Notifications\Notificateur` (`App\Notifications\NotificateurBundles` : garde de tenant, type d'un bundle actif seulement, chemin relatif seulement) et `Kintai\Contract\Shifts\EcritureShifts` (`App\Services\Shifts\EcritureShiftsNoyau`, délègue à `ShiftWriter`, exceptions traduites en `EcritureRefusee`), événement `Evenements\DemandeModifiee` (émis par `MoteurDemandes::annoncer`, après `DemandeChangee`, dans son propre `try`), interfaces optionnelles `Demandes\DestinatairesSupplementaires` (lue par `NotifierChangement`, type du noyau `DemandeConcernee`) et `Demandes\RefusDelegue` (lue par `MoteurDemandes::voir()`, `actions()` et `decider()` pour « refusé » seulement). `NotificationKintai::$type` vaut `TypeNotification|string` (valeur du noyau ou `<slug>:<cle>`), lu par `cle()` : un e-mail déjà en file avec l'ancienne forme (énumération) reste lisible. Voir `docs/creer-un-bundle.md`.
- Contrat, révision 5 : service `Kintai\Contract\Salaires\CalculCout` (lié à `App\Services\Shifts\CalculCoutNoyau` dans `AppServiceProvider`), voir « Coût de shift ». Comme `EcritureShifts` (révision 4), un service ne se détecte pas au chargement : un bundle qui l'utilise sans déclarer `contrat_revision` 5 n'est pas refusé.
- Contrat, révision 6 (ajouts compatibles, voir `docs/creer-un-bundle.md`) : `EcritureShifts::echanger` (`ShiftWriter::echanger` : une transaction, verrous des deux employés dans l'ordre des identifiants, relecture sous verrou, chevauchement sur l'état final en ignorant l'autre shift de l'échange ; journal, webhook et `ShiftEnregistre` dans `DB::afterCommit`, donc après le commit de l'appelant s'il y en a un), `Droits\DroitsMagasin` (`App\Auth\DroitsMagasinNoyau`, délègue à `Permissions` après avoir relu l'utilisateur actif dans l'organisation ; inconnu = `[]`, jamais `null`) et `Demandes\ClotureDemandes` (`App\Demandes\ClotureDemandesNoyau` : `MoteurDemandes::actions()` vérifie `refuser` sur toutes les demandes visées avant d'en refuser une, puis `refuser()` une à une ; exceptions `ClotureRefusee`). Les bundles notebook, messaging, timeclock, shift-claim et rapports-rh lisent encore `role_assignments` / `role_permissions` : migration dans leurs dépôts, pas ici. Non fait : contrat d'écriture de comptes, service e-mail/PDF, service de fichiers, `fonctionsMagasin`.
- Écrans : un jeton ou un secret affiché une fois passe par une propriété `#[Locked]` du composant, effacée à l'action suivante.

### PWA

`PwaController` sert `/manifest.webmanifest`, `/sw.js` et `/hors-ligne`. Le modèle `resources/pwa/sw.js` reçoit le nom du cache
(version du noyau + empreinte de `public/build/manifest.json`, donc automatique) et la liste des assets de build. Le worker ne
met **jamais** en cache de HTML d'application, d'API ni de réponse Livewire (navigation : réseau, secours = page hors ligne
publique). Enregistrement par `resources/js/pwa.js` (balise `<meta name="kintai-sw">`), sans script inline.

### Journal d'activité

- Table tenant `activity_logs` (sans clé étrangère : l'historique survit à la suppression d'un magasin ou d'un utilisateur). Écriture par `App\Activite\Journal::enregistrer(action, acteur, sujet, storeId, meta)` (acteur toujours passé par l'appelant : la garde `api` n'est pas la garde par défaut ; sans effet hors organisation ; ne lève jamais). Noms d'actions : `App\Activite\Actions` (seule source : filtres, API, traductions `activity.action.<nom>`).
- Points d'écriture : `ShiftWriter` (un seul point : écrans, API, import), `Login`, `Users\Form` (après la transaction), `Stores\Form`/`Index`, `Roles\Form`/`Index`, `RoleAssigner` (seulement un vrai changement). L'import Excel de shifts inscrit `Actions::IMPORT_TERMINE` à la confirmation (décomptes créés/réaffectés/ignorés, aucun nom). Pour journaliser un réglage, appeler `Journal` avec `Actions::REGLAGES_MODIFIES` (déclarée, pas encore branchée).
- Règles de contenu : métadonnées scalaires courtes ; clés évoquant un secret ou des notes écartées ; champs modifiés par nom, jamais par valeur ; échec de connexion sans l'identifiant saisi (un mot de passe peut y être tapé) ; IP seulement pour `auth.*`.
- Lecture : `admin.activity` en rôle **global** (écran `/administration/journal`, `GET /api/v1/activity`). Le middleware `permission:` accepte un rôle limité à un magasin : le contrôleur de l'API et le composant revérifient donc `Permissions::allows` sans magasin. Filtres communs : scope `ActivityLog::filtres` (valeur invalide = aucun filtre).
- Rétention : `kintai:activite:purger` (planifiée à 03:10, boucle sur chaque organisation comme `kintai:tenants:migrate`), `KINTAI_ACTIVITE_RETENTION_JOURS` (365, 0 = tout garder) ou `--jours=`. Une purge qui supprime des lignes s'inscrit au journal (`activity.purged`). Le planificateur (`schedule:run`) doit tourner.

### Sauvegardes

`Sauvegardes` (service) réutilise `FabriqueSauvegarde`/`SauvegardeBase` de la mise à jour. Dossier = chemin absolu
(`kintai.sauvegardes.dossier`), **jamais** le disque `local`, déraciné par organisation pendant une requête d'organisation. L'archive
contient toutes les organisations : écran et téléchargement répondent 404 en SaaS. L'endpoint cron (`routes/api.php`) est une route
centrale (listée dans `RouteGuardTest`), Bearer seulement. Limite : en SQLite la copie se fait fichier par fichier, sans arrêt
de l'application (sauvegarde cohérente hors écriture concurrente) ; MySQL passe par `mysqldump` (non testé contre un vrai serveur).

### Réglages d'instance

`App\Reglages\ReglagesInstance` lit et écrit la table tenant `settings` (clés `instance.*`, `maintenance.*`, `mail.*`) ;
à distinguer de `ReglagesCentraux` (base centrale). Écran `App\Livewire\Admin\Reglages` (onglets par `?onglet=`, liens sans
JavaScript), permission `admin.settings` (rôle global, migration d'octroi au propriétaire).

- Nom : colonne `organizations.nom`, affiché dans l'en-tête. Langue : `SetLocale` la lit avant les préférences de l'utilisateur.
  Fuseau : seulement la valeur proposée à la création d'un magasin (`Stores\Form`) ; le fuseau reste porté par chaque magasin.
- Maintenance : middleware `MaintenanceOrganisation` (groupe `web` et `maintenance:api` sur l'API v1). Exemptés : les détenteurs
  de `admin.settings` ; les invités gardent connexion et Livewire ; un utilisateur connecté sans le droit est déconnecté. Sans lien
  avec `ModeMaintenance` (mises à jour, `artisan down`, toute l'installation).
- E-mail : `ReglagesMailBootstrapper` (bootstrapper de tenancy) appelle `ConfigMail`, qui superpose expéditeur et SMTP de
  l'organisation à la configuration de l'installation (`kintai.mail_defaut`, capturée au démarrage) et la restaure à la sortie du
  tenant. SMTP par organisation : **auto-hébergé seulement** (en SaaS l'hôte serait un vecteur SSRF). Mot de passe chiffré (`Crypt`, `APP_KEY`),
  jamais relu dans le composant ni journalisé. Test d'envoi : adresse de l'utilisateur connecté uniquement, 5 par minute.

### Installateur

`public/install.php` n'est qu'une enveloppe de `App\Install\Page` (sans Laravel : il n'est pas encore configuré). Verrou
(`Verrou`) : installé = `storage/installed.lock` **ou** `.env` avec `APP_KEY`, sauf `storage/install.pending` (reprise). `FichierEnv`
valide et protège chaque valeur (relue à l'identique par dotenv, saut de ligne refusé). Les règles du mot de passe reproduisent
`Password::defaults()` (test de parité). L'application est démarrée **après** l'écriture du `.env` (`Page::__construct`, `$demarrer`).
Tests : aucun accès au vrai `.env` (racine factice `CreeBaseInstallation`).

### Tableau de bord

`App\Dashboard\TableauDeBord` : shifts du jour (jour **local de chaque magasin**, `SemaineMagasin`), demandes à traiter
(`MoteurDemandes`), absences du jour (`Absences`). Sans `shifts.view`, un utilisateur ne voit que ses propres shifts.

## Logs et CI

- Dette « logs partagés » : le fichier de logs est commun à toutes les organisations. `ResolveOrganization` ajoute
  `organization` au `Context` de Laravel (nettoyé en fin de requête) pour tracer l'organisation, mais les logs
  ne sont ni séparés ni filtrés par organisation (l'isolation des fichiers ne touche pas `storage_path()`).
- La CI ne teste que SQLite. Prévoir un job MySQL (une base par organisation, droit `CREATE DATABASE`) avant la
  mise en production SaaS.

## Apparence : palette et menu principal

- Écran `/administration/apparence` (`ApparenceController`, formulaires sans JavaScript), permission `admin.appearance` : rôle global exigé (revérifié dans le contrôleur), donnée au rôle owner par migration. Entrée « Apparence » du groupe Organisation de `MenuAdministration`.
- Stockage : table tenant `settings` (clés `appearance.palette`, `appearance.nav_order`, `appearance.nav_hidden`) via `App\Apparence\ReglagesApparence`, donc isolé par organisation.
- Palette (`App\Apparence\Palette`) : deux accents (clair, sombre), uniquement `#rrggbb` (`Contraste::estHex`), contraste WCAG ≥ 4,5 contre les trois fonds de `tokens.css` du thème concerné. Validé à l'écriture et revalidé à la lecture (une valeur corrompue en base est ignorée). Le CSS est du texte constant autour des valeurs validées, émis par le layout dans `<style nonce="{{ csp_nonce() }}">` après la feuille Vite (la CSP `style-src` n'a pas `unsafe-inline`) ; il surcharge `--color-primary`, `--color-focus` et `--color-primary-contrast` (clair, sombre automatique, sombre forcé, impression). Si les fonds de `tokens.css` changent, mettre à jour `Palette::FONDS_*`. L'aperçu est un GET (`?apercu=1&clair=…&sombre=…`) qui applique la palette à la page seulement si elle est valide ; aucun changement de `resources/css`, donc pas de rebuild.
- Menu (`App\Apparence\MenuPrincipal`) : le layout n'affiche que `pour($user)` : entrées permises (mêmes règles qu'avant), puis ordre et masquage de l'organisation. Clés : `planning`, `shifts`, `availabilities`, `requests`, `pending`, `notifications`, `admin`, et `bundle.{slug}.{route}` pour les bundles. Une entrée nouvelle (absente de l'ordre enregistré) passe après les autres. Masquer ne touche jamais aux routes ni aux permissions. Entrées obligatoires : `MenuPrincipal::OBLIGATOIRES` (`admin`), pour qu'on puisse toujours rouvrir ce réglage.
