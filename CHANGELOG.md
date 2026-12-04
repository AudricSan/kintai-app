# Changelog

Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/). La version du noyau est dans `config/kintai.php`.

## Non publié (jalon 6b : finitions de la v1)

### Ajouté (jalon 7, révision 6 du contrat des bundles)

- `ContractVersion::REVISION` passe à 8 : `CalculCout` expose `par_devise` (ajout compatible). Un bundle qui s'en sert déclare `contrat_revision` 8 ; la révision 9 est refusée.
- `ContractVersion::REVISION` passe à 6 (ajouts compatibles seulement). Un bundle qui l'exige déclare `contrat_revision` 6, et un bundle qui exige la révision 7 est refusé avec un message clair.
- `EcritureShifts::echanger($acteurId, $shiftIdA, $shiftIdB)` : échange atomique des employés de deux shifts, mêmes contrôles que `reassigner` mais chevauchement évalué sur l'état final ; journal, webhook et `ShiftEnregistre` après le commit, jamais en cas de refus.
- `Kintai\Contract\Droits\DroitsMagasin` (`peut()`, `magasinsPour()`) : droits par magasin calculés par le noyau, utilisateur actif de l'organisation courante seulement.
- `Kintai\Contract\Demandes\ClotureDemandes::clore()` et `ClotureRefusee` : refus en lot, par le moteur de demandes, des demandes en attente d'un type dont une donnée vaut une valeur.
- Non fait : migration des bundles vers `DroitsMagasin`, contrat d'écriture de comptes, service e-mail/PDF, service de fichiers, `fonctionsMagasin`.

### Modifié (devise du coût par magasin)

