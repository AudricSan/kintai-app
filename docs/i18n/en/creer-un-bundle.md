🌐 Source of truth: the French version ([docs/creer-un-bundle.md](../../creer-un-bundle.md)).

# Creating a bundle

A bundle is a PHP folder that adds features to Kintai without touching the core: pages, menu, permissions, dashboard widgets, request types, absences, tables, API routes, webhook events. There is **only one contract**, versioned (`Kintai\Contract`), and it is all the core guarantees to bundles.

A complete, commented example is in `bundles-exemple/exemple/` (a notebook per organization).

## Structure

```
mon-bundle/
  bundle.json
  routes.php                  pages web (optionnel)
  routes-api.php              routes d'API REST (optionnel, révision 2)
  src/MonBundle.php           classe qui étend Kintai\Contract\Bundle
  resources/views/            vues (espace de noms = slug)
  lang/{fr,en,ja}.json        traductions
  database/migrations/        migrations par organisation
```

## bundle.json

```json
{
    "slug": "mon-bundle",
    "nom": "Mon bundle",
    "version": "1.0.0",
    "noyau_min": "0.0.1",
    "auteur": "Moi",
    "confiance": "tiers",
    "classe": "Kintai\\Bundles\\MonBundle\\MonBundle",
    "autoload": { "Kintai\\Bundles\\MonBundle\\": "src/" },
    "contrat": 1,
    "contrat_revision": 2
}
```

- `slug`: lowercase letters, digits and hyphens, 2 to 40 characters. It prefixes everything the bundle declares (routes, permissions, tables, events).
- `contrat_revision`: declare it as soon as you use an addition to the contract (request types and absences: 1; API routes and webhooks: 2; clock-ins, sales, cron tasks, profile sections and store features: 3; notifications, shift writing, extra recipients and delegated refusal: 4; shift costs `CalculCout`: 5; shift swaps, per-store rights `DroitsMagasin` and request closing `ClotureDemandes`: 6). The core rejects a bundle that requires a revision it does not know; a bundle that declares none is never affected by additions.
- `confiance` is **informational**: the actual level (official, validated, third-party) is decided by the server configuration (`KINTAI_PLUGINS_OFFICIELS`, `KINTAI_PLUGINS_VALIDES`), never by the bundle. In SaaS, only official or validated bundles are loaded; when self-hosted, every bundle present is loaded, under the administrator's responsibility.

## The bundle class

All methods are optional; declare only what you provide. Declarations are read once at startup: no side effects inside them. What is declared only takes effect, for an organization, when the bundle is **enabled** there (Administration > Bundles screen).

| Method | Purpose |
|---|---|
| `routes()` | web pages, prefix `/extensions/<slug>`, names `bundle.<slug>.*`, middlewares `web`, `auth` and `bundle` |
| `routesApi()` | REST API routes, prefix `/api/v1/extensions/<slug>`, names `api.v1.bundle.<slug>.*`, Bearer token, rate limit, write refusal for a read-only token, 404 if the bundle is inactive (revision 2) |
| `vues()`, `langues()` | view and translation folders |
| `migrations()` | per-organization migrations (files prefixed with the slug, checked at load time) |
| `permissions()` | category => actions; the category is the slug (`-` becomes `_`) or starts with `<slug>_` |
| `navigation()` | main menu entries (translated label, route, permission, order) |
| `widgets()` | dashboard widgets (view, permission, order, data) |
| `ecouteurs()` | event class => listeners (`handle` method); run only where the bundle is active |
| `typesDeDemande()` | request types handled by the core's request engine (statuses, approval, notifications) |
| `fournisseursAbsences()` | absences read by the planning, the dashboard and shift creation |
| `evenementsWebhook()` | names of the webhook events the bundle emits, `<slug>.<evenement>` (revision 2) |
| `fournisseursPointages()`, `fournisseursVentes()` | clock-in and sales sources read by the core (revision 3) |
| `tachesCron()` | periodic tasks run for every organization where the bundle is enabled (revision 3) |
| `sectionsProfil()`, `fonctionsMagasin()` | employee profile sections and store features, filtered by activation and permission (revision 3) |
| `typesNotification()` | notification types the user can configure, usable with the `Notificateur` facade (revision 4) |

### Contract revision 3

