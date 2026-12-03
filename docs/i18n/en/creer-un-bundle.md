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
- `contrat_revision`: declare it as soon as you use an addition to the contract (request types and absences: 1; API routes and webhooks: 2; clock-ins, sales, cron tasks, profile sections and store features: 3). The core rejects a bundle that requires a revision it does not know; a bundle that declares none is never affected by additions.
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

### Contract revision 3

Compatible additions, all optional (default `[]`): a bundle that declares none of them is never affected. A bundle that declares any **must** set `"contrat_revision": 3`; a bundle that requires a higher revision (4...) is refused at load time with a clear message.

- **Providers**: `FournisseurPointages::pointagesDu(int $magasinId, CarbonInterface $du, CarbonInterface $au)` returns `Pointage` objects; `FournisseurVentes::ventesDu(int $magasinId, CarbonInterface $jour)` returns `Vente` objects. The core aggregates them (`App\Pointage\Pointages`, `App\Ventes\Ventes`): no provider means an empty list; a provider that throws is logged and skipped, the others still answer.
- **Cron tasks**: `TacheCron` (`cle()`, `frequence()` = five-field cron expression, `executer(TenantContext $tenant)`). The `kintai:bundles:cron` command, scheduled every minute, runs each due task for every active organization where the bundle is enabled (the organization is already initialized during `executer()`). A failure on one organization is logged and does not stop the others; tasks must be idempotent. The Laravel scheduler must be running (`php artisan schedule:run` every minute).
- **Profile sections**: `SectionProfil` (`cle()`, `vue()`, `permission()`), exposed by `BundleSurface::sectionsProfilPour($user)` as `<slug>::<view>`.
- **Store features**: `FonctionMagasin` (`cle()`, `libelle()` translated with `__()`, `permission()`), exposed by `BundleSurface::fonctionsMagasinPour($user)`.
- **Core events**, listened to through `ecouteurs()` (classes in `Kintai\Contract\Evenements`): `EmployeCree` (an employee was created, `utilisateurId`), `ShiftEnregistre` (a shift was created or updated by `ShiftWriter`, so screens, API and import; `shiftId`, `utilisateurId`, `magasinId`, `creation`), `ShiftOuvertClos` (class only: the core has no open shifts, the bundle that owns them emits it). A listener only runs for an organization where the bundle is active; its failure never interrupts the core operation.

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
