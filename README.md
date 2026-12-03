# Kintai

Gestion de plannings et de présences pour organisations multi-magasins (nouvelle base Laravel).

## Démarrage

```bash
composer setup     # dépendances, .env, clé, migrations, build des assets
composer dev       # serveur de développement
composer test      # tests + Larastan (niveau 6, sans baseline) + Pint en vérification
```

## Outillage

- Tests : PHPUnit (`php artisan test`).
- Analyse statique : Larastan niveau 6, sans baseline (`phpstan.neon`).
- Style : Pint, preset Laravel (`pint.json`), appliqué avec `vendor/bin/pint`.
- CI : `.github/workflows/ci.yml`, PHP 8.3 et 8.4.
- Santé : `GET /up`.
