🌐 原文：フランス語版が正です（docs/creer-un-bundle.md）。

# バンドルを作成する

バンドルは、コアに手を加えずに Kintai へ機能を追加する PHP のフォルダーです。ページ、メニュー、権限、ダッシュボードのウィジェット、申請タイプ、欠勤、テーブル、API ルート、Webhook イベントを追加できます。コントラクトは**ただ1つ**で、バージョン管理されており（`Kintai\Contract`）、コアがバンドルに対して保証するのはこれがすべてです。

完全な注釈付きの例が `bundles-exemple/exemple/` にあります（組織ごとのノート帳）。

## 構成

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

- `slug`：小文字、数字、ハイフン、2〜40文字。バンドルが宣言するすべてのもの（ルート、権限、テーブル、イベント）の接頭辞になります。
- `contrat_revision`：コントラクトの追加機能を使う場合は必ず宣言します（申請タイプと欠勤は1、API ルートと Webhook は2、打刻・売上・cron タスク・プロフィールのセクション・店舗機能は3、通知・シフト書き込み・追加の受信者・委任拒否は4、シフトのコスト `CalculCout` は5、シフトの交換・店舗別の権限 `DroitsMagasin`・申請の一括終了 `ClotureDemandes` は6）。コアは、自分が知らないリビジョンを要求するバンドルを拒否します。リビジョンを宣言しないバンドルは、追加機能の影響を受けません。
- `confiance` は**参考情報**です。実際のレベル（公式、検証済み、サードパーティ）はサーバーの設定（`KINTAI_PLUGINS_OFFICIELS`、`KINTAI_PLUGINS_VALIDES`）で決まり、バンドル側では決められません。SaaS では公式または検証済みのバンドルだけが読み込まれます。セルフホストでは、置かれているバンドルがすべて読み込まれ、その責任は管理者にあります。

## バンドルのクラス

すべてのメソッドは任意です。提供するものだけを宣言してください。宣言は起動時に一度だけ読み込まれるため、その中で副作用を起こしてはいけません。宣言した内容が組織に対して効力を持つのは、その組織でバンドルが**有効化**されたときだけです（管理 > バンドル の画面）。

| メソッド | 役割 |
|---|---|
| `routes()` | Web ページ。プレフィックスは `/extensions/<slug>`、名前は `bundle.<slug>.*`、ミドルウェアは `web`、`auth`、`bundle` |
| `routesApi()` | REST API ルート。プレフィックスは `/api/v1/extensions/<slug>`、名前は `api.v1.bundle.<slug>.*`。Bearer トークン、リクエスト上限、読み取り専用トークンによる書き込みの拒否、バンドルが無効な場合は 404（リビジョン2） |
| `vues()`、`langues()` | ビューと翻訳のフォルダー |
| `migrations()` | 組織ごとのマイグレーション（ファイル名はスラッグを接頭辞にし、読み込み時に検証されます） |
| `permissions()` | カテゴリ => アクション。カテゴリはスラッグ（`-` は `_` になります）と同じか、`<slug>_` で始まります |
| `navigation()` | メインメニューの項目（翻訳済みラベル、ルート、権限、順序） |
| `widgets()` | ダッシュボードのウィジェット（ビュー、権限、順序、データ） |
| `ecouteurs()` | イベントクラス => リスナー（`handle` メソッド）。バンドルが有効な組織でのみ実行されます |
| `typesDeDemande()` | コアの申請エンジンが扱う申請タイプ（ステータス、承認、通知） |
| `fournisseursAbsences()` | シフト表、ダッシュボード、シフト作成が参照する欠勤 |
| `evenementsWebhook()` | バンドルが送出する Webhook イベント名。`<slug>.<evenement>`（リビジョン2） |
| `fournisseursPointages()`, `fournisseursVentes()` | コアが読み取る打刻と売上のプロバイダー（リビジョン3） |
| `tachesCron()` | バンドルが有効な各組織で実行される定期タスク（リビジョン3） |
| `sectionsProfil()`, `fonctionsMagasin()` | 従業員プロフィールのセクションと店舗機能。有効化と権限で絞り込まれます（リビジョン3） |
| `typesNotification()` | ユーザーが設定できる通知タイプ。`Notificateur` ファサードで利用できます（リビジョン4） |

