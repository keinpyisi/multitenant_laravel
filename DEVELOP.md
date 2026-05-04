**Introduction**
開発時に必ず守るべき手順やディレクトリ構成、ミドルウェアの設定、ルート定義例を整理しました。順序を間違えると migration エラーやテナント切り替えの不具合が発生するため、以下のとおり厳守してください。

---

## 開発手順

**Development 時の主要 Artisan コマンド詳細**

以下では、開発中に必ず使う Artisan コマンドについて、**「実行ディレクトリ」「構文」「機能」「生成ファイル・結果」** をまとめています。順序を守り、テナント／共通スキーマを正しく扱いましょう。

---

| コマンド                                       | 実行ディレクトリ   | 構文例                                                                            | 機能概要                                                                                                                       | 生成場所・結果                                                               |
| ---------------------------------------------- | ------------------ | --------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------- |
| **新規テナントマイグレーション作成**           | プロジェクトルート | `php artisan make:tenant-migration create_posts_table --create=posts`             | テナント毎に `posts` テーブルを新規作成するマイグレーションファイルを生成                                                      | `database/migrations/tenant/xxxx_xx_xx_xxxxxx_create_posts_table.php`        |
| **テナントテーブル更新用マイグレーション作成** | プロジェクトルート | `php artisan make:tenant-migration add_status_to_posts_table --table=posts`       | 既存のテナント `posts` テーブルに `status` カラムなどを追加・変更するマイグレーションファイルを生成                            | `database/migrations/tenant/xxxx_xx_xx_xxxxxx_add_status_to_posts_table.php` |
| **共通スキーマ用マイグレーション作成**         | プロジェクトルート | `php artisan make:migration create_example_table --path=database/migrations/base` | 管理画面（共通スキーマ）用のテーブルを定義するマイグレーションファイルを生成                                                   | `database/migrations/base/xxxx_xx_xx_xxxxxx_create_example_table.php`        |
| **全テナントへのマイグレーション適用**         | プロジェクトルート | `php artisan tenants:migrate`                                                     | 1. `common`（共通スキーマ）<br>2. `base_client`（管理スキーマ）<br>3. 各テナントスキーマ<br>に対してマイグレーションを順次実行 | コンソールに各スキーマのテーブル一覧とマイグレーション適用状況が出力される   |
| **通常のマイグレーション実行（NG）**           | プロジェクトルート | `php artisan migrate`                                                             | ※マルチテナント環境で使用すると、スキーマ分離されずにエラーやデータ混在を引き起こす                                            | —                                                                            |

---

### オプション付き実行例

```bash
# テナントスキーマをリセットして再作成＋シード実行
php artisan tenants:migrate --fresh --seed

# 本番環境でも対話なしで実行
php artisan tenants:migrate --force

# 共通スキーマのみリセット＆マイグレーション
php artisan tenants:migrate --path=database/migrations/base --fresh --force
```

---

### コマンド実行後の流れ

1. **マイグレーションファイル作成**

   * `database/migrations/tenant` または `database/migrations/base` に新しいファイルが生成
2. **ローカル環境で動作確認**

   * `php artisan tenants:migrate` を実行
   * 各スキーマごとのテーブル作成状況をコンソールで確認
3. **テーブル・カラムが意図通り反映**

   * `psql` や pgAdmin でスキーマごとにテーブルを確認
4. **問題なければコーディング継続**

   * モデル／コントローラの実装、テストデータ投入などを行う

---

**注意点**

* **必ず** `tenants:migrate` を使うこと。通常の `migrate` はテナント分離されずエラーのもと。
* マイグレーション作成後にファイル名やクラス名を変更すると自動検出されないため、作成直後に内容を確認・修正してください。
* ファイルのタイムスタンプ（プレフィックス）は一意であることを保証しましょう。

これらのコマンドを正しく使いこなすことで、マルチテナント環境での開発を安全かつ効率的に進められます。


### 3. セキュリティ設定

* 本番公開時は `.env` の `APP_DEBUG=false` を確認

  * `true` のままだと、ユーザーにデバッグ情報やクエリが漏洩します。

---

## ミドルウェア一覧

| 名称              | 用途                                                          |
| ----------------- | ------------------------------------------------------------- |
| `web`             | ブラウザ用ミドルウェア群（セッション／CSRF など）             |
| `start.session`   | セッション初期化                                              |
| `basic.auth`      | HTTP Basic 認証                                               |
| `set.maitainence` | メンテナンスモードチェック                                    |
| `set.tenant`      | リクエスト URL やサブドメインからテナントをセット             |
| `set.api.tenant`  | API(Axios) 向けにテナントをセット                             |
| `admin.auth`      | 管理者ログインチェック                                        |
| `tenant.auth`     | テナントユーザー認証チェック                                  |
| `check.api.auth`  | API リクエストのテナントユーザー認証チェック                  |
| `api`             | Laravel API デフォルトミドルウェア（throttle, bindings など） |

