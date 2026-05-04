#!/bin/bash
set -Eeuo pipefail

# Cron runs with a minimal environment. Load container env vars so Laravel can
# reach services like redis via docker-compose (e.g. REDIS_HOST=redis).
if [ -r /proc/1/environ ]; then
  while IFS='=' read -r key value; do
    if [ -n "${key}" ]; then
      export "${key}=${value}"
    fi
  done < <(tr '\0' '\n' < /proc/1/environ)
fi

cd /var/www/html

# Run artisan as the web user to avoid permission surprises.
exec su -s /bin/bash -c "/usr/local/bin/php artisan schedule:run" www-data

