# API REST v1

Préfixe : `/api/v1`. API sans session, authentifiée par un **jeton Bearer** rattaché à un utilisateur d'une organisation. Les réponses sont toujours en JSON.

## Authentification

1. Un propriétaire (permission `admin.api`) crée un jeton dans **Administration > Jetons d'API** : nom, option « lecture seule », date d'expiration facultative.
2. Le jeton (`kt_<id>.<secret>`) n'est affiché **qu'une fois**. Seul son hachage sha256 est conservé.
3. Chaque requête envoie `Authorization: Bearer <jeton>`.

Un jeton vit dans la base de **son organisation** : il est inutilisable sur une autre. Il agit avec les droits **vivants** de son utilisateur (rôles relus à chaque requête, jamais copiés sur le jeton) ; un compte désactivé ou un jeton expiré/révoqué répond `401`. Un jeton « lecture seule » reçoit `403` sur toute écriture.

En SaaS, l'organisation est celle du domaine appelé (`https://acme.exemple.com/api/v1/...`) ; en auto-hébergé, c'est l'unique organisation.

## Limites et erreurs

- Plafond : 120 requêtes par minute et par jeton (`KINTAI_API_LIMITE`), `429` au-delà.
- `401` non authentifié, `403` droit manquant, `404` ressource inexistante **ou invisible** pour ce jeton, `409` transition de demande invalide, `422` validation (`{message, errors}`).

## Pagination

Les listes acceptent `?page=` (défaut 1) et `?limit=` (défaut 20, maximum 200) et répondent :

```json
{ "data": [ ... ], "meta": { "total": 42, "page": 1, "limit": 20, "pages": 3 } }
```

## Ressources

| Méthode et chemin | Permission | Notes |
|---|---|---|
| `GET /moi` | aucune | utilisateur, jeton, permissions (`global` ou liste de magasins) |
| `GET /magasins`, `GET /magasins/{id}` | `stores.view` | filtre `actif` |
| `GET /utilisateurs`, `GET /utilisateurs/{id}` | `users.view` | filtres `actif`, `store_id` |
| `GET /types-de-shift`, `GET /types-de-shift/{id}` | `shift_types.view` | |
| `GET /shifts`, `GET /shifts/{id}` | `shifts.view` | filtres `store_id`, `user_id`, `du`, `au` (jours locaux `Y-m-d`) |
| `POST /shifts` | `shifts.create` | `store_id`, `user_id`, `date`, `heure_debut`, `heure_fin` (heures locales du magasin) ; facultatifs `shift_type_id`, `pause_minutes`, `notes` |
| `PATCH /shifts/{id}` | `shifts.update` | seuls les champs envoyés changent ; le magasin ne change pas |
| `DELETE /shifts/{id}` | `shifts.delete` | |
| `GET /disponibilites` | aucune | les siennes ; `?user_id=` pour un autre employé selon `shifts.view` |
| `GET /demandes`, `GET /demandes/{id}` | selon le type | les siennes ; `?a_traiter=1` pour celles qu'on peut décider |
| `POST /demandes/{id}/approuver`, `.../refuser` | selon le type | `commentaire` facultatif |
| `GET /activity` | `admin.activity` (rôle global) | journal d'activité, du plus récent au plus ancien ; filtres `du`, `au` (jours `Y-m-d`, fuseau de l'application), `user_id`, `store_id`, `action` (ex. `shift.created`) ; chaque ligne : `id`, `date`, `user_id`, `action`, `sujet` (`type`, `id`), `store_id`, `meta` |

Les périmètres sont ceux de l'application : un manager de magasin ne voit et n'écrit que dans ses magasins. Les écritures de shifts passent par le même service que l'interface (autorisation par magasin, chevauchements, absences) ; la réponse porte `avertissements` (disponibilités déclarées, jamais bloquantes). Les horaires sont **locaux au magasin** (jamais d'UTC dans l'API).

## Extensions des bundles

Un bundle déclarant `routesApi()` (contrat, révision 2) ajoute ses routes sous `/api/v1/extensions/<slug>/...`, derrière les mêmes jeton, plafond et résolution d'organisation, et seulement si le bundle est actif sur l'organisation.

## Webhooks sortants

Voir la section « Webhooks » ci-dessous (écran **Administration > Webhooks**).

### Livraison

Chaque événement abonné est envoyé en `POST` JSON : `{ "id": "<uuid>", "evenement": "shift.created", "organisation": "<id>", "date": "<ISO 8601>", "donnees": { ... } }`.

En-têtes : `X-Kintai-Evenement`, `X-Kintai-Livraison` (uuid), `X-Kintai-Timestamp` (secondes Unix), `X-Kintai-Signature: sha256=<hmac>` où `hmac = HMAC-SHA256(secret, "<timestamp>.<corps brut>")`. Le destinataire doit recalculer la signature, comparer en temps constant et refuser un horodatage trop ancien (5 minutes conseillées).

Politique : 3 tentatives (1, 5, 30 minutes) pour un code non 2xx ou une erreur réseau, aucune redirection suivie, délai de 10 s. Les tentatives espacées exigent une file d'attente `database` avec un worker (`php artisan queue:work`) ; avec `QUEUE_CONNECTION=sync` (valeur posée par l'installateur), l'envoi se fait dans la requête, en une seule tentative. En SaaS : `https` obligatoire et adresses privées, locales ou de métadonnées refusées. En auto-hébergé : le réseau local est autorisé (décision de l'administrateur), `http` toléré.

Événements du noyau : `shift.created`, `shift.updated`, `shift.deleted`, `demande.decided`. Les bundles en déclarent d'autres (préfixés par leur slug).