---

## フォルダー構成

```
database/
 ├─ migrations/
 │   ├─ base/        # 管理画面用マイグレーション
 │   └─ tenant/      # クライアント用マイグレーション
routes/
 ├─ admin/           # 管理画面ルート
 ├─ tenants/         # クライアントルート
 │   ├─ backend        # クライアントバックエンド用ルート
 │   └─ frontend       # クライアントフロントエンド用ルート
 └─ api/
     ├─ admin/       # 管理画面 API
     └─ tenants/
         ├─ backend    # クライアントバックエンド API
         └─ frontend   # クライアントフロントエンド API
```

---

## ルート定義例

### 管理画面ルート（`routes/admin/admin.php`）

```php
Route::prefix('backend/admin')
    ->middleware(['web','start.session','basic.auth','set.tenant'])
    ->name('admin.')
    ->group(function () {
        // ログイン（公開）
        Route::get('login', [AuthController::class, 'showLoginForm'])->name('users.login');
        Route::post('login', [AuthController::class, 'login'])->name('users.check_login');
        Route::post('logout', [AuthController::class, 'logout'])->name('users.logout');

        // 認証後
        Route::middleware(['admin.auth'])->group(function () {
            // 管理画面ダッシュボードなど
            Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
        });
    });
```

### クライアント API ルート

```php
Route::prefix('backend/{tenant}')
    ->middleware(['set.maitainence','set.api.tenant'])
    ->name('tenant.')
    ->group(function () {
        // バックエンド API: ログイン
        Route::post('login', [AuthController::class, 'back_api_login'])->name('back.user.login');

        // 認証後の API
        Route::middleware(['tenant.auth','check.api.auth'])->group(function () {
            Route::controller(TenantJson::class)
                ->group(function () {
                    Route::get('tenant/{tenant_id}', 'show')->name('api.client.show');
                    Route::put('tenant/{tenant_id}', 'update')->name('api.client.update');
                });
        });
    });
```

---

**Conclusion**
上記の手順と設定を遵守すれば、マルチテナント環境での開発作業が安定して行えます。特にマイグレーションの作成・実行順とミドルウェア適用を間違えないようご注意ください。

**Introduction**

フロントエンドで外部ライブラリを使うには、主に NPM 経由か CDN 経由でのインストールが考えられます。しかし、Vite を利用しているプロジェクトでは、**NPM インストール**でモジュールバンドル／最適化（Minify・ツリーシェイキング・ハッシュ付与など）が自動的に実行されるため、基本的に NPM で管理することを推奨します。

---

## Main Body

### 1. NPM でのインストール

1. **インストールコマンド**

   ```bash
   npm install sweetalert2
   ```

   または Yarn を使う場合：

   ```bash
   yarn add sweetalert2
   ```

2. **Vite エントリーポイントでのインポート例**

   ```js
   // resources/js/app.js
   import Swal from 'sweetalert2';

   // 使い方
   Swal.fire({
     title: '成功！',
     text:  '操作が完了しました。',
     icon: 'success',
     confirmButtonText: 'OK'
   });
   ```

3. **開発中の確認**

   ```bash
   npm run dev
   ```

   * モジュールがバンドルされ、`localhost:5173`（デフォルト）で動作確認

4. **本番ビルド**

   ```bash
   npm run build
   ```

   * Minify／ハッシュ付与されたファイルが `public/build/` に出力

---

### 2. CDN での利用（非推奨）

CDN 経由は手軽ですが、バンドル最適化の恩恵を受けられず、複数ライブラリを併用するとリクエスト数が増えるデメリットがあります。

```html
<!-- resources/views/layouts/app.blade.php の <head> 内などに記述 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
```

* **使い方**

  ```js
  // グローバル変数 Swal が利用可能
  Swal.fire('CDN 経由で動作中');
  ```
* **注意点**

  * バージョン管理がコードベースと分離され、更新時の追跡が難しい
  * Vite のホットリロードや圧縮機能を活かせない

---

### 3. なぜ NPM が推奨されるか

| 項目                   | NPM インストール                       | CDN                           |
| ---------------------- | -------------------------------------- | ----------------------------- |
| バージョン管理         | `package.json` で一元管理              | HTML コメントやメタ情報に依存 |
| ビルド最適化           | Vite の Minify・ツリーシェイキング対象 | 未バンドル                    |
| キャッシュバスティング | ハッシュ付きファイル名で自動対応       | 手動で URL 更新が必要         |
| 依存関係解決           | 他ライブラリとの依存関係も自動解決     | 手動で順序制御                |

