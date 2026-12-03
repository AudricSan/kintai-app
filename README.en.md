🌐 Source of truth: the French version ([README.md](README.md)). Also available in: [Français](README.md) · [日本語](README.ja.md)

# Kintai

Schedule and attendance management (interactive planning, requests, notifications, dashboard) for multi-store organizations, either **self-hosted** (one organization) or as **SaaS** (one database per organization). Laravel 13, Livewire (CSP-safe mode), and a planning grid built as a Vue island; no Node is needed on the customer side (compiled assets are shipped).

Features are added through **bundles** (leave, time clock, swaps...): a single versioned contract, enabled per organization.

## Documentation

| Topic | Document |
|---|---|
| Installing (web installer, requirements, cron) | [docs/i18n/en/installation.md](docs/i18n/en/installation.md) |
| REST API v1, tokens, webhooks | [docs/i18n/en/api-v1.md](docs/i18n/en/api-v1.md) |
| Backups and restore | [docs/i18n/en/sauvegardes.md](docs/i18n/en/sauvegardes.md) |
| Writing a bundle | [docs/i18n/en/creer-un-bundle.md](docs/i18n/en/creer-un-bundle.md) |
| Development notes (isolation, authorization, planning, requests, license, updates), in French | [docs/dev.md](docs/dev.md) |
| What remains for parity with the old Kintai | [docs/i18n/en/PARITE.md](docs/i18n/en/PARITE.md) |
| Change history, in French | [CHANGELOG.md](CHANGELOG.md) |

## v1 features

Planning (week/day grid, month, list, printing), shifts and shift types, availabilities, users, stores, roles and per-store permissions, request engine, notifications, dashboard, i18n fr/en/ja, REST API and signed webhooks, PWA, backups, license, signed updates, consolidated administration, SaaS super-admin area, web installer.

## Getting started (development)

```bash
composer setup     # dépendances, .env, clé, migrations, build des assets
composer dev       # serveur de développement
composer test      # tests + Larastan (niveau 6, sans baseline) + Pint en vérification
npm test           # tests de la grille de planning et de la PWA (Vitest)
```

## Tooling

- Tests: PHPUnit (`php artisan test`); front end: Vitest (`npm test`).
- Static analysis: Larastan level 6, no baseline (`phpstan.neon`).
- Style: Pint, Laravel preset (`pint.json`), applied with `vendor/bin/pint`.
- CI: `.github/workflows/ci.yml`, PHP 8.3 and 8.4.
- After any change to `resources/css` or `resources/js`: run `npm run build` and commit `public/build`.
- Health check: `GET /up`.