- **Le coût de shift s'affiche dans la devise du magasin du shift** (`stores.devise`) et non plus dans `KINTAI_DEVISE`, qui ne sert plus que de repli (`CoutShift::devise()`, `formater($montant, $devise = null)`, `devisePour($shift)`). Deux devises ne s'additionnent jamais : les totaux sont calculés par devise.
- Migration tenant `2026_12_15_000100_set_stores_devise_default_to_jpy` : le défaut de `stores.devise` passe de `EUR` à `JPY` (modèle, fabrique et formulaire de création alignés) et les magasins encore en `EUR` passent à `JPY` (les montants de coût sont saisis en yens).
- **Changement volontairement incompatible de l'API REST v1** `GET /api/v1/shifts/couts` : les champs globaux `devise`, `total`, `par_jour`, `par_employe` sont remplacés par `par_devise` (`{ "JPY": { "total", "par_jour", "par_employe" }, ... }`, objet vide sans coût visible) ; `sans_taux` reste global. L'endpoint a été publié quelques heures plus tôt (PR #20) : le contrat est corrigé tout de suite, sans révision d'API.
- Grille du planning : `cout_libelle` dans la devise du magasin du shift ; `totaux_cout` garde ses libellés (`total_libelle`, `par_jour`, `par_employe`) mais ils concatènent les montants par devise triés par code (« 10 000 JPY + 50 EUR ») ; ajout de `par_devise` (totaux entiers) ; `total` vaut `null` s'il y a plusieurs devises.
- Contrat `CalculCout::coutPeriode()` : ajout compatible de `par_devise` (`{ code => {total, par_employe, par_magasin} }`) ; `devise` est la devise des montants quand elle est unique, sinon la devise globale (`total` additionne alors des devises différentes : lire `par_devise`). `REVISION` n'est pas modifiée.

### Ajouté (jalon 7, saisie et affichage du coût de shift)

- **Écrans de saisie** : Administration > Coûts (`/administration/couts` : plage de nuit, majorations de nuit et de jour férié, jours fériés ; `salaries.manage` global), taux par type de shift dans le formulaire utilisateur (par employé et par magasin) et ajustement du taux ou des minutes dans le formulaire de shift (`salaries.manage` sur le magasin ; l'ajustement est conservé quand le shift est modifié ; repère « ajusté » dans la liste des shifts).
- **Coût dans la grille du planning** : par shift (une seule fois pour une nuit, « Aucun taux » sans taux, « ajusté », y compris dans les blocs d'une heure ou moins) et totaux par jour (vue semaine) ou par employé (vue jour), calculés depuis les coûts visibles. Clés `cout`, `cout_libelle` et `totaux_cout` absentes sans `salaries.view` sur le magasin du shift.
- **Coût dans l'API REST v1** : `cout` (entier, `null` sans taux) et `cout_ajuste` par shift, avec le même droit par magasin, calculés en une passe (pas de N+1). Jamais dans `ShiftPresenter` ni dans les webhooks. Détail : `docs/dev.md`.
- **Totaux de coût dans l'API REST v1** : `GET /api/v1/shifts/couts?du=&au=` (filtres `store_id`, `user_id`) renvoie `par_devise` (code de devise => `total`, `par_jour`, `par_employe`) et `sans_taux`, limités aux magasins où le jeton détient `salaries.view` (jamais de 403, totaux vides sinon).

### Ajouté (jalon 7, tâche 0 ter : coût de shift complet et révision 5 du contrat)

- **Coût de shift** (`CoutShift`, source unique, sans second calcul) : majorations de nuit (plage et coefficient) et de jour férié (liste de jours et coefficient) par organisation, taux par type de shift (tranches horaires, historisés par date d'effet), ajustement du taux ou des minutes par shift. Sans règle, le coût reste `taux x durée nette` à l'identique. Entiers, un seul arrondi au demi vers le haut. Détail et écarts avec l'ancien `ShiftWageCalculator` : `docs/dev.md`.
- Migrations tenant : table `taux_horaires_types`, colonnes `shifts.taux_ajuste` et `shifts.minutes_ajustees`. Services avec droit `salaries.manage` et journal : `ReglagesCout`, `TauxHoraires::definirPourType`, `AjustementsShift` ; nouvelles actions de journal `salaries.type_rate_set` et `salaries.shift_adjusted`.
- `ContractVersion::REVISION` passe à 5 : `Kintai\Contract\Salaires\CalculCout` (`devise()`, `coutShift()`, `coutPeriode()`) et `CalculRefuse`, `salaries.view` vérifiée par magasin. Un bundle qui l'exige déclare `contrat_revision` 5, et un bundle qui exige la révision 6 est refusé avec un message clair.
- Non fait : écrans de saisie des réglages, des taux par type et de l'ajustement par shift ; coût dans la grille et l'API.

### Ajouté (jalon 7, tâche 0 bis : révision 4 du contrat des bundles)

- `ContractVersion::REVISION` passe à 4 (`COURANTE` reste 1). Tout est optionnel, un bundle qui n'en déclare rien n'est jamais affecté ; un bundle qui en déclare exige `contrat_revision` 4, et un bundle qui exige la révision 5 est refusé avec un message clair.
- **Types de notification** : `Bundle::typesNotification()` (`Notifications\TypeDeNotification`), affichés dans les préférences de l'utilisateur (clé `<slug>:<cle>`, sans effet si le bundle est inactif) ; façade `Kintai\Contract\Notifications\Notificateur::envoyer()` pour notifier des utilisateurs précis (préférences et canaux respectés, garde de tenant, type d'un bundle actif seulement, chemin relatif seulement).
- **Événement `Evenements\DemandeModifiee`** (demande, type, ancien et nouveau statut, acteur, demandeur, magasin), émis par le moteur de demandes après la transaction, en plus de `DemandeChangee`, écoutable via `ecouteurs()`.
- **Service `Shifts\EcritureShifts`** (`creer`, `modifier`, `reassigner`, `supprimer`) : écriture de shifts pour un acteur donné par `ShiftWriter` (droits, chevauchement, journal, webhook, `ShiftEnregistre`), refus signalés par `EcritureRefusee`.
- **Types de demande** : `Demandes\DestinatairesSupplementaires` (notifier d'autres utilisateurs, ex. le collègue d'un échange de shifts ; nouveau type de notification du noyau « Demande qui me concerne ») et `Demandes\RefusDelegue` (un utilisateur désigné sans permission d'approbation voit la demande et peut la refuser, jamais l'approuver). Non fait : la demande n'apparaît pas dans « À traiter » du délégué.
- **Modifié** : `NotificationKintai::$type` accepte `TypeNotification|string` (clé `cle()` normalisée à la lecture) : un e-mail déjà en file d'attente avec l'ancienne forme (énumération) reste lisible. Un type de notification dont le bundle est désactivé s'affiche « Notification d'un module ».
### Ajouté (jalon 7, tâche 0 : révision 3 du contrat des bundles)

- `ContractVersion::REVISION` passe à 3. Ajouts compatibles et optionnels de `Bundle` (défaut `[]`) : `fournisseursPointages()`, `fournisseursVentes()`, `tachesCron()`, `sectionsProfil()`, `fonctionsMagasin()` ; un bundle qui n'en déclare pas n'est jamais affecté, un bundle qui en déclare exige `contrat_revision` 3, et un bundle qui exige la révision 4 est refusé avec un message clair.
- Événements du noyau écoutables via `ecouteurs()` : `EmployeCree` (création d'un employé), `ShiftEnregistre` (émis par `ShiftWriter`, donc écrans, API et import) et `ShiftOuvertClos` (classe seule, émise par le bundle qui porte les shifts ouverts). Sans écouteur : aucun effet ; l'échec d'un écouteur est journalisé et n'annule rien.
- Agrégateurs `App\Pointage\Pointages` et `App\Ventes\Ventes` (liste vide sans fournisseur, fournisseur en panne journalisé et ignoré) et exécuteur `App\Plugins\ExecuteurCron` : commande `kintai:bundles:cron` planifiée chaque minute, chaque organisation active x chaque bundle activé, l'échec d'une organisation n'arrête pas les autres.
- `BundleSurface::sectionsProfilPour()` et `fonctionsMagasinPour()` (filtrées par activation et permission). Documentation : `docs/creer-un-bundle.md` (et traductions).

### Ajouté (journal d'activité)

- **Journal d'activité** par organisation (table `activity_logs`, migrations tenant `2026_12_10_*`) : connexions et échecs, shifts (créés, modifiés, supprimés, par `ShiftWriter`, donc écrans, API et futur import), utilisateurs, magasins, rôles et attributions de rôle. Métadonnées minimales : jamais de secret, de note ni d'identifiant saisi ; l'IP n'est gardée que pour les connexions.
- Écran **Administration > Journal d'activité** (filtres période, utilisateur, action, magasin ; pagination), `GET /api/v1/activity`, permission `admin.activity` (propriétaire, rôle global), purge nocturne `kintai:activite:purger` (`KINTAI_ACTIVITE_RETENTION_JOURS`, 365 par défaut, 0 = tout garder).

### Modifié

- **Numérotation** : la première version publiée est **0.0.1** (majeur.mineur.correctif) ; `config/kintai.php` passe de 0.4.0 à 0.0.1. Conséquence : un bundle dont le `noyau_min` dépasse 0.0.1 (ex. l'ancien « congés » à 0.4.0) est refusé comme trop récent tant que son manifeste n'est pas aligné.
- **Fichiers de release** : `Kintai-{version}.zip` et `Kintai-{version}.zip.sig` (majuscule), nom partagé entre `Release::nomArchive()` et le workflow.
- **Webhooks en auto-hébergé** : le réseau local est autorisé (décision prise) ; en SaaS, https et adresses publiques seulement.

### Ajouté

- **Apparence de l'organisation** (permission `admin.appearance`, donnée au rôle owner par migration) : palette (accent clair et sombre en `#rrggbb`, aperçu, contraste WCAG AA vérifié côté serveur, réinitialisation) et menu principal (ordre et visibilité des entrées ; l'accès à l'administration reste obligatoire ; masquer ne retire aucun droit). Réglages dans la table tenant `settings`. Changements de palette et de menu inscrits au journal d'activité (couleurs hex et clés d'entrées seulement).
- **Coût de shift et taux horaires** : service unique `CoutShift` (durée nette × taux, entiers, arrondi au demi vers le haut, devise `KINTAI_DEVISE`, JPY par défaut) ; taux par employé et par magasin, historisés par date d'effet (table `taux_horaires`, un changement ajoute une ligne : le coût du passé ne bouge pas) ; permissions `salaries.view` et `salaries.manage` (propriétaire par migration, aucun autre rôle) ; coût, sous-totaux par employé et total de semaine dans la liste des shifts ; saisie du taux dans le formulaire utilisateur. Hors périmètre : majorations, taux par type de shift, ajustement par shift, grille et API.
- **Import Excel de shifts** (`/shifts/importer`, permission `shifts.import`, donnée migrée vers les rôles propriétaire et manager qui peuvent déjà créer et modifier des shifts) : grille de l'ancien Kintai (période lue dans le nom du fichier, ex. `2025年01月`), aperçu sans écriture (OK, conflit, chevauchement, employé inconnu, shift à réaffecter, doublon, avertissements de lecture), alias de noms par magasin (table `shift_import_aliases`), import partiel avec rapport (créés, réaffectés, ignorés avec raison), écritures par `ShiftWriter` uniquement. Un shift identique d'un employé désactivé du même nom est réaffecté au nouvel employé. **Aucun shift existant n'est supprimé** (différence voulue avec l'ancien import). Fichier gardé une heure au plus dans le stockage privé de l'organisation.
- **Profil, avatars et service de fichiers par organisation** : page `/profil` (nom, langue, photo), photo d'un employé modifiable par qui peut le modifier, route d'affichage tenant authentifiée avec contrôle d'accès (disque privé de l'organisation, `nosniff`, cache privé), envoi validé sur le contenu et ré-encodé par GD (EXIF/GPS et contenu actif supprimés, 256 px et miniature, WebP ou JPEG), ancien fichier supprimé au remplacement et à l'effacement de l'utilisateur, avatar ou initiales dans l'en-tête et la liste des utilisateurs. Migration tenant `2026_12_12_000100` (colonne `users.avatar`), à appliquer avec `kintai:tenants:migrate`.
- **API REST v1** (`/api/v1`) : jetons Bearer par utilisateur dans la base de l'organisation (hachés, montrés une seule fois, expiration, lecture seule), droits RBAC relus à chaque requête, pagination `{data, meta}` (20 par défaut, 200 au plus), plafond par jeton. Ressources : magasins, utilisateurs, types de shift, shifts (écriture par `ShiftWriter`), disponibilités, demandes (décision par le moteur). Documentation : `docs/api-v1.md`.
- **Webhooks sortants** signés (HMAC-SHA256 sur l'horodatage et le corps), secret chiffré, trois tentatives, aucune redirection suivie, protection SSRF en SaaS ; événements `shift.created`, `shift.updated`, `shift.deleted`, `demande.decided`.
- **Contrat de bundle, révision 2** : `Bundle::routesApi()` (routes d'API des bundles sous `/api/v1/extensions/<slug>`) et `Bundle::evenementsWebhook()`.
- Écrans **Administration > Jetons d'API** et **Webhooks** (permissions `admin.api`, `admin.webhooks`, rôle propriétaire).
- **PWA** : manifeste, service worker servi par la route `/sw.js` (cache limité aux assets de build, jamais de HTML ni d'API), page hors ligne, version du cache dérivée automatiquement du build.
- **Sauvegardes** : commande `kintai:backup` (bases de toutes les organisations et fichiers, archive zip, rétention), planifiée chaque nuit, écran d'administration (auto-hébergé), endpoint `POST /api/cron/sauvegarde` protégé par jeton Bearer (`KINTAI_CRON_TOKEN`), restauration documentée (`docs/sauvegardes.md`).
- **Installateur web** `public/install.php` (sans Node) : prérequis, SQLite ou MySQL, `.env` sans exposition de secret, migrations, organisation et propriétaire, licence facultative, verrou (aussi pour les instances existantes), reprise après interruption.
- **Tableau de bord** : widgets du noyau (shifts du jour dans le fuseau de chaque magasin, demandes à traiter, absences du jour) puis widgets des bundles.
- Documentation : installation, création de bundle, API, sauvegardes, `docs/PARITE.md`.

### Modifié

- **Palier gratuit** : 1 magasin, 15 utilisateurs actifs (au lieu de 10) et 5 bundles actifs simultanément au choix (au lieu d'aucun). Au plafond, seule l'activation d'un nouveau bundle est refusée ; un bundle déjà actif le reste. Écran Licence et écran des bundles affichent « x/5 ».
- Catalogue de permissions : `admin.api`, `admin.webhooks`, `admin.backups` (attribuées au propriétaire par migration).
- `ContractVersion::REVISION` passe à 2.

## Jalon 6a : licence, mises à jour, administration

Client de licence (jeton RS256, quotas, mode dégradé), mises à jour par archive signée Ed25519 avec retour arrière, écran des bundles, espace d'administration regroupé, espace super-admin SaaS. Voir `docs/dev.md`.

## Jalons 1 à 5

Squelette multi-tenant, noyau métier (utilisateurs, magasins, shifts, rôles), moteur de plugins, grille de planning, moteur de demandes, notifications, absences. Voir `docs/dev.md`.
