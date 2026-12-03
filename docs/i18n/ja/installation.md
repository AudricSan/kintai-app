🌐 原文：フランス語版が正です（docs/installation.md）。

# インストールガイド（セルフホスト）

## 必要要件

- PHP 8.3 以上。拡張機能 `mbstring`、`openssl`、`pdo`（および `pdo_sqlite` または `pdo_mysql`）、`ctype`、`json`、`tokenizer`、`xml`、`dom`、`fileinfo` が必要です。`zip`（バックアップ用）と `curl` も推奨します。
- `public/` フォルダーを公開するWebサーバー（`mod_rewrite` を有効にした Apache の場合は `public/.htaccess` が付属しています。Nginx の場合は通常の Laravel 用設定を使います）。
- Node は不要です。リリースのアーカイブには `vendor/` とコンパイル済みのアセット（`public/build`）が含まれています。
- 毎分実行する cron タスク：`* * * * * php /chemin/vers/kintai/artisan schedule:run`（夜間バックアップ、ライセンス確認、アップデートに使います）。
- MySQL/MariaDB（任意）：空のデータベースと、**データベースを作成できる**ユーザー（Kintai は組織ごとに1つデータベースを作成します）。

## Web インストーラーによるインストール

1. 最新リリースのアーカイブ `kintai-X.Y.Z.zip` をダウンロードし、サーバー上で展開します。`storage`、`bootstrap/cache`、`database` の各フォルダーと、ルートフォルダー（`.env` を作成するため）は、Webサーバーが書き込める状態にしてください。
2. `https://votre-site/install.php` を開きます。
3. インストーラーがサーバー（PHP、拡張機能、書き込み権限）を確認します。赤で表示された項目は修正してください。
4. 次の項目を入力します。言語、データベース（SQLite は入力不要、MySQL はサーバー、ポート、データベース名、ユーザー、パスワードが必要）、サイトの公開URL、組織名、オーナー（名前、メールアドレス、12文字以上で大文字・小文字・数字を含むパスワード）、ライセンスキー（お持ちの場合のみ。任意）。
5. インストーラーはデータベースを検証し、`.env` を書き出し（アプリケーションキーを生成、パーミッションは 0600）、マイグレーションを実行して、組織とそのオーナーを作成した後、自動的に**ロック**されます。
6. **`public/install.php` を削除**し、`https://votre-site/connexion` でログインします。

セキュリティ上の保証：シークレットが再表示されることはなく、`.env` 以外に書き出されることもありません。入力値は書き込む前に検証されます。他のサイトから偽造されたフォームは拒否されます（CSRF トークン）。インストーラーは各バージョンに同梱されていますが、インストールが存在する場合（ファイル `storage/installed.lock` がある、または `.env` にすでに `APP_KEY` がある場合）は応答しなくなります。中断したインストールは再実行でき、止まった箇所から再開します。

## 手動インストール（開発者向け）

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --force
npm ci && npm run build        # seulement pour travailler sur les sources
php artisan tinker             # créer l'organisation et le propriétaire (voir docs/dev.md)
```

## `.env` の主な設定

| 変数 | 役割 |
|---|---|
| `KINTAI_MODE` | `selfhosted`（1組織）または `saas`（ドメインごとに1組織） |
| `APP_URL` | 公開アドレス。本番ではこのホストだけが受け付けられます |
| `QUEUE_CONNECTION` | インストール時の既定値は `sync`。非同期送信（Webhook、メール）には `database` を指定し、`php artisan queue:work` を実行します |
| `KINTAI_LICENCE_URL`、`KINTAI_LICENCE_CLE_PRODUIT`、`KINTAI_LICENCE_CLE_PUBLIQUE_B64` | ライセンスサーバー（URL がない場合は上限なし） |
| `KINTAI_MAJ_DEPOT` | アップデート用のリリースを置いた GitHub リポジトリ |
| `KINTAI_CRON_TOKEN` | 外部 cron から呼び出すバックアップ用エンドポイントのトークン |
| `KINTAI_SAUVEGARDES_CONSERVER` | 保持するアーカイブの数（7） |
| `KINTAI_API_LIMITE` | API トークン1つあたりの1分間のリクエスト数（120） |

## インストール後

- **管理**（メニュー）：ユーザー、ロール、店舗、シフトタイプ、バンドル、API トークン、Webhook、ライセンス、アップデート、バックアップ。
- バックアップ：[sauvegardes.md](sauvegardes.md)。API：[api-v1.md](api-v1.md)。バンドルの作成：[creer-un-bundle.md](creer-un-bundle.md)。
- アップデート：管理 > アップデート の画面から行います（アップデートはスケジュールされたタスクが適用し、Web リクエスト内では実行されません）。
