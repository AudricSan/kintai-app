🌐 原文：フランス語版が正です（README.md）。

[Français](README.md) | [English](README.en.md) | 日本語

# Kintai

複数店舗を持つ組織向けの、シフト表と勤怠の管理ツールです（インタラクティブなシフト表、申請、通知、ダッシュボード）。**セルフホスト**（1組織）でも **SaaS**（組織ごとに1つのデータベース）でも利用できます。Laravel 13、Livewire（CSP セーフモード）、シフト表のグリッドには Vue のアイランドを採用しています。お客様側で Node は不要です（コンパイル済みのアセットを同梱しています）。

機能は**バンドル**（休暇、打刻、シフト交換など）として追加します。バージョン管理された単一のコントラクトに基づき、組織ごとに有効化できます。

## ドキュメント

| テーマ | ドキュメント |
|---|---|
| インストール（Web インストーラー、必要要件、cron） | [docs/i18n/ja/installation.md](docs/i18n/ja/installation.md) |
| REST API v1、トークン、Webhook | [docs/i18n/ja/api-v1.md](docs/i18n/ja/api-v1.md) |
| バックアップと復元 | [docs/i18n/ja/sauvegardes.md](docs/i18n/ja/sauvegardes.md) |
| バンドルの作り方 | [docs/i18n/ja/creer-un-bundle.md](docs/i18n/ja/creer-un-bundle.md) |
| 開発メモ（分離、認可、シフト表、申請、ライセンス、アップデート）（フランス語） | [docs/dev.md](docs/dev.md) |
| 旧 Kintai との機能同等性に向けた残作業 | [docs/i18n/ja/PARITE.md](docs/i18n/ja/PARITE.md) |
| 変更履歴（フランス語） | [CHANGELOG.md](CHANGELOG.md) |

## v1 の機能

シフト表（週・日グリッド、月表示、リスト、印刷）、シフトとシフトタイプ、稼働可能時間、ユーザー、店舗、店舗単位のロールと権限、申請エンジン、通知、ダッシュボード、多言語対応（フランス語・英語・日本語）、REST API と署名付き Webhook、PWA、バックアップ、ライセンス、署名付きアップデート、まとめられた管理画面、SaaS 向けのスーパー管理者スペース、Web インストーラー。

## 開発の始め方

```bash
composer setup     # dépendances, .env, clé, migrations, build des assets
composer dev       # serveur de développement
composer test      # tests + Larastan (niveau 6, sans baseline) + Pint en vérification
npm test           # tests de la grille de planning et de la PWA (Vitest)
```

## 開発ツール

- テスト：PHPUnit（`php artisan test`）、フロントエンドは Vitest（`npm test`）。
- 静的解析：Larastan レベル6、ベースラインなし（`phpstan.neon`）。
- コードスタイル：Pint、Laravel プリセット（`pint.json`）。`vendor/bin/pint` で適用します。
- CI：`.github/workflows/ci.yml`、PHP 8.3 と 8.4。
- `resources/css` または `resources/js` を変更した後は、`npm run build` を実行し、`public/build` をコミットします。
- ヘルスチェック：`GET /up`。
