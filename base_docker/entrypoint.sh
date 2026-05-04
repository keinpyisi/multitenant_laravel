#!/bin/bash
set -Eeuo pipefail

if [ ! -f /var/www/html/artisan ]; then
  echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━" >&2
  echo "  app_code volume is empty or not synced yet." >&2
  echo "  From WSL (repo on Linux disk), in base_docker:" >&2
  echo "    docker compose --profile sync run --rm app-code-sync" >&2
  echo "    docker compose exec app composer install --no-interaction" >&2
  echo "  Then restart: docker compose up -d" >&2
  echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━" >&2
  sleep 3
fi

# Ensure Laravel writable dirs exist (volume / partial rsync may omit gitignored paths)
if [ -f /var/www/html/artisan ]; then
  mkdir -p /var/www/html/bootstrap/cache \
    /var/www/html/storage/app/public \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs
  chown -R www-data:www-data /var/www/html/bootstrap/cache /var/www/html/storage 2>/dev/null || true
  chmod -R 777 /var/www/html/bootstrap/cache /var/www/html/storage 2>/dev/null || true
fi

# SSL Certificate Setup - Use custom cert if available, otherwise use default
if [ -f /etc/apache2/ssl-custom/localhost.crt ] && [ -f /etc/apache2/ssl-custom/localhost.key ]; then
  echo "✅ Using custom trusted SSL certificate"
  cp /etc/apache2/ssl-custom/localhost.crt /etc/apache2/ssl/localhost.crt
  cp /etc/apache2/ssl-custom/localhost.key /etc/apache2/ssl/localhost.key
elif [ -f /etc/apache2/ssl/localhost.crt.default ]; then
  echo "⚠️  Using default self-signed certificate (browser will show warning)"
  echo "   For trusted HTTPS, run: ./generate_ssl_cert.sh && ./install_ssl_cert_windows.bat"
  cp /etc/apache2/ssl/localhost.crt.default /etc/apache2/ssl/localhost.crt
  cp /etc/apache2/ssl/localhost.key.default /etc/apache2/ssl/localhost.key
fi

# Clear cached config/routes if present (volume mounts may carry stale cache)
if [ -f /var/www/html/artisan ] && command -v php >/dev/null 2>&1; then
  php /var/www/html/artisan optimize:clear >/dev/null 2>&1 || true
fi

# Ensure cron can read /etc/cron.d files
chmod 0644 /etc/cron.d/* 2>/dev/null || true

# Start cron in background
if command -v cron >/dev/null 2>&1; then
  cron
elif command -v crond >/dev/null 2>&1; then
  crond
else
  echo "cron daemon not found; schedule won't run" >&2
fi

# Start queue-supervisor in background
if [ -f /var/www/html/artisan ] && command -v php >/dev/null 2>&1; then
  echo "Starting tenants:queue-supervisor..."
  php /var/www/html/artisan tenants:queue-supervisor >/dev/null 2>&1 &
fi

# Start PHP-FPM in background (Apache proxies PHP via fcgi://127.0.0.1:9000)
echo "Starting PHP-FPM 8.5.5..."
php-fpm --daemonize --fpm-config /usr/local/etc/php-fpm.conf

# Ensure Apache runtime dirs exist
mkdir -p /var/run/apache2 /var/lock/apache2

# Start Apache in foreground
echo "Starting Apache (mod_proxy_fcgi → php-fpm)..."
exec apache2 -D FOREGROUND