Compatible additions, all optional (default `[]`): a bundle that declares none of them is never affected. A bundle that declares any **must** set `"contrat_revision": 3`; a bundle that requires a higher revision (5...) is refused at load time with a clear message.

- **Providers**: `FournisseurPointages::pointagesDu(int $magasinId, CarbonInterface $du, CarbonInterface $au)` returns `Pointage` objects; `FournisseurVentes::ventesDu(int $magasinId, CarbonInterface $jour)` returns `Vente` objects. The core aggregates them (`App\Pointage\Pointages`, `App\Ventes\Ventes`): no provider means an empty list; a provider that throws is logged and skipped, the others still answer.
- **Cron tasks**: `TacheCron` (`cle()`, `frequence()` = five-field cron expression, `executer(TenantContext $tenant)`). The `kintai:bundles:cron` command, scheduled every minute, runs each due task for every active organization where the bundle is enabled (the organization is already initialized during `executer()`). A failure on one organization is logged and does not stop the others; tasks must be idempotent. The Laravel scheduler must be running (`php artisan schedule:run` every minute).
- **Profile sections**: `SectionProfil` (`cle()`, `vue()`, `permission()`), exposed by `BundleSurface::sectionsProfilPour($user)` as `<slug>::<view>`.
- **Store features**: `FonctionMagasin` (`cle()`, `libelle()` translated with `__()`, `permission()`), exposed by `BundleSurface::fonctionsMagasinPour($user)`.
- **Core events**, listened to through `ecouteurs()` (classes in `Kintai\Contract\Evenements`): `EmployeCree` (an employee was created, `utilisateurId`), `ShiftEnregistre` (a shift was created or updated by `ShiftWriter`, so screens, API and import; `shiftId`, `utilisateurId`, `magasinId`, `creation`), `ShiftOuvertClos` (class only: the core has no open shifts, the bundle that owns them emits it). A listener only runs for an organization where the bundle is active; its failure never interrupts the core operation.

### Contract revision 4

Compatible additions, all optional: a bundle that declares none of them is never affected. A bundle that declares any (notification types, or a request type implementing `DestinatairesSupplementaires` or `RefusDelegue`) **must** set `"contrat_revision": 4`; a bundle that requires a revision higher than the core's is refused at load time (the message is in French, e.g. « Révision 6 du contrat non prise en charge (maximum : 5) »). The services below are resolved from the container (`app(Interface::class)`): a bundle never imports an `App\` class.

- **Notification types**: `Bundle::typesNotification()` returns `Kintai\Contract\Notifications\TypeDeNotification` objects (`cle()`: `^[a-z][a-z0-9_]*$`, `libelle()`: language key). The type shows up in the user's preferences (in-app and e-mail channels) while the bundle is active; its global identifier is `<slug>:<cle>`.
- **Notifying specific recipients**: `Kintai\Contract\Notifications\Notificateur`:

  ```php
  app(Notificateur::class)->envoyer(array $destinataires, string $type, string $titre, array $params, string $chemin): int
  ```

  `$destinataires`: user ids; `$type`: global identifier of a type declared by an active bundle (`mybundle:avis`); `$titre`: language key of the message (`xxx_cle` parameters are translated, rendered in the reader's language); `$chemin`: relative URL starting with `/` (never `//`, never an absolute URL). The core honours each recipient's preferences and channels, skips disabled accounts, looks recipients up in the current organization only (an id from another organization is ignored) and returns the number of recipients notified. Exceptions: `LogicException` outside an organization, `InvalidArgumentException` for an unknown type (or one of an inactive bundle, or a core type) or an invalid path. The core does **not** require the type to belong to the calling bundle: any type of an active bundle is accepted (bundles are trusted code).
- **`Evenements\DemandeModifiee` event** (through `ecouteurs()`): a request is created or changes status, for **all** types (filter on `$type`). Fields: `demandeId`, `type` (`<slug>.<cle>`), `ancien` (`?Statut`, null on creation), `nouveau`, `acteurId`, `demandeurId`, `magasinId`. Emitted after the transaction, in addition to the core's internal event; a listener failure is logged and cancels nothing.
- **Writing shifts**: `Kintai\Contract\Shifts\EcritureShifts` (`app(EcritureShifts::class)`), which goes through the core's single write point (actor's rights on the store, validation, overlaps, blocking absences, activity log, webhook, `ShiftEnregistre` event):
  - `creer(int $acteurId, array $donnees): int` (the shift id);
  - `modifier(int $acteurId, int $shiftId, array $donnees): void` (omitted keys keep their value);
  - `reassigner(int $acteurId, int $shiftId, int $utilisateurId): void`;
  - `supprimer(int $acteurId, int $shiftId): void`.

  `$donnees`: `store_id`, `user_id`, `date` (Y-m-d, local day of the start), `heure_debut`, `heure_fin` (H:i, store time), and optional `shift_type_id`, `pause_minutes`, `notes`. Any refusal throws `EcritureRefusee` (`nonAutorise` true when the actor lacks the right or does not exist, otherwise `erreurs`: field => message). The actor must be an active user of the current organization.
