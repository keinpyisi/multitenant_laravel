**Introduction**

以下では、Laravel マルチテナントプロジェクトのローカル環境構築から起動、リリース準備、そしてルートに適用すべきミドルウェアの名称と機能まで、より詳細かつ分かりやすく解説します。

---

## セットアップ

### 1. ライブラリのインストール

| 実行場所             | コマンド                       | 目的                                              | 効果                                        |
| ---------------- | -------------------------- | ----------------------------------------------- | ----------------------------------------- |
| プロジェクトのルートディレクトリ  ./src| `composer install`         | PHP パッケージ（Laravel 本体や依存パッケージ）を取得                | `vendor/` ディレクトリに必要なパッケージがインストールされる       |
| プロジェクトのルートディレクトリ ./src| `npm install`              | JavaScript や CSS のビルドツール群（Vite, Alpine.js 等）を取得 | `node_modules/` にフロントエンド依存ライブラリがインストールされる |
| プロジェクトのルートディレクトリ ./src| `composer update`          | PHP パッケージを最新版に更新                                | `composer.json` の制約内で最新バージョンにアップデート       |
| プロジェクトのルートディレクトリ ./src| `php artisan key:generate` | アプリケーション用の暗号化キーを生成                              | `.env.local` に `APP_KEY=base64:…` が書き込まれる |

> **備考**
>
> * Node.js v23 以上を推奨。インストール後、`npm update` で最新版にアップグレード可能です。
> * `composer update` はパッケージの大幅アップデート時や Laravel バージョンアップ後に実行してください。

### 1.1 Asset Build (Mandatory) / アセットのビルド (必須)

In a multi-tenant environment, you **MUST** build the front-end assets so that JavaScript and CSS are correctly resolved across different tenant paths and domains.
マルチテナント環境では、各テナントのパスやドメインで正しくアセット（JS/CSS）を読み込むために、**アセットのビルドが必須**です。

| Location / 実行場所 | Command / コマンド | Purpose / 目的 | Effect / 効果 |
| :--- | :--- | :--- | :--- |
| `./src` | `npm run build` | Compile assets / アセットのコンパイル | Generates files in `public/build/` / `public/build/` にファイルが生成される |

> [!IMPORTANT]
> **This is required for tenant functionality to work correctly.** You must execute this command.
> **テナント機能の正常動作のために必須です。** 必ずこのコマンドを実行してください。

---

### 2. DB の作成

| 実行場所             | 操作内容                            | 目的                 | 効果                         |
| ---------------- | ------------------------------- | ------------------ | -------------------------- |
| PostgreSQL コンソール | `CREATE DATABASE base_app;` | テナント共通スキーマ用 DB を作成 | Laravel が接続可能なデータベースが準備される |
| プロジェクトのルートディレクトリ | `.env.local` 内の DB 設定を編集        | アプリケーションと DB の接続設定 | 環境変数により DB への接続情報が反映される    |

```dotenv
DB_CONNECTION=pgsql
DB_HOST=localhost
DB_PORT=5433
DB_DATABASE=base_app
DB_USERNAME=base
DB_PASSWORD=base
```
**Introduction**

`.env` ファイルはアプリケーションの環境設定を保持する重要なファイルです。リポジトリに含まれているサンプルファイル（`.env.example`）をコピーして `.env` を作成し、各種キーや接続情報を記述する手順を詳しく解説します。

---

## 環境ファイルの作成

| 実行場所             | コマンド（Unix 系）           | コマンド（Windows CMD）        | 目的                             | 効果                                         |
| ---------------- | ---------------------- | ------------------------ | ------------------------------ | ------------------------------------------ |
| プロジェクトのルートディレクトリ | `cp .env.example .env` | `copy .env.example .env` | サンプルの環境設定ファイルをコピーして `.env` を作成 | `.env` ファイルが生成され、アプリケーションが読み込む設定ファイルが準備される |

### 手順

1. **プロジェクトのルートへ移動**

   ```bash
   cd /path/to/your/project
   ```
2. **サンプルファイルをコピー**

   * **Unix/Linux/macOS**:

     ```bash
     cp .env.example .env
     ```
   * **Windows (CMD)**:

     ```cmd
     copy .env.example .env
     ```