---

## Conclusion

* **開発中・本番**問わず、Vite を最大限活用するには NPM（または Yarn）でのインストールが最適です。
* インストール後は、`import` 文でモジュールを読み込み、`npm run dev`／`npm run build` による自動最適化を活用しましょう。
* どうしても軽量で手早く導入したい場合のみ CDN を検討し、その際は運用上の注意点を押さえてください。


**Introduction**

Laravel のジョブ（Job）は、バックグラウンド処理を容易にし、ウェブリクエストのレスポンスタイムを改善します。マルチテナント環境では、各テナントごとにスキーマを切り替えつつ非同期処理を動かす必要があります。本稿では、テナント別／全テナント一括での CRON 設定方法と、ジョブクラス設計・実行の流れを概念的に解説します。

---

## Main Body

### 1. CRON によるキューワーカー起動

* **テナント単位で動かす場合**

  ```bash
  php artisan tenant:queue:work ascon
  ```

  * `ascon`（テナント識別子）スキーマを検索パスに設定し、そのテナントのキューを消費する。
  * CRON では 1 分ごとなど、適切な間隔で起動することで常時ワーカーを動かす。

* **全テナント一括で動かす場合**

  ```bash
  php artisan tenant:queue:work:all
  ```

  * `queue.json` 等で定義された全テナントを読み込み、順次キューワーカーを起動。
  * テナント数が多い場合は、並列プロセスや Supervisor 管理下での常駐化が必須。

> **ポイント**:
>
> * CRON では CLI から直接上記コマンドを呼び出し、`>> /var/log/…` などでログ出力先を指定します。
> * 常時起動が必要な場合は Supervisor/PM2 等でプロセス監視・再起動も検討します。

---

### 2. ジョブクラス設計の要点

1. **ベースクラス（`TenantJob`）継承**

   * マルチテナント環境では、ジョブ開始時に「どのテナントか」をコンテナにセットする必要があります。
   * `TenantJob` のコンストラクタでスキーマ切り替えやコンテキスト登録を行い、すべてのジョブで共通処理を注入。

2. **コンストラクタ内での初期化**

   * 引数として受け取る `$userId` や `$data` は、シリアライズ可能なシンプル型・配列に限定。
   * 親クラスのコンストラクタ (`parent::__construct()`) を必ず先に呼び出し、テナント情報をセットアップ。

3. **`execute()` メソッドの実装**

   * `handle()` ではなく、`TenantJob` 抽象クラスが要求する `execute()` を用意。
   * `app('tenant')` で取得できるテナントコンテキストを使い、ログ出力や DB 操作を行う。
   * 例外は呼び出し元に伝播し、失敗ジョブとしてキューに収集するか、バッチ全体を中断。

---

### 3. ジョブのディスパッチ方法

* **単一ジョブ**

  ```php
  SimpleTestJob::dispatch($userId, $data);
  ```

  * デフォルトの同期ドライバ or Redis/Database キューに送信。
  * `dispatch()` はキュー名の指定や遅延実行（`dispatchLater()`）も可能。

* **バッチ処理**

  ```php
  $jobs = [ new SimpleTestJob(1, $dataA), new SimpleTestJob(2, $dataB) ];
  $batch = $this->job_dispatch($jobs, 'User Data Processing Batch');
  ```

  * 複数ジョブをまとめてバッチ化し、完了通知や途中ステータス管理が行える。
  * `job_dispatch()` は内部で `Bus::batch()` を呼び出し、名前付きバッチとして監視・リトライ設定を付与。

> **補足**:
>
> * バッチは一括失敗時に全体ロールバックやリトライ戦略を設定可能。
> * 単一ジョブと違い、完了コールバック (`->then()`) や例外コールバックを分けて実装できます。

---

### 4. 運用上の注意

* **キューワーカーの冪等性**

  * ジョブが再実行されても安全に動作するよう設計（トランザクション、重複チェック）を徹底。
* **ログ管理**

  * テナントごとにログファイルを分けたり、`tenant_id` をメタ情報として埋め込むと解析が容易。
* **監視とアラート**

  * `queue:monitor:all` や `queue:prune-failed:all` で定期的に失敗ジョブを検出し、Slack 等へ通知。

---

## Conclusion

マルチテナント環境で非同期ジョブを安全に運用するには、以下を徹底することが重要です。

