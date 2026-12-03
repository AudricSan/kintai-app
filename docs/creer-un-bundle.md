# Créer un bundle

Un bundle est un dossier PHP qui ajoute des fonctions à Kintai sans toucher au noyau : pages, menu, permissions, widgets de tableau de bord, types de demande, absences, tables, routes d'API, événements de webhook. Il n'y a **qu'un seul contrat**, versionné (`Kintai\Contract`), et c'est tout ce que le noyau garantit aux bundles.

Un exemple complet et commenté est dans `bundles-exemple/exemple/` (un carnet de notes par organisation).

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

- `slug` : minuscules, chiffres et tirets, 2 à 40 caractères. Il préfixe tout ce que le bundle déclare (routes, permissions, tables, événements).
- `contrat_revision` : à déclarer dès qu'on utilise un ajout du contrat (types de demande et absences : 1 ; routes d'API et webhooks : 2 ; pointages, ventes, tâches cron, sections de profil et fonctions de magasin : 3). Le noyau refuse un bundle qui exige une révision qu'il ne connaît pas ; un bundle qui n'en déclare pas n'est jamais affecté par les ajouts.
- `confiance` est **informatif** : le niveau réel (officiel, validé, tiers) est décidé par la configuration du serveur (`KINTAI_PLUGINS_OFFICIELS`, `KINTAI_PLUGINS_VALIDES`), jamais par le bundle. En SaaS, seuls les bundles officiels ou validés sont chargés ; en auto-hébergé, tout bundle présent l'est, sous la responsabilité de l'administrateur.

## La classe du bundle

Toutes les méthodes sont optionnelles ; on ne déclare que ce qu'on apporte. Les déclarations sont lues une fois au démarrage : aucun effet de bord dedans. Ce qui est déclaré n'a d'effet, pour une organisation, que lorsque le bundle y est **activé** (écran Administration > Bundles).

| Méthode | Rôle |
|---|---|
| `routes()` | pages web, préfixe `/extensions/<slug>`, noms `bundle.<slug>.*`, middlewares `web`, `auth` et `bundle` |
| `routesApi()` | routes d'API REST, préfixe `/api/v1/extensions/<slug>`, noms `api.v1.bundle.<slug>.*`, jeton Bearer, plafond de requêtes, refus d'écriture d'un jeton en lecture seule, 404 si le bundle est inactif (révision 2) |
| `vues()`, `langues()` | dossiers de vues et de traductions |
| `migrations()` | migrations par organisation (fichiers préfixés par le slug, vérifié au chargement) |
| `permissions()` | catégorie => actions ; la catégorie vaut le slug (`-` devient `_`) ou commence par `<slug>_` |
| `navigation()` | entrées du menu principal (libellé traduit, route, permission, ordre) |
| `widgets()` | widgets du tableau de bord (vue, permission, ordre, données) |
| `ecouteurs()` | classe d'événement => écouteurs (méthode `handle`) ; exécutés seulement là où le bundle est actif |
| `typesDeDemande()` | types de demande pris en charge par le moteur du noyau (statuts, approbation, notifications) |
| `fournisseursAbsences()` | absences lues par le planning, le tableau de bord et la création de shifts |
| `evenementsWebhook()` | noms d'événements de webhook que le bundle émet, `<slug>.<evenement>` (révision 2) |
| `fournisseursPointages()`, `fournisseursVentes()` | sources de pointages et de ventes lues par le noyau (révision 3) |
| `tachesCron()` | tâches périodiques exécutées pour chaque organisation où le bundle est activé (révision 3) |
| `sectionsProfil()`, `fonctionsMagasin()` | sections de la fiche employé et fonctions de magasin, filtrées par activation et permission (révision 3) |

### Révision 3 du contrat

Ajouts compatibles, tous optionnels (valeur par défaut `[]`) : un bundle qui n'en déclare aucun n'est jamais affecté. Un bundle qui en déclare **doit** avoir `"contrat_revision": 3` ; un bundle qui exige une révision supérieure (4...) est refusé au chargement avec un message clair.