3. **`.env` の確認**
   エディタで開き、以下のようなセクションを自分の環境に合わせて編集します。

   ```dotenv
   APP_NAME=Laravel
   APP_ENV=local
   APP_KEY=          # 後で生成
   APP_DEBUG=true
   APP_URL=http://127.0.0.1:8000

   DB_CONNECTION=pgsql
   DB_HOST=127.0.0.1
   DB_PORT=5433
   DB_DATABASE=base_app
   DB_USERNAME=base
   DB_PASSWORD=base

   ADMIN_USERNAME=admin
   ADMIN_PASSWORD=secret
   ```
4. **アプリキーの生成**
   環境変数 `APP_KEY` にランダム文字列を設定します：

   ```bash
   php artisan key:generate
   ```

   成功すると `.env` 内の `APP_KEY` に値が自動反映されます。

---

**Conclusion**

この手順で `.env` を作成・編集し、アプリケーションに必要な環境設定を行うことができます。以降のマイグレーションやサーバ起動コマンドは、この `.env` の設定をもとに動作します。必ずプロジェクトのルートディレクトリで実行してください。

---
**Introduction**
以下では、Laravel マルチテナント環境で使用する 2 つのカスタム Artisan コマンド――`tenant:create-base-schema` と `setup:base-client`――の動作を詳細に解説します。各コマンドが何を行うのか、オプションの意味、内部でどの処理が走るのかを理解することで、トラブルシュートや応用実装が容易になります。

---

## 1. `tenant:create-base-schema` コマンド

### 概要

* **シグネチャ**: `php artisan tenant:create-base-schema {--fresh} {--seed} {--force}`
* **目的**:

  1. PostgreSQL 上に「共通管理用」スキーマ（デフォルト名：`common`）を作成
  2. `database/migrations/base` 配下のマイグレーションを実行
  3. 必要に応じてシーダーを走らせ、初期データを登録

### オプション

| オプション     | 意味                                        |
| --------- | ----------------------------------------- |
| `--fresh` | 既存のテーブルを全てドロップしてからマイグレーションを再実行            |
| `--seed`  | マイグレーション後に `BaseTenantDatabaseSeeder` を実行 |
| `--force` | 本番環境でも確認プロンプトなしで強制実行                      |

### 実行フロー

1. **環境チェック**

   * 本番環境 (`App::isProduction()`) かつ `--force` 未指定なら警告して終了
2. **スキーマの存在確認・作成**

   * `information_schema.schemata` をクエリし、`common` スキーマの有無をチェック
   * 存在しなければ `CREATE SCHEMA "common"`
3. **検索パス（search\_path）の設定**

   ```sql
   SET search_path TO "common", common;
   ```

   → 以降のマイグレーション／シーディングはこのスキーマ配下で実行
4. **マイグレーション実行**

   * `--fresh` 付き: `migrate:fresh --path=database/migrations/base`
   * それ以外: `migrate --path=database/migrations/base`
5. **シーディング**（`--seed` 指定時）

   * `db:seed --class=BaseTenantDatabaseSeeder`

---

## 2. `setup:base-client` コマンド

### 概要

* **シグネチャ**: `php artisan setup:base-client {--fresh} {--seed} {--force}`
* **目的**:

  1. 各テナントのビジネスロジック用スキーマ（デフォルト名：`base_client`）を作成
  2. `database/migrations/tenant` 配下のマイグレーションを実行
  3. 必要に応じてシーダーを走らせ、テナント初期データを登録

### オプション

| オプション     | 意味                                        |
| --------- | ----------------------------------------- |
| `--fresh` | 既存のテーブルを全てドロップしてからマイグレーションを再実行            |
| `--seed`  | マイグレーション後に `BaseClientDatabaseSeeder` を実行 |
| `--force` | 本番環境でも確認プロンプトなしで強制実行                      |

### 実行フロー

1. **環境チェック**

   * 本番環境かつ `--force` 未指定なら警告して終了
2. **スキーマの存在確認・作成**

   * `information_schema.schemata` をクエリし、`base_client` スキーマの有無をチェック
   * 存在しなければ `CREATE SCHEMA "base_client"`
3. **検索パス（search\_path）の設定**

   ```sql
   SET search_path TO "base_client", common;
   ```
4. **マイグレーション実行**

   * `--fresh` 付き: `migrate:fresh --path=database/migrations/tenant`
   * それ以外: `migrate --path=database/migrations/tenant`