1. **TenantJob** での共通前処理によるコンテキスト切り替え
2. **CRON/Supervisor** でのテナント別・全テナント一括ワーカー起動
3. **ディスパッチ方法**（単一 vs バッチ）の使い分け
4. **冪等性・ログ・監視** の設計

これらを理解し実践することで、テナント間の干渉なく大規模ジョブを扱える堅牢なシステムが構築できます。

---

**References**

1. Laravel キュー — [https://laravel.com/docs/queues](https://laravel.com/docs/queues)
2. Laravel ジョブバッチ — [https://laravel.com/docs/8.x/queues#job-batching](https://laravel.com/docs/8.x/queues#job-batching)
3. Supervisor と Laravel — [https://laravel.com/docs/queues#supervisor-configuration](https://laravel.com/docs/queues#supervisor-configuration)


**Introduction**

ユーザーに対する「ロール」と「パーミッション」の管理は、アプリケーションのアクセス制御の要です。ロールを付与すると、そのロールに紐づく複数のパーミッションが自動的に付与され、さらに個別のパーミッションを直接ユーザーに与えることもできます。以下では、各種ヘルパー関数のシグネチャと動作、使い分け方について詳しく解説します。

---

## Main Body

### 1. ロール（Role）によるアクセス制御

#### 1-1. 基本的なチェック

* **単一ロールチェック**

  ```php
  has_role(string $role): bool
  ```

  * 指定の `$role` をユーザーが持っているかを返す。

* **いずれかのロールを持つかチェック**

  ```php
  has_any_roles(array $roles): bool
  ```

  * 配列に含まれるいずれか１つ以上のロールを持っていれば `true`。

* **すべてのロールを持つかチェック**

  ```php
  has_all_roles(array $roles): bool
  ```

  * 配列に含まれる全てのロールを持っていれば `true`。

#### 1-2. 応用チェック

* **単一ロール＋複数パーミッション**

  ```php
  check_role_permissions(
    string $role, 
    array $permissions, 
    bool $requireAllPermissions = false
  ): bool
  ```

  1. ユーザーが `$role` を持っている
  2. かつ `$permissions` 配列内のパーミッションを

     * `$requireAllPermissions = false`（デフォルト）の場合：いずれか 1 つ以上
     * `$requireAllPermissions = true` の場合：すべて
       が付与されていれば `true`。

* **複数ロール＋複数パーミッション**

  ```php
  check_roles_permissions(
    array $roles, 
    array $permissions, 
    bool $requireAllRoles = false, 
    bool $requireAllPermissions = false
  ): bool
  ```

  * `$requireAllRoles = false`： `$roles` のいずれか
  * `$requireAllRoles = true`： `$roles` 全て
    かつ
  * `$requireAllPermissions = false`： `$permissions` のいずれか
  * `$requireAllPermissions = true`： `$permissions` 全て
    を満たせば `true`。

---

### 2. パーミッション（Permission）によるアクセス制御

#### 2-1. 基本的なチェック

* **単一パーミッションチェック**

  ```php
  has_permission(string $permission): bool
  ```

  * ユーザーが直接またはロールを通じて `$permission` を持っていれば `true`。

* **いずれかのパーミッションを持つかチェック**

  ```php
  has_any_permission(array $permissions): bool
  ```

  * 配列内のいずれか 1 つ以上を持っていれば `true`。

* **すべてのパーミッションを持つかチェック**

  ```php
  has_all_permissions(array $permissions): bool
  ```

  * 配列内の全てを持っていれば `true`。

---

### 3. ミドルウェアやガードでの活用例

```php
// コントローラメソッド内
public function update(PostRequest $request)
{
    if (! has_permission('edit-posts')) {
        abort(403, '権限がありません');
    }
    // 更新処理...
}
```

```php
// ルート定義でロールチェック
Route::middleware(['auth', 'can:manage-users'])->group(function() {
    Route::get('/admin/users', [UserController::class, 'index']);
});
```

```php
// Blade テンプレートで表示制御
@can('publish-posts')
  <button>公開</button>
@endcan
```

---

## Conclusion

* **ロール** は複数のパーミッションをまとめて付与／更新できる単位。
* **パーミッション** は細かな操作単位で、個別にもユーザーへ付与可能。
* 提供されているヘルパー関数を使い分けることで、柔軟かつ一貫性のあるアクセス制御が実現します。
* ミドルウェアやポリシー（Gate）と組み合わせると、さらに堅牢な権限管理が可能です。

---

**References**

1. Laravel Authorization — [https://laravel.com/docs/12.x/authorization](https://laravel.com/docs/12.x/authorization)
2. spatie/laravel-permission パッケージ — [https://spatie.be/docs/laravel-permission/](https://spatie.be/docs/laravel-permission/)

**Introduction**

Basic 認証ミドルウェアは、HTTP リクエストに対して `.htpasswd` ファイルを使ったユーザー認証を行います。本ミドルウェアを適用すると、テナントや管理画面ごとに発行された認証情報でアクセス制御が可能になり、不正なアクセスを防ぎます。以下では、その動作の流れと各構成要素の役割を詳しく解説します。

---

## Main Body

### 1. 認証の有効化判定

* **環境変数**

  ```php
  if (env('BASIC_AUTH') === true || env('BASIC_AUTH') === 'true') { … }
  ```

  * `.env` で `BASIC_AUTH=true` に設定すると、ミドルウェアが動作を開始します。
  * 未設定または `false` の場合は認証をスキップします。

### 2. `.htpasswd` ファイルの準備

* **格納場所**

  * `storage/tenants/.htpasswd` に配置。Laravel の `storage` ディレクトリは外部公開されないため安全です。

* **ファイル作成・初期ユーザー追加**

  1. `.htpasswd` が存在しなければ、デフォルトの管理者ユーザー（`admin:admin123`）をハッシュ化して新規作成。
  2. 既存ファイルに `admin` がいなければ追記。
  3. `Hash::make()` で Bcrypt ハッシュを生成し、パスワードを安全に保存。

### 3. リクエストの認証ヘッダー検証

* **Authorization ヘッダー確認**

  ```php
  $authHeader = $request->header('Authorization');
  if (empty($authHeader) || ! str_starts_with(strtolower($authHeader), 'basic ')) {
      // 認証ヘッダーがない or Basic でない → 401
  }
  ```

* **認証情報のデコード**

  1. `substr($authHeader, 6)` で `Basic ` を取り除く
  2. `base64_decode()` で `username:password` の文字列に戻す
  3. `explode(':', $decoded, 2)` でユーザー名とパスワードに分割

### 4. `.htpasswd` 内のクレデンシャル照合

* **ファイル読み込み**

  * `Storage::disk(...)->get('.htpasswd')` で全行を取得、改行で分割。

* **照合アルゴリズム**

  1. 各行を `username:storedHash` に分割
  2. 登録されているユーザー名と一致する行を探す
  3. パスワード比較:

     * **Bcrypt (`$2y$…`)**: `Hash::check($input, $storedHash)`
     * **古い MD5 形式 (`$1$…`)**: `crypt()` による比較
     * **平文**: 完全一致

* **認証可否**

  * 照合成功 → リクエストを次フェーズへ
  * 照合失敗 → 401 レスポンス (`WWW-Authenticate: Basic realm="Restricted Area"`)

### 5. 管理画面からのリセット

* テナント作成時やパスワード変更時には、同じ `.htpasswd` ファイルを上書きまたは編集することで認証情報をリセット可能。
* 管理画面 UI からユーザー追加・削除機能を実装すれば、即時反映されます。

---

## Conclusion

1. **有効化**: `BASIC_AUTH` 環境変数で制御
2. **ファイル管理**: `storage/tenants/.htpasswd` にハッシュ化ユーザー情報を保存
3. **認証フロー**: Authorization ヘッダー→デコード→照合→成功時に次へ進行
4. **運用**: 管理画面から動的に `.htpasswd` を更新し、テナント単位でアクセス制御を実現

この仕組みを使うことで、テナントごとに個別の Basic 認証を簡易に導入でき、Laravel の標準ディレクトリ構造を活かしつつ安全なリクエスト制御が可能です。

**Introduction**
Laravel のストレージリンク機能は、`storage/app`（または指定ディスク）配下のファイルを `public` 配下にシンボリックリンクで公開する仕組みです。本節では、

1. **`php artisan storage:link`** の動作と注意点
2. **カスタムコマンド `tenants:link`** の目的・設定・動作フロー

を詳しく解説します。

---

## 1. `php artisan storage:link` の詳細

### 1-1. 何をするコマンドか

* **コマンド**

  ```bash
  php artisan storage:link
  ```
* **動作**

  * デフォルトの `public/storage` ディレクトリを作成し、
  * `storage/app/public` → `public/storage` のシンボリックリンクを張る
* **目的**

  * ユーザーアップロードファイル等を `storage/app/public` に保存しつつ、Web サーバーからは `public/storage` 経由で参照可能にする
* **生成物**

  ```
  public/
    storage/   ←─┐
               ├─ シンボリックリンク ── storage/app/public
  storage/
    app/
      public/    ← 実ファイル置き場
  ```

### 1-2. 注意点

* **公開範囲の制限**

  * `storage/app` 全体ではなく `storage/app/public` のみをリンク対象にすることで、機密ファイルが誤って公開されない。
* **既存リンクの扱い**

  * 既に `public/storage` が存在すると「リンク作成済みです」と表示され再作成されません。強制上書きはサポートされないので、再リンク時は手動で削除後に再実行。

---

## 2. カスタムコマンド `tenants:link` の詳細

マルチテナント環境では、テナントごとに個別のストレージ領域を持たせたいことがあります。`tenants:link` コマンドは、各テナントディレクトリを `public/{tenant}` にシンボリックリンクし、テナント固有ファイルを Web から直接参照可能にします。

### 2-1. シグネチャと用途

* **シグネチャ**

  ```bash
  php artisan tenants:link {tenant?}
  ```
* **用途**

  * **全テナント一括**: 引数なしで、`storage/tenants/{tenant}` 以下の各フォルダを一気にリンク
  * **特定テナントのみ**: 引数にテナント名を指定して、そのテナントだけリンク

### 2-2. リンク対象フォルダ

| フォルダ名 | 説明                                                 |
| ---------- | ---------------------------------------------------- |
| `logo`     | テナントごとのロゴ画像を置くディレクトリ             |
| `files`    | その他アップロードファイル全般を格納するディレクトリ |
| …          | ※ `excludedFolders` に列挙したサブフォルダを除外     |

### 2-3. 動作フロー

1. **ストレージベースパス取得**

   ```php
   $storageBasePath = Storage::disk('backend')->path('');
   ```
2. **テナント一覧取得**

   * 引数あり: 単一テナント名
   * 引数なし: `storage/tenants/` 下のディレクトリをすべて
3. **各テナントでリンク処理**

   1. `storage/tenants/{tenant}` と `public/{tenant}` のディレクトリを作成（存在しない場合）
   2. `logo`・`files` フォルダをそれぞれシンボリックリンク
   3. `files` 内のサブフォルダを列挙し、`excludedFolders` に含まれないものをさらに個別にリンク
4. **.gitignore 更新**

   * `public/.gitignore` にテナントリンクを無視するルールを追加し、Git 管理下に不要なダーティを防止

### 2-4. 実行例

```bash
# 全テナントをまとめてリンク
php artisan tenants:link

# ascon テナントのみリンク
php artisan tenants:link ascon
```

実行後は、例えば以下のようにリンクが作成されます。

```
storage/
 └─ tenants/
     └─ ascon/
         ├─ logo/    ← 実ディレクトリ
         └─ files/
             ├─ uploads/
             └─ temp/ (excluded)

public/
 └─ ascon/           ← シンボリックリンク
     ├─ logo -> ../../../storage/tenants/ascon/logo
     └─ files -> ../../../storage/tenants/ascon/files
         └─ uploads -> ../../../storage/tenants/ascon/files/uploads
```

---

**Conclusion**

* **`storage:link`** は Laravel 標準で `storage/app/public`→`public/storage` をリンク
* **`tenants:link`** はマルチテナント用に `storage/tenants/{tenant}`→`public/{tenant}` をリンクし、テナント専用ファイルを公開
* `.gitignore` への追記で、リンク自身を Git から除外する運用フローを確立

これらを使い分けることで、Laravel マルチテナント環境のファイル公開を柔軟かつ安全に管理できます。

**Introduction**

マルチテナント環境下では、URL やルートヘルパーで必ず「テナント識別子」（`tenant` パラメータ）を渡す必要があります。これがないと、該当テナント専用のミドルウェア（`set.tenant` など）が動作せず、スキーマ切り替えや認証コンテキストのセットアップが行われません。以下、開発時に押さえておくべきポイントをまとめます。

---

## Main Body

### 1. ルート定義例とパラメータ

```php
// routes/tenants/Back/users.php
Route::prefix('backend/{tenant}')
     ->middleware(['set.tenant','tenant.auth'])
     ->name('tenant.')
     ->group(function () {
         Route::post('login', [AuthController::class, 'back_api_login'])
              ->name('users.check_login');
         // …その他ルート…
     });
```

* プレフィックスに `{tenant}` が入っているので、全ての URL 生成・リンクで
  `['tenant' => $tenantName]` を渡す必要があります。

### 2. Blade での URL 生成

```blade
{{-- テナント名を変数 $tenantName で受け取っている例 --}}
<form action="{{ route('tenant.users.check_login', ['tenant' => $tenantName]) }}" method="POST">
    @csrf
    {{-- フォーム内容 --}}
</form>
```

* `route()` 内でキーが `{tenant}` セグメントに対応
* 第二引数は連想配列。必ず `['tenant' => $tenantName]` を指定

### 3. JavaScript（Axios／fetch）から API 呼び出し

```js
// 事前に blade で window.TENANT を埋め込む
<script>
    window.TENANT = @json($tenantName, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
</script>

// Axios 例
axios.post(`/backend/${window.TENANT}/login`, {
  username: this.username,
  password: this.password,
})
.then(response => { /* ... */ })
.catch(error => { /* ... */ });
```

* JS 側では文字列テンプレートで URL を組み立て
* Blade から `window.TENANT` を渡すことで、全てのリクエストにテナントを紐づけ

### 4. リダイレクトやリンク生成の注意

* コントローラでリダイレクトする場合も同様に：

  ```php
  return redirect()->route('tenant.dashboard', ['tenant' => $tenantName]);
  ```

* URL ヘルパー `url()` を使うなら：

  ```php
  url("backend/{$tenantName}/dashboard");
  ```

### 5. なぜ必須か？

1. **`set.tenant` ミドルウェア**

   * `{tenant}` セグメントからスキーマ名や DB 接続先を判別
   * ミドルウェア無効化・パラメータ未指定だと “テナントが不明” として例外やデフォルトスキーマ処理に
2. **認証・権限チェック**

   * テナント毎に異なるユーザー／ロールを管理
   * テナント識別なしだと適切な認証ガードが動作しない

---

## Conclusion

* **Blade**：`route('tenant.XXX', ['tenant' => $tenantName, …])`
* **JS**：`/backend/${tenant}/…` 形式で組み立て
* **リダイレクト**：`redirect()->route(…, ['tenant' => …])`

これらを徹底することで、テナントごとのミドルウェアや認証、DB スキーマ切り替えが正常に動作し、マルチテナント環境での開発・運用が安定します。

**Introduction**

改行やインデントの統一を自動化するために、PHP 向け Prettier プラグインを導入しています。コミット前に必ずフォーマットを実行することで、コードレビュー時の「スタイルの違い」による無用な指摘を防ぎ、可読性と保守性を向上させます。以下では、導入手順、運用方法、メリット・デメリットをまとめます。

---

## Main Body

### 1. 導入手順

1. **Prettier と PHP プラグインをインストール**

   * プロジェクトローカル（推奨）:

     ```bash
     npm install --save-dev prettier @prettier/plugin-php
     ```
   * グローバル（CI 環境やローカルでも使いたい場合）:

     ```bash
     npm install --global prettier @prettier/plugin-php
     ```
2. **VSCode 設定** (`.vscode/settings.json`)

   ```jsonc
   {
     // 保存時に自動フォーマットする
     "editor.formatOnSave": true,
     // ファイルタイプごとにデフォーマーを指定
     "[php]": {
       "editor.defaultFormatter": "esbenp.prettier-vscode"
     }
   }
   ```
3. **フォーマット用スクリプトを package.json に追加**

   ```jsonc
   {
     "scripts": {
       "format": "prettier --write \"app/**/*.php\" \"resources/**/*.php\""
     }
   }
   ```
4. **コミット前の実行**

   ```bash
   npm run format
   ```

---

### 2. メリット

* **スタイルの一貫性**

  * チーム全員で同じルール（改行、インデント、スペース）を強制できる
* **コードレビューの効率化**

  * スタイル指摘が不要になり、ロジックや設計へのレビューに集中できる
* **自動化しやすい**

  * Pre-commit フック（Husky など）や CI パイプラインに組み込み、手動実行を忘れてもチェック可能
* **マルチランゲージ対応**

  * JavaScript／CSS／Markdown など他言語も同時にフォーマットできる

### 3. デメリット

* **初期設定の手間**

  * `.prettierrc` や VSCode 設定の調整に時間を要する
* **フォーマットによる大規模差分発生**

  * 導入初期は一斉フォーマットによる大量の差分が発生し、履歴が追いづらくなる
* **カスタマイズ制限**

  * Prettier のルールに合わない細かいスタイルは調整が難しく、チームで妥協が必要
* **実行コスト**

  * 大規模プロジェクトではフォーマット実行に時間がかかる場合がある

---

## Conclusion

PHP プロジェクトにおける改行・インデント統一には、Prettier と `@prettier/plugin-php` の組み合わせが効果的です。導入初期の差分対応や設定調整こそ手間ですが、その後のレビュー効率とコード品質の向上は大きなメリットをもたらします。コミット前の `npm run format` を CI やフックに組み込んで運用することで、チーム全体の生産性を高めましょう。

## けれども
既にプロジェクトに `.prettierrc` があるので、そこに PHP プラグイン用の設定を追記してあげるだけで OK です。以下のように進めてみてください。

---

## 1. `@prettier/plugin-php` のインストール

（まだであれば）プロジェクトのルートで──

```bash
npm install --save-dev prettier @prettier/plugin-php
```

を実行。

---

## 2. VSCode での連携確認

既に VSCode 側で Prettier を既定のフォーマッタにしている場合は、上記設定を読んでくれます。
もしまだなら、`.vscode/settings.json` に追記：

```jsonc
{
  "editor.formatOnSave": true,
  "[php]": {
    "editor.defaultFormatter": "esbenp.prettier-vscode"
  }
}
```

---

## 3. フォーマットスクリプトの実行

`package.json` の `scripts` に──

```jsonc
"scripts": {
  "format": "prettier --write \"app/**/*.php\" \"resources/**/*.php\" \"routes/**/*.php\""
}
```

を入れておくと、CLI から `npm run format` で一発です。

---

## メリット・デメリット

| 項目                 | メリット                                                             | デメリット                                                                            |
| -------------------- | -------------------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| **一貫したスタイル** | 全員同じルールで改行・インデント・スペースが揃い、レビューが楽になる | チームで細かいルール調整に合意するまで時間がかかる                                    |
| **自動化**           | Pre-commit フックや CI に組み込めば、手動忘れがなくなる              | CI 実行時間がわずかに増える                                                           |
| **IDE 連携**         | VSCode など保存時自動フォーマットで作業効率アップ                    | プロジェクト内に複数設定ファイル（`.prettierrc`, IDE 設定等）が散在すると衝突の可能性 |
| **マルチ言語対応**   | JS/TS/JSON/Markdown なども一元フォーマット可能                       | PHP 固有のスタイル要望（配列の書き方など）に Prettier が合わない場合がある            |

---

### まとめ

1. **インストール**: `npm install --save-dev prettier @prettier/plugin-php`
2. **.prettierrc 追記**: `plugins`／`overrides` を設定
3. **VSCode**: 保存時フォーマットを有効化
4. **実行**: `npm run format`

これで既存の `.prettierrc` を活かしつつ、PHP コードにも Prettier＋PHP プラグインでフォーマットが適用されるようになります！


**Introduction**

これまで定義した「テナント別バックエンド API」を Axios から呼び出すには、以下ポイントを押さえる必要があります。

1. **URL に `{tenant}` セグメント** を必ず含める
2. **認証トークン（Sanctum/Passport/SP）** をヘッダーにセット
3. **メソッドオーバーライド** を行う場合は `_method` パラメータを利用

以下に具体的なサンプルと設定例を示します。

---

## Main Body

### 1. API 呼び出し

```js
// 例：テナント情報取得
async function fetchTenantDetails(tenant, tenantId) {
  const response = await axios.get(`/backend/${tenant}/tenant/${tenantId}`);
  return response.data;
}
```

* 認証済みヘッダーが自動的に付与されるので、あとは **正しいルートとメソッド** を指定するのみ。

### 4. CRUD 操作でのメソッドオーバーライド

Laravel では PUT/DELETE をフォーム風に送る場合、POST＋`_method` を使います。

```js
// 更新（PUT）
await axios.post(`/backend/${tenant}/categories/${id}`, {
  _method: 'PUT',
  name: 'New Category Name',
});

// 削除（DELETE）
await axios.post(`/backend/${tenant}/categories/${id}`, {
  _method: 'DELETE'
});
```

* **URL**：`/backend/${tenant}/categories/${id}`
* **ボディ**：`{ _method: 'PUT' }` または `{ _method: 'DELETE' }`

### 5. エラーハンドリング

```js
axios.interceptors.response.use(
  res => res,
  error => {
    if (error.response?.status === 401) {
      // 認証切れ時のログアウトや再ログイン誘導
      localStorage.removeItem('api_token');
      window.location.href = `/backend/${currentTenant}/login`;
    }
    return Promise.reject(error);
  }
);
```

* **401 Unauthorized** が返った場合は、自動的にログインページへリダイレクトするなど運用ルールを組み込むと堅牢です。

---

## Conclusion

1. **URL**：すべて `axios.*('/backend/${tenant}/…')` の形で `{tenant}` を必須にする
2. **認証**：ログイン後に取得したトークンを `Authorization: Bearer` ヘッダーへ設定
3. **PUT/DELETE**：`_method` パラメータを使ったメソッドオーバーライド
4. **エラー対応**：インターセプターで 401 をキャッチし、再認証フローを実装

この流れで、Laravel 側のミドルウェア（`set.api.tenant`／`tenant.auth`／`check.api.auth`）と連携し、安全かつテナント単位で分離された API 通信を実現できます。



docker compose --profile sync run --rm app-code-sync;