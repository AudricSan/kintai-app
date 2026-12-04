🌐 Source of truth: the French version ([docs/api-v1.md](../../api-v1.md)).

# REST API v1

Prefix: `/api/v1`. A sessionless API authenticated by a **Bearer token** tied to a user of an organization. Responses are always JSON.

## Authentication

1. An owner (permission `admin.api`) creates a token in **Administration > API tokens**: name, "read-only" option, optional expiry date.
2. The token (`kt_<id>.<secret>`) is shown **only once**. Only its sha256 hash is stored.
3. Every request sends `Authorization: Bearer <jeton>`.

A token lives in the database of **its organization**: it cannot be used on another one. It acts with its user's **live** rights (roles are re-read on every request, never copied onto the token); a deactivated account or an expired/revoked token returns `401`. A "read-only" token receives `403` on any write.

In SaaS, the organization is the one of the domain being called (`https://acme.exemple.com/api/v1/...`); when self-hosted, it is the single organization.

## Limits and errors

- Limit: 120 requests per minute per token (`KINTAI_API_LIMITE`), `429` beyond that.
- `401` not authenticated, `403` missing permission, `404` resource does not exist **or is not visible** to this token, `409` invalid request transition, `422` validation (`{message, errors}`).

## Pagination

Lists accept `?page=` (default 1) and `?limit=` (default 20, maximum 200) and respond with:

```json
{ "data": [ ... ], "meta": { "total": 42, "page": 1, "limit": 20, "pages": 3 } }
```

## Resources

| Method and path | Permission | Notes |
|---|---|---|
| `GET /moi` | none | user, token, permissions (`global` or a list of stores) |
| `GET /magasins`, `GET /magasins/{id}` | `stores.view` | `actif` filter |
| `GET /utilisateurs`, `GET /utilisateurs/{id}` | `users.view` | `actif`, `store_id` filters |
| `GET /types-de-shift`, `GET /types-de-shift/{id}` | `shift_types.view` | |
| `GET /shifts`, `GET /shifts/{id}` | `shifts.view` | `store_id`, `user_id`, `du`, `au` filters (local days `Y-m-d`) |
| `POST /shifts` | `shifts.create` | `store_id`, `user_id`, `date`, `heure_debut`, `heure_fin` (store-local times); optional `shift_type_id`, `pause_minutes`, `notes` |
| `PATCH /shifts/{id}` | `shifts.update` | only the fields sent change; the store does not change |
| `DELETE /shifts/{id}` | `shifts.delete` | |
| `GET /disponibilites` | none | your own; `?user_id=` for another employee, depending on `shifts.view` |
| `GET /demandes`, `GET /demandes/{id}` | depends on the type | your own; `?a_traiter=1` for those you can decide on |
| `POST /demandes/{id}/approuver`, `.../refuser` | depends on the type | optional `commentaire` |
| `GET /activity` | `admin.activity` (global role) | activity log, newest first; filters `du`, `au` (`Y-m-d` days, application time zone), `user_id`, `store_id`, `action` (e.g. `shift.created`); each row: `id`, `date`, `user_id`, `action`, `sujet` (`type`, `id`), `store_id`, `meta` |

Scopes are those of the application: a store manager only sees and writes within their stores. Shift writes go through the same service as the interface (per-store authorization, overlaps, absences); the response carries `avertissements` (declared availabilities, never blocking). Times are **local to the store** (never UTC in the API).

## Bundle extensions

A bundle that declares `routesApi()` (contract, revision 2) adds its routes under `/api/v1/extensions/<slug>/...`, behind the same token, rate limit and organization resolution, and only if the bundle is active on the organization.

## Outgoing webhooks

See the "Webhooks" section below (**Administration > Webhooks** screen).

### Delivery

Each subscribed event is sent as a JSON `POST`: `{ "id": "<uuid>", "evenement": "shift.created", "organisation": "<id>", "date": "<ISO 8601>", "donnees": { ... } }`.

Headers: `X-Kintai-Evenement`, `X-Kintai-Livraison` (uuid), `X-Kintai-Timestamp` (Unix seconds), `X-Kintai-Signature: sha256=<hmac>` where `hmac = HMAC-SHA256(secret, "<timestamp>.<corps brut>")`. The recipient must recompute the signature, compare it in constant time, and reject a timestamp that is too old (5 minutes recommended).

Policy: 3 attempts (1, 5, 30 minutes) for a non-2xx code or a network error, no redirect followed, 10 s timeout. Spaced-out attempts require a `database` queue with a worker (`php artisan queue:work`); with `QUEUE_CONNECTION=sync` (the value set by the installer), sending happens within the request, with a single attempt. In SaaS: `https` is mandatory and private, local or metadata addresses are rejected. When self-hosted: the local network is allowed (the administrator's decision) and `http` is tolerated.

Core events: `shift.created`, `shift.updated`, `shift.deleted`, `demande.decided`. Bundles declare others (prefixed with their slug).
