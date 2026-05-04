# Production Deployment Guide (Docker) / 本番環境デプロイメントガイド (Docker)

This guide provides detailed instructions for deploying the application in a production environment using Docker. It is designed for beginners and covers everything from basic concepts to SSL and domain configuration.
このガイドでは、Dockerを使用して本番環境にアプリケーションをデプロイするための詳細な手順を説明します。初心者向けに、基本概念からSSLやドメイン設定までを網羅しています。

---

## 🏗 System Architecture / システム構成
- **PHP**: 8.5.5-FPM
- **Web Server**: Apache 2.4 (Proxy to PHP-FPM via mod_proxy_fcgi)
- **Database**: PostgreSQL 17
- **Cache/Session**: Redis
- **Multi-tenancy**: Schema-based (Separated by Middleware)

---

## 📦 1. Basic Concepts for Beginners / 初心者のための基本概念

If you are new to Docker, here are the key terms you need to know:
Dockerが初めての方のために、知っておくべき重要用語を解説します：

- **Image (イメージ)**: A blueprint or template for your application. It contains everything needed to run (code, PHP, Apache, etc.).
  アプリケーションの設計図です。コードやPHP、Apacheなど、実行に必要なすべてが含まれています。
- **Container (コンテナ)**: A running instance of an image. You can have multiple containers running the same image.
  イメージを実際に動かした状態です。同じイメージから複数のコンテナを動かすこともできます。
- **Volume (ボリューム)**: Persistent storage. Since containers are temporary, we use volumes to keep your database data and uploaded files safe.
  永続的なストレージです。コンテナは一時的なものなので、DBデータやアップロードファイルを保存するために使用します。
- **Docker Compose**: A tool to manage multiple containers (App, DB, Redis) together using a single file (`docker-compose.yml`).
  複数のコンテナ（アプリ、DB、Redis）を一括管理するためのツールです。

---

## 🚀 2. Deployment Steps / デプロイ手順

### Step 1: Prepare Environment Files / 環境ファイルの準備
Copy the production environment template.
本番環境用の設定ファイルを準備します。

```bash
# On the host machine / ホストマシン上で実行
cp src/.env.example src/.env
```

**Important `.env` settings for Production / 本番環境の重要な設定:**
- `APP_ENV=production`
- `APP_DEBUG=false`
- `CACHE_STORE=redis`
- `SESSION_DRIVER=redis`
- `DB_HOST=db` (Internal Docker network name)

### Step 2: Build and Start / ビルドと起動
Use Docker Compose to build the production image and start all services.
Docker Composeを使用して、本番用イメージのビルドと全サービスの起動を行います。

```bash
# Navigate to the docker directory / dockerディレクトリへ移動
cd base_docker

# Build and start in background / ビルドしてバックグラウンドで起動
docker compose up -d --build
```

### Step 3: Application Initialization / アプリケーションの初期化
Install dependencies and run migrations.
依存関係のインストールとマイグレーションを実行します。

```bash
# Install PHP dependencies / PHP依存関係のインストール
docker exec base_app composer install --optimize-autoloader --no-dev

# Build assets (MANDATORY for multi-tenant) / アセットのビルド（マルチテナントに必須）
docker exec base_app npm install
docker exec base_app npm run build

# Run Migrations / マイグレーションの実行
docker exec base_app php artisan migrate --force
```

---

## 🔒 3. SSL and Domain Configuration / SSLとドメイン設定

### Domain Setup / ドメイン設定
Since this is a multi-tenant app, you usually need a **Wildcard Domain** (e.g., `*.yourdomain.com`).
マルチテナントアプリのため、通常は**ワイルドカードドメイン**（例: `*.yourdomain.com`）が必要です。

1. **DNS**: Point `*.yourdomain.com` to your server's IP.
   DNSで `*.yourdomain.com` をサーバーのIPアドレスに向けてください。
2. **Apache Config**: The provided Docker setup handles multiple domains via Laravel's middleware, but Apache needs to accept them.
   提供されているDocker設定ではLaravelのミドルウェアがドメインを処理しますが、Apacheがそれらを受け入れる必要があります。

### SSL (HTTPS) Configuration / SSL（HTTPS）設定
In production, you should use **Certbot (Let's Encrypt)**.
本番環境では **Certbot (Let's Encrypt)** の使用を推奨します。

#### Using Certbot on the Host / ホスト側でCertbotを使用する場合:
1. Install Certbot on your host server.
   ホストサーバーにCertbotをインストールします。
2. Run Certbot to get a wildcard certificate:
   ワイルドカード証明書を取得するために実行します：
   ```bash
   sudo certbot certonly --manual -d "*.yourdomain.com" -d "yourdomain.com" --preferred-challenges dns
   ```
3. Mount the certificates into the `base_app` container by editing `docker-compose.yml`:
   `docker-compose.yml` を編集して、証明書をコンテナにマウントします：

```yaml
# base_docker/docker-compose.yml
services:
  app:
    volumes:
      - /etc/letsencrypt:/etc/letsencrypt:ro
```

---

## 🛠 4. Production Maintenance / 本番環境のメンテナンス

### Update Code / コードの更新
```bash
git pull origin main
docker exec base_app composer install --optimize-autoloader
docker exec base_app npm run build
docker exec base_app php artisan migrate --force
docker exec base_app php artisan optimize
```

### Clear Redis Cache / Redisキャッシュのクリア
```bash
docker exec base_app_redis redis-cli flushall
```

### View Logs / ログの確認
```bash
docker logs -f base_app
```

---

## 🇯🇵 開発者へのアドバイス (Advice for Beginners)
- **Don't use `npm run dev` in production**: Always use `npm run build`.
  本番環境で `npm run dev` は使わないでください。必ず `npm run build` を使用してください。
- **Keep `.env` secret**: Never commit your `.env` file to Git.
  `.env` ファイルは秘密情報です。絶対にGitにコミットしないでください。
- **Backup your DB**: Regularly backup the `pgdata` volume.
  `pgdata` ボリュームを定期的にバックアップしてください。
