🌐 原文：フランス語版が正です（docs/api-v1.md）。

# REST API v1

プレフィックス：`/api/v1`。セッションを使わない API で、組織のユーザーに紐づく **Bearer トークン**で認証します。レスポンスは常に JSON です。

## 認証

1. オーナー（権限 `admin.api`）が **管理 > APIトークン** でトークンを作成します。名前、「読み取り専用」オプション、有効期限（任意）を指定します。
2. トークン（`kt_<id>.<secret>`）は**一度しか表示されません**。保存されるのは sha256 ハッシュのみです。
3. 各リクエストで `Authorization: Bearer <jeton>` を送信します。

トークンは**所属する組織の**データベースの中にだけ存在し、別の組織では使えません。トークンは、ユーザーの**現在の**権限で動作します（ロールはリクエストごとに読み直され、トークンにコピーされることはありません）。無効化されたアカウント、期限切れまたは失効したトークンには `401` が返ります。「読み取り専用」トークンによる書き込みには `403` が返ります。

SaaS では、呼び出したドメインの組織が対象になります（`https://acme.exemple.com/api/v1/...`）。セルフホストでは唯一の組織が対象です。

## 制限とエラー

- 上限：トークン1つあたり1分間に120リクエスト（`KINTAI_API_LIMITE`）。超過すると `429` が返ります。
- `401` は未認証、`403` は権限不足、`404` はリソースが存在しない、**またはそのトークンから見えない**、`409` は申請の状態遷移が無効、`422` は検証エラー（`{message, errors}`）です。

## ページネーション

一覧は `?page=`（既定は1）と `?limit=`（既定は20、最大200）を受け付け、次の形式で返します。

```json
{ "data": [ ... ], "meta": { "total": 42, "page": 1, "limit": 20, "pages": 3 } }
```

## リソース

| メソッドとパス | 権限 | 備考 |
|---|---|---|
| `GET /moi` | なし | ユーザー、トークン、権限（`global` または店舗の一覧） |
| `GET /magasins`、`GET /magasins/{id}` | `stores.view` | フィルター `actif` |
| `GET /utilisateurs`、`GET /utilisateurs/{id}` | `users.view` | フィルター `actif`、`store_id` |
| `GET /types-de-shift`、`GET /types-de-shift/{id}` | `shift_types.view` | |
| `GET /shifts`、`GET /shifts/{id}` | `shifts.view` | フィルター `store_id`、`user_id`、`du`、`au`（現地の日付 `Y-m-d`） |
| `POST /shifts` | `shifts.create` | `store_id`、`user_id`、`date`、`heure_debut`、`heure_fin`（店舗の現地時刻）。任意で `shift_type_id`、`pause_minutes`、`notes` |
| `PATCH /shifts/{id}` | `shifts.update` | 送信したフィールドだけが変更されます。店舗は変更できません |
| `DELETE /shifts/{id}` | `shifts.delete` | |
| `GET /disponibilites` | なし | 自分の分。他の従業員は `?user_id=`（`shifts.view` に従います） |
| `GET /demandes`、`GET /demandes/{id}` | 種類による | 自分の分。`?a_traiter=1` で自分が判断できるもの |
| `POST /demandes/{id}/approuver`、`.../refuser` | 種類による | `commentaire` は任意 |
| `GET /activity` | `admin.activity`（グローバルロール） | アクティビティログ（新しい順）。フィルター `du`、`au`（`Y-m-d`、アプリケーションのタイムゾーン）、`user_id`、`store_id`、`action`（例 `shift.created`）。各行：`id`、`date`、`user_id`、`action`、`sujet`（`type`、`id`）、`store_id`、`meta` |

対象範囲はアプリケーションと同じです。店舗マネージャーは自分の店舗のデータだけを閲覧・書き込みできます。シフトの書き込みは画面と同じサービスを通ります（店舗ごとの認可、重複、欠勤の確認）。レスポンスには `avertissements`（申告された稼働可能時間に関するもので、書き込みを妨げることはありません）が含まれます。時刻は**店舗の現地時刻**です（API で UTC は使いません）。

## バンドルによる拡張

`routesApi()`（コントラクト、リビジョン2）を宣言したバンドルは、`/api/v1/extensions/<slug>/...` の下にルートを追加できます。トークン、上限、組織の解決は同じ仕組みが適用され、その組織でバンドルが有効な場合に限ります。

## 送信 Webhook

下記の「Webhook」の項を参照してください（画面は **管理 > Webhook**）。

### 配信

購読中の各イベントは、JSON の `POST` として送信されます：`{ "id": "<uuid>", "evenement": "shift.created", "organisation": "<id>", "date": "<ISO 8601>", "donnees": { ... } }`。

ヘッダー：`X-Kintai-Evenement`、`X-Kintai-Livraison`（uuid）、`X-Kintai-Timestamp`（Unix 秒）、`X-Kintai-Signature: sha256=<hmac>`。ここで `hmac = HMAC-SHA256(secret, "<timestamp>.<corps brut>")` です。受信側は署名を再計算し、定数時間で比較し、古すぎるタイムスタンプは拒否する必要があります（5分以内を推奨）。

ポリシー：2xx 以外のコードやネットワークエラーの場合は3回再試行します（1分、5分、30分後）。リダイレクトには従わず、タイムアウトは10秒です。間隔を空けた再試行には、ワーカー（`php artisan queue:work`）付きの `database` キューが必要です。`QUEUE_CONNECTION=sync`（インストーラーが設定する値）の場合は、リクエスト内で1回だけ送信されます。SaaS では `https` が必須で、プライベートアドレス、ローカルアドレス、メタデータ用アドレスは拒否されます。セルフホストではローカルネットワークも許可され（管理者の判断）、`http` も許容されます。

コアのイベント：`shift.created`、`shift.updated`、`shift.deleted`、`demande.decided`。バンドルは、スラッグを接頭辞にした独自のイベントを宣言できます。
