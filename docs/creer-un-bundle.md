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
- `contrat_revision` : à déclarer dès qu'on utilise un ajout du contrat (types de demande et absences : 1 ; routes d'API et webhooks : 2 ; pointages, ventes, tâches cron, sections de profil et fonctions de magasin : 3 ; notifications, écriture de shifts, destinataires supplémentaires et refus délégué : 4 ; coût des shifts `CalculCout` : 5 ; échange de shifts, droits par magasin `DroitsMagasin` et clôture de demandes `ClotureDemandes` : 6). Le noyau refuse un bundle qui exige une révision qu'il ne connaît pas ; un bundle qui n'en déclare pas n'est jamais affecté par les ajouts.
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
| `typesNotification()` | types de notification réglables par l'utilisateur, utilisables avec la façade `Notificateur` (révision 4) |

### Révision 3 du contrat

Ajouts compatibles, tous optionnels (valeur par défaut `[]`) : un bundle qui n'en déclare aucun n'est jamais affecté. Un bundle qui en déclare **doit** avoir `"contrat_revision": 3` ; un bundle qui exige une révision supérieure (5...) est refusé au chargement avec un message clair.

- **Fournisseurs** : `FournisseurPointages::pointagesDu(int $magasinId, CarbonInterface $du, CarbonInterface $au)` renvoie des `Pointage` ; `FournisseurVentes::ventesDu(int $magasinId, CarbonInterface $jour)` renvoie des `Vente`. Le noyau les agrège (`App\Pointage\Pointages`, `App\Ventes\Ventes`) : sans fournisseur, liste vide ; un fournisseur qui lève une exception est journalisé et ignoré, les autres répondent.
- **Tâches cron** : `TacheCron` (`cle()`, `frequence()` = expression cron à cinq champs, `executer(TenantContext $tenant)`). La commande `kintai:bundles:cron`, planifiée chaque minute, lance chaque tâche échue pour chaque organisation active où le bundle est activé (organisation déjà initialisée pendant `executer()`). L'échec sur une organisation est journalisé et n'arrête pas les autres ; la tâche doit être idempotente. Le planificateur Laravel doit tourner (`php artisan schedule:run` chaque minute).
- **Sections de profil** : `SectionProfil` (`cle()`, `vue()`, `permission()`), exposées par `BundleSurface::sectionsProfilPour($user)` sous la forme `<slug>::<vue>`.
- **Fonctions de magasin** : `FonctionMagasin` (`cle()`, `libelle()` traduit par `__()`, `permission()`), exposées par `BundleSurface::fonctionsMagasinPour($user)`.
- **Événements du noyau**, à écouter via `ecouteurs()` (classes dans `Kintai\Contract\Evenements`) : `EmployeCree` (création d'un employé, `utilisateurId`), `ShiftEnregistre` (création ou modification d'un shift par `ShiftWriter`, donc écrans, API et import ; `shiftId`, `utilisateurId`, `magasinId`, `creation`), `ShiftOuvertClos` (classe seule : le noyau n'a pas de shift ouvert, c'est le bundle qui le porte qui l'émet). Un écouteur ne tourne que pour une organisation où le bundle est actif ; son échec n'interrompt jamais l'opération du noyau.

### Révision 4 du contrat

Ajouts compatibles, tous optionnels : un bundle qui n'en déclare aucun n'est jamais affecté. Un bundle qui en déclare (types de notification, ou type de demande qui implémente `DestinatairesSupplementaires` ou `RefusDelegue`) **doit** avoir `"contrat_revision": 4` ; un bundle qui exige une révision supérieure à celle du noyau est refusé au chargement (« Révision 6 du contrat non prise en charge (maximum : 5) » pour la 6). Les services ci-dessous se résolvent par le conteneur (`app(Interface::class)`) : un bundle n'importe jamais de classe `App\`.

- **Types de notification** : `Bundle::typesNotification()` renvoie des `Kintai\Contract\Notifications\TypeDeNotification` (`cle()` : `^[a-z][a-z0-9_]*$`, `libelle()` : clé de langue). Le type apparaît dans les préférences de l'utilisateur (canaux in-app et e-mail) tant que le bundle est actif ; son identifiant global est `<slug>:<cle>`.
- **Notifier des destinataires précis** : `Kintai\Contract\Notifications\Notificateur` :

  ```php
  app(Notificateur::class)->envoyer(array $destinataires, string $type, string $titre, array $params, string $chemin): int
  ```

  `$destinataires` : identifiants d'utilisateurs ; `$type` : identifiant global d'un type déclaré par un bundle actif (`monbundle:avis`) ; `$titre` : clé de langue du message (les paramètres `xxx_cle` sont traduits, rendu dans la langue du lecteur) ; `$chemin` : URL relative commençant par `/` (jamais `//`, jamais d'URL absolue). Le noyau respecte les préférences et les canaux de chaque destinataire, ignore les comptes désactivés, cherche les destinataires dans l'organisation courante seulement (un identifiant d'une autre organisation est ignoré) et renvoie le nombre de destinataires notifiés. Exceptions : `LogicException` hors organisation, `InvalidArgumentException` pour un type inconnu (ou d'un bundle inactif, ou du noyau) ou un chemin invalide. Le noyau n'impose **pas** que le type appartienne au bundle appelant : tout type d'un bundle actif est accepté (les bundles sont du code de confiance).
- **Événement `Evenements\DemandeModifiee`** (via `ecouteurs()`) : une demande est créée ou change de statut, pour **tous** les types (filtrer sur `$type`). Champs : `demandeId`, `type` (`<slug>.<cle>`), `ancien` (`?Statut`, nul à la création), `nouveau`, `acteurId`, `demandeurId`, `magasinId`. Émis après la transaction, en plus de l'événement interne du noyau ; l'échec d'un écouteur est journalisé et n'annule rien.
- **Écriture de shifts** : `Kintai\Contract\Shifts\EcritureShifts` (`app(EcritureShifts::class)`), qui passe par le point d'écriture unique du noyau (droits de l'acteur sur le magasin, validation, chevauchements, absences bloquantes, journal d'activité, webhook, événement `ShiftEnregistre`) :
  - `creer(int $acteurId, array $donnees): int` (identifiant du shift) ;
  - `modifier(int $acteurId, int $shiftId, array $donnees): void` (les clés absentes gardent leur valeur) ;
  - `reassigner(int $acteurId, int $shiftId, int $utilisateurId): void` ;
  - `supprimer(int $acteurId, int $shiftId): void`.

  `$donnees` : `store_id`, `user_id`, `date` (Y-m-d, jour local du début), `heure_debut`, `heure_fin` (H:i, heure du magasin), et facultatifs `shift_type_id`, `pause_minutes`, `notes`. Tout refus lève `EcritureRefusee` (`nonAutorise` vrai si l'acteur n'a pas le droit ou n'existe pas, sinon `erreurs` : champ => message). L'acteur doit être un utilisateur actif de l'organisation courante.
- **Destinataires supplémentaires** (optionnel pour un type de demande) : le type implémente aussi `Demandes\DestinatairesSupplementaires` (`destinatairesSupplementaires(DemandeVue $demande, Statut $nouveau): array` d'identifiants). Le noyau notifie ces utilisateurs (type du noyau « Demande qui me concerne ») à chaque changement hors brouillon, en écartant le demandeur, l'acteur, les approbateurs déjà notifiés et les comptes inactifs. Typiquement : le collègue d'un échange de shifts.
- **Refus délégué** (optionnel) : le type implémente aussi `Demandes\RefusDelegue` (`peutRefuser(DemandeVue $demande, int $acteurId): bool`). Un utilisateur ainsi désigné, sans permission d'approbation, voit la demande (hors brouillon) et peut la **refuser** tant qu'elle est en attente ; il ne peut ni l'approuver ni l'annuler, et le demandeur ne peut pas être son propre délégué. Limite : la demande n'apparaît pas pour lui dans « À traiter » (il y accède par le lien de la notification).

### Révision 5 du contrat

Ajout compatible : un service, rien à déclarer dans `Bundle`. Un bundle qui l'utilise **doit** avoir `"contrat_revision": 5` ; un bundle qui exige une révision que le noyau ne connaît pas est refusé au chargement.

- **Coût des shifts** : `Kintai\Contract\Salaires\CalculCout` (`app(CalculCout::class)`), la seule source de calcul du coût (taux de l'employé historisés par date d'effet, taux par type de shift, majorations de nuit et de jour férié de l'organisation, ajustement par shift). Un bundle de rapport de salaires s'en sert et ne refait jamais ce calcul :
  - `devise(): string` (code ISO de la devise globale de l'instance, « JPY » ; chaque magasin a sa propre devise, voir `par_devise`) ;
  - `coutShift(int $acteurId, int $shiftId): ?int` : montant entier (arrondi au demi vers le haut), ou `null` si le shift n'a aucun taux applicable ;
  - `coutPeriode(int $acteurId, string $du, string $au, ?int $employeId = null, ?int $magasinId = null): array` : shifts dont le jour local de début est entre `$du` et `$au` (Y-m-d, inclus) ; renvoie `['devise', 'total', 'par_employe' (id => montant), 'par_magasin' (id => montant), 'sans_taux' (nombre de shifts sans taux, hors totaux), 'par_devise' ({ code ISO => `['total', 'par_employe', 'par_magasin']` }, triée par code)]`. `devise` est la devise des montants quand elle est unique dans le résultat, sinon la devise globale : avec plusieurs devises, `total` et `par_employe` additionnent des devises différentes, lire `par_devise`.

  L'acteur est un utilisateur actif de l'organisation courante qui détient `salaries.view` sur le magasin du shift ; sur une période, seuls les magasins où il la détient sont comptés (liste vide : totaux à 0). Tout refus lève `Kintai\Contract\Salaires\CalculRefuse` (`nonAutorise` vrai si le droit manque ou si l'acteur est inconnu ; sinon shift introuvable ou période invalide).

### Révision 6 du contrat

Ajouts compatibles : des services, rien à déclarer dans `Bundle`. Un bundle qui les utilise **doit** avoir `"contrat_revision": 6` ; un bundle qui exige la révision 7 ou plus est refusé au chargement (« Révision 7 du contrat non prise en charge (maximum : 6) »). Aucun ne dépend de `App\…` : un bundle n'importe jamais de classe du noyau.

- **Échange de shifts** : `EcritureShifts::echanger(int $acteurId, int $shiftIdA, int $shiftIdB): void` échange les employés de deux shifts en une seule transaction (tout ou rien). Mêmes contrôles que `reassigner` : droit `shifts.update` de l'acteur sur le magasin de **chacun** des deux shifts, employé actif et affecté au magasin d'arrivée, absences bloquantes. Le chevauchement est évalué sur l'**état final** : deux shifts qui se chevauchent le même jour peuvent s'échanger, alors qu'une réassignation en deux temps échoue. Le journal d'activité (`shift.updated`, un par shift), le webhook `shift.updated` et l'événement `ShiftEnregistre` (création fausse) partent **après** la validation de la transaction (même imbriquée dans celle de l'appelant) et jamais si l'échange est refusé. Refus (`EcritureRefusee`) aussi si les deux identifiants sont identiques, si un shift est introuvable ou si les deux shifts ont déjà le même employé.
- **Droits par magasin** : `Kintai\Contract\Droits\DroitsMagasin` (`app(DroitsMagasin::class)`), calculés par le noyau (rôles globaux ou propres à un magasin ; les clés d'un bundle inactif ne donnent rien) :
  - `peut(int $utilisateurId, string $cle, ?int $storeId = null): bool` : sans `$storeId`, seul un rôle **global** compte ;
  - `magasinsPour(int $utilisateurId, string $cle): ?array` : `null` = toute l'organisation, sinon la liste des identifiants de magasins (éventuellement vide).

  Seul un utilisateur **actif de l'organisation courante** a des droits : inconnu, inactif, d'une autre organisation ou hors organisation, `peut()` vaut `false` et `magasinsPour()` une liste vide (jamais `null`). Les bundles qui lisent aujourd'hui `role_assignments` / `role_permissions` en base (carnet, messagerie, pointeuse, candidature aux shifts ouverts, rapports RH) doivent passer par ce service ; leur migration est faite dans leurs dépôts.
- **Clôture de demandes** : `Kintai\Contract\Demandes\ClotureDemandes` (`app(ClotureDemandes::class)`) : `clore(int $acteurId, string $typeId, string $cleDonnee, int|string $valeur, ?int $sauf = null, ?string $commentaire = null): int` refuse, par le moteur de demandes (historique, notifications, événement `DemandeModifiee`, refus délégué), toutes les demandes `en_attente` du type dont `donnees[$cleDonnee]` vaut `$valeur` (comparaison de texte), sauf la demande `$sauf`, dans l'organisation courante, et renvoie le nombre de demandes closes. Typiquement : un shift ouvert est pourvu, les autres candidatures sont closes. **Droits** : ceux du moteur, par demande : l'acteur (utilisateur actif) doit détenir la permission d'approbation du type sur le magasin de la demande, ou être le délégué désigné par `RefusDelegue`, et n'est jamais le demandeur. Les droits sont vérifiés sur **toutes** les demandes visées avant d'en clore une : sinon rien n'est clos et `ClotureRefusee` (`nonAutorise` vrai) est levée. Même exception, `nonAutorise` faux, si le type est indisponible. Une demande décidée entre-temps est ignorée.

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
