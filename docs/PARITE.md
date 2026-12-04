# Parité avec l'ancien Kintai : ce qui reste à faire

État au jalon 6b (fin de la v1). Sources : `2026-12-01-inventaire-fonctionnel.md` (ancien Kintai, 45 fonctions) et le design du nouveau Kintai. Légende : **Fait** = présent et testé dans le noyau ou un bundle ; **Reste** = à faire pour la parité ; **Écarté / reporté** = décision à reposer.

La v1 est volontairement le noyau et le moteur de plugins : la parité se livre bundle par bundle, à raison d'environ un par mois.

## Déjà là (v1)

| Fonction de l'ancien Kintai | Dans le nouveau |
|---|---|
| Shifts, types de shift, disponibilités | Noyau : écrans, planning (grille semaine/jour interactive, mois, liste, impression A4 paysage), fuseaux par magasin, chevauchements |
| Utilisateurs, magasins, authentification, RBAC dynamique | Noyau : rôles en base par organisation, permissions par magasin, limitation de tentatives, réinitialisation |
| Demandes en attente (agrégat) et cycle de demande | Moteur de demandes du noyau (statuts, approbation, notifications), types fournis par les bundles |
| Congés (`timeoff`) | Premier bundle officiel (dépôt `kintai-bundle-timeoff`) |
| Notifications (in-app et e-mail, préférences) | Noyau |
| Tableau de bord (widgets) | Noyau : shifts du jour, demandes à traiter, absences ; widgets déclarés par les bundles |
| i18n fr/en/ja | Fichiers JSON, repli sur le français, `composer check-lang` |
| API REST v1, jetons | `/api/v1`, jetons par utilisateur et organisation, pagination, webhooks sortants signés (nouveau) |
| Journal d'activité (audit) | Noyau : table tenant `activity_logs` alimentée par les actions sensibles (connexion et échec, shifts via `ShiftWriter`, utilisateurs, magasins, rôles) ; écran **Administration > Journal d'activité** filtrable et paginé, `GET /api/v1/activity`, permission `admin.activity` (propriétaire), purge nocturne `kintai:activite:purger` (rétention `KINTAI_ACTIVITE_RETENTION_JOURS`, 365 jours par défaut). Hors périmètre, resté à faire : export CSV (ligne Exports), purge manuelle depuis l'écran, journal d'accès HTTP automatique, vue du fichier d'erreurs, recherche libre, valeurs avant/après, rétention réglable à l'écran, journalisation des réglages et de l'import Excel (à brancher avec leurs branches) |
| PWA | Manifeste, service worker par route, page hors ligne |
| Installateur web | `public/install.php`, verrouillé ; SQLite ou MySQL |
| Sauvegarde | `kintai:backup`, rétention, écran, endpoint cron ; restauration **manuelle** documentée |
| Mise à jour | Archive signée, retour arrière, déclenchée par l'admin ou le cron |
| Licence | Client du serveur de licences, quotas, mode dégradé |
| Moteur de bundles | Contrat versionné (révision 2), activation par organisation, écran d'administration |
| Profil, avatars, optimisation d'images, stockage de fichiers | Noyau : page Profil (nom, langue, avatar), avatar d'un employé modifiable par qui peut le modifier, service de fichiers par organisation (disque privé, route tenant authentifiée), ré-encodage GD (EXIF supprimé, 256 px + miniature). Hors périmètre : changement de mot de passe connecté, avatar dans la grille du planning, anonymisation (point d'ancrage prêt), thème enregistré côté serveur |
| Multi-tenant SaaS, super-admin | Une base par organisation ; espace super-admin (organisations, suspension) |
| Thèmes éditables | Palette de l'organisation modifiable par l'owner (écran « Apparence », permission `admin.appearance`) : accent clair et sombre en `#rrggbb`, aperçu, contraste WCAG AA vérifié côté serveur, réinitialisation. Hors périmètre : mascottes, autres jetons (fonds, polices) |
| Navigation configurable | Ordre et visibilité des entrées du menu principal par organisation (même écran) ; masquer ne retire aucun droit, l'accès à l'administration est obligatoire |
| Calcul de coût de shift et taux par employé | Noyau : `CoutShift` (source unique : durée nette × taux, entier, arrondi au demi vers le haut, devise du magasin du shift, `stores.devise`, JPY par défaut ; `KINTAI_DEVISE` en repli ; totaux par devise) ; taux par employé et par magasin, historisés par date d'effet ; permissions `salaries.view` / `salaries.manage` (propriétaire seulement par défaut) ; coût, sous-totaux et total de semaine dans la liste des shifts ; taux saisi dans le formulaire utilisateur. **Majorations de nuit et de jour férié** (réglages par organisation), **taux par type de shift** (tranches) et **ajustement du taux ou des minutes par shift** portés dans le même service ; contrat de bundle `CalculCout` (révision 5). Écran des réglages de majorations fait (Administration > Coûts, `salaries.manage` global). Saisie des taux par type faite (par employé et par magasin, dans le formulaire utilisateur). Saisie de l'ajustement par shift faite (formulaire de modification, `salaries.manage` ; ajustement conservé quand le shift est modifié). Coût dans la grille du planning fait (par shift, y compris les blocs courts, et totaux par jour et par employé) et dans l'API REST v1 (`cout`, `cout_ajuste` par shift), seulement avec `salaries.view` sur le magasin du shift. Totaux de coût dans l'API REST v1 faits (`GET /api/v1/shifts/couts`, fenêtre `du`/`au`), par devise de magasin (`par_devise` ; contrat volontairement incompatible avec les champs globaux publiés quelques heures plus tôt, PR #20). Les changements de taux sont écrits au journal d'activité (`salaries.rate_set`) |

## Bundles officiels pas encore faits

| Bundle | Rôle (ancien Kintai) | Notes pour la refonte |
|---|---|---|
| Pointage (`timeclock`) | Entrée/sortie, historique, gestion admin | Fournit des heures réelles ; API |
| Échanges de shifts (`shift-swap`) | Proposition, acceptation, application par un manager | Type de demande du moteur ; chevauche les shifts ouverts |
| Shifts ouverts (`shift-claim`) | Publication, candidatures, approbation | Type de demande ; section du formulaire de shift |
| Rapport journalier (`daily-report`) | Brouillon, soumis, validé ; ventes | Fournit les ventes lues par le salaire |
| Salaire (`salary-report`) | Rapports mensuels préremplis, PDF | Dépend du rapport journalier ; s'appuyer sur `CoutShift` (noyau) comme source unique, sans second calcul |
| Messagerie (`messaging`) | Messagerie interne | Notifications existantes à réutiliser |
| Annuaire (`team-directory`) | Profil enrichi et annuaire | Section de profil |
| Photos de magasin (`store-photos`) | Photos hebdomadaires de l'espace de vente | Utilise le service de fichiers par organisation (fait avec les avatars, voir `docs/dev.md`) |
| Carnet (`notebook`) | Notes d'équipe sur le tableau de bord | Widget de bundle (le contrat le permet déjà) |
| Rapports RH (`hiring-report` + `resignation-report`) | Embauche et démission fusionnés | Un seul bundle, un seul modèle « rapport sur un employé » |
| Vérification du planning (`planning-check`) | Confirmation des shifts du lendemain, PDF, escalade | Utilise cron et notifications |

## Noyau : fonctions de l'ancien Kintai absentes

| Fonction | État | Remarque |
|---|---|---|
| Import Excel de shifts | Fait | Format grille de l'ancien Kintai (un bloc par jour, une colonne par 30 min), période lue dans le nom du fichier ; aperçu avant écriture, alias de noms par magasin, import partiel avec rapport, passe par `ShiftWriter` ; **ne supprime jamais** de shift existant (l'ancien import supprimait les shifts absents du fichier) |
| Wiki / documentation intégrés, pages légales | Reste (décision reportée) | À reposer : wiki intégré ou liens vers la doc publique |
| Mascottes Kitsune/Tanuki | Reste (décision reportée) | Réglage owner |
| Édition des traductions depuis l'interface | Reste | Les fichiers `lang/*.json` se modifient à la main ; l'ancienne page « Langues » n'existe pas |
| Réglages d'instance (identité, fuseau, maintenance, e-mail, test d'envoi) | Reste | Regrouper en une page par onglets |
| Exports PDF/Excel (planning, utilisateurs, activité) | Reste | Impression A4 du planning faite |
| Agendas iCal et Google | Reste | Flux iCal par jeton, synchronisation Google |
| Notifications push web | Reste | L'API mobile/FCM de l'ancienne version n'est pas reprise |
| Anonymisation et export d'un utilisateur | Reste | |
| Alertes système | Reste | |
| Vues du planning : conflits, suppression en masse, création rapide | Reste | La grille interactive couvre la création et le déplacement |
| Statistiques et rentabilité de magasin, analytics | Reste | |
| Réinitialisation de l'instance | Reste (décision reportée) | Zone dangereuse des réglages |
| Support : signalement d'un problème vers GitHub | Reste | |
| Changement d'appareil, « se souvenir de moi » avancé | Partiel | « Se souvenir de moi » est fait |
| API : notifications, push, iCal, préférences, taux | Reste | L'API v1 couvre magasins, utilisateurs, shifts, types, disponibilités, demandes ; les bundles étendent par `routesApi()` |
| API : écriture des disponibilités, des utilisateurs et des magasins | Reste | Lecture seule aujourd'hui (shifts : lecture et écriture) |
| Gestionnaire de bundles (marché, installation) | Reste | Paquet optionnel `kintai/bundle-manager` (dépôt voisin) ; le noyau n'en dépend pas |

## Points de v1 à traiter avant de la publier

- Générer la paire de clés de release (`php scripts/generate-release-keys.php`) et coller la clé publique dans `App\Maj\ClePublique` ; créer le secret `KINTAI_RELEASE_SIGNING_KEY` côté GitHub.
- Nom des assets de release : décidé, `Kintai-{version}.zip` et `.zip.sig` (première version publiée : 0.0.1).
- MySQL/MariaDB : sauvegarde, mises à jour et installateur validés contre MariaDB 11.8 (tâche CI `mariadb`) ; MySQL 8 et la restauration restent à tester.
- Icônes PWA : PNG générés à partir d'un « K » provisoire ; à remplacer par l'identité visuelle définitive.
- Webhooks en auto-hébergé : le réseau local est autorisé (décision prise) ; `https` obligatoire et adresses publiques seulement en SaaS.
- Documentation : README et `docs/` traduits en anglais et en japonais (`README.en.md`, `README.ja.md`, `docs/i18n/`), sauf `docs/dev.md` et `CHANGELOG.md` (français seulement).
- Version du noyau : 0.0.1 (première version publiée), incrémentée à chaque release suivante.