### コントラクト リビジョン3

互換性のある追加で、すべて任意（既定値は `[]`）です。これらを一切宣言しないバンドルは影響を受けません。いずれかを宣言する場合は `"contrat_revision": 3` が**必須**で、より高いリビジョン（5 以降）を要求するバンドルは、読み込み時に分かりやすいメッセージで拒否されます。

- **プロバイダー**：`FournisseurPointages::pointagesDu(int $magasinId, CarbonInterface $du, CarbonInterface $au)` は `Pointage` を、`FournisseurVentes::ventesDu(int $magasinId, CarbonInterface $jour)` は `Vente` を返します。コアが集約します（`App\Pointage\Pointages`、`App\Ventes\Ventes`）。プロバイダーが無ければ空のリスト、例外を投げたプロバイダーはログに記録されて無視され、他のプロバイダーは応答します。
- **cron タスク**：`TacheCron`（`cle()`、5項目の cron 式を返す `frequence()`、`executer(TenantContext $tenant)`）。毎分スケジュールされる `kintai:bundles:cron` コマンドが、バンドルが有効な各アクティブ組織について、実行時刻に達したタスクを実行します（`executer()` の間、組織は初期化済み）。ある組織での失敗はログに記録され、他の組織は止まりません。タスクは冪等にしてください。Laravel のスケジューラ（毎分 `php artisan schedule:run`）が必要です。
- **プロフィールのセクション**：`SectionProfil`（`cle()`、`vue()`、`permission()`）。`BundleSurface::sectionsProfilPour($user)` が `<slug>::<ビュー>` の形で公開します。
- **店舗機能**：`FonctionMagasin`（`cle()`、`__()` で翻訳される `libelle()`、`permission()`）。`BundleSurface::fonctionsMagasinPour($user)` が公開します。
- **コアのイベント**：`ecouteurs()` で購読します（クラスは `Kintai\Contract\Evenements`）。`EmployeCree`（従業員の作成、`utilisateurId`）、`ShiftEnregistre`（`ShiftWriter` によるシフトの作成または更新。画面、API、インポートのすべてが対象。`shiftId`、`utilisateurId`、`magasinId`、`creation`）、`ShiftOuvertClos`（クラスのみ。コアにオープンシフトの概念は無く、それを持つバンドルが送出します）。リスナーはバンドルが有効な組織でのみ動作し、その失敗がコアの処理を中断することはありません。

### コントラクト リビジョン4

互換性のある追加で、すべて任意です。これらを一切宣言しないバンドルは影響を受けません。いずれかを宣言する場合（通知タイプ、または `DestinatairesSupplementaires` か `RefusDelegue` を実装する申請タイプ）は `"contrat_revision": 4` が**必須**で、コアより新しいリビジョンを要求するバンドルは読み込み時に拒否されます（メッセージはフランス語です。例：« Révision 6 du contrat non prise en charge (maximum : 5) »）。以下のサービスはコンテナから取得します（`app(Interface::class)`）。バンドルが `App\` のクラスをインポートすることはありません。

- **通知タイプ**：`Bundle::typesNotification()` は `Kintai\Contract\Notifications\TypeDeNotification` を返します（`cle()`：`^[a-z][a-z0-9_]*$`、`libelle()`：言語キー）。バンドルが有効な間、このタイプはユーザーの設定（アプリ内と e メールのチャネル）に表示されます。グローバル識別子は `<slug>:<cle>` です。
- **特定の宛先への通知**：`Kintai\Contract\Notifications\Notificateur`：

  ```php
  app(Notificateur::class)->envoyer(array $destinataires, string $type, string $titre, array $params, string $chemin): int
  ```

  `$destinataires`：ユーザー ID、`$type`：有効なバンドルが宣言したタイプのグローバル識別子（`monbundle:avis`）、`$titre`：メッセージの言語キー（`xxx_cle` のパラメータは翻訳され、閲覧者の言語で表示）、`$chemin`：`/` で始まる相対 URL（`//` や絶対 URL は不可）。コアは各宛先の設定とチャネルを尊重し、無効なアカウントを除外し、現在の組織内でのみ宛先を検索し（他の組織の ID は無視）、通知した宛先の数を返します。例外：組織外では `LogicException`、未知のタイプ（無効なバンドルやコアのタイプを含む）または無効なパスでは `InvalidArgumentException`。コアは、タイプが呼び出し元のバンドルのものであることを要求**しません**。有効なバンドルのタイプであれば受け付けられます（バンドルは信頼されたコードです）。