- **Fournisseurs** : `FournisseurPointages::pointagesDu(int $magasinId, CarbonInterface $du, CarbonInterface $au)` renvoie des `Pointage` ; `FournisseurVentes::ventesDu(int $magasinId, CarbonInterface $jour)` renvoie des `Vente`. Le noyau les agrège (`App\Pointage\Pointages`, `App\Ventes\Ventes`) : sans fournisseur, liste vide ; un fournisseur qui lève une exception est journalisé et ignoré, les autres répondent.
- **Tâches cron** : `TacheCron` (`cle()`, `frequence()` = expression cron à cinq champs, `executer(TenantContext $tenant)`). La commande `kintai:bundles:cron`, planifiée chaque minute, lance chaque tâche échue pour chaque organisation active où le bundle est activé (organisation déjà initialisée pendant `executer()`). L'échec sur une organisation est journalisé et n'arrête pas les autres ; la tâche doit être idempotente. Le planificateur Laravel doit tourner (`php artisan schedule:run` chaque minute).
- **Sections de profil** : `SectionProfil` (`cle()`, `vue()`, `permission()`), exposées par `BundleSurface::sectionsProfilPour($user)` sous la forme `<slug>::<vue>`.
- **Fonctions de magasin** : `FonctionMagasin` (`cle()`, `libelle()` traduit par `__()`, `permission()`), exposées par `BundleSurface::fonctionsMagasinPour($user)`.
- **Événements du noyau**, à écouter via `ecouteurs()` (classes dans `Kintai\Contract\Evenements`) : `EmployeCree` (création d'un employé, `utilisateurId`), `ShiftEnregistre` (création ou modification d'un shift par `ShiftWriter`, donc écrans, API et import ; `shiftId`, `utilisateurId`, `magasinId`, `creation`), `ShiftOuvertClos` (classe seule : le noyau n'a pas de shift ouvert, c'est le bundle qui le porte qui l'émet). Un écouteur ne tourne que pour une organisation où le bundle est actif ; son échec n'interrompt jamais l'opération du noyau.

### Permissions et sécurité

- Un bundle **ne contourne jamais** le RBAC : protégez ses routes par `permission:<cle>` et revérifiez par magasin dans les composants (`Permissions::allows($user, $cle, $storeId)`).
- Dans les routes d'API, l'utilisateur est `$request->user()` (celui du jeton) ; ses droits sont relus à chaque requête.
- Un type de demande ne peut référencer que des permissions du noyau ou de son bundle.
- La CSP interdit `style=""`, `onclick=` et tout script sans nonce : un script inline s'écrit `<script nonce="{{ csp_nonce() }}">`.
- Les textes passent par `__('cle')` avec des fichiers `fr.json`, `en.json` et `ja.json`.

### Webhooks d'un bundle

```php
public function evenementsWebhook(): array
{
    return ['mon-bundle.note_creee'];
}

// Dans le code du bundle, après l'écriture :
app(\App\Webhooks\Webhooks::class)->emettre('mon-bundle.note_creee', ['id' => $note->id]);
```

L'événement apparaît dans l'écran **Administration > Webhooks** tant que le bundle est actif. L'émission est asynchrone, signée et ne fait jamais échouer l'écriture qui la déclenche (voir `docs/api-v1.md`).

### Tables du bundle

Les migrations sont exécutées dans la base de **chaque organisation** où le bundle est activé. Nommez les fichiers `AAAA_MM_JJ_HHMMSS_<slug>_....php` (tirets du slug remplacés par `_` ; vérifié au chargement) et préfixez les tables par le slug (`<slug>_notes`). Un retour arrière détruit les données : prévoyez l'export avant de désactiver.

## Distribution

- Un bundle se dépose dans `storage/bundles/<slug>/` (dossier configurable : `KINTAI_BUNDLES_PATH`) ou s'installe depuis un gestionnaire optionnel, `kintai/bundle-manager`, qui ajoute marché et installation à l'écran des bundles par le point d'extension `Kintai\Contract\Administration\ActionsAdminBundles`. Le noyau n'en dépend pas.
- La licence peut limiter les bundles autorisés (`bundles` du jeton de licence, ou liste blanche facultative du palier gratuit) ; le palier gratuit plafonne en plus à 5 bundles actifs au choix.
- Versionnez le bundle par semver et gardez `noyau_min` à jour ; le noyau refuse un bundle incompatible.

## Tester un bundle

Les tests du noyau montrent le chargement d'un bundle temporaire (`tests/Concerns/ChargeBundles.php`) : on crée un dossier, on charge avec `BundleLoader::chargerUn()`, on active avec `BundleActivator`, puis on appelle les routes avec les vraies garanties (jeton, permissions, isolation par organisation).