- **Extra recipients** (optional for a request type): the type also implements `Demandes\DestinatairesSupplementaires` (`destinatairesSupplementaires(DemandeVue $demande, Statut $nouveau): array` of ids). The core notifies those users (core type "Request that concerns me") on every non-draft change, skipping the requester, the actor, approvers already notified and inactive accounts. Typically: the colleague in a shift swap.
- **Delegated refusal** (optional): the type also implements `Demandes\RefusDelegue` (`peutRefuser(DemandeVue $demande, int $acteurId): bool`). A user designated this way, without approval permission, can see the request (unless it is a draft) and **refuse** it while it is pending; they can neither approve nor cancel it, and the requester cannot be their own delegate. Limitation: the request does not appear in their "To handle" list (they reach it through the notification link).

### Contract revision 5

Compatible addition: a service, nothing to declare in `Bundle`. A bundle that uses it **must** set `"contrat_revision": 5`; a bundle that requires a revision the core does not know is refused at load time.

- **Shift costs**: `Kintai\Contract\Salaires\CalculCout` (`app(CalculCout::class)`), the only source of cost calculation (employee rates with effective-date history, per-shift-type rates, the organization's night and holiday premiums, per-shift adjustment). A payroll report bundle uses it and never recomputes the cost:
  - `devise(): string` (ISO code of the instance-wide currency, "JPY"; each store has its own currency, see `par_devise`);
  - `coutShift(int $acteurId, int $shiftId): ?int`: integer amount (rounded half up), or `null` when the shift has no applicable rate;
  - `coutPeriode(int $acteurId, string $du, string $au, ?int $employeId = null, ?int $magasinId = null): array`: shifts whose local start day is between `$du` and `$au` (Y-m-d, inclusive); returns `['devise', 'total', 'par_employe' (id => amount), 'par_magasin' (id => amount), 'sans_taux' (number of shifts without a rate, excluded from totals), 'par_devise' ({ ISO code => `['total', 'par_employe', 'par_magasin']` }, sorted by code)]`. `devise` is the currency of the amounts when it is the only one in the result, otherwise the instance-wide currency: with several currencies, `total` and `par_employe` add different currencies together, so read `par_devise`.

  The actor is an active user of the current organization holding `salaries.view` on the shift's store; over a period, only the stores where they hold it are counted (none: totals are 0). Any refusal throws `Kintai\Contract\Salaires\CalculRefuse` (`nonAutorise` is true when the right is missing or the actor is unknown; otherwise shift not found or invalid period).

### Contract revision 6

Compatible additions: services, nothing to declare in `Bundle`. A bundle that uses them **must** set `"contrat_revision": 6`; a bundle that requires revision 7 or higher is refused at load time (the message is in French: « Révision 7 du contrat non prise en charge (maximum : 6) »). None depends on `App\…`: a bundle never imports a core class.

- **Shift swap**: `EcritureShifts::echanger(int $acteurId, int $shiftIdA, int $shiftIdB): void` swaps the employees of two shifts in a single transaction (all or nothing). Same checks as `reassigner`: the actor's `shifts.update` right on the store of **each** shift, active employee assigned to the destination store, blocking absences. Overlap is evaluated on the **final state**: two shifts that overlap on the same day can be swapped, whereas a two-step reassignment fails. The activity log (`shift.updated`, one per shift), the `shift.updated` webhook and the `ShiftEnregistre` event (creation false) are sent **after** the transaction commits (even when nested in the caller's) and never if the swap is refused. It is also refused (`EcritureRefusee`) if both identifiers are equal, a shift is not found, or both shifts already have the same employee.
- **Per-store rights**: `Kintai\Contract\Droits\DroitsMagasin` (`app(DroitsMagasin::class)`), computed by the core (global or store-specific roles; keys of an inactive bundle grant nothing):
  - `peut(int $utilisateurId, string $cle, ?int $storeId = null): bool`: without `$storeId`, only a **global** role counts;
  - `magasinsPour(int $utilisateurId, string $cle): ?array`: `null` = the whole organization, otherwise the list of store ids (possibly empty).

  Only an **active user of the current organization** has rights: unknown, inactive, from another organization, or outside any organization, `peut()` is `false` and `magasinsPour()` an empty list (never `null`). Bundles that currently read `role_assignments` / `role_permissions` from the database (notebook, messaging, time clock, open-shift claims, HR reports) should use this service; their migration happens in their own repositories.