- **`Evenements\DemandeModifiee` イベント**（`ecouteurs()` で購読）：申請の作成またはステータス変更時に、**すべて**のタイプで送出されます（`$type` で絞り込み）。フィールド：`demandeId`、`type`（`<slug>.<cle>`）、`ancien`（`?Statut`、作成時は null）、`nouveau`、`acteurId`、`demandeurId`、`magasinId`。トランザクション後に、コア内部のイベントに加えて送出されます。リスナーの失敗はログに記録され、何も取り消しません。
- **シフトの書き込み**：`Kintai\Contract\Shifts\EcritureShifts`（`app(EcritureShifts::class)`）。コアの唯一の書き込み経路（操作者の店舗権限、検証、重複、ブロックする欠勤、アクティビティログ、Webhook、`ShiftEnregistre` イベント）を通ります：
  - `creer(int $acteurId, array $donnees): int`（シフトの ID）
  - `modifier(int $acteurId, int $shiftId, array $donnees): void`（省略したキーは現在の値を保持）
  - `reassigner(int $acteurId, int $shiftId, int $utilisateurId): void`
  - `supprimer(int $acteurId, int $shiftId): void`

  `$donnees`：`store_id`、`user_id`、`date`（Y-m-d、開始のローカル日付）、`heure_debut`、`heure_fin`（H:i、店舗の時刻）、任意で `shift_type_id`、`pause_minutes`、`notes`。拒否はすべて `EcritureRefusee` を投げます（操作者に権限が無い、または存在しない場合は `nonAutorise` が true、それ以外は `erreurs`：フィールド => メッセージ）。操作者は現在の組織の有効なユーザーである必要があります。
- **追加の宛先**（申請タイプの任意機能）：タイプが `Demandes\DestinatairesSupplementaires`（ID の配列を返す `destinatairesSupplementaires(DemandeVue $demande, Statut $nouveau): array`）も実装します。コアは下書き以外の変更ごとにそれらのユーザーへ通知します（コアのタイプ「自分に関係するリクエスト」）。申請者、操作者、通知済みの承認者、無効なアカウントは除外されます。典型例：シフト交換の相手の同僚。
- **委任された却下**（任意）：タイプが `Demandes\RefusDelegue`（`peutRefuser(DemandeVue $demande, int $acteurId): bool`）も実装します。こうして指名され、承認権限を持たないユーザーは、下書き以外の申請を閲覧でき、保留中は**却下**できます。承認や取消はできず、申請者自身が自分の代理人になることはできません。制限：申請はそのユーザーの「処理待ち」一覧には表示されません（通知のリンクから開きます）。

### コントラクト リビジョン5

互換性のある追加です。サービスが1つ増えるだけで、`Bundle` で宣言するものはありません。これを使うバンドルは `"contrat_revision": 5` が**必須**で、コアが知らないリビジョンを要求するバンドルは読み込み時に拒否されます。