5. **シーディング**（`--seed` 指定時）

   * `db:seed --class=BaseClientDatabaseSeeder`

---

## 3. 実行例

```bash
# 共通管理用スキーマ作成＋マイグレーション＋シーディング
php artisan tenant:create-base-schema --seed

# テナント用スキーマ作成＋マイグレーションのみ（既存テーブルは維持）
php artisan setup:base-client

# 強制リセット（本番含む）
php artisan tenant:create-base-schema --fresh --seed --force
php artisan setup:base-client --fresh --seed --force
```

---

**Conclusion**
上記の 2 つのコマンドは、マルチテナント環境で「共通管理用」スキーマと「テナント用」スキーマを分離し、独立してマイグレーション・シーディングを行う仕組みを提供します。オプションを理解し、実行順序を守ることで、安全かつ再現性のある環境構築が可能です。

---

**References**

* Laravel Artisan コマンド ガイド: [https://laravel.com/docs/artisan](https://laravel.com/docs/artisan)
* Laravel マイグレーション: [https://laravel.com/docs/migrations](https://laravel.com/docs/migrations)

**Introduction**

ここでは、Laravel マルチテナントプロジェクトをローカルで「開発できる状態」にするためのコマンド――`php artisan serve` と `npm run dev`――の詳細を解説します。どのディレクトリで実行すべきか、何をしているのか、実行後に何が起きるのかを明確にします。

---

## プロジェクトの起動

| 実行場所             | コマンド                | 目的                                | 効果                                                                            |
| ---------------- | ------------------- | --------------------------------- | ----------------------------------------------------------------------------- |
| プロジェクトのルートディレクトリ | `php artisan serve` | Laravel 内蔵の開発用サーバーを起動             | - `http://127.0.0.1:8000` でアプリにアクセス可能になる<br>- PHP リクエストを処理し、ルート定義やコントローラを実行する |
| プロジェクトのルートディレクトリ | `npm run dev`       | Vite を用いたフロントエンド資産（JS/CSS）のビルド＆監視 | - `resources/` 内のファイル変更を検知して自動再ビルド<br>- ブラウザのライブリロードが有効化され、即時に反映される           |

### `php artisan serve` の詳細

* **実行ディレクトリ**：プロジェクトのルート（`artisan` ファイルがある場所）
* **内部処理**：

  1. PHP の組み込みサーバー（`php -S`）を起動
  2. リクエストを `public/index.php` にルーティング
  3. Laravel の HTTP カーネルを通じてコントローラを実行
* **動作確認**：ブラウザで `http://127.0.0.1:8000` を開くと、最新のバックエンド実装を確認できる

### `npm run dev` の詳細

* **実行ディレクトリ**：プロジェクトのルート（`package.json` がある場所）
* **スクリプト内容**（`package.json` 内）：

  ```json
  {
    "scripts": {
      "dev": "vite"
    }
  }
  ```
* **内部処理**：

  1. Vite サーバーを立ち上げ（`localhost:5173` など）
  2. `resources/js` や `resources/css` の変更をリアルタイム監視
  3. モジュールバンドルとホットリロードを提供
* **動作確認**：ブラウザで開発用アドレス（デフォルト `http://localhost:5173`）にアクセスすると、最新のフロントエンド画面が表示される

---

**Conclusion**

`php artisan serve` と `npm run dev` を同時に動かすことで、バックエンドとフロントエンドの両面からリアルタイムにアプリを確認・修正できます。これにより開発効率が飛躍的に向上しますので、必ずプロジェクトのルートディレクトリで実行してください。

---

**References**

* Laravel 開発サーバー: [https://laravel.com/docs/10.x/structure#the-public-directory](https://laravel.com/docs/10.x/structure#the-public-directory)
* Vite ドキュメント: [https://vitejs.dev/guide/](https://vitejs.dev/guide/)


---

## Automatic Startup and Monitoring of Queue Workers per Tenant Schema

### Overview

In a Laravel multi-tenant environment, each tenant schema requires its own dedicated queue worker to process jobs independently. To automate and stabilize this, we provide a custom Artisan command:

```bash
php artisan tenant:queue:work:all
```

This command performs the following tasks:

* Starts queue workers for all tenant schemas listed in `queue.json`
* Continuously monitors all running workers and restarts any that stop unexpectedly
* Detects newly added tenants at runtime and launches workers for them automatically
* Performs a rolling restart of all workers every hour to maintain stability and clear memory leaks

### How to Run

Simply execute the command in your project root:

```bash
php artisan tenant:queue:work:all
```

### Key Features Summary

| Feature                     | Description                                                                      |
| --------------------------- | -------------------------------------------------------------------------------- |
| Initial Worker Startup      | Launches queue workers for every tenant domain and schema listed in `queue.json` |
| Failure Detection & Restart | Checks every 5 seconds and restarts any stopped worker immediately               |
| Dynamic Tenant Detection    | Periodically reloads `queue.json` to detect new tenants and starts their workers |
| Periodic Rotation           | Gracefully restarts all workers every hour to ensure stable operation            |

### Brief Code Overview

* The `handle()` method manages the lifecycle of the worker processes and performs the monitoring loop
* `startTenantWorker()` launches an individual tenant worker as a Symfony Process asynchronously
* `buildTenantProcess()` constructs the Artisan queue worker command with the target tenant schema
* Worker PIDs and status are saved to `settings/tenant-worker-pids.json` for operational monitoring


---

### Important Notes

* The `queue.json` file should contain accurate tenant domain and database/schema information and be kept up to date.
* This command runs an infinite loop and should be managed by a process supervisor like Supervisor or systemd for production reliability.
* Ensure your `tenant:queue:work {database}` Artisan command properly switches schemas and processes jobs for the specified tenant.

---
Got it! Here’s a concise **crontab setup** snippet and explanation to run your Laravel multi-tenant queue worker monitor command (`tenant:queue:work:all`) using cron:

---

## Crontab Setup for Laravel Multi-Tenant Queue Worker Monitor

Since the `tenant:queue:work:all` command runs indefinitely to monitor and restart workers, you typically **manage it with a process supervisor** (like Supervisor or systemd). However, if you want to **ensure it restarts automatically after reboot or failure** via cron, you can add a cron entry like this:

```cron
# Run the queue worker monitor at system reboot and every 5 minutes as a fallback
@reboot cd /var/www/html && php artisan tenant:queue:work:all >> storage/logs/tenant-queue-monitor.log 2>&1 &
*/5 * * * * pgrep -f "artisan tenant:queue:work:all" > /dev/null || cd /var/www/html && php artisan tenant:queue:work:all >> storage/logs/tenant-queue-monitor.log 2>&1 &
```

### Explanation

* `@reboot` runs the command once when the server boots
* The 5-minute interval line checks if the command is running (`pgrep`), and if not, starts it again
* Output (stdout and stderr) is appended to `storage/logs/tenant-queue-monitor.log` for troubleshooting
* The `&` runs the command in the background so cron doesn’t block
* Replace `/var/www/html` with your actual Laravel project root

---

### Important

* For production environments, **using Supervisor or systemd is strongly recommended** for robust process management
* Cron fallback like above is a simple safety net but not a replacement for a proper process manager

---

### What does `pgrep -f` do?

* **`pgrep`**: searches for processes by name or other attributes and returns their process IDs (PIDs).
* **`-f` option**: tells `pgrep` to search the **full command line** (not just the executable name).

---

### Why use `pgrep -f "artisan tenant:queue:work:all"`?

Your Laravel queue worker command is run like this:

```bash
php artisan tenant:queue:work:all
```

* Without `-f`, `pgrep artisan` might find any process named exactly `artisan` (or miss the process if the executable is `php`)
* With `-f`, it looks at the **entire command line string**, so it can match the full command including arguments: `artisan tenant:queue:work:all`
* This ensures you detect if your specific Laravel command is already running

---

### Summary

* `pgrep -f "artisan tenant:queue:work:all"` returns the PID(s) of any process running that exact command
* If no such process exists, it returns nothing (exit code != 0), so in the cron script you can detect "not running" and start the command again

---

## Tools and Utilities / ツールとユーティリティ

### 1. pgAdmin4 (Database Management)
You can manage the PostgreSQL database using pgAdmin4.
pgAdmin4を使用してPostgreSQLデータベースを管理できます。

- **URL**: [http://localhost:8068](http://localhost:8068)
- **Login Credentials**:
  - **Email**: `admin@ascon.co.jp`
  - **Password**: `asconascon`
- **How to Connect to Database**:
  - **Host**: `db` (internal docker network)
  - **Port**: `5432`
  - **Username**: `base`
  - **Password**: `base`

---

### 2. Redis Cache / Redis キャッシュ
The application supports Redis for improved performance.
パフォーマンス向上のため、Redisをキャッシュとして使用できます。

#### How to Enable Redis / Redisを有効にする方法
1. Open your `.env` file.
   `.env` ファイルを開きます。
2. Change the `CACHE_STORE` (or `CACHE_DRIVER`) to `redis`.
   `CACHE_STORE`（または `CACHE_DRIVER`）を `redis` に変更します。

```dotenv
CACHE_STORE=redis
```

#### How it Works / 仕組み
- When `CACHE_STORE=redis` is set, the application automatically switches to Redis for both shared data and tenant-specific data.
- `CACHE_STORE=redis` が設定されると、アプリケーションは共有データとテナント固有データの両方で自動的にRedisに切り替わります。
- Tenant-specific keys are prefixed with `tenant:{slug}:` to avoid collisions.
- テナント固有のキーには `tenant:{slug}:` というプレフィックスが自動的に付与され、衝突を防ぎます。

#### Clearing Cache / キャッシュのクリア
- **Laravel Command**:
  ```bash
  php artisan cache:clear
  ```
- **Direct Redis Command (via Docker)**:
  ```bash
  docker exec base_app_redis redis-cli flushall
  ```

---

## Artisan Commands / Artisanコマンド

The system includes several custom Artisan commands for managing multi-tenant infrastructure and maintenance.
マルチテナントインフラの管理やメンテナンスのためのカスタムArtisanコマンドがいくつか用意されています。

### 1. Maintenance & Cleanup / メンテナンスとクリーンアップ
- **`tenants:clear-cache`**
  - **EN**: Clears the cache files for all tenants (`storage/tenants/*/cache`).
  - **JP**: 全テナントのキャッシュファイル（`storage/tenants/*/cache`）を削除します。
- **`system:compress-logs`**
  - **EN**: Compresses log files older than N days using gzip.
  - **JP**: N日以上前のログファイルをgzipで圧縮します。
- **`system:prune-logs`**
  - **EN**: Deletes old log files to save disk space.
  - **JP**: ディスク容量を節約するため、古いログファイルを削除します。

### 2. Infrastructure & Storage / インフラとストレージ
- **`tenants:link`**
  - **EN**: Creates symbolic links for tenant storage directories in the backend.
  - **JP**: バックエンドのテナントストレージディレクトリ用のシンボリックリンクを作成します。
- **`tenants:front_link`**
  - **EN**: Creates symbolic links for tenant storage in the public directory (`public/tenants`).
  - **JP**: 公開ディレクトリ（`public/tenants`）にテナントストレージのシンボリックリンクを作成します。

### 3. Migration & Provisioning / マイグレーションとプロビジョニング
- **`tenants:migrate`**
  - **EN**: Runs migrations for the common schema and all active tenant schemas.
  - **JP**: 共通スキーマおよびすべてのアクティブなテナントスキーマに対してマイグレーションを実行します。
- **`make:tenant-migration`**
  - **EN**: Generates a new migration file specifically for tenant schemas.
  - **JP**: テナントスキーマ専用の新しいマイグレーションファイルを生成します。
- **`tenant:create-base-schema`**
  - **EN**: Initializes the base schema for a new tenant and runs initial migrations.
  - **JP**: 新しいテナントのベーススキーマを初期化し、初期マイグレーションを実行します。
- **`setup:base-client`**
  - **EN**: Sets up the base client configuration and shared tables.
  - **JP**: ベースクライアントの設定と共有テーブルのセットアップを行います。

### 4. Queue Management / キュー管理
- **`tenants:queue-supervisor`**
  - **EN**: Starts and monitors queue workers for all tenants (one worker per tenant).
  - **JP**: 全テナントのキューワーカーを起動し、監視します（テナントごとに1ワーカー）。
- **`tenants:queue-list`**
  - **EN**: Lists pending and failed jobs across all tenant queues.
  - **JP**: 全テナントのキューにおける保留中および失敗したジョブを一覧表示します。

---

## Tenant Helper Functions / テナントヘルパー関数

These globally available helper functions simplify multi-tenant operations.
以下のグローバルヘルパー関数を使用することで、マルチテナントに関連する操作を簡単に行うことができます。

### 1. Context and Paths / コンテキストとパス
- **`current_tenant()`**
  - **EN**: Returns the current tenant slug (e.g., `"fuji"`).
  - **JP**: 現在のテナントのスラッグ（例: `"fuji"`）を返します。
- **`tenant_path($domain, $path = '')`**
  - **EN**: Returns the absolute path to the tenant's private storage (`storage/tenants/{domain}/...`).
  - **JP**: テナントのプライベートストレージ（`storage/tenants/{domain}/...`）への絶対パスを返します。
- **`front_tenant_path($domain, $path = '')`**
  - **EN**: Returns the absolute path to the tenant's public storage (`storage/app/public/tenants/{domain}/...`).
  - **JP**: テナントの公開ストレージ（`storage/app/public/tenants/{domain}/...`）への絶対パスを返します。
- **`tenant_asset($path)`**
  - **EN**: Generates a public URL for a tenant asset.
  - **JP**: テナント固有のアセットへの公開URLを生成します。

### 2. Localization and Logging / ローカライズとログ
- **`tenant_trans($key, $replace = [], $locale = null)`**
  - **EN**: Retrieves tenant-specific translations, falling back to defaults if not found.
  - **JP**: テナント固有の翻訳テキストを取得します。存在しない場合はデフォルトの翻訳を返します。
- **`log_message($message, $data = null, $channel = 'tenant')`**
  - **EN**: Records a log with detailed backtrace (file, line, function) and pretty-printed data.
  - **JP**: 詳細なバックトレース（ファイル名、行番号、関数名）と整形されたデータを含むログを記録します。

### 3. Authentication and Permissions / 認証と権限
- **`current_user()`**
  - **EN**: Returns the currently authenticated user for the active tenant guard.
  - **JP**: 現在アクティブなテナントガードで認証されているユーザーを返します。
- **`has_permission($permissions, $requireAll = false)`**
  - **EN**: Checks if the current user has the specified permission(s).
  - **JP**: 現在のユーザーが指定された権限を持っているかチェックします。
- **`has_any_permission($permissions)`**
  - **EN**: Checks if the current user has any of the listed permissions (also returns true if user is ADMIN).
  - **JP**: 現在のユーザーが指定された権限のいずれかを持っているかチェックします（管理者の場合は常にtrueを返します）。
- **`has_role($roles, $requireAll = false)`**
  - **EN**: Checks if the current user has the specified role(s).
  - **JP**: 現在のユーザーが指定されたロールを持っているかチェックします。
- **`has_any_roles($roles)`**
  - **EN**: Checks if the current user has any of the listed roles.
  - **JP**: 現在のユーザーが指定されたロールのいずれかを持っているかチェックします。

---

---

## Complete Utility Trait Reference / ユーティリティ・トレイト完全リファレンス (`UtalityTraits`)

The `UtalityTraits` is a comprehensive set of over 80 methods used across the application. Below is a categorized list of all available functions.
`UtalityTraits` は、アプリケーション全体で使用される80以上のメソッドを含む包括的なトレイトです。以下にカテゴリ別の全関数リストを示します。

### 1. Configuration & Tenant / 設定とテナント
| Method / メソッド | Description / 概要 |
| :--- | :--- |
| `configureTenant($slug)` | Configure app for a specific tenant (DB, logs, etc) / テナント設定の初期化 |
| `getTenantJsonCacheKey(...)` | Generate consistent cache keys for tenant JSONs / テナントJSON用キャッシュキー生成 |
| `isS3Configured()` | Check if S3 is enabled / S3が設定されているか確認 |
| `getStorageDisk($default)` | Select S3 or Local disk automatically / ストレージディスクの動的選択 |
| `makeLangs($domain)` | Create default language files for a tenant / テナント用言語ファイルの初期作成 |
| `touchDirectory($path)` | Update directory modification time / ディレクトリの更新日時を更新 |

### 2. API & Validation / APIとバリデーション
| Method / メソッド | Description / 概要 |
| :--- | :--- |
| `send_api($status, $data)` | Standard API JSON response / 標準APIレスポンス |
| `error_send($status, $error)` | Formatted API error response with logging / エラーレスポンスとログ記録 |
| `isValidJson($string)` | Check if string is valid JSON / JSON形式の妥当性確認 |
| `sanitizeUtf8Recursive($data)` | Clean malformed UTF-8 sequences / 不正なUTF-8文字のクリーンアップ |
| `getCsvRules($modelClass)` | Build validation rules from model mapping / CSVバリデーションルールの構築 |
| `validationCustomMessage()` | Returns custom validation messages / カスタムバリデーションメッセージ |

### 3. JSON Handling / JSON操作
| Method / メソッド | Description / 概要 |
| :--- | :--- |
| `saveJson($file, $data, ...)` | Save array as JSON file / 配列をJSONとして保存 |
| `getJson($file, ...)` | Read and decode JSON file / JSONファイルの読み込みとデコード |
| `updateJson($file, $data, ...)` | Update existing JSON with new data / 既存JSONの更新 |
| `getJsonCachedData($file, ...)` | Get JSON with auto-invalidating cache / キャッシュ付きJSON取得 |
| `deleteJsonValue($file, $key)` | Remove specific key from JSON / JSON内の特定キーを削除 |
| `deleteJson($file, ...)` | Delete JSON file from storage / JSONファイルの削除 |

### 4. Excel & CSV Handling / Excel・CSV操作
| Method / メソッド | Description / 概要 |
| :--- | :--- |
| `parseExcel($path, ...)` | Robustly parse Excel to array / Excelの堅牢な解析 |
| `parseCsv($path, $model, ...)` | Parse CSV with encoding detection / 文字コード自動検出付きCSV解析 |
| `exportCsv($data, $model, ...)` | Export data to CSV file / CSVエクスポート |
| `saveAsExcel($data, $file, ...)` | Save data as Excel (.xlsx) / Excel保存 |
| `exportLargeExcelViaCsv(...)` | Export massive data via temporary CSV / 大規模データのExcel出力 |
| `parseExcelWithStreaming(...)` | Parse large Excel files using streams / ストリームによる大規模Excel解析 |

### 5. File Management / ファイル管理
| Method / メソッド | Description / 概要 |
| :--- | :--- |
| `upload($file, $dir, ...)` | Secure file upload (Local/S3/SQLite) / 安全なファイルアップロード |
| `uploadMultiple($files, ...)` | Upload multiple files at once / 複数ファイルの一括アップロード |
| `uploadDelete($path, ...)` | Delete file from storage / ファイルの削除 |
| `createZip($paths, $disks, ...)` | Create ZIP from multiple disks / 複数ディスクからのZIP作成 |
| `unzipFile($path, $dir, ...)` | Extract ZIP/7z archives / ZIP/7zファイルの解凍 |
| `get_file_list($dir, ...)` | Recursively list all files / ファイルリストの再帰的取得 |
| `transferFile($src, $dst, ...)` | Move or copy files between disks / ディスク間ファイル転送 |
| `appendFileContent($file, $str)` | Append text to a file / ファイルへの追記 |

### 6. Image Processing / 画像処理
| Method / メソッド | Description / 概要 |
| :--- | :--- |
| `getImageManager()` | Get Intervention Image instance / 画像処理マネージャの取得 |
| `uploadResizedImage(...)` | Resize and save uploaded image / リサイズしてアップロード |
| `uploadBase64Image(...)` | Save Base64 string as image / Base64画像の保存 |
| `createThumbnail($path, ...)` | Generate thumbnail image / サムネイル作成 |
| `normalize_image_name($s)` | Sanitize Japanese/Symbol filenames / ファイル名の正規化 |
| `getImageDimensions($path)` | Get image width/height / 画像サイズの取得 |

### 7. General Utilities / その他ユーティリティ
| Method / メソッド | Description / 概要 |
| :--- | :--- |
| `add_log($id, $type, $msg, ...)`| Add entry to batch log table / バッチログの追加 |
| `job_dispatch($jobs, $name)` | Dispatch job batches for tenants / テナント用ジョブバッチ実行 |
| `checkJobBatchProgress($id)` | Monitor batch job status / ジョブ進捗の確認 |
| `isConsole()` | Check if running in CLI / CLI実行中か確認 |
| `convertToNestedArray($flat)` | Convert dot-notated array to nested / ドット記法の配列をネスト化 |
| `detectMime($path)` | Detect file MIME type safely / MIMEタイプの安全な検出 |

---
