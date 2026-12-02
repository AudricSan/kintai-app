# Kintai

Gestion de plannings et de présences (planning interactif, demandes, notifications, tableau de bord) pour organisations multi-magasins, en **auto-hébergé** (une organisation) ou en **SaaS** (une base de données par organisation). Laravel 13, Livewire (mode CSP-safe), une grille de planning en îlot Vue ; aucun Node n'est nécessaire chez le client (les assets compilés sont livrés).

Les fonctions s'ajoutent par des **bundles** (congés, pointage, échanges...) : un contrat unique et versionné, activation par organisation.

## Documentation

| Sujet | Document |
|---|---|
| Installer (installateur web, prérequis, cron) | [docs/installation.md](docs/installation.md) |
| API REST v1, jetons, webhooks | [docs/api-v1.md](docs/api-v1.md) |
| Sauvegardes et restauration | [docs/sauvegardes.md](docs/sauvegardes.md) |
| Écrire un bundle | [docs/creer-un-bundle.md](docs/creer-un-bundle.md) |
| Notes de développement (isolation, autorisations, planning, demandes, licence, mises à jour) | [docs/dev.md](docs/dev.md) |
| Ce qui reste pour la parité avec l'ancien Kintai | [docs/PARITE.md](docs/PARITE.md) |
| Historique des changements | [CHANGELOG.md](CHANGELOG.md) |

## Fonctions de la v1

Planning (grille semaine/jour, mois, liste, impression), shifts et types de shift, disponibilités, utilisateurs, magasins, rôles et permissions par magasin, moteur de demandes, notifications, tableau de bord, i18n fr/en/ja, API REST et webhooks signés, PWA, sauvegardes, licence, mises à jour signées, administration regroupée, espace super-admin SaaS, installateur web.

## Démarrage (développement)

```bash
composer setup     # dépendances, .env, clé, migrations, build des assets
composer dev       # serveur de développement
composer test      # tests + Larastan (niveau 6, sans baseline) + Pint en vérification
npm test           # tests de la grille de planning et de la PWA (Vitest)
```

## Outillage

- Tests : PHPUnit (`php artisan test`) ; front : Vitest (`npm test`).
- Analyse statique : Larastan niveau 6, sans baseline (`phpstan.neon`).
- Style : Pint, preset Laravel (`pint.json`), appliqué avec `vendor/bin/pint`.
- CI : `.github/workflows/ci.yml`, PHP 8.3 et 8.4.
- Après toute modification de `resources/css` ou `resources/js` : `npm run build` et commiter `public/build`.
- Santé : `GET /up`.