- **シフトのコスト**：`Kintai\Contract\Salaires\CalculCout`（`app(CalculCout::class)`）。コスト計算の唯一の算出元です（適用開始日で履歴管理される従業員の時給、シフトタイプ別の時給、組織の深夜・祝日の割増、シフトごとの調整）。給与レポート系のバンドルはこれを使い、計算をやり直してはいけません。
  - `devise(): string`（インスタンス全体の通貨の ISO コード、「JPY」。各店舗は独自の通貨を持ちます。`par_devise` を参照）
  - `coutShift(int $acteurId, int $shiftId): ?int`：整数の金額（四捨五入）。適用できる時給がなければ `null`
  - `coutPeriode(int $acteurId, string $du, string $au, ?int $employeId = null, ?int $magasinId = null): array`：開始日（現地日付）が `$du` から `$au`（Y-m-d、両端を含む）のシフト。`['devise', 'total', 'par_employe'（id => 金額）, 'par_magasin'（id => 金額）, 'sans_taux'（時給のないシフト数、合計に含まない）, 'par_devise'（{ ISO コード => `['total', 'par_employe', 'par_magasin']` }、コード順）]` を返します。`devise` は結果内の通貨が1つだけならその通貨、それ以外はインスタンス全体の通貨です。通貨が複数ある場合、`total` と `par_employe` は異なる通貨の合計になるため、`par_devise` を参照してください

  実行者は現在の組織の有効なユーザーで、シフトの店舗で `salaries.view` を持つ必要があります。期間指定では、持っている店舗だけが集計されます（なければ合計は 0）。拒否はすべて `Kintai\Contract\Salaires\CalculRefuse` を投げます（権限なし・実行者不明なら `nonAutorise` が true、それ以外はシフトが見つからない・期間が不正）。

### コントラクト リビジョン6

互換性のある追加です。サービスが増えるだけで、`Bundle` で宣言するものはありません。これらを使うバンドルは `"contrat_revision": 6` が**必須**で、リビジョン7以上を要求するバンドルは読み込み時に拒否されます（メッセージはフランス語です：« Révision 7 du contrat non prise en charge (maximum : 6) »）。いずれも `App\…` に依存せず、バンドルはコアのクラスを import してはいけません。

- **シフトの交換**：`EcritureShifts::echanger(int $acteurId, int $shiftIdA, int $shiftIdB): void` は、2つのシフトの従業員を1つのトランザクションで入れ替えます（全部成功か、何も変えないか）。チェックは `reassigner` と同じです：実行者が**両方**のシフトの店舗で `shifts.update` を持つこと、移動先の店舗に所属する有効な従業員であること、ブロックする欠勤がないこと。重複は**最終状態**で判定されるため、同じ日に重なる2つのシフトも交換でき、2段階の再割り当てでは失敗するケースが通ります。アクティビティログ（シフトごとに `shift.updated`）、Webhook `shift.updated`、イベント `ShiftEnregistre`（creation は false）は、トランザクションのコミット**後**（呼び出し側のトランザクション内でも同様）にのみ送られ、交換が拒否されたときは送られません。2つの ID が同じ、シフトが見つからない、両方のシフトがすでに同じ従業員、の場合も `EcritureRefusee` で拒否されます。
- **店舗別の権限**：`Kintai\Contract\Droits\DroitsMagasin`（`app(DroitsMagasin::class)`）。コアが計算します（全体または店舗限定のロール。無効なバンドルのキーは何も許可しません）：
  - `peut(int $utilisateurId, string $cle, ?int $storeId = null): bool`：`$storeId` がなければ**全体**ロールだけが対象
  - `magasinsPour(int $utilisateurId, string $cle): ?array`：`null` は組織全体、それ以外は店舗 ID の一覧（空のこともあります）

  権限を持つのは**現在の組織の有効なユーザー**だけです。不明・無効・他組織・組織外では、`peut()` は `false`、`magasinsPour()` は空の配列を返します（`null` は返しません）。現在データベースの `role_assignments` / `role_permissions` を直接読んでいるバンドル（ノート、メッセージ、打刻、オープンシフトの応募、人事レポート）はこのサービスを使うべきです。移行は各バンドルのリポジトリで行います。