- **Closing requests**: `Kintai\Contract\Demandes\ClotureDemandes` (`app(ClotureDemandes::class)`): `clore(int $acteurId, string $typeId, string $cleDonnee, int|string $valeur, ?int $sauf = null, ?string $commentaire = null): int` refuses, through the request engine (history, notifications, `DemandeModifiee` event, delegated refusal), every `en_attente` request of the type whose `donnees[$cleDonnee]` equals `$valeur` (text comparison), except request `$sauf`, in the current organization, and returns the number closed. Typically: an open shift is filled, the other applications are closed. **Rights** are the engine's, per request: the actor (an active user) must hold the type's approval permission on the request's store, or be the delegate designated by `RefusDelegue`, and is never the requester. Rights are checked on **all** targeted requests before any is closed: otherwise nothing is closed and `ClotureRefusee` (`nonAutorise` true) is thrown. Same exception, `nonAutorise` false, if the type is unavailable. A request decided in the meantime is skipped.

### Permissions and security

- A bundle **never bypasses** RBAC: protect its routes with `permission:<cle>` and re-check per store in components (`Permissions::allows($user, $cle, $storeId)`).
- In API routes, the user is `$request->user()` (the token's user); their rights are re-read on every request.
- A request type can only reference permissions from the core or from its own bundle.
- The CSP forbids `style=""`, `onclick=` and any script without a nonce: an inline script is written as `<script nonce="{{ csp_nonce() }}">`.
- Texts go through `__('cle')` with `fr.json`, `en.json` and `ja.json` files.

### Bundle webhooks

```php
public function evenementsWebhook(): array
{
    return ['mon-bundle.note_creee'];
}

// Dans le code du bundle, après l'écriture :
app(\App\Webhooks\Webhooks::class)->emettre('mon-bundle.note_creee', ['id' => $note->id]);
```

The event appears in the **Administration > Webhooks** screen as long as the bundle is active. Emission is asynchronous, signed, and never makes the write that triggers it fail (see [api-v1.md](api-v1.md)).

### Bundle tables

Migrations run in the database of **each organization** where the bundle is enabled. Name files `AAAA_MM_JJ_HHMMSS_<slug>_....php` (slug hyphens replaced by `_`; checked at load time) and prefix tables with the slug (`<slug>_notes`). A rollback destroys data: plan an export before disabling.

## Distribution

- A bundle is dropped into `storage/bundles/<slug>/` (configurable folder: `KINTAI_BUNDLES_PATH`) or installed from an optional manager, `kintai/bundle-manager`, which adds a marketplace and installation to the bundles screen through the extension point `Kintai\Contract\Administration\ActionsAdminBundles`. The core does not depend on it.
- The license can restrict the allowed bundles (`bundles` in the license token, or an optional allowlist on the free tier); the free tier additionally caps usage at 5 active bundles of your choice.
- Version the bundle with semver and keep `noyau_min` up to date; the core rejects an incompatible bundle.

## Testing a bundle

The core's tests show how a temporary bundle is loaded (`tests/Concerns/ChargeBundles.php`): create a folder, load it with `BundleLoader::chargerUn()`, enable it with `BundleActivator`, then call the routes with the real guarantees (token, permissions, per-organization isolation).
