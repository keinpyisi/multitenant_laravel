# Laravel で複数のクライアント作成

**使用技術**  
- **言語**：PHP 8.2, JavaScript (ES6+)  
- **フレームワーク**：Laravel 12, Alpine.js, Tailwind CSS  
- **テンプレートエンジン**：Blade  
- **HTTPクライアント**：Axios  
- **DB**：PostgreSQL  
- **アラート／モーダル**：SweetAlert2  

## はじめに

ひとつのアプリケーションで複数のお客様（テナント）向けにサービスを提供するとき、このコードは「どのテナントにアクセスしているのか」を自動で判別し、そのテナント専用の設定やデータ環境を準備してくれます。

---

## テナントを自動判別するフロー

1. **URL を読み取る**  
   - アクセスしたアドレスの先頭部分を見ます。  
     - 例：`/backend/acme/dashboard` → テナント名は “acme”  
     - 例：`/frontend/blueco/profile` → テナント名は “blueco”  
     - それ以外 → パブリック（共通）サイト

2. **データスペースを切り替える**  
   - 各テナントは独立したデータベーススキーマを持っています。  
   - `SET search_path TO acme_schema` のように切り替え、acme テナントのデータだけを操作します。

3. **テナント固有の設定を読み込む**  
   - `settings.json`、`gtm.json`、`firebase.json` などの設定ファイルを読み込みます。  
   - 日本語／英語の翻訳ファイルをテナントごとにマージして表示できるようにします。

4. **ログとキャッシュのディレクトリを用意する**  
   - `/storage/acme/logs` や `/storage/acme/cache` フォルダを自動で作成。  
   - Laravel のログや一時ファイルをそれらに書き出すよう設定します。

5. **セッション管理**  
   - テナントごとに異なるクッキー名（例：`laravel_acme_session`）を設定。  
   - セッションストレージも `/storage/acme/sessions` に分けて保存します。

6. **自動ログイン**  
   - すでにログイン中なら、セッション情報を確認して自動的に認証ガードにログインさせます。

7. **フォールバック処理**  
   - 存在しないテナント名なら 404 ページを返します。  
   - `/backend/` や `/frontend/` 以外のパスなら共通スキーマ（public）で動作します。

---

## 結論

この仕組みを使うことで、コードは一つのままでも「テナントA専用」「テナントB専用」のように見せかけられ、それぞれ別々のデータ・設定・ログ・セッションを安全に扱えます。

---

## AxiosとAjaxの違い

- ファイル：`app/Http/Middleware/SetTenantFromPath.php`  
- 概念：Laravel におけるマルチテナント（スキーマ切り替え）  


| Feature               | jQuery Ajax         | Axios                 |
|-----------------------|---------------------|-----------------------|
| Requires jQuery       | ✅ Yes              | ❌ No                 |
| Modern Syntax         | ❌ No               | ✅ Yes                |
| Promise-based         | ❌ No (unless wrapped) | ✅ Yes             |
| File Upload Support   | ✅ Yes              | ✅ Yes                |
| Ease of Use           | 😐 Depends          | ✅ Clean & Simple     |
| Size (for client)     | ⚠️ jQuery is large  | ✅ Lightweight        |


## Table of Contents
- [セットアップ](SETUP.md)
- [開発方法](DEVELOP.md)
- [開発方針](./docs/Coding_Rules.md)
- [リリースの事](RELEASE.md)

---
## セットアップ
セットアップの手順「手動　DOCKER無し　VAGRANT無し」

## 開発方法
開発の事が

## 開発方針
開発の方針

## リリースの事
リリースの手順


## 暗号化

**Introduction**

AES-256 requires a full 32-byte key—anything else will produce garbage or an empty decryption.

---

## Solution: Regenerate a Proper 32-Byte Hex Key

1. **Generate** a valid 32-byte key in hex form (64 characters) via PHP CLI:

   ```bash
   php -r "echo 'APP_JS_KEY=' . bin2hex(random_bytes(32)) . PHP_EOL;"
   ```

   This prints something like:

   ```
   APP_JS_KEY=3e7f1a9b2c4d5e6f7081920a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0
   ```

2. **Update** your `.env` with that exact line:

   ```dotenv
   APP_JS_KEY=3e7f1a9b2c4d5e6f7081920a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0
   ```

3. **Clear** Laravel’s config cache so the new key is loaded:

   ```bash
   php artisan config:clear
   ```

4. **Redeploy** and test—your JS debug logs should now show:

   ```
   Key length (bytes): 32
   Key (hex): 3e7f1a9b2c4d5e6f7081920a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0
   ```

With a correct 32-byte key, AES-CBC decryption will yield a valid UTF-8 token string rather than an empty or malformed result.

---

## Alternative: Use Base64-Encoded Key

If you’d prefer not to manage hex yourself, you can switch to a Base64 key:

1. **Generate** a Base64 key:

   ```bash
   php -r "echo 'APP_JS_KEY=' . base64_encode(random_bytes(32)) . PHP_EOL;"
   ```

2. **Update** `.env`:

   ```dotenv
   APP_JS_KEY=abCDefGhIjklMNopQRstuVwxyz1234567890+/==
   ```

3. The PHP fallback in your Blade already handles Base64:

   ```php
   if (ctype_xdigit($jsKeyConfig) && strlen($jsKeyConfig) % 2 === 0) {
       $jsKeyBytes = hex2bin($jsKeyConfig);
   } else {
       $jsKeyBytes = base64_decode($jsKeyConfig);
   }
   ```

4. **Clear** config cache and redeploy.

Either way—**hex 64-char** or **Base64**—you’ll get a full 32-byte key and successful decryption.

---

**Conclusion**

Fixing your `APP_JS_KEY` to be exactly 32 bytes (whether hex or Base64) resolves the “Empty after decrypt” error. Regenerate the key, clear the cache, and your CryptoJS AES-CBC routine will start returning the real token.