- **申請の一括終了**：`Kintai\Contract\Demandes\ClotureDemandes`（`app(ClotureDemandes::class)`）：`clore(int $acteurId, string $typeId, string $cleDonnee, int|string $valeur, ?int $sauf = null, ?string $commentaire = null): int` は、申請エンジン（履歴、通知、イベント `DemandeModifiee`、委任拒否）を通して、現在の組織で、そのタイプの `en_attente` の申請のうち `donnees[$cleDonnee]` が `$valeur` と等しいもの（文字列比較）を、申請 `$sauf` を除いてすべて拒否し、終了した件数を返します。典型例：オープンシフトが埋まったとき、他の応募を終了します。**権限**は申請ごとにエンジンのものが適用されます：実行者（有効なユーザー）が、申請の店舗でそのタイプの承認権限を持つか、`RefusDelegue` で指定された委任者であること、かつ申請者本人でないこと。対象の申請**すべて**で権限を確認してから終了を始めるため、1件でも不可なら何も終了せず `ClotureRefusee`（`nonAutorise` が true）を投げます。タイプが利用できない場合は同じ例外（`nonAutorise` は false）です。途中で別の人に処理された申請はスキップされます。

### 権限とセキュリティ

- バンドルは RBAC を**決して回避しません**。ルートは `permission:<cle>` で保護し、コンポーネント内では店舗ごとに再確認してください（`Permissions::allows($user, $cle, $storeId)`）。
- API ルートでは、ユーザーは `$request->user()`（トークンのユーザー）です。その権限はリクエストごとに読み直されます。
- 申請タイプが参照できるのは、コアまたは自身のバンドルの権限だけです。
- CSP は `style=""`、`onclick=`、nonce のないスクリプトをすべて禁止します。インラインスクリプトは `<script nonce="{{ csp_nonce() }}">` と書きます。
- テキストは `__('cle')` を通し、`fr.json`、`en.json`、`ja.json` のファイルを用意します。

### バンドルの Webhook

```php
public function evenementsWebhook(): array
{
    return ['mon-bundle.note_creee'];
}

// Dans le code du bundle, après l'écriture :
app(\App\Webhooks\Webhooks::class)->emettre('mon-bundle.note_creee', ['id' => $note->id]);
```

バンドルが有効である間、このイベントは **管理 > Webhook** の画面に表示されます。送出は非同期で署名付きであり、送出のきっかけとなった書き込みを失敗させることはありません（`docs/api-v1.md` を参照）。

### バンドルのテーブル

マイグレーションは、バンドルを有効化した**各組織の**データベースで実行されます。ファイル名は `AAAA_MM_JJ_HHMMSS_<slug>_....php` とし（スラッグのハイフンは `_` に置き換えます。読み込み時に検証されます）、テーブル名にはスラッグを接頭辞として付けます（`<slug>_notes`）。ロールバックするとデータが失われます。無効化する前にエクスポートを済ませてください。

## 配布

- バンドルは `storage/bundles/<slug>/` に置きます（フォルダーは `KINTAI_BUNDLES_PATH` で変更できます）。または、オプションのマネージャー `kintai/bundle-manager` からインストールします。これは、拡張ポイント `Kintai\Contract\Administration\ActionsAdminBundles` を通じて、バンドル画面にマーケットとインストール機能を追加します。コアはこれに依存しません。
- ライセンスによって許可するバンドルを制限できます（ライセンストークンの `bundles`、または無料プランの任意のホワイトリスト）。無料プランでは、さらに有効なバンドルが任意の5つまでに制限されます。
- バンドルは semver でバージョン管理し、`noyau_min` を最新に保ってください。コアは互換性のないバンドルを拒否します。

## バンドルをテストする

コアのテストには、一時的なバンドルの読み込み例があります（`tests/Concerns/ChargeBundles.php`）。フォルダーを作成し、`BundleLoader::chargerUn()` で読み込み、`BundleActivator` で有効化したうえで、実際の保証（トークン、権限、組織ごとの分離）の下でルートを呼び出します。
