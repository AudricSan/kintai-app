🌐 Source of truth: the French version ([docs/PARITE.md](../../PARITE.md)).

# Parity with the old Kintai: what remains to be done

State at milestone 6b (end of v1). Sources: `2026-12-01-inventaire-fonctionnel.md` (old Kintai, 45 features) and the design of the new Kintai. Legend: **Done** = present and tested in the core or a bundle; **Remaining** = to do for parity; **Dropped / deferred** = decision to be revisited.

v1 is deliberately the core and the plugin engine: parity is delivered bundle by bundle, at roughly one per month.

## Already there (v1)

| Feature of the old Kintai | In the new one |
|---|---|
| Shifts, shift types, availabilities | Core: screens, planning (interactive week/day grid, month, list, A4 landscape printing), per-store time zones, overlaps |
| Users, stores, authentication, dynamic RBAC | Core: roles stored in the database per organization, per-store permissions, attempt throttling, reset |
| Pending requests (aggregate) and request lifecycle | Core request engine (statuses, approval, notifications), types provided by bundles |
| Leave (`timeoff`) | First official bundle (`kintai-bundle-timeoff` repository) |
| Notifications (in-app and email, preferences) | Core |
| Dashboard (widgets) | Core: today's shifts, requests to process, absences; widgets declared by bundles |
| i18n fr/en/ja | JSON files, fallback to French, `composer check-lang` |
| REST API v1, tokens | `/api/v1`, tokens per user and organization, pagination, signed outgoing webhooks (new) |
| Activity log (audit) | Core: tenant table `activity_logs` fed by sensitive actions (sign-in and failures, shifts through `ShiftWriter`, users, stores, roles); filterable, paginated **Administration > Activity log** screen, `GET /api/v1/activity`, `admin.activity` permission (owner), nightly purge `kintai:activite:purger` (retention `KINTAI_ACTIVITE_RETENTION_JOURS`, 365 days by default). Out of scope, still to do: CSV export (Exports row), manual purge from the screen, automatic HTTP access log, error-file view, free-text search, before/after values, retention editable on screen, logging of settings and Excel import (to wire up with their branches) |
| PWA | Manifest, per-route service worker, offline page |
| Web installer | `public/install.php`, locked; SQLite or MySQL |
| Backup | `kintai:backup`, retention, screen, cron endpoint; **manual** restore documented |
| Update | Signed archive, rollback, triggered by the admin or by cron |
| License | License server client, quotas, degraded mode |
| Bundle engine | Versioned contract (revision 2), per-organization activation, administration screen |
| Profile, avatars, image optimization, file storage | Core: Profile page (name, language, avatar), employee avatar editable by whoever can edit that employee, per-organization file service (private disk, authenticated tenant route), GD re-encoding (EXIF removed, 256 px + thumbnail). Out of scope: password change while signed in, avatars in the planning grid, anonymization (hook ready), theme stored server-side |
| Multi-tenant SaaS, super-admin | One database per organization; super-admin area (organizations, suspension) |
| Editable themes | Organization palette editable by the owner ("Appearance" screen, permission `admin.appearance`): light and dark accents as `#rrggbb`, preview, WCAG AA contrast checked server-side, reset. Out of scope: mascots, other tokens (backgrounds, fonts) |
| Configurable navigation | Order and visibility of main menu entries per organization (same screen); hiding removes no right, the administration entry is mandatory |
| Shift cost calculation and per-employee rates | Core: `CoutShift` (single source: net duration x rate, integer, rounded half up, currency of the shift's store, `stores.devise`, JPY by default; `KINTAI_DEVISE` as fallback; totals per currency); rate per employee and per store, history by effective date; `salaries.view` / `salaries.manage` permissions (owner only by default); cost, per-employee subtotals and week total in the shift list; rate entered in the user form. **Night and holiday premiums** (per-organization settings), **per-shift-type rates** (bands) and **per-shift rate or minutes override** are ported into the same service; bundle contract `CalculCout` (revision 5). Premium settings screen done (Administration > Costs, global `salaries.manage`). Per-type rate entry done (per employee and per store, in the user form). Per-shift override entry done (edit form, `salaries.manage`; the override is kept when the shift is edited). Cost in the planning grid done (per shift, including short blocks, plus per-day and per-employee totals) and in the REST API v1 (`cout`, `cout_ajuste` per shift), only with `salaries.view` on the shift's store. Cost totals in the REST API are done (`GET /api/v1/shifts/couts`, `du`/`au` window), per store currency (`par_devise`; a deliberately incompatible contract change from the global fields published a few hours earlier, PR #20). Rate changes are written to the activity log (`salaries.rate_set`) |

## Official bundles not yet built

| Bundle | Role (old Kintai) | Notes for the rebuild |
|---|---|---|
| Time clock (`timeclock`) | Clock in/out, history, admin management | Provides actual hours; API |
| Shift swaps (`shift-swap`) | Proposal, acceptance, application by a manager | Request engine type; overlaps with open shifts |
| Open shifts (`shift-claim`) | Publishing, applications, approval | Request type; section of the shift form |
| Daily report (`daily-report`) | Draft, submitted, validated; sales | Provides the sales read by payroll |
| Payroll (`salary-report`) | Pre-filled monthly reports, PDF | Depends on the daily report; build on the core `CoutShift` as the single source, with no second calculation |
| Messaging (`messaging`) | Internal messaging | Reuse existing notifications |
| Directory (`team-directory`) | Extended profile and directory | Profile section |
| Store photos (`store-photos`) | Weekly photos of the sales floor | Uses the per-organization file service (done with avatars, see `docs/dev.md`) |
| Notebook (`notebook`) | Team notes on the dashboard | Bundle widget (the contract already allows it) |
| HR reports (`hiring-report` + `resignation-report`) | Hiring and resignation merged | A single bundle, a single "report on an employee" model |
| Planning check (`planning-check`) | Confirmation of next-day shifts, PDF, escalation | Uses cron and notifications |

## Core: features of the old Kintai that are missing

| Feature | State | Remark |
|---|---|---|
| Excel import of shifts | Done | Grid format of the old Kintai (one block per day, one column per 30 minutes), period read from the file name; preview before writing, per-store name aliases, partial import with a report, goes through `ShiftWriter`; **never deletes** an existing shift (the old import deleted shifts missing from the file) |
| Built-in wiki / documentation, legal pages | Remaining (decision deferred) | To be revisited: built-in wiki or links to the public docs |
| Kitsune/Tanuki mascots | Remaining (decision deferred) | Owner setting |
| Editing translations from the interface | Remaining | The `lang/*.json` files are edited by hand; the old "Languages" page does not exist |
| Instance settings (identity, time zone, maintenance, email, test send) | Remaining | Group into a single tabbed page |
| PDF/Excel exports (planning, users, activity) | Remaining | A4 printing of the planning is done |
| iCal and Google calendars | Remaining | Token-based iCal feed, Google sync |
| Web push notifications | Remaining | The old version's mobile/FCM API is not carried over |
| User anonymization and export | Remaining | |
| System alerts | Remaining | |
| Planning views: conflicts, bulk deletion, quick creation | Remaining | The interactive grid covers creation and moving |
| Store statistics and profitability, analytics | Remaining | |
| Instance reset | Remaining (decision deferred) | Danger zone of the settings |
| Support: reporting an issue to GitHub | Remaining | |
| Device switching, advanced "remember me" | Partial | "Remember me" is done |
| API: notifications, push, iCal, preferences, rates | Remaining | API v1 covers stores, users, shifts, types, availabilities, requests; bundles extend it through `routesApi()` |
| API: writing availabilities, users and stores | Remaining | Read-only today (shifts: read and write) |
| Bundle manager (marketplace, installation) | Remaining | Optional package `kintai/bundle-manager` (neighboring repository); the core does not depend on it |

## v1 items to address before publishing it

- Generate the release key pair (`php scripts/generate-release-keys.php`) and paste the public key into `App\Maj\ClePublique`; create the `KINTAI_RELEASE_SIGNING_KEY` secret on the GitHub side.
- Release asset names: decided, `Kintai-{version}.zip` and `.zip.sig` (first published version: 0.0.1).
- MySQL/MariaDB: backup, updates and the installer are validated against MariaDB 11.8 (`mariadb` CI job); MySQL 8 and restoring remain to be tested.
- PWA icons: PNGs generated from a provisional "K"; to be replaced by the final visual identity.
- Webhooks when self-hosted: the local network is allowed (decision made); `https` is mandatory and only public addresses are allowed in SaaS.
- Documentation: the README and `docs/` are translated into English and Japanese (`README.en.md`, `README.ja.md`, `docs/i18n/`), except `docs/dev.md` and `CHANGELOG.md` (French only).
- Core version: 0.0.1 (first published version), bumped with each later release.
