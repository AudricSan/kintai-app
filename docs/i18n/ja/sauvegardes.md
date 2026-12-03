🌐 原文：フランス語版が正です（docs/sauvegardes.md）。

# バックアップと復元

## バックアップの対象

`php artisan kintai:backup` は、次の内容を含むアーカイブ `storage/app/backups/kintai-AAAAMMJJ-HHMMSS.zip` を作成します。

- `bases/`：中央データベースと**各組織の**データベース（SQLite はファイルのコピー、MySQL/MariaDB は `mysqldump`。`KINTAI_MAJ_MYSQLDUMP` を参照）。
- `fichiers/<organisation>/prive` と `fichiers/<organisation>/public`：各組織のファイル。
- `kintai-sauvegarde.json`：バージョン、日付、組織。

次のものは含まれ**ません**：`.env` ファイル（シークレットを含むため、金庫など別の場所で保管してください）、コード（再インストールできます）、バックアップフォルダー自体。

アーカイブにはすべてのデータ（ハッシュ化されたパスワードを含む）が入っています。公開フォルダーの外に置き、他人と共有しないでください。SaaS では、画面とダウンロード機能は提供されません（アーカイブがすべての組織を対象とするため）。運営者がコマンドを実行し、サーバー上でアーカイブを取得します。

## スケジュール

- スケジューラーは毎晩 02:30 にバックアップを実行します。これには Laravel の標準的な cron タスク `* * * * * php /chemin/artisan schedule:run` が必要です。
- **外部スケジューラー**（cron-job.org、UptimeRobot、シェルにアクセスできないホスティング事業者の cron）：`.env` に `KINTAI_CRON_TOKEN`（長いランダムな値）を設定し、ヘッダー `Authorization: Bearer <jeton>` を付けて `POST https://votre-site/api/cron/sauvegarde` を呼び出します。トークンを URL に含めても受け付けられません。`KINTAI_CRON_TOKEN` がない場合、エンドポイントは 404 を返します。上限は1分あたり10回です。
- **保持**：`KINTAI_SAUVEGARDES_CONSERVER`（既定は7）で、新しい順に保持するアーカイブ数を指定します。フォルダーは `KINTAI_SAUVEGARDES_DOSSIER`（絶対パス）で指定します。
- 画面：**管理 > バックアップ**（オーナー、セルフホストのみ）。実行、ダウンロード、削除ができます。

アーカイブは定期的に**サーバーの外**へコピーしてください（保護対象と同じディスクにあるバックアップは、バックアップとは言えません）。

## 復元する（手動）

アプリケーションを停止した状態で行ってください。復元すると現在のデータが置き換わります。

1. アプリケーションをメンテナンスモードにします：`php artisan down`。
2. アーカイブを一時フォルダーに展開します。
3. **SQLite**：各データベースファイルをそのコピーで置き換えます。`bases/` のファイル名には番号が付いています（中央データベースが `000-`、続いて組織ごとに1つ）。`NNN-` の接頭辞を取り除くと元のファイル名になります（`database/` 内、または `KINTAI`/`tenancy.database.sqlite_directory` のフォルダー内）。置き換えたデータベースの隣に古い `-wal` や `-shm` ファイルが残っている場合は、それらも削除してください。`bases/` の `manifeste.json` には、各コピーの元のパスが記録されています。
4. **MySQL/MariaDB**：各ダンプをそれぞれのデータベースに再インポートします（`mysql -u utilisateur -p base < fichier.sql`）。ダンプにはデータベース名が付いています。
5. ファイル：`fichiers/<organisation>/prive` を `storage/app/tenants/<organisation>/private` へ、`.../public` を `storage/app/tenants/<organisation>/public` へコピーします。
6. 元の `.env` を戻します（`APP_KEY` が同じであること。同じでないと、暗号化されたシークレット（たとえば Webhook のシークレット）が読み取れなくなります）。
7. `php artisan kintai:tenants:migrate`（アーカイブが古いバージョンのものである場合、マイグレーションを追いつかせます）を実行し、続けて `php artisan up` を実行します。
8. ログインとシフト表を確認します。

必要になる前に、コピー環境で**復元をテスト**しておいてください。
